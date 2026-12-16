<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\User;
use App\Services\StaffTaskService;
use App\Services\Tasks\MondayExportReader;
use App\Services\Tasks\MondayTaskImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Import tasks from a monday.com Excel export: upload, check the people and groups, import.
 * Staff import for themselves and their team (My Tasks); people who manage all tasks
 * import for any staff member from the admin Tasks page.
 */
class MondayImportController extends Controller
{
    private const KEEP_MINUTES = 60;

    public function __construct(private StaffTaskService $tasks, private MondayTaskImporter $importer)
    {
    }

    public function upload(Request $request, MondayExportReader $reader): RedirectResponse
    {
        $request->validateWithBag('mondayImport', [
            'file' => ['required', 'file', 'extensions:xlsx,xls,csv', 'max:10240'],
        ], ['file.extensions' => 'Upload the Excel file exported from monday.com (.xlsx, .xls or .csv).']);

        $file = $request->file('file');
        try {
            $read = $reader->read($file->getRealPath(), $file->getClientOriginalExtension());
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e->errorBag('mondayImport');
        }

        $token = Str::random(32);
        Cache::put($this->key($request, $token), $read + ['file_name' => $file->getClientOriginalName()], now()->addMinutes(self::KEEP_MINUTES));

        return redirect()->route($this->prefix($request).'import.preview', $token);
    }

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        if (! $read = Cache::get($this->key($request, $token))) {
            return $this->expired($request);
        }
        $assignable = $this->assignable($request);

        return view('staff.tasks.import', [
            'token' => $token,
            'prefix' => $this->prefix($request),
            'isAdmin' => $this->isAdmin($request),
            'fileName' => $read['file_name'],
            'tasks' => collect($read['tasks']),
            'ignored' => $read['ignored'],
            'badDates' => $read['bad_dates'],
            'people' => $this->importer->people($read['tasks'], $assignable),
            'groups' => collect($read['tasks'])->countBy(fn (array $row) => MondayTaskImporter::groupKey($row)),
            'assignable' => $assignable,
            'activities' => $this->isAdmin($request) ? Activity::orderBy('title')->get(['id', 'title']) : collect(),
        ]);
    }

    public function import(Request $request, string $token): RedirectResponse
    {
        if (! $read = Cache::get($this->key($request, $token))) {
            return $this->expired($request);
        }
        $data = $request->validate([
            'people' => ['required', 'array'],
            'people.*' => ['nullable', 'string', 'max:20'],
            'groups' => ['required', 'array', 'min:1'],
            'groups.*' => ['string'],
            'activity_id' => ['nullable', 'integer', 'exists:activities,id'],
        ], ['groups.required' => 'Choose at least one group to import.']);

        $result = $this->importer->import($request->user(), $read['tasks'], $data['people'], $this->assignable($request), [
            'groups' => $data['groups'],
            'completed' => $request->boolean('completed'),
            'subitems' => $request->boolean('subitems'),
            'activity_id' => $this->isAdmin($request) ? ($data['activity_id'] ?? null) : null,
            'allow_unassigned' => $this->isAdmin($request),
        ]);

        $details = collect([
            $result['duplicates'] ? $result['duplicates'].' already here' : null,
            $result['skipped'] ? $result['skipped'].' left out by your choices' : null,
        ])->filter()->join(', ');

        if ($result['created'] === 0) {
            return back()->withInput()->withErrors(['people' => 'No tasks were imported'.($details ? ': '.$details : '').'.']);
        }
        Cache::forget($this->key($request, $token));

        return redirect()->route($this->prefix($request).'index', $this->isAdmin($request) ? [] : ['view' => 'week'])
            ->with('success', $result['created'].' '.Str::plural('task', $result['created']).' imported from monday.com'.($details ? ' ('.$details.')' : '').'.');
    }

    private function isAdmin(Request $request): bool
    {
        return $request->routeIs('admin.*');
    }

    private function prefix(Request $request): string
    {
        return $this->isAdmin($request) ? 'admin.tasks.' : 'staff.tasks.';
    }

    private function key(Request $request, string $token): string
    {
        return 'monday-import:'.$request->user()->id.':'.($this->isAdmin($request) ? 'admin' : 'staff').':'.$token;
    }

    /** @return Collection<int, User> */
    private function assignable(Request $request): Collection
    {
        $query = User::query()->orderBy('name');

        return ($this->isAdmin($request)
            ? $query->where('user_type', 'staff')
            : $query->whereIn('id', $this->tasks->assignableUsers($request->user())->pluck('id'))
        )->get(['id', 'name', 'email']);
    }

    private function expired(Request $request): RedirectResponse
    {
        return redirect()->route($this->prefix($request).'index')->with('error', 'That import has expired. Upload the file again.');
    }
}
