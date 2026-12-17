<?php

namespace App\Support;

use App\Services\SettingsService;

/**
 * Guide links an administrator adds in Platform Configuration and that are
 * shown on each audience's sign-in page.
 */
final class LoginGuides
{
    public const SETTING = 'login_guides';

    public const MAX_PER_AUDIENCE = 10;

    public const AUDIENCES = [
        'participant' => 'Participant',
        'mentor' => 'Mentor',
        'employer' => 'Employer',
        'staff' => 'Staff',
    ];

    /** @return list<array{title: string, url: string}> */
    public static function for(string $audience): array
    {
        $saved = app(SettingsService::class)->get(self::SETTING.'.'.$audience, []);

        // The setting can also be edited as raw JSON in System Settings, so only trust complete web links.
        return collect(is_array($saved) ? $saved : [])
            ->filter(fn ($guide) => is_array($guide)
                && is_string($guide['title'] ?? null) && trim($guide['title']) !== ''
                && is_string($guide['url'] ?? null) && preg_match('#^https?://#i', $guide['url']))
            ->map(fn ($guide) => ['title' => $guide['title'], 'url' => $guide['url']])
            ->values()
            ->all();
    }

    /** Drops blank rows and adds https:// to addresses typed without it. */
    public static function normalise(mixed $guides): array
    {
        $guides = is_array($guides) ? $guides : [];

        return collect(self::AUDIENCES)->map(function ($label, $audience) use ($guides) {
            $rows = is_array($guides[$audience] ?? null) ? $guides[$audience] : [];

            return collect($rows)
                ->filter(fn ($row) => is_array($row))
                ->map(function ($row) {
                    $title = is_string($row['title'] ?? null) ? trim($row['title']) : '';
                    $url = is_string($row['url'] ?? null) ? trim($row['url']) : '';
                    if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
                        $url = 'https://'.ltrim($url, '/');
                    }

                    return ['title' => $title, 'url' => $url];
                })
                ->reject(fn ($row) => $row['title'] === '' && $row['url'] === '')
                ->values()
                ->all();
        })->all();
    }
}
