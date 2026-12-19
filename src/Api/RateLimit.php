<?php

namespace ErnestDefoe\StickerBook\Api;

use ErnestDefoe\StickerBook\Exception\StickerException;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository;

/**
 * A per-member allowance per minute and per day. 🚨 One cache key per member,
 * overwritten, never one per minute or per day: the file cache never deletes
 * expired entries, so time-stamped keys would leave a dead file behind for
 * every member every day.
 */
final class RateLimit
{
    public function __construct(private readonly Repository $cache)
    {
    }

    /** Spends one of the member's allowance for this action, or refuses with "slow down". */
    public function check(User $actor, string $what, int $perMinute, int $perDay): void
    {
        if (! $this->spend('ernestdefoe-sticker-book.rate.'.$what.'.'.$actor->id, $perMinute, $perDay)) {
            throw new StickerException('sticker_slow_down', 429);
        }
    }

    private function spend(string $key, int $perMinute, int $perDay): bool
    {
        $cache = $this->cache;
        $now = time();
        $day = (int) date('Ymd', $now);
        $minute = intdiv($now, 60);

        $state = $cache->get($key);
        $state = is_array($state) ? $state : [];
        $dayCount = ($state['day'] ?? 0) === $day ? (int) ($state['d'] ?? 0) : 0;
        $minuteCount = ($state['minute'] ?? 0) === $minute ? (int) ($state['m'] ?? 0) : 0;

        if ($dayCount >= $perDay || $minuteCount >= $perMinute) {
            return false;
        }

        $cache->put($key, ['day' => $day, 'd' => $dayCount + 1, 'minute' => $minute, 'm' => $minuteCount + 1], 86400);

        return true;
    }
}
