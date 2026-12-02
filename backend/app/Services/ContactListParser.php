<?php

namespace App\Services;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Models\CampaignContact;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ContactListParser
{
    public const E164_REGEX = '/^\+[1-9]\d{6,14}$/';

    /**
     * Parse an uploaded CSV/XLSX/XLS file into normalized rows.
     *
     * @return array{
     *   total_rows: int,
     *   valid_contacts: list<array{phone_number: string, name: ?string, context: ?string, custom_fields: array<string, mixed>}>,
     *   custom_columns: list<string>,
     *   duplicates_removed: int,
     *   invalid_rows: list<array{row: int, phone: string, reason: string}>,
     *   blocked_numbers: list<array{phone_number: string, campaign_id: int, campaign_name: string}>,
     *   exceeded_limit: bool,
     *   max_limit: int
     * }
     */
    public function parseUploadedFile(UploadedFile $file, int $organizationId, ?int $ignoreCampaignId = null): array
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if (in_array($ext, ['csv', 'txt'], true)) {
            $rows = $this->readCsvRows($file->getRealPath());

            return $this->processRows($rows, $organizationId, $ignoreCampaignId);
        }

        $reader = match ($ext) {
            'xlsx' => IOFactory::createReader('Xlsx'),
            'xls' => IOFactory::createReader('Xls'),
            default => IOFactory::createReaderForFile($file->getRealPath()),
        };
        $spreadsheet = $reader->load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, false);

        return $this->processRows($rows, $organizationId, $ignoreCampaignId);
    }

    /**
     * Read CSV natively via fgetcsv so E.164 '+' prefixes are never coerced into integers.
     *
     * @return array<int, array<int, string|null>>
     */
    private function readCsvRows(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return [];
        }

        $isFirst = true;
        while (($data = fgetcsv($handle)) !== false) {
            if ($isFirst && isset($data[0])) {
                $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $data[0]) ?? $data[0];
                $isFirst = false;
            }
            $rows[] = $data;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<int, array<int, mixed>>  $rows
     */
    public function processRows(array $rows, int $organizationId, ?int $ignoreCampaignId = null): array
    {
        $maxLimit = (int) config('callforce.campaign_max_contacts', 5000);

        if (count($rows) < 2) {
            return [
                'total_rows' => 0,
                'valid_contacts' => [],
                'custom_columns' => [],
                'duplicates_removed' => 0,
                'invalid_rows' => [],
                'blocked_numbers' => [],
                'exceeded_limit' => false,
                'max_limit' => $maxLimit,
            ];
        }

        $rawHeaders = array_shift($rows);
        $headers = array_map(function ($h, $idx) {
            $clean = strtolower(trim((string) $h));
            $clean = preg_replace('/[^a-z0-9_]+/', '_', $clean) ?? '';
            $clean = trim($clean, '_');

            return $clean !== '' ? $clean : "column_{$idx}";
        }, $rawHeaders, array_keys($rawHeaders));

        $phoneColIdx = null;
        $nameColIdx = null;
        $contextColIdx = null;
        $customColumns = [];

        foreach ($headers as $idx => $header) {
            if ($phoneColIdx === null && in_array($header, ['phone', 'phone_number', 'mobile', 'e164', 'number'], true)) {
                $phoneColIdx = $idx;
            } elseif ($nameColIdx === null && in_array($header, ['name', 'full_name', 'contact_name'], true)) {
                $nameColIdx = $idx;
            } elseif ($contextColIdx === null && in_array($header, ['context', 'notes', 'prompt_context', 'script_context'], true)) {
                $contextColIdx = $idx;
            } else {
                $customColumns[$idx] = $header;
            }
        }

        // Fallback: if no explicit phone header was found, assume column 0
        if ($phoneColIdx === null) {
            $phoneColIdx = 0;
            unset($customColumns[0]);
        }

        // Filter completely empty trailing rows
        $nonEmptyRows = array_values(array_filter($rows, function ($row) {
            foreach ($row as $cell) {
                if (trim((string) $cell) !== '') {
                    return true;
                }
            }

            return false;
        }));

        $totalRows = count($nonEmptyRows);
        $exceededLimit = $totalRows > $maxLimit;

        if ($exceededLimit) {
            return [
                'total_rows' => $totalRows,
                'valid_contacts' => [],
                'custom_columns' => array_values($customColumns),
                'duplicates_removed' => 0,
                'invalid_rows' => [],
                'blocked_numbers' => [],
                'exceeded_limit' => true,
                'max_limit' => $maxLimit,
            ];
        }

        $seenNumbers = [];
        $dedupedContacts = [];
        $duplicatesRemoved = 0;
        $invalidRows = [];

        foreach ($nonEmptyRows as $index => $row) {
            $excelRowNumber = $index + 2;
            $rawPhone = trim((string) ($row[$phoneColIdx] ?? ''));
            $normalizedPhone = $this->normalizePhone($rawPhone);

            if (! preg_match(self::E164_REGEX, $normalizedPhone)) {
                if (count($invalidRows) < 50) {
                    $invalidRows[] = [
                        'row' => $excelRowNumber,
                        'phone' => $rawPhone,
                        'reason' => 'Must be valid E.164 format (e.g. +14155550199)',
                    ];
                }
                continue;
            }

            if (isset($seenNumbers[$normalizedPhone])) {
                $duplicatesRemoved++;
                continue;
            }
            $seenNumbers[$normalizedPhone] = true;

            $customFields = [];
            foreach ($customColumns as $colIdx => $colName) {
                $val = isset($row[$colIdx]) ? trim((string) $row[$colIdx]) : '';
                if ($val !== '') {
                    $customFields[$colName] = $val;
                }
            }

            $dedupedContacts[] = [
                'phone_number' => $normalizedPhone,
                'name' => $nameColIdx !== null && isset($row[$nameColIdx]) ? (trim((string) $row[$nameColIdx]) ?: null) : null,
                'context' => $contextColIdx !== null && isset($row[$contextColIdx]) ? (trim((string) $row[$contextColIdx]) ?: null) : null,
                'custom_fields' => $customFields,
            ];
        }

        // Check numbers already active in another active campaign of the same organization
        $candidateNumbers = array_column($dedupedContacts, 'phone_number');
        $blockedMap = [];

        if (! empty($candidateNumbers)) {
            $conflicts = CampaignContact::query()
                ->select(['campaign_contacts.phone_number', 'campaigns.id as campaign_id', 'campaigns.name as campaign_name'])
                ->join('campaigns', 'campaigns.id', '=', 'campaign_contacts.campaign_id')
                ->where('campaign_contacts.organization_id', $organizationId)
                ->whereIn('campaigns.status', CampaignStatus::activeValues())
                ->whereIn('campaign_contacts.status', CampaignContactStatus::activeLockValues())
                ->when($ignoreCampaignId, fn ($q) => $q->where('campaigns.id', '!=', $ignoreCampaignId))
                ->whereIn('campaign_contacts.phone_number', $candidateNumbers)
                ->get();

            foreach ($conflicts as $conflict) {
                $blockedMap[$conflict->phone_number] = [
                    'phone_number' => $conflict->phone_number,
                    'campaign_id' => (int) $conflict->campaign_id,
                    'campaign_name' => (string) $conflict->campaign_name,
                ];
            }
        }

        $validContacts = array_values(array_filter(
            $dedupedContacts,
            fn ($contact) => ! isset($blockedMap[$contact['phone_number']]),
        ));

        return [
            'total_rows' => $totalRows,
            'valid_contacts' => $validContacts,
            'custom_columns' => array_values($customColumns),
            'duplicates_removed' => $duplicatesRemoved,
            'invalid_rows' => $invalidRows,
            'blocked_numbers' => array_values($blockedMap),
            'exceeded_limit' => false,
            'max_limit' => $maxLimit,
        ];
    }

    public function normalizePhone(string $raw): string
    {
        $trimmed = trim($raw);
        // Strip spaces, dashes, dots, parentheses while preserving leading +
        return preg_replace('/[\s\-\.\(\)]+/', '', $trimmed) ?? $trimmed;
    }
}
