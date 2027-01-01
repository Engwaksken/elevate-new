<?php

namespace App\Support;

use App\Models\AiIntegration;
use App\Models\Assessment;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AiProviderRegistry;
use App\Services\Finance\AuthorizationPolicy;
use App\Services\MailSettingsService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Throwable;

/**
 * What every saved setting means in plain words, and the page where it is changed.
 * A setting listed here is only changed on that page, because that page checks the value first.
 */
final class SettingsGuide
{
    /** Settings without a page of their own: key => [name, what it does]. */
    private const LOOSE = [
        'finance.receipt_tolerance' => ['Allowed receipt difference', 'How far a receipt may differ from the expense on a staff refund, written in hundredths: 50000 means 500 shillings. 0 means they must match exactly.'],
    ];

    /** Setting key prefix => area. */
    private const OWNERS = [
        'branding.' => 'branding', 'maintenance.' => 'maintenance', 'mail.' => 'email', 'backup.' => 'backup', 'file_pickers.' => 'files',
        'admissions.' => 'admissions', 'login_guides' => 'guides', 'support.' => 'support', 'leave.' => 'leave', 'attendance.' => 'attendance',
        'finance.' => 'finance', 'hr.exit_form_template' => 'exit',
    ];

    private const AREAS = [
        'branding' => ['Name, logo and colours', 'fa-palette', 'How the website looks: its name, logo, colours and text size.'],
        'email' => ['Email sending', 'fa-envelope', 'The mailbox the system sends from, for password resets, notices and invitations.'],
        'support' => ['Help and support contacts', 'fa-headset', 'The phone, email and office details people see when they ask for help.'],
        'guides' => ['Guides on sign-in pages', 'fa-book-open', 'Links to user guides shown on each sign-in page.'],
        'admissions' => ['Entry assessment', 'fa-clipboard-check', 'A test participants must pass before choosing a mentor or applying for jobs.'],
        'maintenance' => ['Close the site for maintenance', 'fa-screwdriver-wrench', 'Shows visitors a "we will be back" message while work is being done.'],
        'backup' => ['Backups', 'fa-database', 'Copies of the database, in case something goes wrong.'],
        'leave' => ['Leave rules', 'fa-calendar-minus', 'Working days, public holidays and notice for leave requests. HR changes these.'],
        'attendance' => ['Attendance rules', 'fa-clock', 'The attendance target and how clock times are counted. HR changes these.'],
        'exit' => ['Staff exit form', 'fa-door-open', 'The form staff sign when they leave.'],
        'finance' => ['Executive Director authorization', 'fa-stamp', 'When purchase requests and concept notes need the Executive Director, and whether AI may read receipts.'],
        'files' => ['OneDrive, Google Drive and staff sign-in', 'fa-cloud', 'Lets people attach files from the cloud, and staff sign in with Microsoft or Google. Set up by your IT person.'],
        'ai' => ['AI assistant', 'fa-wand-magic-sparkles', 'The AI service behind CV help and other AI features. Set up by your IT person.'],
    ];

    /** The area that owns a setting, or null when it has no page of its own. */
    public static function ownerOf(string $key): ?string
    {
        if (isset(self::LOOSE[$key])) {
            return null;
        }
        foreach (self::OWNERS as $prefix => $area) {
            if (str_starts_with($key, $prefix)) {
                return $area;
            }
        }

        return null;
    }

    public static function areaName(string $area): string
    {
        return self::AREAS[$area][0];
    }

    public static function name(string $key): string
    {
        return self::LOOSE[$key][0] ?? ucfirst(trim(str_replace(['.', '_', '-'], ' ', $key)));
    }

    public static function about(string $key): ?string
    {
        return self::LOOSE[$key][1] ?? null;
    }

    /** A saved value as a person would say it. Encrypted values are never shown. */
    public static function value(SystemSetting $setting): string
    {
        if ($setting->is_encrypted) {
            return filled($setting->value) ? 'Saved (hidden)' : 'Not set';
        }

        return match (true) {
            $setting->type === 'boolean' => self::yesNo($setting->typed_value),
            blank($setting->value) => 'Not set',
            $setting->type === 'json' => is_array($setting->typed_value) ? self::count(count($setting->typed_value), 'entry', 'entries') : 'Not set',
            default => (string) $setting->value,
        };
    }

    /** @return array<string, array{title:string, icon:string, about:string, url:?string, who:string, rows:array<string,string>, notice:?string}> */
    public static function areas(User $user): array
    {
        $saved = SystemSetting::all()->keyBy('key');

        return collect(self::AREAS)->map(function (array $area, string $key) use ($saved, $user) {
            [$url, $who] = self::page($key, $user);

            return ['title' => $area[0], 'icon' => $area[1], 'about' => $area[2], 'url' => $url, 'who' => $who, 'notice' => self::notice($key, $saved), 'rows' => self::rows($key, $saved)];
        })->all();
    }

    /** @return array{0:?string, 1:string} the page, or null and who can open it */
    private static function page(string $area, User $user): array
    {
        $admin = $user->isSuperAdmin() || $user->hasAnyRole(['administrator', 'super-administrator', 'super-admin']);
        [$open, $url, $who] = match ($area) {
            'support' => [$admin, fn () => route('admin.support-settings.edit'), 'Administrators can change this.'],
            'leave' => [LeaveApprovalAccess::isHr($user), fn () => route('admin.hr.leave-settings.index'), 'HR can change this.'],
            'attendance' => [AttendanceAccess::manages($user), fn () => route('admin.hr.attendance.settings'), 'HR can change this.'],
            'exit' => [$user->hasPermission('staff_exit.manage'), fn () => route('admin.hr.exits.index'), 'HR can change this.'],
            'finance' => [AuthorizationPolicy::manages($user), fn () => route('admin.authorizations.settings'), 'The Executive Director can change this.'],
            'branding' => [$user->hasPermission('settings.branding'), fn () => self::tab('branding'), 'Ask an administrator for access to branding.'],
            'maintenance' => [$user->hasPermission('settings.maintenance'), fn () => self::tab('maintenance'), 'Ask an administrator for access to maintenance.'],
            'backup' => [$user->hasPermission('settings.backups'), fn () => self::tab('backup'), 'Ask an administrator for access to backups.'],
            default => [true, fn () => self::tab($area), ''],
        };

        return [$open ? $url() : null, $who];
    }

    private static function tab(string $tab): string
    {
        return route('admin.platform-settings.index', ['tab' => $tab]);
    }

    /** Something that needs attention now. */
    private static function notice(string $area, Collection $saved): ?string
    {
        $on = fn (string $key) => (bool) $saved->get($key)?->typed_value;

        return match (true) {
            $area === 'maintenance' && $on('maintenance.enabled') => 'The site is closed to visitors right now.',
            $area === 'email' && config('mail.default') === 'log' => 'Emails are not being sent.',
            default => null,
        };
    }

    /** @return array<string, string> name => current value */
    private static function rows(string $area, Collection $saved): array
    {
        $get = fn (string $key, $default = null) => filled($saved->get($key)?->value) ? $saved->get($key)->typed_value : $default;
        $text = fn (string $key, ?string $default = null): string => is_scalar($v = $get($key, $default)) ? (string) $v : 'Not set';
        $has = fn (string $key) => filled($saved->get($key)?->value);

        return match ($area) {
            'branding' => ['Name' => $text('branding.system_name', 'ElevateHer360'), 'Main colour' => $text('branding.primary_color', '#800000'), 'Logo' => $has('branding.logo_path') ? 'Uploaded' : 'Not uploaded', 'Text size' => $text('branding.font_size', '16')],
            'email' => rescue(function () {
                $mail = app(MailSettingsService::class)->current();

                return ['Sent from' => $mail['from_address'] ?: 'Not set', 'Name shown' => $mail['from_name'] ?: 'Not set', 'Last test' => $mail['last_test_at'] ? ($mail['last_test_ok'] ? 'Worked' : 'Failed').', '.self::date($mail['last_test_at']) : 'Never tested'];
            }, []),
            'support' => ['Email' => $text('support.email'), 'Phone' => $text('support.phone'), 'Opening hours' => $text('support.hours')],
            'guides' => collect(LoginGuides::AUDIENCES)->mapWithKeys(fn ($label, $key) => [$label => self::count(count(LoginGuides::for($key)), 'guide', 'guides')])->all(),
            'admissions' => ['Entry assessment' => ($id = (int) $get('admissions.entry_assessment_id', 0)) ? (Assessment::find($id)?->title ?? 'Not set') : 'None', 'Needed to choose a mentor' => self::yesNo($get('admissions.mentorship_requires_assessment')), 'Needed to apply for jobs' => self::yesNo($get('admissions.jobs_require_assessment'))],
            'maintenance' => ['Site is' => $get('maintenance.enabled') ? 'Closed to visitors' : 'Open'],
            'backup' => ['Saved to' => $get('backup.destination', 'local') === 'google' ? 'Google (not working yet)' : 'This server'],
            'leave' => ['Working days' => self::weekdays($get('leave.working_weekdays')), 'Public holidays' => self::count(count((array) $get('leave.public_holidays', [])), 'day listed', 'days listed'), 'Notice needed' => self::count((int) $get('leave.min_notice_days', 0), 'day', 'days')],
            'attendance' => ['Target' => $text('attendance.target', '80').'%', 'Confirmed by HR' => $has('attendance.confirmed_at') ? 'Yes, '.self::date($text('attendance.confirmed_at')) : 'Not yet'],
            'exit' => ['Form' => (string) (data_get($get('hr.exit_form_template'), 'name') ?: 'Not uploaded')],
            'finance' => ['Executive Director must authorize' => $has('finance.authorization_since') ? 'Yes, since '.self::date($text('finance.authorization_since')) : 'Not switched on', 'AI reads receipts' => $has('finance.receipt_ai_provider') ? 'Allowed' : 'No, checked by hand'],
            'files' => ['OneDrive' => FilePickers::oneDriveEnabled() ? 'On' : 'Off', 'Google Drive' => FilePickers::googleEnabled() ? 'On' : 'Off'],
            'ai' => ['Service in use' => ($ai = AiIntegration::activeSystem()) ? AiProviderRegistry::resolve((string) $ai->provider)['label'] : 'None, AI features are off'],
            default => [],
        };
    }

    private static function yesNo(mixed $value): string
    {
        return $value ? 'Yes' : 'No';
    }

    private static function count(int $n, string $one, string $many): string
    {
        return $n.' '.($n === 1 ? $one : $many);
    }

    private static function date(string $value): string
    {
        try {
            return Carbon::parse($value)->format('d M Y');
        } catch (Throwable) {
            return $value;
        }
    }

    private static function weekdays(mixed $days): string
    {
        $names = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $days = is_array($days) && $days ? $days : [1, 2, 3, 4, 5];

        return implode(', ', array_intersect_key($names, array_flip(array_map('intval', $days))));
    }
}
