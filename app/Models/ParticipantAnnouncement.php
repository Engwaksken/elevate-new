<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The email to people imported from the old learning site. There is one, kept as a single row. */
class ParticipantAnnouncement extends Model
{
    protected $fillable = ['subject', 'body', 'per_day', 'status', 'paused_reason', 'tested_at', 'last_run_at', 'updated_by'];

    protected $casts = ['tested_at' => 'datetime', 'last_run_at' => 'datetime', 'per_day' => 'integer'];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): self
    {
        return self::query()->oldest('id')->first() ?? self::create(['subject' => 'Your WITU learning record has moved: set your password', 'body' => self::defaultBody()] + ['per_day' => 250, 'status' => 'draft']);
    }

    private static function defaultBody(): string
    {
        $forgot = route('password.request');
        $login = route('login');
        $support = config('legal.support_email');

        return <<<TEXT
        Women in Technology Uganda (WITU) has moved to a new learning site, ElevateHer360. Because you registered on our earlier learning site, we have created your account and moved your record. This includes your courses, along with any certificates recorded there.

        Your old password will not work on the new site. To get in for the first time:

        1. Go to {$forgot}
        2. Enter this email address, the one you used on the old site.
        3. Open the email we send you and click the link within 60 minutes. Check your spam folder if you don't see it.
        4. Choose a new password, then sign in at {$login}

        If you are asked to confirm your email address, click the link in the email we send you.

        Please don't register again. A new account would not show your earlier courses or certificates.

        Once you are in, please check that your name, phone number and courses are correct. If something is wrong or missing, write to {$support} with your full name and old student number, if you have it.

        We will never ask you for your password.

        Warm regards,
        The WITU team
        TEXT;
    }
}
