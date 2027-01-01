<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\BulkDeletesRecords;
use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\SystemSetting;
use App\Services\SettingsService;
use App\Support\SettingsGuide;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * An overview of every setting in plain words, each with a button to the page where it is changed.
 * Only settings without a page of their own are changed here.
 */
class SettingsController extends Controller
{
    use BulkDeletesRecords;
    use ExportsTables;

    protected function bulkDeleteModel(): string
    {
        return SystemSetting::class;
    }

    protected function bulkDeleteExcludedIds(array $ids): array
    {
        return SystemSetting::whereKey($ids)->get()->filter(fn ($s) => SettingsGuide::ownerOf($s->key) !== null)->modelKeys();
    }

    public function index(Request $request)
    {
        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'System Settings', SystemSetting::query()->orderBy('group')->orderBy('key'), [
                'Area' => fn ($s) => ($owner = SettingsGuide::ownerOf($s->key)) ? SettingsGuide::areaName($owner) : 'Other',
                'Setting' => fn ($s) => SettingsGuide::name($s->key),
                // Encrypted values are never exported in plain text.
                'Value' => fn ($s) => $s->is_encrypted ? '********' : (string) $s->value,
                'Technical name' => 'key',
            ]);
        }

        return view('admin.settings.index', [
            'areas' => SettingsGuide::areas($request->user()),
            'others' => SystemSetting::orderBy('key')->get()->filter(fn ($s) => SettingsGuide::ownerOf($s->key) === null)->values(),
        ]);
    }

    public function store(Request $request, SettingsService $service)
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:system_settings,key'],
            'group' => ['nullable', 'string', 'max:100'],
            'type' => ['required', 'in:string,boolean,integer,float,json'],
            'value' => ['nullable', 'string'],
        ], [
            'key.regex' => 'The technical name can only have letters, numbers, dots, dashes and underscores.',
            'key.unique' => 'A setting with this technical name already exists. Edit that one instead.',
        ], ['key' => 'technical name']);
        $this->refuseIfOwned($data['key']);

        $service->set($data['key'], $this->clean($data['type'], $data['value'] ?? null), $data['type'], $data['group'] ?? 'general', $request->boolean('is_public'), $request->boolean('is_encrypted'));

        return back()->with('success', 'The setting was added.');
    }

    /** Only the value changes: a different name or kind would stop the feature that reads it. */
    public function update(Request $request, SystemSetting $setting, SettingsService $service)
    {
        $this->refuseIfOwned($setting->key);
        $value = $request->validate(['value' => ['nullable', 'string']])['value'] ?? null;
        if ($setting->is_encrypted && blank($value)) {
            return back()->with('success', 'Nothing was changed. The saved value was kept.');
        }

        $service->set($setting->key, $this->clean($setting->type, $value), $setting->type, $setting->group, $setting->is_public, $setting->is_encrypted);

        return back()->with('success', SettingsGuide::name($setting->key).' was saved.');
    }

    public function destroy(SystemSetting $setting)
    {
        $this->refuseIfOwned($setting->key);
        $setting->delete();

        return back()->with('success', SettingsGuide::name($setting->key).' was deleted.');
    }

    private function refuseIfOwned(string $key): void
    {
        if ($owner = SettingsGuide::ownerOf($key)) {
            throw ValidationException::withMessages(['value' => 'This setting belongs to "'.SettingsGuide::areaName($owner).'". Use the Change button there.']);
        }
    }

    private function clean(string $type, ?string $value): mixed
    {
        $value = trim((string) $value);
        $fail = fn (string $message) => throw ValidationException::withMessages(['value' => $message]);

        return match ($type) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            'integer' => $value === '' || filter_var($value, FILTER_VALIDATE_INT) !== false ? $value : $fail('Enter a whole number, such as 10.'),
            'float' => $value === '' || is_numeric($value) ? $value : $fail('Enter a number, such as 10 or 2.5.'),
            'json' => $value === '' || json_validate($value) ? json_decode($value ?: 'null', true) : $fail('This list is not written correctly, so nothing was saved. Ask your IT person to check it.'),
            default => $value,
        };
    }
}
