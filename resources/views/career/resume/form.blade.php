@extends('layouts.app')
@section('title',($resume->exists?'Edit Resume':'Create Resume').' - ElevateHer360')
@section('content')
<div class="career-page">
<div class="page-header">
    <div>
        <span class="eyebrow">Resume Builder</span>
        <h1>{{ $resume->exists ? 'Edit Resume' : 'Create Resume' }}</h1>
        <p>Build a professional resume section by section. Keep all information accurate and current.</p>
    </div>
    <div class="page-actions">
        <a href="{{ route('career.resume.index') }}" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Resume Centre</a>
        @if($resume->exists)
            <a href="{{ route('career.resume.download',$resume) }}" class="btn btn-primary"><i class="fas fa-file-pdf"></i> Download PDF</a>
        @endif
    </div>
</div>

@if(session('success')) <div class="success-box">{{ session('success') }}</div> @endif
@if(session('warning')) <div class="warning-box">{{ session('warning') }}</div> @endif
@if(session('ai_suggestion'))
    <div class="ai-note">
        <strong><i class="fas fa-wand-magic-sparkles"></i> Suggestions for your resume</strong>
        <p style="white-space:pre-wrap">{{ session('ai_suggestion') }}</p>
        <small>Only make changes that are true for you.</small>
    </div>
@endif
@if(session('ai_summary_draft') && $resume->exists)
    <div class="ai-note">
        <strong><i class="fas fa-wand-magic-sparkles"></i> Here is a summary written from your resume</strong>
        <form method="POST" action="{{ route('career.resume.ai.summary.apply', $resume) }}" style="margin-top:8px">@csrf
            <label for="ai-summary-draft" class="sr-only">Suggested summary</label>
            <textarea id="ai-summary-draft" name="professional_summary" rows="5" maxlength="5000">{{ session('ai_summary_draft') }}</textarea>
            <small class="form-hint">Read it carefully and change any words you like. It replaces your current summary when you click "Use this summary".</small>
            <div style="display:flex;gap:8px;margin-top:8px;flex-wrap:wrap">
                <button class="btn btn-primary btn-sm"><i class="fas fa-check"></i> Use this summary</button>
                <button type="submit" form="ai-summary-form" class="btn btn-outline btn-sm"><i class="fas fa-rotate"></i> Try another version</button>
            </div>
        </form>
    </div>
@endif
@if($resume->exists)
    <form id="ai-summary-form" method="POST" action="{{ route('career.resume.ai.summary', $resume) }}" data-ai-thinking="Writing your summary" hidden>@csrf</form>
@endif

<div class="career-workspace">
<div class="eh-tabs" data-eh-tabs>
    <div class="eh-tab-nav">
        <button class="eh-tab-button active" data-eh-tab="details"><i class="fas fa-id-card"></i> Details</button>
        @if($resume->exists)
            <button class="eh-tab-button" data-eh-tab="experience"><i class="fas fa-briefcase"></i> Experience</button>
            <button class="eh-tab-button" data-eh-tab="education"><i class="fas fa-graduation-cap"></i> Education</button>
            <button class="eh-tab-button" data-eh-tab="skills"><i class="fas fa-lightbulb"></i> Skills</button>
            <button class="eh-tab-button" data-eh-tab="extras"><i class="fas fa-folder-open"></i> Projects, Portfolio & Referees</button>
            <button class="eh-tab-button" data-eh-tab="ai"><i class="fas fa-wand-magic-sparkles"></i> AI Tools</button>
            <button class="eh-tab-button" data-eh-tab="preview"><i class="fas fa-eye"></i> Preview</button>
        @endif
    </div>

    <div class="eh-tab-content">
        <section class="eh-tab-pane active" data-eh-pane="details">
            <div class="eh-tab-section">
                <div class="eh-tab-section-header">
                    <div><h2>Resume Details</h2><p>Start with a clear title, suitable template and concise professional summary.</p></div>
                </div>
                <div class="career-form-panel">
                    <form method="POST" action="{{ $resume->exists ? route('career.resume.update',$resume) : route('career.resume.store') }}">
                        @csrf
                        @if($resume->exists) @method('PUT') @endif

                        <div class="form-grid">
                            <div class="form-group">
                                <label for="title">Resume title <span class="required">*</span></label>
                                <input id="title" name="title" value="{{ old('title',$resume->title) }}" required placeholder="e.g. Software Developer Resume">
                                <small class="form-hint">Use a name that helps you identify the job or career direction this resume targets.</small>
                                @error('title')<small class="form-error">{{ $message }}</small>@enderror
                            </div>

                            <div class="form-group">
                                <label for="template">Template <span class="required">*</span></label>
                                <select id="template" name="template" required>
                                    @foreach([
                                        'classic'=>'Classic',
                                        'modern'=>'Modern',
                                        'minimal'=>'Minimal',
                                        'professional'=>'Professional',
                                        'graduate'=>'Graduate',
                                        'technology'=>'Technology',
                                        'executive'=>'Executive'
                                    ] as $key=>$label)
                                        <option value="{{ $key }}" @selected(old('template',$resume->template ?: 'classic')===$key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                <small class="form-hint">Changing the template changes presentation only; it does not delete your content.</small>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="professional_summary">Professional summary</label>
                            <textarea id="professional_summary" name="professional_summary" rows="5" placeholder="Summarise your experience, strengths and career goals in 3 to 5 sentences...">{{ old('professional_summary',$resume->professional_summary) }}</textarea>
                            <small class="form-hint">Focus on relevant strengths, experience and the value you can bring to an employer.</small>
                            @if($resume->exists)
                                <div style="margin-top:8px"><button type="submit" form="ai-summary-form" class="btn btn-outline btn-sm"><i class="fas fa-wand-magic-sparkles"></i> Write my summary for me</button>
                                <small class="form-hint" style="display:inline">AI uses the experience, education and skills you have added. You can check and edit it before using it.</small></div>
                            @endif
                            @error('professional_summary')<small class="form-error">{{ $message }}</small>@enderror
                        </div>

                        <div class="form-actions">
                            <div class="form-group"><label>Portfolio URL</label><input type="url" name="portfolio_url" value="{{ old('portfolio_url', $resume->portfolio_url) }}" maxlength="2048" placeholder="https://..."></div>
                            <button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> {{ $resume->exists ? 'Save Changes' : 'Create Resume' }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </section>

        @if($resume->exists)
        <section class="eh-tab-pane" data-eh-pane="extras"><div class="eh-tab-section">
            @foreach(['projects'=>'Projects / portfolio links','referees'=>'Referees'] as $section=>$heading)
                <h2>{{ $heading }}</h2>
                @foreach($resume->{$section} as $item)
                    <div class="career-form-panel"><strong>{{ $item->name }}</strong><details><summary>Edit details</summary>@include('career.resume.extras-form')</details>
                    <form method="POST" action="{{ route('career.resume.extras.destroy', [$resume, $section, $item->id]) }}">@csrf @method('DELETE')<button class="btn btn-outline btn-sm">Remove</button></form></div>
                @endforeach
                <div class="career-form-panel">@include('career.resume.extras-form', ['item'=>null])</div>
            @endforeach
            <h2>Portfolio files</h2>
            @if($resume->portfolioFiles->isNotEmpty())
            <div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Label</th><th>File</th><th class="table-actions">Actions</th></tr></thead>
                <tbody>
                @foreach($resume->portfolioFiles as $file)<tr><td><strong>{{ $file->label ?: '-' }}</strong></td><td><a href="{{ route('career.portfolio.download', [$resume, $file]) }}">{{ $file->original_name }}</a></td><td class="table-actions"><div class="action-group"><a class="btn btn-outline btn-sm" href="{{ route('career.portfolio.download', [$resume, $file]) }}"><i class="fas fa-download"></i> Download</a><form method="POST" action="{{ route('career.portfolio.destroy', [$resume, $file]) }}">@csrf @method('DELETE')<button class="btn btn-outline btn-sm"><i class="fas fa-trash"></i> Remove file</button></form></div></td></tr>@endforeach
                </tbody>
            </table></div></div>
            @endif
            <form method="POST" enctype="multipart/form-data" action="{{ route('career.portfolio.store', $resume) }}">@csrf<div class="form-group"><label>File label / project name</label><input name="label" maxlength="190"></div><div class="form-group"><label>Portfolio file (up to 10 MB)</label><input type="file" name="file" accept=".pdf,.doc,.docx,.png,.jpg,.jpeg,.webp,.zip,.txt" required></div><button class="btn btn-primary">Upload portfolio file</button></form>
        </div></section>
        <section class="eh-tab-pane" data-eh-pane="experience">
            <div class="eh-tab-section">
                <div class="eh-tab-section-header"><div><h2>Work Experience</h2><p>Add employment, internship, volunteer and consulting experience that supports your career goals.</p></div></div>
                <div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table">
                    <thead><tr><th>Job title</th><th>Organisation</th><th>Location</th></tr></thead>
                    <tbody>
                    @forelse($resume->experiences as $x)
                        <tr><td><strong>{{ $x->job_title }}</strong></td><td>{{ $x->organisation }}</td><td>{{ $x->location ?: '-' }}</td></tr>
                    @empty
                        <tr><td colspan="3"><div class="admin-empty">No work experience added yet.</div></td></tr>
                    @endforelse
                    </tbody>
                </table></div></div>

                <div class="career-form-panel spacing-top">
                    <form method="POST" action="{{ route('career.resume.experience.store',$resume) }}">@csrf
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Job title <span class="required">*</span></label>
                                <input name="job_title" required placeholder="e.g. Software Developer">
                                <small class="form-hint">Enter the role or position you held.</small>
                            </div>
                            <div class="form-group">
                                <label>Organisation <span class="required">*</span></label>
                                <input name="organisation" required placeholder="e.g. Women in Technology Uganda">
                                <small class="form-hint">Enter the employer, organisation, business or project name.</small>
                            </div>
                            <div class="form-group">
                                <label>Location</label>
                                <input name="location" placeholder="e.g. Kampala, Uganda">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Description</label>
                            <textarea name="description" rows="6" placeholder="Describe your responsibilities, achievements and impact..."></textarea>
                            <small class="form-hint">Use clear action verbs and focus on outcomes. Do not include confidential information.</small>
                        </div>
                        <button class="btn btn-primary"><i class="fas fa-plus"></i> Add Experience</button>
                    </form>
                </div>
            </div>
        </section>

        <section class="eh-tab-pane" data-eh-pane="education">
            <div class="eh-tab-section">
                <div class="eh-tab-section-header"><div><h2>Education</h2><p>Add formal education, relevant qualifications and major training.</p></div></div>
                <div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table">
                    <thead><tr><th>Qualification</th><th>Institution</th><th>Field of study</th></tr></thead>
                    <tbody>
                    @forelse($resume->education as $x)
                        <tr><td><strong>{{ $x->qualification }}</strong></td><td>{{ $x->institution }}</td><td>{{ $x->field_of_study ?: '-' }}</td></tr>
                    @empty
                        <tr><td colspan="3"><div class="admin-empty">No education added yet.</div></td></tr>
                    @endforelse
                    </tbody>
                </table></div></div>

                <div class="career-form-panel spacing-top">
                    <form method="POST" action="{{ route('career.resume.education.store',$resume) }}">@csrf
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Institution <span class="required">*</span></label>
                                <input name="institution" required placeholder="e.g. Makerere University">
                                <small class="form-hint">Enter the institution, school or recognised training provider.</small>
                            </div>
                            <div class="form-group">
                                <label>Qualification <span class="required">*</span></label>
                                <input name="qualification" required placeholder="e.g. Bachelor of Information Technology">
                            </div>
                            <div class="form-group">
                                <label>Field of study</label>
                                <input name="field_of_study" placeholder="e.g. Information Systems">
                            </div>
                        </div>
                        <button class="btn btn-primary"><i class="fas fa-plus"></i> Add Education</button>
                    </form>
                </div>
            </div>
        </section>

        <section class="eh-tab-pane" data-eh-pane="skills">
            <div class="eh-tab-section">
                <div class="eh-tab-section-header"><div><h2>Skills</h2><p>Add relevant technical, digital and professional skills.</p></div></div>
                <div class="admin-panel"><div class="admin-table-wrap"><table class="admin-table">
                    <thead><tr><th>Skill</th><th>Level</th></tr></thead>
                    <tbody>
                    @forelse($resume->skills as $x)
                        <tr><td><strong>{{ $x->skill }}</strong></td><td>{{ $x->level ?: 'Level not specified' }}</td></tr>
                    @empty
                        <tr><td colspan="2"><div class="admin-empty">No skills added yet.</div></td></tr>
                    @endforelse
                    </tbody>
                </table></div></div>

                <div class="career-form-panel spacing-top">
                    <form method="POST" action="{{ route('career.resume.skill.store',$resume) }}">@csrf
                        <div class="form-grid">
                            <div class="form-group">
                                <label>Skill <span class="required">*</span></label>
                                <input name="skill" required placeholder="e.g. Laravel, Data Analysis, Project Management">
                                <small class="form-hint">Add one skill at a time for better matching and filtering.</small>
                            </div>
                            <div class="form-group">
                                <label>Skill level</label>
                                <select name="level">
                                    <option value="">Select level</option>
                                    <option value="Beginner">Beginner</option>
                                    <option value="Intermediate">Intermediate</option>
                                    <option value="Advanced">Advanced</option>
                                    <option value="Expert">Expert</option>
                                </select>
                                <small class="form-hint">Choose the level that honestly reflects your current ability.</small>
                            </div>
                        </div>
                        <button class="btn btn-primary"><i class="fas fa-plus"></i> Add Skill</button>
                    </form>
                </div>
            </div>
        </section>

        <section class="eh-tab-pane" data-eh-pane="ai">
            <div class="eh-tab-section">
                <div class="eh-tab-section-header"><div><h2>Get help from AI</h2><p>Pick what you need help with. AI only uses what you have already written and never changes your resume without your say.</p></div></div>
                <div class="career-form-panel">
                    <div class="admin-table-wrap"><table class="admin-table">
                        <thead><tr><th>I want to...</th><th>What happens</th><th class="table-actions">Start</th></tr></thead>
                        <tbody>
                        <tr>
                            <td><strong><i class="fas fa-pen-nib" style="color:#800000;margin-right:6px"></i>Get a summary written for me</strong></td>
                            <td>AI writes the short introduction at the top of your resume. You read it, change any words, then click "Use this summary".</td>
                            <td class="table-actions"><button type="submit" form="ai-summary-form" class="btn btn-primary btn-sm">Write it</button></td>
                        </tr>
                        <tr>
                            <td><strong><i class="fas fa-wand-magic-sparkles" style="color:#800000;margin-right:6px"></i>Find out how to improve my resume</strong></td>
                            <td>You get up to five simple changes that would make the biggest difference, with example sentences.</td>
                            <td class="table-actions"><form method="POST" action="{{ route('career.resume.ai.improve',$resume) }}" data-ai-thinking="Reading your resume">@csrf<button class="btn btn-primary btn-sm">Check it</button></form></td>
                        </tr>
                        <tr>
                            <td><strong><i class="fas fa-laptop" style="color:#800000;margin-right:6px"></i>Make sure it works for online applications</strong></td>
                            <td>Many employers use computer systems to read resumes. This checks that yours is easy for them to read.</td>
                            <td class="table-actions"><form method="POST" action="{{ route('career.resume.ai.ats',$resume) }}" data-ai-thinking="Checking your resume">@csrf<button class="btn btn-primary btn-sm">Check it</button></form></td>
                        </tr>
                        </tbody>
                    </table></div>

                    <form method="POST" action="{{ route('career.resume.ai.tailor',$resume) }}" data-ai-thinking="Comparing your resume with the job" class="spacing-top">@csrf
                        <div class="form-group">
                            <label for="tailor-job">See how well I match a job <span class="required">*</span></label>
                            <textarea id="tailor-job" name="job_description" rows="5" required placeholder="Copy the job advert from the website or email and paste it here..."></textarea>
                            <small class="form-hint">You will see what you already have, what is missing, and honest ways to describe your experience for this job.</small>
                        </div>
                        <button class="btn btn-primary"><i class="fas fa-bullseye"></i> Compare with this job</button>
                    </form>
                </div>
            </div>
        </section>

        <section class="eh-tab-pane" data-eh-pane="preview">
            <div class="eh-tab-section">
                <div class="eh-tab-section-header"><div><h2>Preview & Download</h2><p>Download the current generated version of your resume.</p></div></div>
                <div class="career-form-panel preview-placeholder">
                    <i class="fas fa-file-pdf"></i>
                    <h3>{{ $resume->title }}</h3>
                    <p>{{ ucfirst($resume->template) }} template</p>
                    <a href="{{ route('career.resume.download',$resume) }}" class="btn btn-primary"><i class="fas fa-download"></i> Download PDF</a>
                </div>
            </div>
        </section>
        @endif
    </div>
</div>
</div>
</div>
@endsection
