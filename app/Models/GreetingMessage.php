<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A message sent automatically on birthdays, public holidays or one chosen day. */
class GreetingMessage extends Model
{
    public const KINDS = ['birthday' => 'Birthday', 'holiday' => 'Public holiday', 'special' => 'Special day'];

    /** Everyone with an account falls in exactly one of the first four (GreetingService::audienceQuery). */
    public const AUDIENCES = [
        'staff' => 'Staff',
        'members' => 'Members (participants)',
        'applicants' => 'Course applicants',
        'partners' => 'Mentors & employers',
        'everyone' => 'Everyone',
    ];

    public const PLACEHOLDERS = [
        '{first_name}' => 'their first name',
        '{name}' => 'their full name',
        '{holiday}' => 'the public holiday (holiday messages only)',
        '{organisation}' => 'the name of this platform',
    ];

    protected $fillable = ['kind', 'audience', 'holiday', 'send_on', 'title', 'body', 'send_email', 'is_active', 'updated_by'];

    protected $casts = ['send_on' => 'date', 'send_email' => 'boolean', 'is_active' => 'boolean'];

    public function editor() { return $this->belongsTo(User::class, 'updated_by'); }

    public function audienceLabel(): string
    {
        return self::AUDIENCES[$this->audience] ?? ucfirst($this->audience);
    }

    /** @return array{title: string, body: string} */
    public function renderFor(User $user, ?string $holiday = null): array
    {
        $words = [
            '{first_name}' => trim((string) $user->profile?->given_name) ?: (string) strtok(trim((string) $user->name), ' '),
            '{name}' => (string) $user->name,
            '{holiday}' => $holiday ?? 'the holiday',
            '{organisation}' => (string) config('app.name', 'ElevateHer360'),
        ];

        return ['title' => strtr($this->title, $words), 'body' => strtr($this->body, $words)];
    }

    /** The messages a new system starts with; HR, Communications and administrators edit them. */
    public static function defaults(): array
    {
        $row = fn (string $kind, string $audience, string $title, string $body, bool $email) => [
            'kind' => $kind, 'audience' => $audience, 'title' => $title, 'body' => $body, 'send_email' => $email,
        ];

        return [
            $row('birthday', 'staff', 'Happy birthday, {first_name}!', "Everyone at {organisation} wishes you a wonderful birthday.\nThank you for the work you do. Enjoy your day!", true),
            $row('birthday', 'members', 'Happy birthday, {first_name}!', "The {organisation} team wishes you a wonderful birthday.\nWe are proud to be part of your journey. Enjoy your day!", true),
            $row('birthday', 'applicants', 'Happy birthday, {first_name}!', 'The {organisation} team wishes you a wonderful birthday. Enjoy your day!', true),
            $row('birthday', 'partners', 'Happy birthday, {first_name}!', "The {organisation} team wishes you a wonderful birthday.\nThank you for supporting our participants.", true),
            // Email is off for the large groups: thousands of emails in a day can exceed the mail host's limit.
            $row('holiday', 'staff', '{holiday}: best wishes', "Dear {first_name}, we wish you and your family a happy and restful {holiday}.", true),
            $row('holiday', 'everyone', '{holiday}: best wishes', 'Dear {first_name}, the {organisation} team wishes you and your family a happy {holiday}.', false),
        ];
    }
}
