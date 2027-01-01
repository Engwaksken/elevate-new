@extends('layouts.admin')

@section('title', $course->title.' | Instructor Workspace')

@section('content')
@php
    $activeTab = request('tab', 'overview');

    $tabs = [
        'overview' => ['Overview', 'fa-gauge-high'],
        'timetable' => ['Timetable', 'fa-calendar-days'],
        'modules' => ['Modules', 'fa-layer-group'],
        'lessons' => ['Lessons', 'fa-book-open'],
        'materials' => ['Learning Materials', 'fa-folder-open'],
        'assignments' => ['Assignments', 'fa-list-check'],
        'quizzes' => ['Quizzes', 'fa-circle-question'],
        'exams' => ['Exams', 'fa-file-signature'],
        'submissions' => ['Submissions', 'fa-file-circle-check'],
        'extensions' => ['Extension Requests', 'fa-clock'],
        'participants' => ['Participants', 'fa-users'],
        'progress' => ['Progress', 'fa-chart-line'],
        'announcements' => ['Announcements', 'fa-bullhorn'],
        'settings' => ['Settings', 'fa-gear'],
    ];

    $allModules = $course->modules()->orderBy('position')->get();
    $pendingExtensionCount = (int) ($pendingExtensionCount ?? 0);
    $scopeCohorts = $scopeCohorts ?? $course->cohorts;
    $seesWholeCourse = $seesWholeCourse ?? true;
    $canEditShared = $canEditShared ?? true;
    $audience = ['scopeCohorts' => $scopeCohorts, 'canEditShared' => $canEditShared];
    // A lesson is editable when it is shared and the user may edit shared content, or it is for one of their groups.
    $canEditLesson = fn ($lesson) => $lesson->cohort_id === null ? $canEditShared : $scopeCohorts->contains('id', (int) $lesson->cohort_id);
@endphp

<style>
.icm-header-actions{display:flex;gap:10px;flex-wrap:wrap}
.icm-tabs{display:flex;gap:7px;overflow:auto;padding:8px;background:#fff;border:1px solid #e5e7eb;border-radius:12px;margin-bottom:18px}
.icm-tabs a{padding:9px 12px;border-radius:8px;color:#475467;text-decoration:none;font-weight:700;white-space:nowrap}
.icm-tabs a.active{background:#800000;color:#fff}
.icm-branch-note{display:flex;gap:10px;align-items:flex-start;background:#fffaeb;border-color:#fedf89;color:#7a5d00}.icm-branch-note i{margin-top:3px}
.icm-audience{background:#eef4ff;color:#3538cd}
.icm-panel{background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:18px;margin-bottom:18px}
.icm-panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px}
.icm-panel-head h2,.icm-panel-head h3{margin:0}
.icm-muted{color:#667085;font-size:.9rem}
.icm-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.icm-form-grid .full{grid-column:1/-1}
.icm-form-grid input,.icm-form-grid select,.icm-form-grid textarea,
.icm-filter input,.icm-filter select{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid #d0d5dd;border-radius:8px;background:#fff}
.icm-form-grid textarea{min-height:90px}
.icm-filter{display:grid;grid-template-columns:2fr repeat(3,minmax(150px,1fr)) auto;gap:10px;margin-bottom:15px}
.icm-card-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.icm-card{border:1px solid #e5e7eb;border-radius:12px;padding:15px}
.icm-card h3{margin:5px 0}
.icm-chip{display:inline-flex;align-items:center;padding:4px 8px;border-radius:999px;background:#f2f4f7;font-size:.75rem;font-weight:700}
.icm-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.icm-details{margin-top:12px;border-top:1px solid #eaecf0;padding-top:12px}
.icm-submission-settings{margin:0;padding:14px;border:1px solid #eaecf0;border-radius:12px;background:#fcfcfd}
.icm-submission-settings legend{padding:0 6px;font-weight:800;color:#101828}
.icm-submission-settings>p{margin:0 0 10px}
.icm-formats{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:8px}
.icm-format{display:flex;align-items:flex-start;gap:8px;padding:9px 10px;border:1px solid #d0d5dd;border-radius:10px;background:#fff;cursor:pointer}
.icm-format:has(input:checked){border-color:#800000;background:#fff8f8}
.icm-form-grid .icm-format input{width:auto;margin:3px 0 0;padding:0;flex:none}
.icm-format span{display:flex;flex-direction:column;min-width:0}
.icm-format small{color:#667085;font-size:.74rem}
.icm-maxfiles{display:flex;flex-wrap:wrap;align-items:center;gap:6px 12px;margin-top:12px}
.icm-form-grid .icm-maxfiles input{width:110px}
.icm-maxfiles small{flex-basis:100%}
.icm-zip-bar{display:flex;flex-wrap:wrap;align-items:center;gap:8px 10px;margin:4px 0 12px;padding:10px 12px;border:1px solid #eaecf0;border-radius:10px;background:#fcfcfd}
.icm-zip-bar label{font-weight:700;color:#101828}
.icm-zip-bar select{flex:0 1 340px;min-width:0;padding:8px 10px;border:1px solid #d0d5dd;border-radius:8px;background:#fff}
.icm-zip-bar small{flex-basis:100%}
.icm-earlier{margin-bottom:16px;border:1px solid #eaecf0;border-radius:10px;padding:8px 12px}
.icm-earlier summary{cursor:pointer;font-weight:700}
.icm-earlier-item{padding:10px 0;border-top:1px dashed #eaecf0}
.icm-earlier-item:first-of-type{border-top:0}
.icm-publish-actions{display:flex;align-items:center;flex-wrap:wrap;gap:8px;padding-top:4px}
.icm-progress{height:8px;background:#eaecf0;border-radius:999px;overflow:hidden}
.icm-progress span{display:block;height:100%;background:#800000}
.icm-badge{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 6px;margin-left:4px;border-radius:999px;background:#b42318;color:#fff;font-size:.72rem;font-weight:800;line-height:1}
.icm-tabs a.active .icm-badge{background:#fff;color:#800000}
.icm-status-pending{background:#fef0c7;color:#93370d}
.icm-status-approved{background:#d1fadf;color:#05603a}
.icm-status-rejected{background:#fee4e2;color:#b42318}
.icm-notice{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:12px 14px;margin-bottom:14px;border:1px solid #fedf89;background:#fffaeb;border-radius:10px}
.table-responsive{overflow:auto}
.admin-table{width:100%;border-collapse:collapse}
.admin-table th,.admin-table td{padding:10px;border-bottom:1px solid #eaecf0;text-align:left;vertical-align:top}
.admin-table th{font-size:.78rem;color:#667085;text-transform:uppercase;letter-spacing:.03em}
@media(max-width:1200px){.icm-filter{grid-template-columns:repeat(2,1fr)}}
@media(max-width:800px){.icm-card-grid,.icm-form-grid,.icm-filter{grid-template-columns:1fr}.icm-form-grid .full{grid-column:auto}}
</style>

<div class="admin-page-header">
    <div>
        <span class="admin-eyebrow">Instructor / Trainer Workspace</span>
        <h1>{{ $course->title }}</h1>
        <p>Manage assigned course content, assessments, announcements, participants and progress.</p>
    </div>
    <div class="icm-header-actions">
        @if(Route::has('instructor.attendance.create'))
            <a href="{{ route('instructor.attendance.create', $course) }}" class="btn btn-outline"><i class="fas fa-user-check"></i> Attendance</a>
        @endif
        <a href="{{ route('instructor.courses.module-access', $course) }}" class="btn btn-outline"><i class="fas fa-lock-open"></i> Module access</a>
        <a href="{{ route('admin.my-courses') }}" class="btn btn-outline"><i class="fas fa-arrow-left"></i> My Courses</a>
    </div>
</div>

<div class="admin-stats-grid">
    <div class="admin-stat"><div><small>Modules</small><strong>{{ number_format($stats['modules']) }}</strong></div></div>
    <div class="admin-stat"><div><small>Lessons</small><strong>{{ number_format($stats['lessons']) }}</strong></div></div>
    <div class="admin-stat"><div><small>Assignments</small><strong>{{ number_format($stats['assignments']) }}</strong></div></div>
    <div class="admin-stat"><div><small>Quizzes</small><strong>{{ number_format($stats['quizzes']) }}</strong></div></div>
    <div class="admin-stat"><div><small>Exams</small><strong>{{ number_format($stats['exams']) }}</strong></div></div>
    <div class="admin-stat"><div><small>Participants</small><strong>{{ number_format($stats['participants']) }}</strong></div></div>
</div>

<nav class="icm-tabs" aria-label="Course workspace">
    @foreach($tabs as $key => [$label, $icon])
        <a href="{{ route('instructor.courses.manage', ['course' => $course, 'tab' => $key]) }}"
           class="{{ $activeTab === $key ? 'active' : '' }}"
           @if($activeTab === $key) aria-current="page" @endif>
            <i class="fas {{ $icon }}"></i> {{ $label }}
            @if(in_array($key, ['submissions', 'extensions'], true) && $pendingExtensionCount > 0)
                <span class="icm-badge" title="Pending extension requests">{{ $pendingExtensionCount }}</span>
            @endif
        </a>
    @endforeach
</nav>

@if(! $seesWholeCourse || ! $canEditShared)
<div class="icm-panel icm-branch-note" role="note">
    <i class="fas fa-location-dot" aria-hidden="true"></i>
    <div>
        @if(! $seesWholeCourse)
            <strong>You are seeing your branch's participants only</strong>
            ({{ $scopeCohorts->pluck('name')->join(', ') ?: 'no groups at your branch yet' }}).
        @endif
        @unless($canEditShared)
            The shared lessons and assessments are managed by the course's lead instructor. You can add extra lessons, due dates and announcements for your own group.
        @endunless
    </div>
</div>
@endif

@if($activeTab === 'overview')
<section class="icm-panel">
    <div class="icm-panel-head">
        <div><h2>Course Overview</h2><p class="icm-muted">Quick access to the key delivery areas for this assigned course.</p></div>
    </div>
    <div class="icm-card-grid">
        @foreach([
            ['modules','Modules','Create, edit, publish and reorder modules.','fa-layer-group'],
            ['timetable','Course Timetable','Schedule, edit and cancel course sessions.','fa-calendar-days'],
            ['lessons','Lessons','Create and maintain lesson content and resources.','fa-book-open'],
            ['assignments','Assignments','Create assignments, due dates and files.','fa-list-check'],
            ['quizzes','Quizzes','Create quizzes, questions, attempts and pass marks.','fa-circle-question'],
            ['exams','Exams','Create timed exams with marks and pass requirements.','fa-file-signature'],
            ['progress','Participant Progress','Review learning, assessment and attendance progress.','fa-chart-line'],
        ] as [$tab,$title,$copy,$icon])
        <a class="icm-card" style="text-decoration:none;color:inherit" href="{{ route('instructor.courses.manage',['course'=>$course,'tab'=>$tab]) }}">
            <i class="fas {{ $icon }}"></i>
            <h3>{{ $title }}</h3>
            <p class="icm-muted">{{ $copy }}</p>
        </a>
        @endforeach
    </div>
</section>
@endif

@if($activeTab === 'timetable')
    @include('instructor.partials.timetable')
@endif

@if($activeTab === 'modules')
<section class="icm-panel">
    <div class="icm-panel-head"><div><h2>Modules</h2><p class="icm-muted">Create, edit, publish and reorder course modules.</p></div>
        <a href="{{ route('instructor.courses.module-access', $course) }}" class="btn btn-outline btn-sm"><i class="fas fa-lock-open"></i> Module access by group</a></div>

    <form method="POST" action="{{ route('instructor.courses.modules.store',$course) }}" class="icm-form-grid">
        @csrf
        <div><label>Title</label><input name="title" required></div>
        <div><label>Position</label><input type="number" name="position" min="1"></div>
        <div class="full"><label>Description</label><textarea name="description"></textarea></div>
        <label><input type="checkbox" name="is_published" value="1"> Published</label>
        <div><button class="btn btn-primary"><i class="fas fa-plus"></i> Add Module</button></div>
    </form>
</section>

<section class="icm-panel">
    <div class="icm-card-grid">
        @forelse($modules as $module)
        <article class="icm-card">
            <span class="icm-chip">Module {{ $module->position }}</span>
            <h3>{{ $module->title }}</h3>
            <p class="icm-muted">{{ $module->lessons_count }} lesson(s) · {{ $module->is_published ? 'Published' : 'Draft' }}</p>
            @if($module->description)<p>{{ $module->description }}</p>@endif
            <details class="icm-details">
                <summary>Edit module</summary>
                <form method="POST" action="{{ route('instructor.courses.modules.update',[$course,$module]) }}" class="icm-form-grid" style="margin-top:12px">
                    @csrf @method('PUT')
                    <div><label>Title</label><input name="title" value="{{ $module->title }}" required></div>
                    <div><label>Position</label><input type="number" name="position" min="1" value="{{ $module->position }}" required></div>
                    <div class="full"><label>Description</label><textarea name="description">{{ $module->description }}</textarea></div>
                    <label><input type="checkbox" name="is_published" value="1" @checked($module->is_published)> Published</label>
                    <div><button class="btn btn-primary btn-sm">Save Module</button></div>
                </form>
            </details>
            <form method="POST" action="{{ route('instructor.courses.modules.destroy',[$course,$module]) }}" onsubmit="return confirm('Delete this module and its lessons?')" style="margin-top:10px">
                @csrf @method('DELETE')
                <button class="btn btn-outline btn-sm"><i class="fas fa-trash"></i> Delete</button>
            </form>
        </article>
        @empty
        <div class="icm-card">No modules found.</div>
        @endforelse
    </div>
    <div style="margin-top:15px">{{ $modules->appends(['tab'=>'modules'])->links() }}</div>
</section>
@endif

@if($activeTab === 'lessons')
<section class="icm-panel">
    <div class="icm-panel-head"><div><h2>Lessons</h2><p class="icm-muted">Create lessons with text, video, links and files. Participants can download only Excel/CSV and zip files; all other files are view-only for them.</p></div></div>

    <form method="POST" enctype="multipart/form-data" action="{{ $allModules->isNotEmpty() ? route('instructor.courses.lessons.store',[$course,$allModules->first()]) : '#' }}" class="icm-form-grid" id="lessonCreateForm">
        @csrf
        <div>
            <label>Module</label>
            <select id="lessonModule" required>
                <option value="">Select module</option>
                @foreach($allModules as $module)<option value="{{ $module->id }}">{{ $module->title }}</option>@endforeach
            </select>
        </div>
        <div class="full" id="lessonRows">
            <div class="icm-form-grid lesson-create-row" style="border:1px solid #e5e7eb;padding:14px;margin:10px 0">
                <div><label>Lesson title</label><input name="lessons[0][title]" required></div>
                <div><label>Content type</label><select name="lessons[0][content_type]" required>@foreach(['text','video','file','link','mixed'] as $type)<option value="{{ $type }}">{{ ucfirst($type) }}</option>@endforeach</select></div>
                <div><label>Estimated minutes</label><input type="number" name="lessons[0][estimated_minutes]" min="1"></div>
                <div><label>Video URL</label><input type="text" inputmode="url" name="lessons[0][video_url]" placeholder="https://..."></div>
                <div><label>External URL</label><input type="text" inputmode="url" name="lessons[0][external_url]" placeholder="https://..."></div>
                <div class="full"><label>Lesson content</label><textarea name="lessons[0][content]"></textarea></div>
            </div>
        </div>
        <div class="full"><button type="button" class="btn btn-outline btn-sm" id="addLessonRow"><i class="fas fa-plus"></i> Add another lesson</button></div>
        <x-learning.multi-file-input class="full" name="resource_files" label="Files to attach to each new lesson" mimes="lesson_mimes" :hint="'Selected files are attached to every lesson in this batch.'" />
        @include('instructor.partials.audience-select', $audience + ['id' => 'lessonAudience', 'sharedLabel' => 'Whole course (shared lesson)', 'selected' => old('cohort_id') ? (int) old('cohort_id') : null])
        <label><input type="checkbox" name="is_published" value="1"> Published</label>
        <div><button class="btn btn-primary" @disabled($allModules->isEmpty())><i class="fas fa-plus"></i> Add Lessons</button></div>
    </form>
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const rows = document.getElementById('lessonRows');
    const add = document.getElementById('addLessonRow');
    if (!rows || !add) return;
    add.addEventListener('click', function () {
        const index = rows.querySelectorAll('.lesson-create-row').length;
        const row = rows.querySelector('.lesson-create-row').cloneNode(true);
        row.querySelectorAll('input,select,textarea').forEach(function (field) {
            field.name = field.name.replace(/lessons\[\d+\]/, 'lessons[' + index + ']');
            field.value = '';
            if (field.tagName === 'SELECT') field.selectedIndex = 0;
        });
        const remove = document.createElement('button');
        remove.type = 'button'; remove.className = 'btn btn-outline btn-sm'; remove.textContent = 'Remove lesson';
        remove.addEventListener('click', function () { row.remove(); });
        row.appendChild(remove);
        rows.appendChild(row);
    });
});
</script>

<section class="icm-panel">
    <form method="GET" class="icm-filter">
        <input type="hidden" name="tab" value="lessons">
        <input name="lesson_search" value="{{ request('lesson_search') }}" placeholder="Search lessons">
        <select name="module_id"><option value="">All modules</option>@foreach($allModules as $module)<option value="{{ $module->id }}" @selected((string)request('module_id')===(string)$module->id)>{{ $module->title }}</option>@endforeach</select>
        <select name="lesson_type"><option value="">All types</option>@foreach(['text','video','file','link','mixed'] as $type)<option value="{{ $type }}" @selected(request('lesson_type')===$type)>{{ ucfirst($type) }}</option>@endforeach</select>
        <span></span>
        <button class="btn btn-outline"><i class="fas fa-filter"></i> Filter</button>
    </form>

    <div class="icm-card-grid">
        @forelse($lessons as $lesson)
        <article class="icm-card">
            <span class="icm-chip">{{ ucfirst($lesson->content_type) }}</span>
            @if($lesson->cohort_id)<span class="icm-chip icm-audience" title="Extra material for this group only">Only {{ $lesson->cohort?->name ?? 'one group' }}</span>@endif
            <h3>{{ $lesson->title }}</h3>
            <p class="icm-muted">{{ $lesson->module?->title }} · {{ $lesson->is_published ? 'Published' : 'Draft' }}</p>

            <div class="icm-actions">
                @if($lesson->video_url)<a class="btn btn-outline btn-sm" href="{{ $lesson->video_url }}" target="_blank"><i class="fas fa-video"></i> Video</a>@endif
                @if($lesson->external_url)<a class="btn btn-outline btn-sm" href="{{ $lesson->external_url }}" target="_blank"><i class="fas fa-link"></i> Link</a>@endif
            </div>
            <x-learning.file-list compact :files="$lesson->files" :title="$lesson->files->count().' file(s)'"
                :delete-url="fn ($file) => route('instructor.courses.files.destroy', [$course, $file])" />

            @if($canEditLesson($lesson))
            <details class="icm-details">
                <summary>Edit lesson</summary>
                <form method="POST" enctype="multipart/form-data" action="{{ route('instructor.courses.lessons.update',[$course,$lesson->module,$lesson]) }}" class="icm-form-grid" style="margin-top:12px">
                    @csrf @method('PUT')
                    <div><label>Title</label><input name="title" value="{{ $lesson->title }}" required></div>
                    <div><label>Type</label><select name="content_type">@foreach(['text','video','file','link','mixed'] as $type)<option value="{{ $type }}" @selected($lesson->content_type===$type)>{{ ucfirst($type) }}</option>@endforeach</select></div>
                    <div><label>Estimated minutes</label><input type="number" name="estimated_minutes" min="1" value="{{ $lesson->estimated_minutes }}"></div>
                    <div><label>Position</label><input type="number" name="position" min="1" value="{{ $lesson->position }}"></div>
                    <div><label>Video URL</label><input type="text" inputmode="url" name="video_url" placeholder="https://..." value="{{ $lesson->video_url }}"></div>
                    <div><label>External URL</label><input type="text" inputmode="url" name="external_url" placeholder="https://..." value="{{ $lesson->external_url }}"></div>
                    <x-learning.multi-file-input class="full" name="resource_files" label="Add files" mimes="lesson_mimes" :hint="'Adds to the files already on this lesson. Use Remove on a file above to delete it.'" />
                    <div class="full"><label>Content</label><textarea name="content">{{ $lesson->content }}</textarea></div>
                    @include('instructor.partials.audience-select', $audience + ['sharedLabel' => 'Whole course (shared lesson)', 'selected' => $lesson->cohort_id ? (int) $lesson->cohort_id : null])
                    <label><input type="checkbox" name="is_published" value="1" @checked($lesson->is_published)> Published</label>
                    <div><button class="btn btn-primary btn-sm">Save Lesson</button></div>
                </form>
            </details>

            <form method="POST" action="{{ route('instructor.courses.lessons.destroy',[$course,$lesson->module,$lesson]) }}" onsubmit="return confirm('Delete this lesson?')" style="margin-top:10px">
                @csrf @method('DELETE')
                <button class="btn btn-outline btn-sm"><i class="fas fa-trash"></i> Delete</button>
            </form>
            @endif
        </article>
        @empty
        <div class="icm-card">No lessons found.</div>
        @endforelse
    </div>
    <div style="margin-top:15px">{{ $lessons->appends(['tab'=>'lessons'])->links() }}</div>
</section>
@endif

@if($activeTab === 'materials')
<section class="icm-panel">
    <div class="icm-panel-head"><div><h2>Learning Materials</h2><p class="icm-muted">Files, links and media attached to lessons.</p></div></div>
    <div class="icm-card-grid">
        @forelse($course->modules()->with('lessons.files')->orderBy('position')->get()->flatMap->lessons->filter(fn($lesson)=>$lesson->files->isNotEmpty() || $lesson->video_url || $lesson->external_url) as $lesson)
            <article class="icm-card">
                <h3>{{ $lesson->title }}</h3>
                <p class="icm-muted">{{ $lesson->module?->title }}</p>
                <x-learning.file-list compact :files="$lesson->files" />
                <div class="icm-actions">
                    @if($lesson->video_url)<a class="btn btn-outline btn-sm" href="{{ $lesson->video_url }}" target="_blank"><i class="fas fa-video"></i> Video</a>@endif
                    @if($lesson->external_url)<a class="btn btn-outline btn-sm" href="{{ $lesson->external_url }}" target="_blank"><i class="fas fa-link"></i> Resource</a>@endif
                </div>
            </article>
        @empty
            <div class="icm-card">No learning materials are attached yet.</div>
        @endforelse
    </div>
</section>
@endif

@foreach(['assignment'=>'assignments','quiz'=>'quizzes','exam'=>'exams'] as $assessmentType => $tabName)
@if($activeTab === $tabName)
@php
    $assessmentList = $course->assessments()->where('type',$assessmentType)->with(['files','questions','cohortDeadlines.cohort:id,name'])->withCount(['questions','attempts'])->latest()->get();
    $openNew = $assessmentList->isEmpty() || ($errors->any() && old('type') === $assessmentType && ! old('_method'));
@endphp
@if($canEditShared)
<section class="icm-panel">
    <details class="ag-new" @if($openNew) open @endif>
    <summary><i class="fas fa-plus"></i> New {{ $assessmentType }}</summary>
    <p class="icm-muted" style="margin:12px 0 0">Fill in the details, then publish it to participants now or save it as a draft to finish later.</p>

    <form method="POST" enctype="multipart/form-data" action="{{ route('instructor.courses.assessments.store',$course) }}" class="icm-form-grid">
        @csrf
        <input type="hidden" name="type" value="{{ $assessmentType }}">
        <x-form-tabs class="full" id="assessment-create-{{ $assessmentType }}" label="{{ ucfirst($assessmentType) }} details" :tabs="[
            'basics' => ['label' => 'Basics', 'icon' => 'fa-clipboard-question', 'fields' => ['title', 'course_module_id', 'pass_mark', 'max_attempts', 'total_marks', 'instructions']],
            'schedule' => ['label' => 'Schedule', 'icon' => 'fa-calendar-days', 'fields' => ['opens_at', 'due_at', 'duration_minutes', 'cohort_due', 'cohort_due.*']],
            'files' => ['label' => $assessmentType === 'assignment' ? 'Files & Submissions' : 'Files', 'icon' => 'fa-paperclip', 'fields' => ['assessment_files', 'assessment_files.*', 'allow_link_submissions', 'submission_formats', 'submission_formats.*', 'max_submission_files']],
        ]">
        <x-form-tab name="basics"><div class="icm-form-grid">
        <div><label>Title</label><input name="title" required></div>
        <div><label>Module (optional)</label><select name="course_module_id"><option value="">Course-wide</option>@foreach($allModules as $module)<option value="{{ $module->id }}">{{ $module->title }}</option>@endforeach</select></div>
        @include('instructor.partials.slot-cohort-select', ['course' => $course, 'id' => 'new-assessment-cohort', 'selected' => old('cohort_id')])
        <div><label>Pass mark (%)</label><input type="number" name="pass_mark" value="{{ $course->pass_mark ?? 50 }}" min="0" max="100" step="0.01" required></div>
        <div><label>Maximum attempts</label><input type="number" name="max_attempts" value="1" min="1" max="20" required></div>
        <div><label>Total marks</label><input type="number" name="total_marks" min="0" step="0.01"></div>
        <div class="full"><label>Instructions</label><textarea name="instructions"></textarea></div>
        </div></x-form-tab>
        <x-form-tab name="schedule"><div class="icm-form-grid">
        <div><label>Opens at</label><input type="datetime-local" name="opens_at"></div>
        <div><label>Due / closes at</label><input type="datetime-local" name="due_at"></div>
        <div><label>Duration minutes</label><input type="number" name="duration_minutes" min="1"></div>
        @include('instructor.partials.group-deadlines', ['assessment' => null])
        </div></x-form-tab>
        <x-form-tab name="files"><div class="icm-form-grid">
        <x-learning.multi-file-input class="full" name="assessment_files" label="Brief / material files (optional)" mimes="assignment_mimes" />
        @if($assessmentType === 'assignment')
            @include('instructor.partials.assessment-submission-settings')
        @endif
        </div></x-form-tab>
        </x-form-tabs>
        @include('instructor.partials.publish-buttons', ['label' => $assessmentType])
    </form>
    </details>
</section>
@endif

<section class="icm-panel">
    <div class="icm-panel-head"><div><h2>{{ ucfirst($tabName) }} <span class="ag-count">{{ $assessmentList->count() }}</span></h2><p class="icm-muted">Expand a card for details, editing{{ $assessmentType !== 'assignment' ? ' and questions' : '' }}.</p></div></div>
    <div class="ag-grid">
        @forelse($assessmentList as $assessment)
        <article class="ag-card {{ $assessment->is_published ? 'is-published' : 'is-draft' }}">
            <div class="ag-chips">
                <span class="icm-chip">{{ ucfirst($assessment->type) }}</span>
                <span class="icm-chip {{ $assessment->is_published ? 'icm-status-approved' : 'icm-status-pending' }}">{{ $assessment->is_published ? 'Published' : 'Draft' }}</span>
            </div>
            @if($assessment->cohort_id)<span class="icm-chip icm-audience" title="Only this group sees it">Only {{ $assessment->cohort?->name ?? 'one group' }}</span>@endif
            <h3 title="{{ $assessment->title }}">{{ $assessment->title }}</h3>
            <div class="ag-meta">
                <span><i class="fas fa-inbox"></i>@if($assessmentType !== 'assignment'){{ $assessment->questions_count }} question(s) · @endif{{ $assessment->attempts_count }} {{ $assessmentType === 'assignment' ? 'submission(s)' : 'attempt(s)' }}</span>
                <span><i class="fas fa-calendar-xmark"></i>{{ $assessment->due_at ? 'Closes '.$assessment->due_at->format('d M Y H:i') : 'No closing date' }}</span>
                @if($assessment->cohortDeadlines->isNotEmpty())@foreach($assessment->cohortDeadlines as $groupDate)<span @if($groupDate->due_at->isPast()) style="color:#b42318" @endif><i class="fas fa-users"></i>{{ $groupDate->cohort?->name ?? 'Group' }} {{ $groupDate->due_at->isPast() ? 'closed' : 'closes' }} {{ $groupDate->due_at->format('d M Y H:i') }}</span>@endforeach @endif
            </div>
            <div class="ag-card-actions">
                @unless($assessment->is_published || ! $canEditShared)
                    <form method="POST" action="{{ route('instructor.courses.assessments.publish',[$course,$assessment]) }}">@csrf
                        <button class="btn btn-primary btn-sm"><i class="fas fa-paper-plane"></i> Publish</button>
                    </form>
                @endunless
                @if($assessment->attempts_count > 0)<a class="btn btn-outline btn-sm" href="{{ route('instructor.courses.submissions.download', [$course, 'assessment_id' => $assessment->id]) }}" title="Download submissions (ZIP)"><i class="fas fa-file-zipper"></i> ZIP</a>@endif
            </div>

            <details class="ag-more">
                <summary>Details</summary>
                @if($assessmentType === 'assignment')<p><strong>Accepts:</strong> {{ $assessment->submissionFormatLabels() }} · up to {{ $assessment->maxSubmissionFiles() }} {{ \Illuminate\Support\Str::plural('file', $assessment->maxSubmissionFiles()) }}</p>@endif
                <p><strong>Pass mark:</strong> {{ rtrim(rtrim(number_format((float) $assessment->pass_mark, 2), '0'), '.') }}% · <strong>Attempts:</strong> {{ $assessment->max_attempts }}</p>
                @if($assessment->opens_at)<p><strong>Opens:</strong> {{ $assessment->opens_at->format('d M Y H:i') }}</p>@endif
                @if($assessment->duration_minutes)<p><strong>Duration:</strong> {{ $assessment->duration_minutes }} minutes</p>@endif
                @if($assessment->total_marks !== null)<p><strong>Total marks:</strong> {{ number_format((float)$assessment->total_marks,1) }}</p>@endif
                <x-learning.file-list compact :files="$assessment->files" :title="$assessment->files->count().' file(s)'"
                    :delete-url="fn ($file) => route('instructor.courses.files.destroy', [$course, $file])" />
            </details>

            @include('instructor.partials.group-deadlines', ['assessment' => $assessment])

            @if($canEditShared)
            <details class="ag-more ag-wide">
                <summary>Edit {{ $assessmentType }}</summary>
                <form method="POST" enctype="multipart/form-data" action="{{ route('instructor.courses.assessments.update',[$course,$assessment]) }}" class="icm-form-grid" style="margin-top:12px">
                    @csrf @method('PUT')
                    <input type="hidden" name="type" value="{{ $assessmentType }}">
                    <x-form-tabs class="full" id="assessment-edit-{{ $assessment->id }}" label="{{ ucfirst($assessmentType) }} details" :tabs="[
                        'basics' => ['label' => 'Basics', 'icon' => 'fa-clipboard-question', 'fields' => ['title', 'course_module_id', 'pass_mark', 'max_attempts', 'total_marks', 'instructions']],
                        'schedule' => ['label' => 'Schedule', 'icon' => 'fa-calendar-days', 'fields' => ['opens_at', 'due_at', 'duration_minutes', 'cohort_due', 'cohort_due.*']],
                        'files' => ['label' => $assessmentType === 'assignment' ? 'Files & Submissions' : 'Files', 'icon' => 'fa-paperclip', 'fields' => ['assessment_files', 'assessment_files.*', 'allow_link_submissions', 'submission_formats', 'submission_formats.*', 'max_submission_files']],
                    ]">
                    <x-form-tab name="basics"><div class="icm-form-grid">
                    <div><label>Title</label><input name="title" value="{{ $assessment->title }}" required></div>
                    <div><label>Module</label><select name="course_module_id"><option value="">Course-wide</option>@foreach($allModules as $module)<option value="{{ $module->id }}" @selected((int)$assessment->course_module_id===(int)$module->id)>{{ $module->title }}</option>@endforeach</select></div>
                    @include('instructor.partials.slot-cohort-select', ['course' => $course, 'id' => 'assessment-cohort-'.$assessment->id, 'selected' => $assessment->cohort_id])
                    <div><label>Pass mark</label><input type="number" name="pass_mark" min="0" max="100" step=".01" value="{{ $assessment->pass_mark }}" required></div>
                    <div><label>Attempts</label><input type="number" name="max_attempts" min="1" max="20" value="{{ $assessment->max_attempts }}" required></div>
                    <div><label>Total marks</label><input type="number" name="total_marks" min="0" step=".01" value="{{ $assessment->total_marks }}"></div>
                    <div class="full"><label>Instructions</label><textarea name="instructions">{{ $assessment->instructions }}</textarea></div>
                    </div></x-form-tab>
                    <x-form-tab name="schedule"><div class="icm-form-grid">
                    <div><label>Opens at</label><input type="datetime-local" name="opens_at" value="{{ $assessment->opens_at?->format('Y-m-d\TH:i') }}"></div>
                    <div><label>Due / closes</label><input type="datetime-local" name="due_at" value="{{ $assessment->due_at?->format('Y-m-d\TH:i') }}"></div>
                    @if($assessment->cohortDeadlines->isNotEmpty())<label class="full" style="display:flex;gap:8px;align-items:flex-start"><input type="checkbox" name="move_groups" value="1" checked style="width:auto;margin-top:3px"><span>If I change the due date, also move groups that have an earlier date</span></label>@endif
                    <div><label>Duration minutes</label><input type="number" name="duration_minutes" min="1" value="{{ $assessment->duration_minutes }}"></div>
                    </div></x-form-tab>
                    <x-form-tab name="files"><div class="icm-form-grid">
                    <x-learning.multi-file-input class="full" name="assessment_files" label="Add files" mimes="assignment_mimes" :hint="'Adds to the files already attached. Use Remove on a file above to delete it.'" />
                    @if($assessmentType === 'assignment')
                        @include('instructor.partials.assessment-submission-settings', ['assessment' => $assessment])
                    @endif
                    </div></x-form-tab>
                    </x-form-tabs>
                    @include('instructor.partials.publish-buttons', ['label' => $assessmentType, 'published' => (bool) $assessment->is_published])
                </form>
            </details>
            @endif

            @if(in_array($assessmentType,['quiz','exam'],true) && $canEditShared)
            <details class="ag-more ag-wide">
                <summary>Preview &amp; manage questions ({{ $assessment->questions->count() }})</summary>
                <div style="margin:12px 0;padding:14px;border:1px solid #eaecf0;border-radius:10px">
                    <strong><i class="fas fa-file-excel"></i> Upload many questions at once</strong>
                    <ol class="icm-muted" style="margin:6px 0 12px 18px;padding:0">
                        <li>Download the Excel template (same layout as Blooket's; a Blooket file also works).</li>
                        <li>Write one question per row, with the number of the correct answer.</li>
                        <li>Upload it here. Questions already added are kept.</li>
                    </ol>
                    @error('questions_file')<div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation"></i> {{ $message }}</span></div>@enderror
                    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                        <a class="btn btn-outline btn-sm" href="{{ route('instructor.courses.assessments.questions.template', [$course, $assessment]) }}"><i class="fas fa-download"></i> Download template</a>
                        <form method="POST" enctype="multipart/form-data" action="{{ route('instructor.courses.assessments.questions.import', [$course, $assessment]) }}" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">@csrf<input type="file" name="questions_file" accept=".xlsx,.csv" required aria-label="Filled-in question template"><button class="btn btn-primary btn-sm" type="submit"><i class="fas fa-upload"></i> Upload questions</button></form>
                    </div>
                </div>
                @forelse($assessment->questions as $question)
                    @php
                        $correctDisplay = implode(' | ', $question->correctTexts());
                        $optionsText = collect($question->options ?? [])->values()->implode("\n");
                    @endphp
                    <article style="margin:10px 0;padding:14px;border:1px solid #eaecf0;border-radius:10px">
                        <div style="display:flex;justify-content:space-between;gap:10px"><strong>Question {{ $loop->iteration }} · {{ ucfirst(str_replace('_',' ',$question->question_type)) }} · {{ number_format((float)$question->marks,1) }} mark(s)</strong><span class="icm-muted">{{ $question->options ? count($question->options).' options' : '' }}</span></div>
                        <p style="white-space:pre-wrap">{{ $question->question_text }}</p>
                        @if($question->options)<ol type="A" style="margin:0 0 10px 20px">@foreach($question->options as $option)<li>{{ $option }} @if(in_array((string) $option, $question->correctTexts(), true))<strong>(correct)</strong>@endif</li>@endforeach</ol>@endif
                        @if($correctDisplay !== '')<p class="icm-muted"><strong>Correct answer:</strong> {{ $correctDisplay }}</p>@endif
                        <details class="icm-details"><summary>Edit question</summary>
                            <form method="POST" action="{{ route('instructor.courses.assessments.questions.update', [$course, $assessment, $question]) }}" class="icm-form-grid" style="margin-top:12px">@csrf @method('PUT')
                                <div><label>Question type</label><select name="question_type">@foreach(['multiple_choice'=>'Multiple choice','true_false'=>'True / False','short_text'=>'Short text','long_text'=>'Long text'] as $value=>$label)<option value="{{ $value }}" @selected($question->question_type===$value)>{{ $label }}</option>@endforeach</select></div>
                                <div><label>Marks</label><input type="number" name="marks" min=".1" step=".1" value="{{ $question->marks }}" required></div>
                                <div class="full"><label>Question</label><textarea name="question_text" required>{{ $question->question_text }}</textarea></div>
                                <div class="full"><label>Options (one per line; for multiple choice)</label><textarea name="options_text">{{ $optionsText }}</textarea></div>
                                <div><label>Correct answer (text of the option; separate several with |)</label><input name="correct_value" value="{{ $correctDisplay }}"></div>
                                <div><button class="btn btn-primary btn-sm" type="submit">Save question</button></div>
                            </form>
                        </details>
                        <form method="POST" action="{{ route('instructor.courses.assessments.questions.destroy', [$course, $assessment, $question]) }}" onsubmit="return confirm('Delete this question?')" style="margin-top:8px">@csrf @method('DELETE')<button class="btn btn-outline btn-sm" type="submit"><i class="fas fa-trash"></i> Delete question</button></form>
                    </article>
                @empty
                    <p class="icm-muted">No questions yet. Add one below or upload the template.</p>
                @endforelse
            </details>
            <details class="ag-more ag-wide">
                <summary>Add question</summary>
                <form method="POST" action="{{ route('instructor.courses.assessments.questions.store',[$course,$assessment]) }}" class="icm-form-grid" style="margin-top:12px">
                    @csrf
                    <div><label>Question type</label><select name="question_type">@foreach(['multiple_choice'=>'Multiple choice','true_false'=>'True / False','short_text'=>'Short text','long_text'=>'Long text'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
                    <div><label>Marks</label><input type="number" name="marks" min=".1" step=".1" value="1" required></div>
                    <div class="full"><label>Question</label><textarea name="question_text" required></textarea></div>
                    <div class="full"><label>Options (one per line)</label><textarea name="options_text"></textarea></div>
                    <div><label>Correct answer (text of the option)</label><input name="correct_value"></div>
                    <div><button class="btn btn-primary btn-sm">Add Question</button></div>
                </form>
            </details>
            @endif

            @if($canEditShared)
            <form method="POST" action="{{ route('instructor.courses.assessments.destroy',[$course,$assessment]) }}" onsubmit="return confirm('Delete this {{ $assessmentType }}?')" class="ag-more">
                @csrf @method('DELETE')
                <button class="ag-toolbar-btn" style="color:#b42318"><i class="fas fa-trash"></i> Delete {{ $assessmentType }}</button>
            </form>
            @endif
        </article>
        @empty
        <div class="icm-card" style="grid-column:1/-1">No {{ $tabName }} created yet.</div>
        @endforelse
    </div>
</section>
@endif
@endforeach

@if($activeTab === 'submissions')
<section class="icm-panel">
    <div class="icm-panel-head"><div><h2>Submissions</h2><p class="icm-muted">One row per participant and assessment, showing their latest attempt. Earlier attempts are listed in Grade / feedback.</p></div><x-export-buttons :params="['tab' => 'submissions', 'list' => 'submissions']" /></div>
    @if($downloadableAssessments->isNotEmpty())
        <form method="GET" action="{{ route('instructor.courses.submissions.download', $course) }}" class="icm-zip-bar">
            <label for="zip-assessment"><i class="fas fa-file-zipper"></i> Download submissions</label>
            <select id="zip-assessment" name="assessment_id">
                <option value="">All assessments (a folder each)</option>
                @foreach($downloadableAssessments as $downloadable)
                    <option value="{{ $downloadable->id }}">{{ $downloadable->title }} · {{ ucfirst($downloadable->type) }} ({{ $downloadable->attempts_count }} {{ \Illuminate\Support\Str::plural('attempt', $downloadable->attempts_count) }})</option>
                @endforeach
            </select>
            <button class="btn btn-primary btn-sm"><i class="fas fa-download"></i> Download ZIP</button>
            <small class="icm-muted">One folder per participant with their files. Earlier attempts are in an "Earlier attempts" subfolder.</small>
        </form>
    @endif
    <div style="display:flex;gap:8px;margin:12px 0;flex-wrap:wrap">
        <form method="POST" action="{{ route('instructor.courses.submissions.ai-mark', $course) }}" data-ai-thinking="Marking the selected work" data-ai-selection-form>@csrf<button class="btn btn-outline"><i class="fas fa-wand-magic-sparkles"></i> AI mark selected</button></form>
        <form method="POST" action="{{ route('instructor.courses.submissions.ai-approve', $course) }}" data-ai-selection-form>@csrf<button class="btn btn-primary"><i class="fas fa-check-double"></i> Approve selected AI marks</button></form>
    </div>
    @if($pendingExtensionCount > 0)
        <div class="icm-notice">
            <span><i class="fas fa-clock"></i> <strong>{{ $pendingExtensionCount }}</strong> pending extension {{ \Illuminate\Support\Str::plural('request', $pendingExtensionCount) }} waiting for review.</span>
            <a class="btn btn-outline btn-sm" href="{{ route('instructor.courses.manage', ['course' => $course, 'tab' => 'extensions']) }}">Review requests</a>
        </div>
    @endif
    <div class="table-responsive">
        <table class="admin-table">
            <thead><tr><th><input type="checkbox" data-ai-mark-select-all aria-label="Select submissions for AI marking"></th><th>Participant</th><th>Assessment</th><th>Attempts</th><th>Status</th><th>Latest submission</th><th>Review</th></tr></thead>
            <tbody>
            @forelse($submissions as $attempt)
                <tr>
                    <td><input type="checkbox" value="{{ $attempt->id }}" data-ai-mark-select @if($attempt->status !== 'submitted') disabled @endif aria-label="Select {{ $attempt->user?->name }} submission"></td>
                    <td>{{ $attempt->user?->name }}<br><small>{{ $attempt->user?->email }}</small></td>
                    <td>{{ $attempt->assessment?->title }}<br><small>{{ ucfirst($attempt->assessment?->type ?? '') }}</small></td>
                    <td><span class="icm-chip" title="Attempt {{ $attempt->attempt_number }} is shown">{{ (int) $attempt->attempts_total }}{{ $attempt->assessment?->max_attempts ? ' of '.$attempt->assessment->max_attempts : '' }}</span></td>
                    <td>{{ ucfirst($attempt->status) }}</td>
                    <td>{{ $attempt->submitted_at?->format('d M Y H:i') ?? '-' }}</td>
                    <td>
                        @if(isset($aiMarkDrafts[$attempt->id]))
                            <div class="icm-notice" style="margin:6px 0"><span><strong>AI draft:</strong> {{ $aiMarkDrafts[$attempt->id]['score'] }} / {{ $attempt->assessment?->total_marks ?: 100 }} ({{ $aiMarkDrafts[$attempt->id]['percentage'] }}%)<br>{{ $aiMarkDrafts[$attempt->id]['feedback'] }}</span></div>
                        @endif
                        @if($attempt->files->isNotEmpty())
                            <small>{{ $attempt->files->count() }} file(s)</small>
                            <x-learning.file-list compact :files="$attempt->files" />
                        @endif
                        <button type="button" class="btn btn-primary btn-sm" data-modal-open="review-attempt-{{ $attempt->id }}"><i class="fas fa-pen-to-square"></i> Grade / feedback</button>
                        @if($attempt->can_delete)
                            <form method="POST" action="{{ route('instructor.courses.submissions.destroy', [$course, $attempt]) }}" style="display:inline" onsubmit="return confirm('Delete {{ e(addslashes($attempt->user?->name ?? 'this participant')) }}\'s submission (attempt {{ $attempt->attempt_number }}) and its files? They will be able to submit again before the deadline.')">
                                @csrf @method('DELETE')
                                <button class="btn btn-outline btn-sm" style="color:#b42318" title="Delete so the participant can resubmit"><i class="fas fa-trash"></i> Delete</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">No submissions found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top:15px">{{ $submissions->appends(['tab'=>'submissions'])->links() }}</div>

    @foreach($submissions as $attempt)
        @php $reopen = $errors->any() && (int) old('review_attempt_id') === (int) $attempt->id; @endphp
        <div class="eh-modal" id="review-attempt-{{ $attempt->id }}" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="review-attempt-{{ $attempt->id }}-title" @if($reopen) data-modal-autoopen @endif>
            <div class="eh-modal-dialog">
                <form method="POST" action="{{ route('instructor.courses.submissions.review',[$course,$attempt]) }}" class="eh-modal-form">
                    @csrf @method('PUT')
                    <input type="hidden" name="review_attempt_id" value="{{ $attempt->id }}">
                    <div class="eh-modal-header">
                        <div>
                            <h2 id="review-attempt-{{ $attempt->id }}-title">Grade / feedback</h2>
                            <p>{{ $attempt->user?->name }} · {{ $attempt->assessment?->title }}</p>
                        </div>
                        <button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button>
                    </div>
                    <div class="eh-modal-body">
                        @if($reopen)
                            <div class="icm-notice" role="alert"><span><i class="fas fa-triangle-exclamation"></i> {{ $errors->first() }}</span></div>
                        @endif
                        <dl class="audit-meta">
                            <div><dt>Type</dt><dd>{{ ucfirst($attempt->assessment?->type ?? '-') }}</dd></div>
                            <div><dt>Submitted</dt><dd>{{ $attempt->submitted_at?->format('d M Y H:i') ?? '-' }}</dd></div>
                            <div><dt>Attempt</dt><dd>{{ $attempt->attempt_number }} of {{ (int) $attempt->attempts_total }} made{{ $attempt->assessment?->max_attempts ? ' (max '.$attempt->assessment->max_attempts.')' : '' }}</dd></div>
                            <div><dt>Total marks</dt><dd>{{ $attempt->assessment?->total_marks ?? '-' }}</dd></div>
                            <div><dt>Pass mark</dt><dd>{{ $attempt->assessment?->pass_mark ?? '-' }}</dd></div>
                        </dl>
                        @if($attempt->submission_text)
                            <div class="form-group full" style="margin-bottom:16px">
                                <label>Submitted response</label>
                                <div class="admin-readonly" style="max-height:220px;overflow:auto;white-space:pre-wrap">{{ $attempt->submission_text }}</div>
                            </div>
                        @endif
                        @if($attempt->submission_links)
                            <div class="form-group full" style="margin-bottom:16px"><label>Submitted links</label><ul>@foreach($attempt->submission_links as $link)<li><a href="{{ $link }}" target="_blank" rel="noopener noreferrer">{{ $link }}</a></li>@endforeach</ul></div>
                        @endif
                        @if($attempt->files->isNotEmpty())
                            <div style="margin-bottom:16px">
                                <x-learning.file-list :files="$attempt->files" :title="'Submitted files ('.$attempt->files->count().')'" />
                            </div>
                        @endif
                        @if($attempt->earlierAttempts?->isNotEmpty())
                            <details class="icm-earlier">
                                <summary>Earlier attempts ({{ $attempt->earlierAttempts->count() }})</summary>
                                @foreach($attempt->earlierAttempts as $earlier)
                                    <div class="icm-earlier-item">
                                        <strong>Attempt {{ $earlier->attempt_number }}</strong>
                                        <small class="icm-muted"> · {{ $earlier->submitted_at?->format('d M Y H:i') ?? '-' }} · {{ ucfirst($earlier->status) }}@if($earlier->percentage !== null) · {{ number_format((float) $earlier->percentage, 1) }}%@endif</small>
                                         @if($earlier->submission_text)<div class="admin-readonly" style="max-height:120px;overflow:auto;white-space:pre-wrap;margin-top:6px">{{ $earlier->submission_text }}</div>@endif
                                        @if($earlier->submission_links)<ul>@foreach($earlier->submission_links as $link)<li><a href="{{ $link }}" target="_blank" rel="noopener noreferrer">{{ $link }}</a></li>@endforeach</ul>@endif
                                        @if($earlier->instructor_feedback)<p class="icm-muted" style="margin:6px 0 0"><strong>Feedback:</strong> {{ $earlier->instructor_feedback }}</p>@endif
                                        @if($earlier->files->isNotEmpty())<x-learning.file-list compact :files="$earlier->files" />@endif
                                    </div>
                                @endforeach
                            </details>
                        @endif
                        <div class="modal-grid">
                            <div class="form-group">
                                <label for="review-{{ $attempt->id }}-score">Score</label>
                                <input id="review-{{ $attempt->id }}-score" type="number" name="score" min="0" step=".01" @if($attempt->assessment?->total_marks) max="{{ $attempt->assessment->total_marks }}" @endif value="{{ $reopen ? old('score') : $attempt->score }}">
                                @if($attempt->assessment?->total_marks)<small class="form-hint">Out of {{ $attempt->assessment->total_marks }}</small>@endif
                            </div>
                            <div class="form-group">
                                <label for="review-{{ $attempt->id }}-percentage">Percentage</label>
                                <input id="review-{{ $attempt->id }}-percentage" type="number" name="percentage" min="0" max="100" step=".01" value="{{ $reopen ? old('percentage') : $attempt->percentage }}">
                            </div>
                            <div class="form-group full">
                                <label for="review-{{ $attempt->id }}-status">Status</label>
                                @php $reviewStatus = $reopen ? old('status') : $attempt->status; @endphp
                                <select id="review-{{ $attempt->id }}-status" name="status">
                                    <option value="submitted" @selected($reviewStatus==='submitted')>Submitted (not yet graded)</option>
                                    <option value="graded" @selected($reviewStatus==='graded')>Graded</option>
                                </select>
                            </div>
                            <div class="form-group full">
                                <label for="review-{{ $attempt->id }}-feedback">Feedback to participant</label>
                                <textarea id="review-{{ $attempt->id }}-feedback" name="instructor_feedback" rows="6" maxlength="5000">{{ $reopen ? old('instructor_feedback') : $attempt->instructor_feedback }}</textarea>
                            </div>
                        </div>
                    </div>
                    <div class="eh-modal-footer">
                        <button type="button" class="btn btn-outline" data-modal-close>Cancel</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save review</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach
</section>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const selected = () => [...document.querySelectorAll('[data-ai-mark-select]:checked:not(:disabled)')].map(box => box.value);
    document.querySelectorAll('[data-ai-selection-form]').forEach(form => form.addEventListener('submit', function (event) {
        const ids = selected();
        if (!ids.length) { event.preventDefault(); alert('Select at least one submitted assessment.'); return; }
        ids.forEach(id => { const input = document.createElement('input'); input.type = 'hidden'; input.name = 'ids[]'; input.value = id; form.appendChild(input); });
    }));
    const all = document.querySelector('[data-ai-mark-select-all]');
    if (all) all.addEventListener('change', () => document.querySelectorAll('[data-ai-mark-select]:not(:disabled)').forEach(box => box.checked = all.checked));
});
</script>
@endif

@if($activeTab === 'extensions')
<section class="icm-panel">
    <div class="icm-panel-head">
        <div>
            <h2>Extension Requests <span class="icm-chip icm-status-pending">{{ $pendingExtensionCount }} pending</span></h2>
            <p class="icm-muted">Participants who missed, or are about to miss, an assignment deadline. Approving sets a new due date for that participant only.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="admin-table">
            <thead><tr><th>Participant</th><th>Assignment</th><th>Original due</th><th>Reason</th><th>Requested date</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            @forelse(($extensionRequests ?? collect()) as $extension)
                @php
                    $defaultDue = $extension->requested_due_at && $extension->requested_due_at->isFuture()
                        ? $extension->requested_due_at
                        : now()->addDays(3);
                @endphp
                <tr>
                    <td>{{ $extension->user?->name }}<br><small>{{ $extension->user?->email }}</small></td>
                    <td>{{ $extension->assessment?->title }}<br><small>{{ ucfirst($extension->assessment?->type ?? '') }}</small></td>
                    <td>{{ $extension->assessment?->due_at?->format('d M Y H:i') ?? '-' }}</td>
                    <td style="max-width:320px;white-space:pre-line">{{ $extension->reason }}</td>
                    <td>{{ $extension->requested_due_at?->format('d M Y H:i') ?? '-' }}<br><small class="icm-muted">Sent {{ $extension->created_at?->format('d M Y H:i') }}</small></td>
                    <td>
                        <span class="icm-chip icm-status-{{ $extension->status }}">{{ ucfirst($extension->status) }}</span>
                        @if(! $extension->isPending())
                            <br><small class="icm-muted">
                                {{ $extension->reviewer?->name ?? 'Reviewed' }} · {{ $extension->reviewed_at?->format('d M Y H:i') }}
                                @if($extension->approved_due_at)<br>New due: {{ $extension->approved_due_at->format('d M Y H:i') }}@endif
                                @if($extension->reviewer_note)<br>Note: {{ $extension->reviewer_note }}@endif
                            </small>
                        @endif
                    </td>
                    <td>
                        @if($extension->isPending())
                            <details class="icm-details" open>
                                <summary>Approve</summary>
                                <form method="POST" action="{{ route('instructor.courses.extension-requests.approve', [$course, $extension]) }}" class="icm-form-grid" style="min-width:320px;margin-top:10px">
                                    @csrf
                                    <div class="full"><label>New due date</label><input type="datetime-local" name="approved_due_at" required min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ $defaultDue->format('Y-m-d\TH:i') }}"></div>
                                    <div class="full"><label>Note (optional)</label><textarea name="reviewer_note" maxlength="1000" style="min-height:60px"></textarea></div>
                                    <div><button class="btn btn-primary btn-sm"><i class="fas fa-check"></i> Approve</button></div>
                                </form>
                            </details>
                            <details class="icm-details">
                                <summary>Reject</summary>
                                <form method="POST" action="{{ route('instructor.courses.extension-requests.reject', [$course, $extension]) }}" class="icm-form-grid" style="min-width:320px;margin-top:10px" onsubmit="return confirm('Reject this extension request?')">
                                    @csrf
                                    <div class="full"><label>Note to participant (optional)</label><textarea name="reviewer_note" maxlength="1000" style="min-height:60px"></textarea></div>
                                    <div><button class="btn btn-outline btn-sm"><i class="fas fa-xmark"></i> Reject</button></div>
                                </form>
                            </details>
                        @else
                            -
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">No extension requests for this course.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if(isset($extensionRequests))
        <div style="margin-top:15px">{{ $extensionRequests->appends(['tab'=>'extensions'])->links() }}</div>
    @endif
</section>
@endif

@if($activeTab === 'participants')
<section class="icm-panel">
    <div class="icm-panel-head"><div><h2>Course Participants</h2><p class="icm-muted">View and update enrolment status and course progress.</p></div><div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><x-export-buttons :params="['tab' => 'participants', 'list' => 'participants']" /><a class="btn btn-primary" href="{{ route('certificates.recommendations.create', ['course_id' => $course->id]) }}"><i class="fas fa-award"></i> Recommend certificates</a></div></div>
    <form method="GET" class="icm-filter">
        <input type="hidden" name="tab" value="participants">
        <input name="participant_search" value="{{ request('participant_search') }}" placeholder="Search name, email or participant ID">
        <select name="participant_status"><option value="">All statuses</option>@foreach(['enrolled','in_progress','completed','withdrawn','failed'] as $status)<option value="{{ $status }}" @selected(request('participant_status')===$status)>{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select>
        <select name="cohort_id"><option value="">All cohorts</option>@foreach($scopeCohorts as $cohort)<option value="{{ $cohort->id }}" @selected((string)request('cohort_id')===(string)$cohort->id)>{{ $cohort->name }}</option>@endforeach</select>
        <span></span>
        <button class="btn btn-outline">Filter</button>
    </form>
    <div class="table-responsive">
        <table class="admin-table">
            <thead><tr><th>No.</th><th>Participant</th><th>Cohort</th><th>Status</th><th>Progress</th><th>Final Score</th><th>Actions</th></tr></thead>
            <tbody>
            @forelse($participants as $enrolment)
            <tr>
                <td>{{ $participants->firstItem() + $loop->index }}</td>
                <td>{{ $enrolment->user?->name }}<br><small>{{ $enrolment->user?->participant_code ?? '-' }} · {{ $enrolment->user?->email }}</small><br>@include('partials.participant-history-badge', ['history' => $participantHistory[$enrolment->user_id] ?? null])</td>
                <td>{{ $enrolment->cohort?->name ?? '-' }}</td>
                <td>{{ ucfirst(str_replace('_',' ',$enrolment->status)) }}</td>
                <td>{{ number_format((float)$enrolment->progress_percent,1) }}%</td>
                <td>{{ $enrolment->final_score !== null ? number_format((float)$enrolment->final_score,1).'%' : '-' }}</td>
                <td>
                    <a class="btn btn-outline btn-sm" href="{{ route('instructor.courses.participants.progress',[$course,$enrolment]) }}">View Progress</a>
                    @if($issuedCertificate = $participantCertificates[$enrolment->user_id] ?? null)
                        <a class="btn btn-primary btn-sm" href="{{ route('certificates.staff.show', ['type' => 'course', 'id' => $issuedCertificate->id]) }}" target="_blank" rel="noopener" title="Certificate {{ $issuedCertificate->certificate_number }}"><i class="fas fa-file-pdf"></i> View certificate</a>
                    @elseif($recommendation = $participantRecommendations[$enrolment->user_id] ?? null)
                        <a class="btn btn-outline btn-sm" href="{{ route('certificates.staff.recommendation', $recommendation) }}" target="_blank" rel="noopener" title="{{ $recommendation->status === 'pending' ? 'Recommended, awaiting approval' : 'Recommendation '.$recommendation->status }}. Preview only; nothing is issued."><i class="fas fa-file-circle-question"></i> Preview certificate <small>({{ $recommendation->status === 'pending' ? 'recommended' : $recommendation->status }})</small></a>
                    @endif
                    <details class="icm-details">
                        <summary>Edit</summary>
                        <form method="POST" action="{{ route('instructor.courses.participants.update',[$course,$enrolment]) }}" class="icm-form-grid" style="min-width:360px;margin-top:10px">
                            @csrf @method('PUT')
                            <div><label>Status</label><select name="status">@foreach(['enrolled','in_progress','completed','withdrawn','failed'] as $status)<option value="{{ $status }}" @selected($enrolment->status===$status)>{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select></div>
                            <div><label>Progress %</label><input type="number" name="progress_percent" min="0" max="100" step=".01" value="{{ $enrolment->progress_percent }}"></div>
                            <div><label>Final score</label><input type="number" name="final_score" min="0" max="100" step=".01" value="{{ $enrolment->final_score }}"></div>
                            <div><button class="btn btn-primary btn-sm">Save</button></div>
                        </form>
                    </details>
                </td>
            </tr>
            @empty
            <tr><td colspan="7">No participants found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div style="margin-top:15px">{{ $participants->appends(['tab'=>'participants'])->links() }}</div>
</section>
@endif

@if($activeTab === 'progress')
<section class="icm-panel">
    <div class="icm-panel-head">
        <div><h2>Participant Progress</h2><p class="icm-muted">Lesson completion, modules, assessments, attendance and overall progress.</p></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <x-export-buttons :formats="[]"><a href="{{ route('instructor.courses.progress.export',$course) }}"><i class="fas fa-file-csv"></i> Export CSV</a></x-export-buttons>
            <a class="btn btn-primary" href="{{ route('certificates.recommendations.create', ['course_id' => $course->id]) }}"><i class="fas fa-award"></i> Recommend certificates</a>
        </div>
    </div>
    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th>Participant</th><th>Status</th><th>Lessons</th><th>Modules</th><th>Assignments</th><th>Quizzes</th><th>Exams</th><th>Avg Score</th><th>Attendance</th><th>Overall</th><th>Last Activity</th><th></th>
                </tr>
            </thead>
            <tbody>
            @forelse($progressRows as $row)
                <tr>
                    <td>{{ $row['participant'] }}<br><small>{{ $row['email'] }}</small></td>
                    <td>{{ ucfirst(str_replace('_',' ',$row['status'])) }}</td>
                    <td>{{ $row['lessons_completed'] }}/{{ $row['lessons_total'] }}</td>
                    <td>{{ $row['modules_completed'] }}/{{ $row['modules_total'] }}</td>
                    <td>{{ $row['assignment_progress'] }}</td>
                    <td>{{ $row['quiz_progress'] }}</td>
                    <td>{{ $row['exam_progress'] }}</td>
                    <td>{{ $row['average_score'] !== null ? number_format($row['average_score'],1).'%' : '-' }}</td>
                    <td>{{ $row['attendance'] }}</td>
                    <td>
                        <div class="icm-progress"><span style="width:{{ min(100,max(0,$row['overall_progress'])) }}%"></span></div>
                        <small>{{ number_format($row['overall_progress'],1) }}%</small>
                    </td>
                    <td>{{ $row['last_activity'] }}</td>
                    <td><a class="btn btn-outline btn-sm" href="{{ route('instructor.courses.participants.progress',[$course,$row['enrolment_id']]) }}">Details</a></td>
                </tr>
            @empty
                <tr><td colspan="12">No participant progress records.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endif

@if($activeTab === 'announcements')
<section class="icm-panel">
    <div class="icm-panel-head"><div><h2>Announcements</h2><p class="icm-muted">Publish updates for the whole course or for one group. Participants see them on their course page and in the app, and get a notification.</p></div></div>
    <form method="POST" action="{{ route('instructor.courses.announcements.store',$course) }}" class="icm-form-grid">
        @csrf
        <div><label>Title</label><input name="title" required></div>
        @include('instructor.partials.audience-select', $audience + ['id' => 'announcementAudience', 'label' => 'Send to', 'selected' => old('cohort_id') ? (int) old('cohort_id') : null])
        <div><label>Publish at</label><input type="datetime-local" name="published_at"></div>
        <div><label>Expires at</label><input type="datetime-local" name="expires_at"></div>
        <div class="full"><label>Announcement</label><textarea name="body" required></textarea></div>
        <div><button class="btn btn-primary"><i class="fas fa-bullhorn"></i> Publish</button></div>
    </form>
</section>

<section class="icm-panel">
    <div class="icm-card-grid">
        @forelse($announcements as $announcement)
        <article class="icm-card">
            <span class="icm-chip {{ $announcement->cohort_id ? 'icm-audience' : '' }}">{{ $announcement->cohort_id ? 'Only '.($announcement->cohort?->name ?? 'one group') : 'Whole course' }}</span>
            <h3>{{ $announcement->title }}</h3>
            <p class="icm-muted">Published {{ $announcement->published_at?->format('d M Y H:i') ?? 'immediately' }}@if($announcement->creator) · {{ $announcement->creator->name }}@endif</p>
            <p>{{ $announcement->body }}</p>
            <form method="POST" action="{{ route('instructor.courses.announcements.destroy',[$course,$announcement]) }}" onsubmit="return confirm('Delete this announcement?')">
                @csrf @method('DELETE')
                <button class="btn btn-outline btn-sm"><i class="fas fa-trash"></i> Delete</button>
            </form>
        </article>
        @empty
        <div class="icm-card">No announcements found.</div>
        @endforelse
    </div>
    <div style="margin-top:15px">{{ $announcements->appends(['tab'=>'announcements'])->links() }}</div>
</section>
@endif

@if($activeTab === 'settings')
<section class="icm-panel">
    <div class="icm-panel-head"><div><h2>Course Settings</h2><p class="icm-muted">Update delivery information for this assigned course.</p></div></div>
    <form method="POST" action="{{ route('instructor.courses.update',$course) }}" class="icm-form-grid">
        @csrf @method('PUT')
        <div><label>Title</label><input name="title" value="{{ $course->title }}" required></div>
        <div><label>Delivery mode</label><select name="delivery_mode">@foreach(['online'=>'Online','in_person'=>'In person','blended'=>'Blended'] as $value=>$label)<option value="{{ $value }}" @selected($course->delivery_mode===$value)>{{ $label }}</option>@endforeach</select></div>
        <div><label>Start date</label><input type="date" name="start_date" value="{{ optional($course->start_date)->format('Y-m-d') }}"></div>
        <div><label>End date</label><input type="date" name="end_date" value="{{ optional($course->end_date)->format('Y-m-d') }}"></div>
        <div><label>Duration hours</label><input type="number" name="duration_hours" min="1" value="{{ $course->duration_hours }}"></div>
        <div><label>Pass mark</label><input type="number" name="pass_mark" min="0" max="100" step=".01" value="{{ $course->pass_mark }}" required></div>
        <div class="full"><label>Summary</label><textarea name="summary">{{ $course->summary }}</textarea></div>
        <div class="full"><label>Description</label><textarea name="description">{{ $course->description }}</textarea></div>
        <div><button class="btn btn-primary">Save Course</button></div>
    </form>
</section>
@endif

<script>
document.addEventListener('DOMContentLoaded', () => {
    const moduleSelect = document.getElementById('lessonModule');
    const lessonForm = document.getElementById('lessonCreateForm');

    if (moduleSelect && lessonForm) {
        moduleSelect.addEventListener('change', () => {
            const moduleId = moduleSelect.value;
            if (!moduleId) return;

            const template = @json(url('/instructor/courses/'.$course->id.'/modules/__MODULE__/lessons'));
            lessonForm.action = template.replace('__MODULE__', moduleId);
        });
    }
});
</script>
@endsection
