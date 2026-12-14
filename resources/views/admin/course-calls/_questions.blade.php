{{-- Application question builder for a course call. Expects $courseCall (with questions). --}}
@php
    $canManageQuestions = auth()->user()->hasPermission('course_calls.manage');
    $questionTypes = \App\Http\Controllers\Admin\CourseCallController::QUESTION_TYPES;
    $answered = \App\Models\CourseApplicationAnswer::whereIn('course_call_question_id', $courseCall->questions->pluck('id'))
        ->where(fn ($q) => $q->whereNotNull('answer_text')->orWhereNotNull('answer_json'))
        ->selectRaw('course_call_question_id, count(*) as n')->groupBy('course_call_question_id')->pluck('n', 'course_call_question_id');
@endphp
<style>
.cq-list{list-style:none;margin:0;padding:0;counter-reset:cq}
.cq-item{display:flex;gap:12px;align-items:flex-start;padding:12px 0;border-bottom:1px solid var(--ad-border,#eaecf0)}
.cq-item:last-child{border-bottom:0}
.cq-num{flex:0 0 28px;height:28px;border-radius:50%;background:#fef3f2;color:#b42318;font-weight:700;display:grid;place-items:center;font-size:.85rem}
.cq-body{flex:1;min-width:0}
.cq-body small{color:#667085}
.cq-options{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
.cq-options span{background:#f2f4f7;border-radius:99px;padding:2px 10px;font-size:.8rem}
.cq-actions{display:flex;gap:4px;flex-wrap:wrap}
.cq-actions form{margin:0}
.cq-form{border:1px dashed #d0d5dd;border-radius:12px;padding:14px;margin-top:16px;background:#fcfcfd}
.cq-grid{display:grid;grid-template-columns:2fr 1fr;gap:12px}
@media(max-width:720px){.cq-grid{grid-template-columns:1fr}}
</style>

<div class="admin-panel-head">
    <div>
        <h2>Application Questions</h2>
        <p>Applicants answer these when they apply, in this order. {{ number_format($courseCall->questions->count()) }} question(s).</p>
    </div>
    <a href="{{ route('participant.course-calls.show', $courseCall) }}" target="_blank" class="btn btn-outline btn-sm"><i class="fas fa-eye"></i> Preview the form</a>
</div>

@error('question')<div class="admin-alert admin-alert-error" style="margin-bottom:10px">{{ $message }}</div>@enderror

@if($courseCall->questions->isEmpty())
    <div class="admin-empty">No questions yet. Applicants will only see the course call details. Add questions below.</div>
@else
<ol class="cq-list">
    @foreach($courseCall->questions as $question)
        <li class="cq-item">
            <span class="cq-num">{{ $loop->iteration }}</span>
            <div class="cq-body">
                <strong>{{ $question->question_text }}</strong>
                <br><small>{{ $questionTypes[$question->question_type] ?? $question->question_type }} · {{ $question->is_required ? 'Required' : 'Optional' }}@if($answered[$question->id] ?? 0) · {{ $answered[$question->id] }} answer(s)@endif</small>
                @if($question->options)<div class="cq-options">@foreach($question->options as $option)<span>{{ $option }}</span>@endforeach</div>@endif
            </div>
            @if($canManageQuestions)
                <div class="cq-actions">
                    <form method="POST" action="{{ route('admin.course-calls.questions.move', [$courseCall, $question]) }}">@csrf<input type="hidden" name="direction" value="up"><button class="btn-icon" title="Move up" aria-label="Move question {{ $loop->iteration }} up" @disabled($loop->first)><i class="fas fa-arrow-up"></i></button></form>
                    <form method="POST" action="{{ route('admin.course-calls.questions.move', [$courseCall, $question]) }}">@csrf<input type="hidden" name="direction" value="down"><button class="btn-icon" title="Move down" aria-label="Move question {{ $loop->iteration }} down" @disabled($loop->last)><i class="fas fa-arrow-down"></i></button></form>
                    <button type="button" class="btn-icon" data-modal-open="editQuestion{{ $question->id }}" title="Edit" aria-label="Edit question {{ $loop->iteration }}"><i class="fas fa-pen"></i></button>
                    @unless($answered[$question->id] ?? 0)
                        <form method="POST" action="{{ route('admin.course-calls.questions.destroy', [$courseCall, $question]) }}" onsubmit="return confirm('Delete this question?')">@csrf @method('DELETE')<button class="btn-icon" title="Delete" aria-label="Delete question {{ $loop->iteration }}"><i class="fas fa-trash"></i></button></form>
                    @endunless
                </div>
            @endif
        </li>
    @endforeach
</ol>
@endif

@if($canManageQuestions)
    <form method="POST" action="{{ route('admin.course-calls.questions.store', $courseCall) }}" class="cq-form" data-question-form>@csrf
        <h3 style="margin:0 0 10px;font-size:1rem"><i class="fas fa-plus"></i> Add a question</h3>
        @include('admin.course-calls._question-fields', ['question' => null, 'bag' => $errors->newQuestion, 'types' => $questionTypes, 'prefix' => 'new'])
        <button class="btn btn-primary"><i class="fas fa-plus"></i> Add question</button>
    </form>

    @foreach($courseCall->questions as $question)
        @php $bag = $errors->{'question'.$question->id}; @endphp
        <div class="eh-modal" id="editQuestion{{ $question->id }}" aria-hidden="true" @if($bag->any()) data-modal-autoopen @endif><div class="eh-modal-dialog"><div class="eh-modal-header"><div><h2>Edit question {{ $loop->iteration }}</h2>@if($answered[$question->id] ?? 0)<p>{{ $answered[$question->id] }} applicant(s) have answered. Changing the wording or choices does not change their answers.</p>@endif</div><button type="button" class="eh-modal-close" data-modal-close aria-label="Close"><i class="fas fa-xmark"></i></button></div>
            <form method="POST" action="{{ route('admin.course-calls.questions.update', [$courseCall, $question]) }}" data-question-form>@csrf @method('PUT')
                <div class="eh-modal-body">@include('admin.course-calls._question-fields', ['question' => $question, 'bag' => $bag, 'types' => $questionTypes, 'prefix' => 'q'.$question->id])</div>
                <div class="eh-modal-footer"><button type="button" class="btn btn-outline" data-modal-close>Cancel</button><button class="btn btn-primary">Save question</button></div>
            </form>
        </div></div>
    @endforeach

    <script>
    document.querySelectorAll('[data-question-form]').forEach(form => {
        const type = form.querySelector('[name="question_type"]');
        const options = form.querySelector('[data-options]');
        const sync = () => { options.hidden = !['single_choice', 'multiple_choice'].includes(type.value); };
        type.addEventListener('change', sync);
        sync();
    });
    </script>
@endif
