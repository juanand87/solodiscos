<?php

namespace App\Services;

class GameScoring
{
    public const COVER_SECONDS = 10;
    public const TRIVIA_SECONDS = 10;
    public const NETWORK_GRACE = 0.75;
    public const WRONG_ANSWER = -50;

    public static function points(float $deadline, int $seconds, float $receivedAt): int
    {
        if ($receivedAt > $deadline + self::NETWORK_GRACE) return 0;

        return 100 + (int) floor(100 * min(1, max(0, ($deadline - $receivedAt) / $seconds)));
    }
}
