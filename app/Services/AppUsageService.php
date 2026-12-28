<?php

namespace App\Services;

use App\Models\LoginAudit;
use App\Models\ParticipantDeviceToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who uses the mobile app, and how recently, for the Audit Logs page.
 *
 * People stay signed in to the app for months, so sign-ins alone miss most use.
 * "Last used" is the latest of: a request with the app's token, the app opening
 * and registering the phone for notifications, and an app sign-in.
 */
class AppUsageService
{
    /** Everyone who has used the app, with `app_seen_at`, most recent first. */
    public function people(): Builder
    {
        return User::query()
            ->joinSub($this->lastSeen(), 'app_seen', 'app_seen.user_id', '=', 'users.id')
            ->select('users.*', 'app_seen.seen_at as app_seen_at')
            ->withCasts(['app_seen_at' => 'datetime'])
            ->with('appDevices')
            ->orderByDesc('app_seen.seen_at')
            ->orderBy('users.id');
    }

    public function stats(): array
    {
        $since = fn (Carbon $from) => DB::query()->fromSub($this->lastSeen(), 'app_seen')->where('seen_at', '>=', $from)->count();
        $month = now()->subDays(29)->startOfDay();

        return [
            'people' => DB::query()->fromSub($this->lastSeen(), 'app_seen')->count(),
            'today' => $since(now()->startOfDay()),
            'week' => $since(now()->subDays(6)->startOfDay()),
            'month' => $since($month),
            'sign_ins' => LoginAudit::where('successful', true)->where('channel', 'app')->where('attempted_at', '>=', $month)->count(),
            'failed' => LoginAudit::where('successful', false)->where('channel', 'app')->where('attempted_at', '>=', $month)->count(),
        ];
    }

    /** People who used the app in the last 30 days, by account type. */
    public function byAccountType(): Collection
    {
        return DB::table('users')
            ->joinSub($this->lastSeen(), 'app_seen', 'app_seen.user_id', '=', 'users.id')
            ->where('app_seen.seen_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('users.user_type as label, COUNT(*) as total')
            ->groupBy('users.user_type')->orderByDesc('total')->pluck('total', 'label');
    }

    /**
     * Phones seen in the last 30 days by `app_version` (newest first) or `platform`.
     * A phone two people share counts once, under its latest registration.
     */
    public function phonesBy(string $column): Collection
    {
        $counts = ParticipantDeviceToken::query()
            ->where('last_seen_at', '>=', now()->subDays(29)->startOfDay())
            ->orderByDesc('last_seen_at')
            ->get(['device_id', 'app_version', 'platform'])
            ->unique('device_id')
            ->countBy(fn ($device) => $device->{$column} ?: 'Unknown');

        return $column === 'app_version'
            ? $counts->sortKeysUsing(fn ($a, $b) => version_compare((string) $b, (string) $a))
            : $counts->sortDesc();
    }

    /** One row per person: user_id, seen_at. */
    private function lastSeen(): QueryBuilder
    {
        $signals = DB::table('login_audits')
            ->select('user_id', 'attempted_at as seen_at')
            ->where('successful', true)->where('channel', 'app')->whereNotNull('user_id')
            ->unionAll(DB::table('participant_device_tokens')->select('user_id', 'last_seen_at as seen_at')->whereNotNull('last_seen_at'));

        // Sanctum's table is not one of this project's own migrations.
        if (Schema::hasTable('personal_access_tokens')) {
            $signals->unionAll(DB::table('personal_access_tokens')
                ->selectRaw('tokenable_id as user_id, COALESCE(last_used_at, created_at) as seen_at')
                ->where('tokenable_type', (new User)->getMorphClass()));
        }

        return DB::query()->fromSub($signals, 'signals')
            ->selectRaw('user_id, MAX(seen_at) as seen_at')
            ->groupBy('user_id');
    }
}
