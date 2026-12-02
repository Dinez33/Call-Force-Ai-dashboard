<?php

namespace App\Enums;

enum CampaignContactStatus: string
{
    case PENDING = 'pending';
    case DIALING = 'dialing';
    case IN_PROGRESS = 'in_progress';
    case ENDED = 'ended';
    case DECLINED = 'declined';
    case UNANSWERED = 'unanswered';
    case FAILED = 'failed';
    case CANCELLED = 'cancelled';

    /**
     * @return list<string>
     */
    public static function inFlightValues(): array
    {
        return [
            self::DIALING->value,
            self::IN_PROGRESS->value,
        ];
    }

    /**
     * @return list<string>
     */
    public static function activeLockValues(): array
    {
        return [
            self::PENDING->value,
            self::DIALING->value,
            self::IN_PROGRESS->value,
        ];
    }

    /**
     * @return list<string>
     */
    public static function terminalValues(): array
    {
        return [
            self::ENDED->value,
            self::DECLINED->value,
            self::UNANSWERED->value,
            self::FAILED->value,
            self::CANCELLED->value,
        ];
    }
}

