<?php

namespace App\Http\Controllers\Admin\Elearning;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\CertificateTemplate;
use App\Models\Course;
use App\Models\Event;
use App\Models\Programme;
use App\Models\Project;
use App\Services\CertificatePdfService;
use App\Support\ProgrammeScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CertificateAdminController extends Controller
{
    use ExportsTables;
    public function index(Request $request)
    {
        $query = Certificate::with(['course','event','user','template'])->latest();

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('certificate_number','like',"%{$search}%")
                    ->orWhereHas('user', fn ($u) => $u
                        ->where('name','like',"%{$search}%")
                        ->orWhere('email','like',"%{$search}%"))
                    ->orWhereHas('course', fn ($c) =>
                        $c->where('title','like',"%{$search}%")
                    );
            });
        }

        return view('admin.elearning.certificates.index', [
            'certificates' => $query->paginate(20)->withQueryString(),
            'stats' => [
                'total' => Certificate::count(),
                'generated' => Certificate::whereNotNull('pdf_path')->count(),
                'pending' => Certificate::whereNull('pdf_path')->count(),
                'issued_this_month' => Certificate::whereBetween('issued_on', [
                    now()->startOfMonth()->toDateString(),
                    now()->endOfMonth()->toDateString(),
                ])->count(),
            ],
        ]);
    }

    public function generate(Certificate $certificate, CertificatePdfService $service)
    {
        // Use the design that applies now, not the one it was first printed on.
        $service->render($certificate->setRelation('template', null));

        return back()->with('success', 'Certificate PDF generated.');
    }

    public function templates(Request $request)
    {
        $query = CertificateTemplate::with(['course', 'courses', 'event', 'creator', 'programme', 'project'])->withCount('certificates')->latest();

        if ($search = trim((string) $request->get('search'))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhereHas('courses', fn ($c) => $c->where('title', 'like', "%{$search}%"))
                ->orWhereHas('course', fn ($c) => $c->where('title', 'like', "%{$search}%"))
                ->orWhereHas('programme', fn ($p) => $p->where('name', 'like', "%{$search}%"))
                ->orWhereHas('project', fn ($p) => $p->where('name', 'like', "%{$search}%"))
                ->orWhereHas('event', fn ($e) => $e->where('title', 'like', "%{$search}%")));
        }

        if (in_array($context = $request->get('context'), ['course', 'event', 'default'], true)) {
            $query->where('context_type', $context);
        }

        foreach (['programme_id', 'project_id'] as $scope) {
            if ($request->filled($scope)) {
                $query->where($scope, $request->integer($scope));
            }
        }

        if (in_array($status = $request->get('status'), ['active', 'inactive'], true)) {
            $query->where('is_active', $status === 'active');
        }

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Certificate Templates', $query, [
                'Name' => 'name',
                'Context' => fn ($t) => $t->context_type === 'default' ? 'Default template' : ucfirst((string) $t->context_type),
                'Programme' => 'programme.name',
                'Project' => 'project.name',
                'Course(s)' => fn ($t) => $t->courses->pluck('title')->push($t->course?->title)->filter()->unique()->join(', '),
                'Event' => 'event.title',
                'Orientation' => 'orientation',
                'Status' => fn ($t) => $t->is_active ? 'Active' : 'Inactive',
                'Certificates generated' => 'certificates_count',
                'Created' => 'created_at',
            ]);
        }

        $active = CertificateTemplate::where('is_active', true);
        // Named on an active template, or part of a programme or project that has one for its courses.
        $wide = (clone $active)->where('context_type', 'course')->whereDoesntHave('courses')->whereNull('course_id')->get(['programme_id', 'project_id']);
        $coursesCovered = Course::where(function ($query) use ($wide) {
            $query->whereIn('id', DB::table('certificate_template_course as tc')
                ->join('certificate_templates as t', 't.id', '=', 'tc.certificate_template_id')
                ->where('t.is_active', true)->select('tc.course_id'))
                ->orWhereIn('project_id', $wide->pluck('project_id')->filter())
                ->orWhereIn('programme_id', $wide->whereNull('project_id')->pluck('programme_id')->filter());
        })->count();

        return view('admin.elearning.certificates.templates', [
            'templates' => $query->paginate(20)->withQueryString(),
            'courses' => Course::orderBy('title')->get(),
            'events' => Event::latest('starts_at')->get(),
            'programmes' => Programme::orderBy('name')->get(['id', 'name']),
            'projects' => Project::orderBy('name')->get(['id', 'name', 'programme_id']),
            'stats' => [
                'total' => CertificateTemplate::count(),
                'active' => (clone $active)->count(),
                'inactive' => CertificateTemplate::where('is_active', false)->count(),
                'courses_covered' => $coursesCovered,
                'courses_total' => Course::count(),
                'events' => (clone $active)->where('context_type', 'event')->count(),
                'has_default' => (clone $active)->where('context_type', 'default')->whereNull('programme_id')->whereNull('project_id')->exists(),
                'certificates' => Certificate::whereNotNull('certificate_template_id')->count(),
            ],
        ]);
    }

    public function storeTemplate(Request $request)
    {
        [$fields, $courses] = $this->templateData($request, true);
        $path = $request->file('background')->store('certificate-templates', 'public');

        try {
            DB::transaction(function () use ($fields, $courses, $path) {
                CertificateTemplate::create($fields + [
                    'background_path' => $path,
                    'is_active' => true,
                    'created_by' => auth()->id(),
                ])->courses()->sync($courses);
            });
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        return back()->with('success','Certificate template uploaded.');
    }

    /** Change what a template is used for, or its image. Field positions are kept. */
    public function updateTemplate(Request $request, CertificateTemplate $template)
    {
        [$fields, $courses] = $this->templateData($request, false);
        $old = $template->background_path;
        $path = $request->hasFile('background') ? $request->file('background')->store('certificate-templates', 'public') : null;

        try {
            DB::transaction(function () use ($template, $fields, $courses, $path) {
                $template->update($fields + array_filter(['background_path' => $path]));
                $template->courses()->sync($courses);
            });
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('public')->delete($path);
            }
            throw $exception;
        }

        if ($path && $old) {
            Storage::disk('public')->delete($old);
        }

        return back()->with('success', 'Certificate template updated.');
    }

    /** @return array{0: array, 1: array} the template's own fields, and its course IDs */
    private function templateData(Request $request, bool $new): array
    {
        // Accept the previous single-course form as well as the multi-course form.
        if (! $request->has('course_ids') && $request->filled('course_id')) {
            $request->merge(['course_ids' => [$request->input('course_id')]]);
        }
        $anyProgramme = ! $request->filled('programme_id') && ! $request->filled('project_id');

        $data = $request->validate([
            'name' => ['required','string','max:190'],
            'context_type' => ['required','in:course,event,default'],
            'programme_id' => ['nullable','integer','exists:programmes,id'],
            'project_id' => ['nullable','integer','exists:projects,id'],
            // With a programme or project chosen, no course or event means all of them.
            'course_ids' => [Rule::requiredIf($anyProgramme && $request->input('context_type') === 'course'),'nullable','array'],
            'course_ids.*' => ['integer','distinct', Rule::exists('courses', 'id')->whereNull('deleted_at')],
            'event_id' => [Rule::requiredIf($anyProgramme && $request->input('context_type') === 'event'),'nullable','integer','exists:events,id'],
            'orientation' => ['required','in:landscape,portrait'],
            'background' => [$new ? 'required' : 'nullable','file','mimes:png,jpg,jpeg,webp','max:10240'],
        ], [
            'course_ids.required' => 'Select at least one course, or a programme or project.',
            'event_id.required' => 'Select an event, or a programme or project.',
        ]);

        return [[
            'name' => $data['name'],
            'context_type' => $data['context_type'],
            'course_id' => null,
            'event_id' => $data['context_type'] === 'event' ? ($data['event_id'] ?? null) : null,
            'orientation' => $data['orientation'],
        ] + ProgrammeScope::fromForm($data['programme_id'] ?? null, $data['project_id'] ?? null),
            $data['context_type'] === 'course' ? ($data['course_ids'] ?? []) : []];
    }

    public function designTemplate(CertificateTemplate $template)
    {
        abort_unless($template->background_path && Storage::disk('public')->exists($template->background_path), 404);

        return view('admin.elearning.certificates.template-design', [
            'template' => $template,
            'layout' => $template->fieldLayout(),
            'definitions' => CertificateTemplate::fieldDefinitions(),
            'fonts' => CertificateTemplate::fontOptions(),
        ]);
    }

    public function updateTemplateLayout(Request $request, CertificateTemplate $template)
    {
        $validated = $request->validate([
            'layout' => ['required', 'array'],
            'layout.*.enabled' => ['nullable', 'boolean'],
            'layout.*.x' => ['nullable', 'numeric', 'between:0,100'],
            'layout.*.y' => ['nullable', 'numeric', 'between:0,100'],
            'layout.*.width' => ['nullable', 'numeric', 'between:1,100'],
            'layout.*.align' => ['nullable', 'in:left,center,right'],
            'layout.*.font_family' => ['nullable', 'string', 'max:60'],
            'layout.*.font_size' => ['nullable', 'numeric', 'between:6,120'],
            'layout.*.color' => ['nullable', 'string', 'max:20'],
            'layout.*.bold' => ['nullable', 'boolean'],
            'layout.*.italic' => ['nullable', 'boolean'],
            'layout.*.underline' => ['nullable', 'boolean'],
            'layout.*.uppercase' => ['nullable', 'boolean'],
            'layout.*.letter_spacing' => ['nullable', 'numeric', 'between:-5,20'],
            'layout.*.prefix' => ['nullable', 'string', 'max:60'],
            'layout.*.suffix' => ['nullable', 'string', 'max:60'],
        ]);

        $input = $validated['layout'];
        $defaults = CertificateTemplate::defaultLayout();
        $layout = [];

        foreach (array_keys(CertificateTemplate::fieldDefinitions()) as $key) {
            $row = $input[$key] ?? [];
            $default = $defaults[$key];

            $layout[$key] = [
                'enabled' => (bool) ($row['enabled'] ?? false),
                'x' => isset($row['x']) ? round((float) $row['x'], 2) : $default['x'],
                'y' => isset($row['y']) ? round((float) $row['y'], 2) : $default['y'],
                'width' => isset($row['width']) ? round((float) $row['width'], 2) : $default['width'],
                'align' => $row['align'] ?? $default['align'],
                'font_family' => $row['font_family'] ?? $default['font_family'],
                'font_size' => isset($row['font_size']) ? round((float) $row['font_size'], 2) : $default['font_size'],
                'color' => $row['color'] ?? $default['color'],
                'bold' => filter_var($row['bold'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'italic' => filter_var($row['italic'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'underline' => filter_var($row['underline'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'uppercase' => filter_var($row['uppercase'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'letter_spacing' => isset($row['letter_spacing']) ? round((float) $row['letter_spacing'], 2) : 0,
                'prefix' => $row['prefix'] ?? '',
                'suffix' => $row['suffix'] ?? '',
            ];
        }

        $template->update(['layout' => $layout]);

        return redirect()->route('admin.elearning.certificates.templates.design', $template)
            ->with('success', 'Certificate layout saved.');
    }

    public function previewTemplate(CertificateTemplate $template)
    {
        abort_unless($template->background_path && Storage::disk('public')->exists($template->background_path), 404);

        return Storage::disk('public')->response($template->background_path);
    }

    public function toggleTemplate(CertificateTemplate $template)
    {
        $template->update(['is_active' => ! $template->is_active]);

        return back()->with('success', $template->is_active ? 'Template activated.' : 'Template deactivated.');
    }

    public function destroyTemplate(CertificateTemplate $template)
    {
        if ($template->background_path) {
            Storage::disk('public')->delete($template->background_path);
        }

        $template->delete();

        return back()->with('success','Certificate template deleted.');
    }
}
