<?php

namespace App\Support;

use App\Services\SettingsService;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Sources offered next to every file input: this device (always), the staff
 * document libraries (staff only), OneDrive and Google Drive (once an
 * administrator has entered their app IDs in Platform Configuration).
 */
final class FilePickers
{
    public const CACHE_KEY = 'file-pickers:v1';

    public const KEYS = ['onedrive_client_id', 'google_client_id', 'google_api_key', 'google_app_id', 'microsoft_tenant'];

    /** Client secrets for "Sign in with Google / Microsoft" (stored encrypted, never sent to the browser). */
    public const SECRET_KEYS = ['google_client_secret', 'microsoft_client_secret'];

    /** Saved IDs (all strings, possibly empty). */
    public static function settings(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 300, function () {
                $settings = app(SettingsService::class);

                return collect(self::KEYS)->mapWithKeys(fn ($key) => [$key => trim((string) $settings->get('file_pickers.'.$key, ''))])->all();
            });
        } catch (Throwable) {
            return array_fill_keys(self::KEYS, '');
        }
    }

    public static function secret(string $key): string
    {
        try {
            return trim((string) app(SettingsService::class)->get('file_pickers.'.$key, ''));
        } catch (Throwable) {
            return ''; // APP_KEY changed or table missing: treat as unset.
        }
    }

    /** "Sign in with Google": same OAuth client as the Drive picker, plus its client secret. */
    public static function googleSignInEnabled(): bool
    {
        return self::settings()['google_client_id'] !== '' && self::secret('google_client_secret') !== '';
    }

    /** "Sign in with Microsoft": same app registration as the OneDrive picker, plus a client secret. */
    public static function microsoftSignInEnabled(): bool
    {
        return self::settings()['onedrive_client_id'] !== '' && self::secret('microsoft_client_secret') !== '';
    }

    /** Directory for Microsoft sign-in: the organisation's tenant ID or domain, else "common". */
    public static function microsoftTenant(): string
    {
        return self::settings()['microsoft_tenant'] ?: 'common';
    }

    public static function oneDriveEnabled(): bool
    {
        return self::settings()['onedrive_client_id'] !== '';
    }

    public static function googleEnabled(): bool
    {
        $s = self::settings();

        return $s['google_client_id'] !== '' && $s['google_api_key'] !== '';
    }

    /** Browser config for resources/js/file-attach.js. */
    public static function browserConfig(?User $user): array
    {
        $s = self::settings();

        return [
            'library' => $user && $user->isStaff() && Route::has('staff.documents.picker') ? route('staff.documents.picker') : null,
            'onedrive' => self::oneDriveEnabled() ? ['clientId' => $s['onedrive_client_id'], 'redirectUri' => route('file-pickers.onedrive-callback'), 'loginHint' => $user?->email] : null,
            'google' => self::googleEnabled() ? [
                'loginHint' => $user?->email,
                'clientId' => $s['google_client_id'],
                'apiKey' => $s['google_api_key'],
                'appId' => $s['google_app_id'],
            ] : null,
        ];
    }

    /** Extra Content-Security-Policy sources the enabled cloud pickers need. */
    public static function cspSources(): array
    {
        $script = $connect = $frame = [];

        if (self::oneDriveEnabled()) {
            $script[] = 'https://js.live.net';
            array_push($connect, 'https://*.1drv.com', 'https://*.sharepoint.com', 'https://*.livefilestore.com', 'https://graph.microsoft.com', 'https://api.onedrive.com');
            array_push($frame, 'https://onedrive.live.com', 'https://*.sharepoint.com', 'https://login.live.com', 'https://login.microsoftonline.com');
        }

        if (self::googleEnabled()) {
            array_push($script, 'https://apis.google.com', 'https://accounts.google.com');
            array_push($connect, 'https://www.googleapis.com', 'https://content.googleapis.com', 'https://accounts.google.com');
            array_push($frame, 'https://docs.google.com', 'https://drive.google.com', 'https://accounts.google.com', 'https://content.googleapis.com');
        }

        return ['script' => $script, 'connect' => $connect, 'frame' => $frame];
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
