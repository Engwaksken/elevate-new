<?php

namespace App\Services;

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Signs a user out elsewhere, so a stolen session stops working once the password changes. */
class AccountSessions
{
    /**
     * End every website session (except $keepSessionId), "remember me" cookie and app sign-in (except $keepTokenId).
     * Fingerprint sign-in goes too, unless kept: someone who knew the old password could have added their own.
     */
    public function endOthers(User $user, ?string $keepSessionId = null, ?int $keepTokenId = null, bool $keepPasskeys = false): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($keepSessionId, fn ($q) => $q->where('id', '!=', $keepSessionId))
                ->delete();
        }

        if (! $keepPasskeys) {
            $this->forgetPasskeys($user);
        }

        if (Schema::hasTable('personal_access_tokens')) {
            $user->tokens()->when($keepTokenId, fn ($q) => $q->whereKeyNot($keepTokenId))->delete();
        }
    }

    public function forgetPasskeys(User $user): void
    {
        if (Schema::hasTable('passkeys')) {
            Passkey::where('user_id', $user->id)->delete();
        }
    }
}
