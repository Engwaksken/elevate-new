<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Signs a user out elsewhere, so a stolen session stops working once the password changes. */
class AccountSessions
{
    /** End every website session (except $keepSessionId), "remember me" cookie and app sign-in (except $keepTokenId). */
    public function endOthers(User $user, ?string $keepSessionId = null, ?int $keepTokenId = null): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($keepSessionId, fn ($q) => $q->where('id', '!=', $keepSessionId))
                ->delete();
        }

        if (Schema::hasTable('personal_access_tokens')) {
            $user->tokens()->when($keepTokenId, fn ($q) => $q->whereKeyNot($keepTokenId))->delete();
        }
    }
}
