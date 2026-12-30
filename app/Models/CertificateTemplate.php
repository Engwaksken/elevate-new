<?php

namespace App\Models;

use App\Support\ProgrammeScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CertificateTemplate extends Model
{
    protected $fillable = [
        'name',
        'context_type',
        'course_id',
        'event_id',
        'programme_id',
        'project_id',
        'background_path',
        'orientation',
        'layout',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'layout' => 'array',
    ];

    /**
     * The print fields an admin can place on a certificate design.
     *
     * Only the participant's full name, the course and its start and end dates
     * are printed. The design itself carries the heading ("Certificate of
     * Completion"), so no heading, certificate number, participant/programme
     * ID or issue date is ever added on top of it.
     */
    public static function fieldDefinitions(): array
    {
        return [
            'name' => ['label' => 'Participant full name', 'sample' => 'Jane Achieng'],
            'course' => ['label' => 'Course / event title', 'sample' => 'Digital Marketing'],
            'start_period' => ['label' => 'Start date', 'sample' => '01 Jan 2026'],
            'end_period' => ['label' => 'End date', 'sample' => '30 Jun 2026'],
        ];
    }

    /** Dates print as the bare date: no "Start:" / "End:" labels. */
    public const BARE_FIELDS = ['start_period', 'end_period'];

    public static function fontOptions(): array
    {
        return [
            'DejaVu Sans' => 'DejaVu Sans (default)',
            'DejaVu Serif' => 'DejaVu Serif',
            'Helvetica' => 'Helvetica / Arial',
            'Times-Roman' => 'Times New Roman',
            'Courier' => 'Courier',
        ];
    }

    /**
     * A complete layout: every defined field merged with its stored config and defaults.
     */
    public function fieldLayout(): array
    {
        $stored = $this->layout ?: [];
        $layout = [];

        foreach (static::defaultLayout() as $key => $default) {
            $layout[$key] = array_merge($default, is_array($stored[$key] ?? null) ? $stored[$key] : []);
            if (in_array($key, static::BARE_FIELDS, true)) {
                // Older saved designs may carry "Start: " / "End: " prefixes.
                $layout[$key]['prefix'] = '';
                $layout[$key]['suffix'] = '';
            }
        }

        return $layout;
    }

    public static function defaultLayout(): array
    {
        $base = [
            'enabled' => true,
            'x' => 50,
            'y' => 50,
            'width' => 80,
            'align' => 'center',
            'font_family' => 'DejaVu Sans',
            'font_size' => 18,
            'color' => '#2b2b2b',
            'bold' => false,
            'italic' => false,
            'underline' => false,
            'uppercase' => false,
            'letter_spacing' => 0,
            'prefix' => '',
            'suffix' => '',
        ];

        // "heading" is only printed on a plain page (no uploaded design); see the PDF services.
        return [
            'heading' => array_merge($base, ['y' => 22, 'font_size' => 34, 'color' => '#800000', 'bold' => true]),
            'name' => array_merge($base, ['y' => 40, 'font_size' => 32, 'bold' => true]),
            'course' => array_merge($base, ['y' => 52, 'font_size' => 24]),
            'start_period' => array_merge($base, ['x' => 25, 'y' => 88, 'width' => 40, 'align' => 'left', 'font_size' => 14]),
            'end_period' => array_merge($base, ['x' => 75, 'y' => 88, 'width' => 40, 'align' => 'right', 'font_size' => 14]),
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function courses(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'certificate_template_course');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** Course certificates generated with this template. */
    public function certificates(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Only used for this programme; null means any programme. */
    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    /** Only used for this project; null means any project. */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Whose design this is, in words: a project, a programme, or everything without its own. */
    public function scopeLabel(): string
    {
        return $this->project?->name ?? $this->programme?->name ?? 'all certificates without their own';
    }

    /**
     * The template to print on. A template only applies when everything it names
     * (course or event, programme, project) fits; of those, the most specific wins:
     * the exact event or course, then the project, then the programme, then a design
     * for all courses or all events, then the default. Newest first when equal.
     *
     * $userId is the participant: their cohort decides the programme and project of
     * a course that runs under more than one.
     */
    public static function resolveFor(?int $courseId = null, ?int $eventId = null, ?int $userId = null): ?self
    {
        $scopes = [
            'course' => $courseId ? ProgrammeScope::forCourse($courseId, $userId) : [null, null],
            'event' => $eventId ? ProgrammeScope::forEvent(Event::withTrashed()->find($eventId)) : [null, null],
        ];
        // The default design follows the event for an event, otherwise the course.
        $scopes['default'] = array_filter($scopes['event']) ? $scopes['event'] : $scopes['course'];

        return static::query()->with(['courses' => fn ($q) => $q->withTrashed()->select('courses.id')])->where('is_active', true)
            ->whereIn('context_type', array_keys(array_filter(['course' => $courseId, 'event' => $eventId, 'default' => true])))
            ->get()
            ->map(function (self $template) use ($courseId, $eventId, $scopes) {
                [$programme, $project] = $scopes[$template->context_type];
                $courses = $template->courses->pluck('id')->push($template->course_id)->filter()->map(fn ($id) => (int) $id);
                $named = match ($template->context_type) {
                    'course' => $courses->isNotEmpty(),
                    'event' => (bool) $template->event_id,
                    default => false,
                };
                $fits = match (true) {
                    $named && $template->context_type === 'course' => $courses->contains($courseId),
                    $named => (int) $template->event_id === $eventId,
                    // A design for courses or events that names neither one nor a programme lost what it was for.
                    $template->context_type !== 'default' => (bool) ($template->programme_id || $template->project_id),
                    default => true,
                };
                if (! $fits
                    || ($template->programme_id && (int) $template->programme_id !== $programme)
                    || ($template->project_id && (int) $template->project_id !== $project)) {
                    return null;
                }

                return ['template' => $template, 'rank' => [
                    (int) $named, (int) (bool) $template->project_id, (int) (bool) $template->programme_id,
                    ['event' => 2, 'course' => 1, 'default' => 0][$template->context_type], $template->id,
                ]];
            })
            ->filter()
            ->sort(fn ($a, $b) => $b['rank'] <=> $a['rank'])
            ->first()['template'] ?? null;
    }

    /**
     * Absolute path of the background image for DOMPDF, or null when the file is missing.
     */
    public function backgroundFilePath(): ?string
    {
        if (! $this->background_path || ! Storage::disk('public')->exists($this->background_path)) {
            return null;
        }

        return Storage::disk('public')->path($this->background_path);
    }
}
