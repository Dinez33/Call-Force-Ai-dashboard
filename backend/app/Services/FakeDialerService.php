<?php

namespace App\Services;

use App\Enums\CampaignContactStatus;

class FakeDialerService
{
    /**
     * Simulate dialing a contact and returning realistic outcome + duration + financials.
     *
     * @return array{
     *   contact_status: CampaignContactStatus,
     *   transaction_status: string,
     *   duration_seconds: int,
     *   cost_cents: int,
     *   revenue_cents: int,
     *   profit_cents: int,
     *   credits_deducted: int,
     *   outcome_reason: string
     * }
     */
    public function simulateCall(): array
    {
        $roll = random_int(1, 100);

        if ($roll <= 58) {
            // Answered & completed conversation
            $duration = random_int(25, 240);
            $minutes = max(1, (int) ceil($duration / 60));
            $costCents = $minutes * random_int(4, 7);
            $revenueCents = $minutes * random_int(10, 16);

            return [
                'contact_status' => CampaignContactStatus::ENDED,
                'transaction_status' => 'completed',
                'duration_seconds' => $duration,
                'cost_cents' => $costCents,
                'revenue_cents' => $revenueCents,
                'profit_cents' => $revenueCents - $costCents,
                'credits_deducted' => $revenueCents,
                'outcome_reason' => 'Call completed by AI voice agent',
            ];
        }

        if ($roll <= 76) {
            // Unanswered / ring timeout
            return [
                'contact_status' => CampaignContactStatus::UNANSWERED,
                'transaction_status' => 'no_answer',
                'duration_seconds' => 0,
                'cost_cents' => 1,
                'revenue_cents' => 2,
                'profit_cents' => 1,
                'credits_deducted' => 2,
                'outcome_reason' => 'No answer after 30s ring timeout',
            ];
        }

        if ($roll <= 90) {
            // Declined by recipient
            return [
                'contact_status' => CampaignContactStatus::DECLINED,
                'transaction_status' => 'declined',
                'duration_seconds' => 0,
                'cost_cents' => 1,
                'revenue_cents' => 2,
                'profit_cents' => 1,
                'credits_deducted' => 2,
                'outcome_reason' => 'Callee rejected call (SIP 603 Decline)',
            ];
        }

        // Carrier failure
        return [
            'contact_status' => CampaignContactStatus::FAILED,
            'transaction_status' => 'failed',
            'duration_seconds' => 0,
            'cost_cents' => 2,
            'revenue_cents' => 0,
            'profit_cents' => -2,
            'credits_deducted' => 0,
            'outcome_reason' => 'SIP carrier trunk congestion (503)',
        ];
    }
}

