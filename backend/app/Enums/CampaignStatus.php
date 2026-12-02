<?php

namespace App\Enums;

enum CampaignStatus: string
{
    case QUEUED = 'queued';
    case RUNNING = 'running';
    case PAUSED = 'paused';
    case COMPLETED = 'completed';
    case STOPPED = 'stopped';

    /**
     * Statuses that lock an agent and block duplicate numbers in the same organization.
     *
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [
            self::QUEUED->value,
            self::RUNNING->value,
            self::PAUSED->value,
        ];
    }

    public function isActive(): bool
    {
        return in_array($this->value, self::activeValues(), true);
    }
}

