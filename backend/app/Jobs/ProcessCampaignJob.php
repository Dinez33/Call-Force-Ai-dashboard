<?php

namespace App\Jobs;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\CampaignContact;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ProcessCampaignJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $campaignId)
    {
    }

    public function handle(): void
    {
        $claimedContactIds = DB::transaction(function (): array {
            $campaign = Campaign::query()
                ->with('organization')
                ->lockForUpdate()
                ->find($this->campaignId);

            if (! $campaign || $campaign->status !== CampaignStatus::RUNNING) {
                return [];
            }

            $pendingCount = CampaignContact::query()
                ->where('campaign_id', $campaign->id)
                ->where('status', CampaignContactStatus::PENDING->value)
                ->count();

            $campaignInFlight = CampaignContact::query()
                ->where('campaign_id', $campaign->id)
                ->whereIn('status', CampaignContactStatus::inFlightValues())
                ->count();

            if ($pendingCount === 0 && $campaignInFlight === 0) {
                $campaign->update([
                    'status' => CampaignStatus::COMPLETED,
                    'completed_at' => now(),
                ]);

                return [];
            }

            if ($pendingCount === 0) {
                return [];
            }

            // Enforce per-organization concurrency limit across ALL active campaigns of this org
            $activeOrgCalls = CampaignContact::query()
                ->where('organization_id', $campaign->organization_id)
                ->whereIn('status', CampaignContactStatus::inFlightValues())
                ->count();

            $maxConcurrent = max(1, (int) ($campaign->organization?->max_concurrent_calls ?? config('callforce.default_org_concurrency', 5)));
            $availableSlots = max(0, $maxConcurrent - $activeOrgCalls);

            if ($availableSlots === 0) {
                return [];
            }

            $contacts = CampaignContact::query()
                ->where('campaign_id', $campaign->id)
                ->where('status', CampaignContactStatus::PENDING->value)
                ->orderBy('id')
                ->limit($availableSlots)
                ->lockForUpdate()
                ->get();

            $ids = [];
            foreach ($contacts as $contact) {
                $contact->update([
                    'status' => CampaignContactStatus::DIALING,
                    'attempts' => $contact->attempts + 1,
                    'last_dialed_at' => now(),
                ]);
                $ids[] = $contact->id;
            }

            return $ids;
        });

        foreach ($claimedContactIds as $contactId) {
            DialCampaignContactJob::dispatch($contactId);
        }
    }
}

