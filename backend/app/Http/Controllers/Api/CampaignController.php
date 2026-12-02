<?php

namespace App\Http\Controllers\Api;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Http\Controllers\Controller;
use App\Jobs\ProcessCampaignJob;
use App\Models\Agent;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Services\AuditLogger;
use App\Services\ContactListParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignController extends Controller
{
    public function __construct(private readonly ContactListParser $parser)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(5, (int) $request->integer('per_page', 15)));

        $statsSub = CampaignContact::query()
            ->select([
                'campaign_id',
                DB::raw("SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_count"),
                DB::raw("SUM(CASE WHEN status = 'dialing' THEN 1 ELSE 0 END) as dialing_count"),
                DB::raw("SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_count"),
                DB::raw("SUM(CASE WHEN status = 'ended' THEN 1 ELSE 0 END) as ended_count"),
                DB::raw("SUM(CASE WHEN status = 'declined' THEN 1 ELSE 0 END) as declined_count"),
                DB::raw("SUM(CASE WHEN status = 'unanswered' THEN 1 ELSE 0 END) as unanswered_count"),
                DB::raw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count"),
                DB::raw("SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_count"),
                DB::raw('COALESCE(SUM(duration_seconds), 0) as total_duration_seconds'),
            ])
            ->groupBy('campaign_id');

        $campaigns = Campaign::query()
            ->with([
                'organization:id,name,max_concurrent_calls',
                'agent:id,name,phone_number,call_type',
            ])
            ->leftJoinSub($statsSub, 'cstats', 'cstats.campaign_id', '=', 'campaigns.id')
            ->select([
                'campaigns.*',
                DB::raw('COALESCE(cstats.pending_count, 0) as pending_count'),
                DB::raw('COALESCE(cstats.dialing_count, 0) as dialing_count'),
                DB::raw('COALESCE(cstats.in_progress_count, 0) as in_progress_count'),
                DB::raw('COALESCE(cstats.ended_count, 0) as ended_count'),
                DB::raw('COALESCE(cstats.declined_count, 0) as declined_count'),
                DB::raw('COALESCE(cstats.unanswered_count, 0) as unanswered_count'),
                DB::raw('COALESCE(cstats.failed_count, 0) as failed_count'),
                DB::raw('COALESCE(cstats.cancelled_count, 0) as cancelled_count'),
                DB::raw('COALESCE(cstats.total_duration_seconds, 0) as total_duration_seconds'),
            ])
            ->when($request->filled('organization_id'), fn ($q) => $q->where('campaigns.organization_id', $request->integer('organization_id')))
            ->when($request->filled('agent_id'), fn ($q) => $q->where('campaigns.agent_id', $request->integer('agent_id')))
            ->when($request->filled('status') && in_array($request->input('status'), ['queued', 'running', 'paused', 'completed', 'stopped'], true), fn ($q) => $q->where('campaigns.status', $request->input('status')))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('campaigns.created_at', '>=', $request->input('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('campaigns.created_at', '<=', $request->input('date_to')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->string('search') . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('campaigns.name', 'like', $term)
                        ->orWhere('campaigns.outbound_number', 'like', $term)
                        ->orWhereHas('organization', fn ($org) => $org->where('name', 'like', $term))
                        ->orWhereHas('agent', fn ($ag) => $ag->where('name', 'like', $term));
                });
            })
            ->orderByDesc('campaigns.created_at')
            ->paginate($perPage);

        return response()->json($campaigns);
    }

    public function validateContacts(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240'],
        ]);

        $parsed = $this->parser->parseUploadedFile(
            $request->file('file'),
            (int) $validated['organization_id'],
        );

        return response()->json([
            'total_rows' => $parsed['total_rows'],
            'valid_count' => count($parsed['valid_contacts']),
            'duplicates_removed' => $parsed['duplicates_removed'],
            'invalid_count' => count($parsed['invalid_rows']),
            'invalid_rows' => $parsed['invalid_rows'],
            'blocked_count' => count($parsed['blocked_numbers']),
            'blocked_numbers' => $parsed['blocked_numbers'],
            'custom_columns' => $parsed['custom_columns'],
            'exceeded_limit' => $parsed['exceeded_limit'],
            'max_limit' => $parsed['max_limit'],
            'preview' => array_slice($parsed['valid_contacts'], 0, 10),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'organization_id' => ['required', 'integer', 'exists:organizations,id'],
            'agent_id' => ['required', 'integer', 'exists:agents,id'],
            'name' => ['required', 'string', 'max:180'],
            'outbound_number' => ['required', 'string', 'regex:' . ContactListParser::E164_REGEX],
            'file' => ['required_without:contacts', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240'],
            'contacts' => ['required_without:file', 'array', 'min:1'],
            'contacts.*.phone' => ['required_with:contacts', 'string'],
            'contacts.*.name' => ['nullable', 'string'],
            'contacts.*.context' => ['nullable', 'string'],
            'start_immediately' => ['sometimes', 'boolean'],
        ], [
            'outbound_number.regex' => 'Outbound number must be in E.164 format (e.g. +14155550101).',
        ]);

        $organization = Organization::findOrFail($validated['organization_id']);
        $agent = Agent::findOrFail($validated['agent_id']);

        if ($organization->status !== 'active') {
            return response()->json(['message' => 'Cannot launch a campaign for an inactive organization.'], 422);
        }

        if ($agent->organization_id !== $organization->id) {
            return response()->json(['message' => 'Selected agent does not belong to the chosen organization.'], 422);
        }

        if ($agent->status !== 'active') {
            return response()->json(['message' => 'Selected agent must be active to run an outbound campaign.'], 422);
        }

        // Parse uploaded CSV/Excel or structured contacts array
        if ($request->hasFile('file')) {
            $parsed = $this->parser->parseUploadedFile($request->file('file'), $organization->id);
            $sourceFilename = $request->file('file')->getClientOriginalName();
        } else {
            $rawRows = [['phone', 'name', 'context']];
            $extraKeys = [];
            foreach ($validated['contacts'] as $c) {
                foreach (array_keys($c) as $k) {
                    if (! in_array($k, ['phone', 'name', 'context'], true) && ! in_array($k, $extraKeys, true)) {
                        $extraKeys[] = $k;
                    }
                }
            }
            $rawRows[0] = array_merge($rawRows[0], $extraKeys);
            foreach ($validated['contacts'] as $c) {
                $row = [$c['phone'] ?? '', $c['name'] ?? '', $c['context'] ?? ''];
                foreach ($extraKeys as $ek) {
                    $row[] = $c[$ek] ?? '';
                }
                $rawRows[] = $row;
            }
            $parsed = $this->parser->processRows($rawRows, $organization->id);
            $sourceFilename = 'api_payload.json';
        }

        if ($parsed['exceeded_limit']) {
            return response()->json([
                'message' => "Contact list has {$parsed['total_rows']} rows which exceeds the cap of {$parsed['max_limit']} contacts per campaign.",
                'max_limit' => $parsed['max_limit'],
            ], 422);
        }

        if (count($parsed['valid_contacts']) === 0) {
            return response()->json([
                'message' => 'No valid, unblocked contacts remain after E.164 validation, deduplication, and active-campaign conflict checks.',
                'invalid_rows' => $parsed['invalid_rows'],
                'blocked_numbers' => $parsed['blocked_numbers'],
                'duplicates_removed' => $parsed['duplicates_removed'],
            ], 422);
        }

        $startImmediately = (bool) ($validated['start_immediately'] ?? true);

        $campaign = DB::transaction(function () use ($validated, $organization, $agent, $parsed, $sourceFilename, $startImmediately, $request) {
            // Enforce one active campaign per agent under lock
            $agentBusy = Campaign::query()
                ->where('agent_id', $agent->id)
                ->whereIn('status', CampaignStatus::activeValues())
                ->lockForUpdate()
                ->exists();

            if ($agentBusy) {
                abort(response()->json([
                    'message' => "Agent '{$agent->name}' already has an active campaign. Pause/stop or complete it before creating another.",
                ], 422));
            }

            $campaign = Campaign::create([
                'organization_id' => $organization->id,
                'agent_id' => $agent->id,
                'created_by' => $request->user()?->id,
                'name' => $validated['name'],
                'outbound_number' => $validated['outbound_number'],
                'status' => $startImmediately ? CampaignStatus::RUNNING : CampaignStatus::QUEUED,
                'total_contacts' => count($parsed['valid_contacts']),
                'source_filename' => $sourceFilename,
                'custom_columns' => $parsed['custom_columns'],
                'started_at' => $startImmediately ? now() : null,
            ]);

            $now = now();
            $rows = array_map(fn ($contact) => [
                'campaign_id' => $campaign->id,
                'organization_id' => $organization->id,
                'phone_number' => $contact['phone_number'],
                'name' => $contact['name'],
                'context' => $contact['context'],
                'custom_fields' => empty($contact['custom_fields']) ? null : json_encode($contact['custom_fields']),
                'status' => CampaignContactStatus::PENDING->value,
                'attempts' => 0,
                'duration_seconds' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ], $parsed['valid_contacts']);

            foreach (array_chunk($rows, 500) as $chunk) {
                CampaignContact::insert($chunk);
            }

            return $campaign;
        });

        AuditLogger::log(
            action: 'campaign.created',
            summary: "Created campaign '{$campaign->name}' with {$campaign->total_contacts} contacts for {$organization->name}",
            entityType: 'Campaign',
            entityId: $campaign->id,
            newValues: [
                'agent_id' => $agent->id,
                'outbound_number' => $campaign->outbound_number,
                'total_contacts' => $campaign->total_contacts,
                'blocked_count' => count($parsed['blocked_numbers']),
                'duplicates_removed' => $parsed['duplicates_removed'],
            ],
            request: $request,
        );

        if ($startImmediately) {
            ProcessCampaignJob::dispatch($campaign->id);
        }

        $campaign->load(['organization:id,name,max_concurrent_calls', 'agent:id,name,phone_number,call_type']);

        return response()->json([
            'campaign' => $campaign,
            'import_summary' => [
                'total_rows' => $parsed['total_rows'],
                'inserted_count' => count($parsed['valid_contacts']),
                'duplicates_removed' => $parsed['duplicates_removed'],
                'invalid_count' => count($parsed['invalid_rows']),
                'invalid_rows' => $parsed['invalid_rows'],
                'blocked_count' => count($parsed['blocked_numbers']),
                'blocked_numbers' => $parsed['blocked_numbers'],
            ],
        ], 201);
    }

    public function show(int $id, Request $request): JsonResponse
    {
        $campaign = Campaign::query()
            ->with(['organization:id,name,max_concurrent_calls', 'agent:id,name,phone_number,call_type'])
            ->findOrFail($id);

        $counts = $this->statusBreakdown($campaign->id);

        $orgInFlight = CampaignContact::query()
            ->where('organization_id', $campaign->organization_id)
            ->whereIn('status', CampaignContactStatus::inFlightValues())
            ->count();

        $perPage = min(100, max(10, (int) $request->integer('per_page', 25)));
        $contacts = $campaign->contacts()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%' . $request->string('search') . '%';
                $q->where(fn ($sub) => $sub->where('phone_number', 'like', $term)->orWhere('name', 'like', $term));
            })
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json([
            'campaign' => $campaign,
            'progress' => $counts,
            'concurrency' => [
                'org_limit' => $campaign->organization?->max_concurrent_calls ?? 5,
                'org_active_calls' => $orgInFlight,
            ],
            'contacts' => $contacts,
        ]);
    }

    public function pause(int $id, Request $request): JsonResponse
    {
        $campaign = Campaign::findOrFail($id);

        if (! in_array($campaign->status, [CampaignStatus::RUNNING, CampaignStatus::QUEUED], true)) {
            return response()->json(['message' => 'Only running or queued campaigns can be paused.'], 422);
        }

        $campaign->update([
            'status' => CampaignStatus::PAUSED,
            'paused_at' => now(),
        ]);

        AuditLogger::log(
            action: 'campaign.paused',
            summary: "Paused campaign '{$campaign->name}'",
            entityType: 'Campaign',
            entityId: $campaign->id,
            request: $request,
        );

        return response()->json([
            'campaign' => $campaign->fresh(['organization:id,name', 'agent:id,name']),
            'progress' => $this->statusBreakdown($campaign->id),
        ]);
    }

    public function resume(int $id, Request $request): JsonResponse
    {
        $campaign = Campaign::findOrFail($id);

        if (! in_array($campaign->status, [CampaignStatus::PAUSED, CampaignStatus::QUEUED], true)) {
            return response()->json(['message' => 'Only paused or queued campaigns can be resumed.'], 422);
        }

        $otherActive = Campaign::query()
            ->where('agent_id', $campaign->agent_id)
            ->where('id', '!=', $campaign->id)
            ->whereIn('status', CampaignStatus::activeValues())
            ->exists();

        if ($otherActive) {
            return response()->json(['message' => 'This agent already has another active campaign.'], 422);
        }

        $remainingPending = CampaignContact::query()
            ->where('campaign_id', $campaign->id)
            ->whereIn('status', CampaignContactStatus::activeLockValues())
            ->count();

        if ($remainingPending === 0) {
            $campaign->update([
                'status' => CampaignStatus::COMPLETED,
                'completed_at' => now(),
            ]);

            return response()->json([
                'campaign' => $campaign->fresh(),
                'progress' => $this->statusBreakdown($campaign->id),
            ]);
        }

        $campaign->update([
            'status' => CampaignStatus::RUNNING,
            'started_at' => $campaign->started_at ?? now(),
        ]);

        ProcessCampaignJob::dispatch($campaign->id);

        AuditLogger::log(
            action: 'campaign.resumed',
            summary: "Resumed campaign '{$campaign->name}'",
            entityType: 'Campaign',
            entityId: $campaign->id,
            request: $request,
        );

        return response()->json([
            'campaign' => $campaign->fresh(['organization:id,name', 'agent:id,name']),
            'progress' => $this->statusBreakdown($campaign->id),
        ]);
    }

    public function stop(int $id, Request $request): JsonResponse
    {
        $campaign = Campaign::findOrFail($id);

        if (in_array($campaign->status, [CampaignStatus::COMPLETED, CampaignStatus::STOPPED], true)) {
            return response()->json(['message' => 'Campaign is already finished or stopped.'], 422);
        }

        $cancelledCount = DB::transaction(function () use ($campaign): int {
            $locked = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $locked->update([
                'status' => CampaignStatus::STOPPED,
                'stopped_at' => now(),
            ]);

            return CampaignContact::query()
                ->where('campaign_id', $locked->id)
                ->whereIn('status', [
                    CampaignContactStatus::PENDING->value,
                    CampaignContactStatus::DIALING->value,
                ])
                ->update([
                    'status' => CampaignContactStatus::CANCELLED->value,
                    'outcome_reason' => 'Cancelled because campaign was stopped by staff',
                    'ended_at' => now(),
                    'updated_at' => now(),
                ]);
        });

        AuditLogger::log(
            action: 'campaign.stopped',
            summary: "Stopped campaign '{$campaign->name}' ({$cancelledCount} contacts cancelled)",
            entityType: 'Campaign',
            entityId: $campaign->id,
            newValues: ['cancelled_contacts' => $cancelledCount],
            request: $request,
        );

        return response()->json([
            'campaign' => $campaign->fresh(['organization:id,name', 'agent:id,name']),
            'cancelled_contacts' => $cancelledCount,
            'progress' => $this->statusBreakdown($campaign->id),
        ]);
    }

    public function export(int $id, Request $request): StreamedResponse
    {
        $campaign = Campaign::with(['organization:id,name', 'agent:id,name'])->findOrFail($id);
        $format = strtolower((string) $request->input('format', 'csv'));
        if (! in_array($format, ['csv', 'xlsx'], true)) {
            $format = 'csv';
        }

        $customCols = $campaign->custom_columns ?? [];
        $headers = array_merge(
            ['Phone Number', 'Name', 'Context', 'Status', 'Attempts', 'Duration (s)', 'Outcome Reason', 'Last Dialed At'],
            $customCols,
        );

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Campaign Report');
        $sheet->fromArray($headers, null, 'A1');

        $rowNum = 2;
        CampaignContact::query()
            ->where('campaign_id', $campaign->id)
            ->orderBy('id')
            ->chunkById(500, function ($contacts) use ($sheet, &$rowNum, $customCols) {
                foreach ($contacts as $contact) {
                    $customFields = $contact->custom_fields ?? [];
                    $row = [
                        $contact->phone_number,
                        $contact->name ?? '',
                        $contact->context ?? '',
                        $contact->status->value,
                        $contact->attempts,
                        $contact->duration_seconds,
                        $contact->outcome_reason ?? '',
                        $contact->last_dialed_at?->toIso8601String() ?? '',
                    ];
                    foreach ($customCols as $col) {
                        $row[] = $customFields[$col] ?? '';
                    }
                    $sheet->fromArray($row, null, "A{$rowNum}");
                    $rowNum++;
                }
            });

        $safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $campaign->name) ?: 'campaign';
        $filename = "{$safeSlug}_report_{$campaign->id}.{$format}";
        $contentType = $format === 'xlsx'
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            : 'text/csv; charset=UTF-8';

        return response()->streamDownload(function () use ($spreadsheet, $format) {
            $writer = $format === 'xlsx' ? new Xlsx($spreadsheet) : new Csv($spreadsheet);
            $writer->save('php://output');
        }, $filename, ['Content-Type' => $contentType]);
    }

    /**
     * @return array<string, int>
     */
    private function statusBreakdown(int $campaignId): array
    {
        $row = CampaignContact::query()
            ->where('campaign_id', $campaignId)
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'dialing' THEN 1 ELSE 0 END) as dialing,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = 'ended' THEN 1 ELSE 0 END) as ended,
                SUM(CASE WHEN status = 'declined' THEN 1 ELSE 0 END) as declined,
                SUM(CASE WHEN status = 'unanswered' THEN 1 ELSE 0 END) as unanswered,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                COALESCE(SUM(duration_seconds), 0) as total_duration_seconds
            ")
            ->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'pending' => (int) ($row->pending ?? 0),
            'dialing' => (int) ($row->dialing ?? 0),
            'in_progress' => (int) ($row->in_progress ?? 0),
            'ended' => (int) ($row->ended ?? 0),
            'declined' => (int) ($row->declined ?? 0),
            'unanswered' => (int) ($row->unanswered ?? 0),
            'failed' => (int) ($row->failed ?? 0),
            'cancelled' => (int) ($row->cancelled ?? 0),
            'total_duration_seconds' => (int) ($row->total_duration_seconds ?? 0),
        ];
    }
}

