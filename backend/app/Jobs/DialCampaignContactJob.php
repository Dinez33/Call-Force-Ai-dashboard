<?php

namespace App\Jobs;

use App\Enums\CampaignContactStatus;
use App\Enums\CampaignStatus;
use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Organization;
use App\Models\WalletLedgerEntry;
use App\Services\FakeDialerService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DialCampaignContactJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public readonly int $contactId)
    {
    }

    public function handle(FakeDialerService $dialer): void
    {
        $contact = CampaignContact::query()
            ->with(['campaign.agent'])
            ->find($this->contactId);

        if (! $contact || ! $contact->campaign) {
            return;
        }

        $campaign = $contact->campaign;

        if ($campaign->status === CampaignStatus::STOPPED) {
            $contact->update([
                'status' => CampaignContactStatus::CANCELLED,
                'outcome_reason' => 'Campaign stopped before call connected',
                'ended_at' => now(),
            ]);

            return;
        }

        if ($campaign->status === CampaignStatus::PAUSED) {
            $contact->update([
                'status' => CampaignContactStatus::PENDING,
                'outcome_reason' => 'Returned to queue because campaign was paused',
            ]);

            return;
        }

        if ($campaign->status !== CampaignStatus::RUNNING) {
            return;
        }

        // Transition to in_progress during simulated dial
        $contact->update(['status' => CampaignContactStatus::IN_PROGRESS]);

        $outcome = $dialer->simulateCall();

        $shouldDispatchNext = DB::transaction(function () use ($contact, $campaign, $outcome): bool {
            $lockedCampaign = Campaign::query()->lockForUpdate()->find($campaign->id);
            $lockedContact = CampaignContact::query()->lockForUpdate()->find($contact->id);

            if (! $lockedCampaign || ! $lockedContact) {
                return false;
            }

            if ($lockedCampaign->status === CampaignStatus::STOPPED) {
                $lockedContact->update([
                    'status' => CampaignContactStatus::CANCELLED,
                    'outcome_reason' => 'Campaign stopped during dialing',
                    'ended_at' => now(),
                ]);

                return false;
            }

            $lockedContact->update([
                'status' => $outcome['contact_status'],
                'duration_seconds' => $outcome['duration_seconds'],
                'outcome_reason' => $outcome['outcome_reason'],
                'ended_at' => now(),
            ]);

            CallTransaction::create([
                'organization_id' => $lockedCampaign->organization_id,
                'agent_id' => $lockedCampaign->agent_id,
                'campaign_id' => $lockedCampaign->id,
                'campaign_contact_id' => $lockedContact->id,
                'call_sid' => 'CA_' . Str::lower(Str::random(24)),
                'direction' => 'outbound',
                'call_type' => $campaign->agent?->call_type ?? 'sip',
                'from_number' => $lockedCampaign->outbound_number,
                'to_number' => $lockedContact->phone_number,
                'duration_seconds' => $outcome['duration_seconds'],
                'cost_cents' => $outcome['cost_cents'],
                'revenue_cents' => $outcome['revenue_cents'],
                'profit_cents' => $outcome['profit_cents'],
                'credits_deducted' => $outcome['credits_deducted'],
                'status' => $outcome['transaction_status'],
                'occurred_at' => now(),
            ]);

            if ($outcome['credits_deducted'] > 0) {
                $org = Organization::query()->lockForUpdate()->find($lockedCampaign->organization_id);
                if ($org) {
                    $org->wallet_balance_credits -= $outcome['credits_deducted'];
                    $org->save();

                    WalletLedgerEntry::create([
                        'organization_id' => $org->id,
                        'type' => 'call_usage',
                        'credits_delta' => -$outcome['credits_deducted'],
                        'balance_after' => $org->wallet_balance_credits,
                        'reference_type' => 'Campaign',
                        'reference_id' => $lockedCampaign->id,
                        'description' => "Outbound campaign call to {$lockedContact->phone_number}",
                    ]);
                }
            }

            $remainingActiveOrPending = CampaignContact::query()
                ->where('campaign_id', $lockedCampaign->id)
                ->whereIn('status', CampaignContactStatus::activeLockValues())
                ->count();

            if ($remainingActiveOrPending === 0 && $lockedCampaign->status === CampaignStatus::RUNNING) {
                $lockedCampaign->update([
                    'status' => CampaignStatus::COMPLETED,
                    'completed_at' => now(),
                ]);

                return false;
            }

            return $lockedCampaign->status === CampaignStatus::RUNNING;
        });

        if ($shouldDispatchNext) {
            ProcessCampaignJob::dispatch($campaign->id);
        }
    }
}

