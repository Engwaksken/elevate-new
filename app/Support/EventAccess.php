<?php

namespace App\Support;

use App\Models\Event;
use App\Models\User;
use App\Services\EventCertificateService;

/** Who may change events. Every staff member can still view them and record attendance. */
final class EventAccess
{
    /** Create, edit and delete any event. */
    public static function manages(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->hasPermission('calendar.manage');
    }

    /** Invitations, reminders, messages and settings of one event: also its creator and the staff assigned to it. */
    public static function runs(?User $user, Event $event): bool
    {
        return $user !== null && $user->isStaff()
            && (self::manages($user) || app(EventCertificateService::class)->canManage($user, $event));
    }

    public static function authorizeRunning(Event $event): void
    {
        abort_unless(self::runs(auth()->user(), $event), 403, 'Only staff who manage events, or are assigned to this one, can change it.');
    }
}
