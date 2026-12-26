<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Schema;

/** HR, the Communications Lead and administrators write the birthday and holiday messages. */
final class GreetingAccess
{
    public static function ready(): bool
    {
        return Schema::hasTable('greeting_messages') && Schema::hasTable('greeting_sends');
    }

    public static function manages(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->isActive()
            && (LeaveApprovalAccess::isHr($user) || $user->hasRole('communications-lead'));
    }
}
