<?php

declare(strict_types=1);

namespace App\Queries;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The sessions still alive for one account, newest activity first.
 *
 * A session older than the configured lifetime is no longer shown, because
 * signing in again would replace it. The query always names the account, so
 * another learner's rows can never join the list.
 */
final class ActiveSessions
{
    /**
     * @return Collection<int, object{id: string, ip_address: string|null, user_agent: string|null, last_activity: int}>
     */
    public function for(User $user, CarbonImmutable $now): Collection
    {
        $oldest = $now
            ->subMinutes((int) config('session.lifetime'))
            ->getTimestamp();

        /** @var Collection<int, object{id: string, ip_address: string|null, user_agent: string|null, last_activity: int}> $sessions */
        $sessions = DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('last_activity', '>=', $oldest)
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

        return $sessions;
    }
}
