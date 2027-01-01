<?php

namespace App\Services;

use App\Mail\SystemMail;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Outgoing email configuration managed from Platform Configuration → Email.
 *
 * Settings saved here override the MAIL_* values in .env, so an administrator can
 * fix delivery on a shared host without editing files. They are applied when the
 * mail manager is first resolved (see AppServiceProvider), so requests that never
 * send mail do not pay for the lookup.
 */
class MailSettingsService
{
    public const CACHE_KEY = 'mail-settings:v1';

    public const MAILERS = [
        'smtp' => 'Our mailbox (SMTP)',
        'sendmail' => 'The web server itself (sendmail)',
        'log' => 'Do not send, only keep a log (emails are NOT delivered)',
    ];

    public const ENCRYPTIONS = [
        'tls' => 'STARTTLS (for port 587)',
        'ssl' => 'SSL/TLS (for port 465)',
        'none' => 'None (not safe, port 25)',
    ];

    /** Saved settings, or an empty array when the admin has not configured email yet. */
    public function saved(): array
    {
        try {
            if (! Schema::hasTable('system_settings')) {
                return [];
            }

            return Cache::remember(self::CACHE_KEY, 300, function () {
                return SystemSetting::query()
                    ->where('group', 'mail')
                    ->get()
                    ->mapWithKeys(function (SystemSetting $s) {
                        try {
                            $value = $s->typed_value;
                        } catch (Throwable) {
                            $value = null; // APP_KEY changed: treat the secret as unset.
                        }

                        return [substr($s->key, strlen('mail.')) => $value];
                    })
                    ->all();
            });
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** Values shown in the form: saved settings first, then the current .env configuration. */
    public function current(): array
    {
        $saved = $this->saved();
        $smtp = config('mail.mailers.smtp', []);
        $envScheme = $smtp['scheme'] ?? null;
        $envPort = (int) ($smtp['port'] ?? 587);

        return [
            'source' => isset($saved['mailer']) ? 'settings' : 'env',
            'mailer' => $saved['mailer'] ?? config('mail.default'),
            'host' => $saved['host'] ?? ($smtp['host'] ?? ''),
            'port' => (int) ($saved['port'] ?? $envPort),
            'encryption' => $saved['encryption'] ?? ($envScheme === 'smtps' || $envPort === 465 ? 'ssl' : 'tls'),
            'username' => $saved['username'] ?? ($smtp['username'] ?? ''),
            'has_password' => filled($saved['password'] ?? null) || (! isset($saved['mailer']) && filled($smtp['password'] ?? null)),
            'from_address' => $saved['from_address'] ?? config('mail.from.address'),
            'from_name' => $saved['from_name'] ?? config('mail.from.name'),
            'verify_peer' => (bool) ($saved['verify_peer'] ?? true),
            'last_test_at' => $saved['last_test_at'] ?? null,
            'last_test_ok' => $saved['last_test_ok'] ?? null,
            'last_test_message' => $saved['last_test_message'] ?? null,
        ];
    }

    /** Push saved settings into the runtime mail config. Safe to call more than once. */
    public function apply(): void
    {
        $saved = $this->saved();

        if (! isset($saved['mailer'])) {
            return; // Not configured in the admin: keep the .env values.
        }

        config($this->configFor($saved, 'smtp'));
        config([
            'mail.default' => $saved['mailer'],
            'mail.from.address' => $saved['from_address'] ?: config('mail.from.address'),
            'mail.from.name' => $saved['from_name'] ?: config('mail.from.name'),
        ]);
    }

    public function save(array $data): void
    {
        $settings = app(SettingsService::class);

        $settings->set('mail.mailer', $data['mailer'], 'string', 'mail');
        $settings->set('mail.host', trim((string) ($data['host'] ?? '')), 'string', 'mail');
        $settings->set('mail.port', (int) ($data['port'] ?? 587), 'integer', 'mail');
        $settings->set('mail.encryption', $data['encryption'] ?? 'tls', 'string', 'mail');
        $settings->set('mail.username', trim((string) ($data['username'] ?? '')), 'string', 'mail');
        $settings->set('mail.from_address', trim((string) $data['from_address']), 'string', 'mail');
        $settings->set('mail.from_name', trim((string) ($data['from_name'] ?? '')), 'string', 'mail');
        $settings->set('mail.verify_peer', ! empty($data['verify_peer']), 'boolean', 'mail');

        if (filled($data['password'] ?? null)) {
            $settings->set('mail.password', (string) $data['password'], 'string', 'mail', false, true);
        } elseif (! empty($data['clear_password'])) {
            $settings->set('mail.password', '', 'string', 'mail');
        }

        $this->refresh();
    }

    /**
     * Send a real test email with the given (possibly unsaved) settings.
     *
     * @return array{ok: bool, message: string}
     */
    public function test(array $data, string $recipient): array
    {
        $saved = $this->saved();
        $data['password'] = filled($data['password'] ?? null) ? $data['password'] : ($saved['password'] ?? config('mail.mailers.smtp.password'));

        if ($data['mailer'] === 'log') {
            return $this->remember(false, 'With "Do not send" chosen, the system only writes emails to a log and never delivers them. Choose "Our mailbox" to send real email.');
        }

        // A throwaway mailer so testing never disturbs the live configuration.
        config($this->configFor($data, 'settings_test', 20));
        if ($data['mailer'] === 'sendmail') {
            config(['mail.mailers.settings_test' => config('mail.mailers.sendmail')]);
        }
        app('mail.manager')->purge('settings_test');

        try {
            Mail::mailer('settings_test')
                ->to($recipient)
                ->send((new SystemMail(
                    subjectLine: 'Test email from '.config('app.name', 'ElevateHer360'),
                    heading: 'Email delivery is working',
                    lines: [
                        'This is a test message sent from Platform Configuration → Email.',
                        'If you can read this, outgoing email is configured correctly.',
                        'Sent '.now()->format('d M Y H:i:s T').' via '.($data['mailer'] === 'smtp' ? ($data['host'].':'.$data['port']) : 'sendmail').'.',
                    ],
                ))->from($data['from_address'], $data['from_name'] ?: config('app.name')));

            $note = $this->fromWarning($data);

            return $this->remember(true, "Test email sent to {$recipient}. Check the inbox (and spam folder).".($note ? ' '.$note : ''));
        } catch (Throwable $e) {
            return $this->remember(false, $this->explain($e, $data));
        } finally {
            app('mail.manager')->purge('settings_test');
        }
    }

    public function refresh(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->apply();
        app('mail.manager')->forgetMailers();
    }

    /** Mail config array for one mailer name built from settings. */
    private function configFor(array $s, string $name, int $timeout = 30): array
    {
        $encryption = $s['encryption'] ?? 'tls';
        $port = (int) ($s['port'] ?? 587);

        return ["mail.mailers.{$name}" => [
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $s['host'] ?? '',
            'port' => $port,
            'username' => filled($s['username'] ?? null) ? $s['username'] : null,
            'password' => filled($s['password'] ?? null) ? $s['password'] : null,
            'timeout' => $timeout,
            // "none" stops Symfony upgrading to STARTTLS on servers with broken certificates.
            'auto_tls' => $encryption !== 'none',
            'require_tls' => $encryption === 'tls',
            'verify_peer' => (bool) ($s['verify_peer'] ?? true),
            'local_domain' => config('mail.mailers.smtp.local_domain'),
        ]];
    }

    private function remember(bool $ok, string $message): array
    {
        try {
            $settings = app(SettingsService::class);
            $settings->set('mail.last_test_at', now()->toDateTimeString(), 'string', 'mail');
            $settings->set('mail.last_test_ok', $ok, 'boolean', 'mail');
            $settings->set('mail.last_test_message', mb_substr($message, 0, 1000), 'string', 'mail');
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable $e) {
            report($e);
        }

        return ['ok' => $ok, 'message' => $message];
    }

    private function fromWarning(array $data): ?string
    {
        $from = strtolower((string) ($data['from_address'] ?? ''));
        $user = strtolower((string) ($data['username'] ?? ''));

        if (str_ends_with($from, '@example.com')) {
            return 'Warning: the From address is a placeholder (example.com); most providers will reject or spam-folder these emails.';
        }

        if ($data['mailer'] === 'smtp' && str_contains($user, '@') && $from !== $user
            && substr(strrchr($from, '@'), 1) !== substr(strrchr($user, '@'), 1)) {
            return 'Note: the From address is on a different domain from the SMTP username; some providers silently drop such emails.';
        }

        return null;
    }

    /** Turn transport errors into advice an administrator can act on. */
    private function explain(Throwable $e, array $data): string
    {
        $raw = trim(preg_replace('/\s+/', ' ', $e->getMessage()));
        $lower = strtolower($raw);
        $hint = match (true) {
            str_contains($lower, 'authenticat') || str_contains($lower, '535') || str_contains($lower, 'username and password')
                => 'The server rejected the username or password. Check them; Gmail and Microsoft 365 need an app password.',
            str_contains($lower, 'getaddrinfo') || str_contains($lower, 'name or service not known') || str_contains($lower, 'no such host')
                => 'The SMTP host name could not be found. Check the host spelling.',
            str_contains($lower, 'timed out') || str_contains($lower, 'connection refused') || str_contains($lower, 'unable to connect')
                => 'Could not connect to '.($data['host'] ?? '').':'.($data['port'] ?? '').'. The port may be wrong or blocked by the hosting provider; try 465 with SSL or 587 with STARTTLS.',
            str_contains($lower, 'certificate') || str_contains($lower, 'ssl') || str_contains($lower, 'crypto')
                => 'The secure connection failed. Try the other encryption option for this port, or untick "Verify the server certificate" if the host uses a self-signed certificate.',
            str_contains($lower, 'sender') || str_contains($lower, '550') || str_contains($lower, '553') || str_contains($lower, 'relay')
                => 'The server refused the From address. Use an address on the same account/domain as the SMTP username.',
            default => null,
        };

        return trim(($hint ? $hint.' ' : 'Sending failed. ').'Server said: '.mb_substr($raw, 0, 400));
    }
}
