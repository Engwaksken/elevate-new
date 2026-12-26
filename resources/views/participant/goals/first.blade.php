@extends('layouts.app')
@section('auth_back_inline', '1')

@section('title','Set Your First Goal | '.config('app.name', 'ElevateHer360'))

@section('content')
<div class="eh-auth-shell">
    <section class="eh-auth-hero">
        <div class="eh-auth-hero-inner">
            <div class="eh-auth-gold-line"></div>
            <span class="eh-auth-badge"><i class="fas fa-bullseye"></i> BEFORE YOU START</span>
            <h1>What do you want to achieve?</h1>
            <p>Set at least one goal to start your course lessons. {{ ($aiEnabled ?? false) ? 'Your mentor and the AI Career Mentor use it' : 'Your mentor uses it' }} to guide you, and you can add more or change it any time from Mentorship &rsaquo; Goals.</p>
        </div>
    </section>

    <section class="eh-auth-form-side">
        <div class="eh-auth-form-inner">
            <div class="eh-auth-heading">
                <h2>Set your first goal</h2>
                <p>Hi {{ $user->name }}, you need at least one goal before you can open course lessons.</p>
            </div>

            @include('partials.form-feedback')

            <form method="POST" action="{{ route('profile.goals.store') }}" class="eh-auth-form">
                @csrf
                <input type="hidden" name="continue" value="1">

                <div class="eh-auth-field">
                    <label for="goal-title">Goal <span>*</span></label>
                    <div class="eh-auth-input-wrap">
                        <i class="fas fa-flag"></i>
                        <input id="goal-title" name="title" value="{{ old('title') }}" maxlength="190" required autofocus placeholder="e.g. Get a data analyst internship">
                    </div>
                    <small style="color:#667085">What do you want to achieve? Keep it short and specific.</small>
                </div>

                <div class="eh-auth-field">
                    <label for="goal-category">Category</label>
                    <div class="eh-auth-input-wrap">
                        <i class="fas fa-layer-group"></i>
                        <select id="goal-category" name="category">
                            @foreach(['career'=>'Career','learning'=>'Learning','personal'=>'Personal','mentorship'=>'Mentorship','other'=>'Other'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('category','career') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <small style="color:#667085">The area of your life this goal is about.</small>
                </div>

                @if($goalCourses->isNotEmpty())
                <div class="eh-auth-field">
                    <label for="goal-course">Track a course (optional)</label>
                    <div class="eh-auth-input-wrap">
                        <i class="fas fa-graduation-cap"></i>
                        <select id="goal-course" name="course_id">
                            <option value="">No course: I'll update progress myself</option>
                            @foreach($goalCourses as $course)
                                <option value="{{ $course->id }}" @selected((string) old('course_id') === (string) $course->id)>{{ $course->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <small style="color:#667085">If you pick one, progress follows the lessons you complete in that course.</small>
                </div>
                @endif

                <div class="eh-auth-field">
                    <label for="goal-target-date">Target date</label>
                    <div class="eh-auth-input-wrap">
                        <i class="fas fa-calendar"></i>
                        <input id="goal-target-date" type="date" name="target_date" value="{{ old('target_date') }}" min="{{ now()->toDateString() }}">
                    </div>
                    <small style="color:#667085">Not required. {{ ($aiEnabled ?? false) ? 'Your mentor and the AI Career Mentor plan steps around it.' : 'Your mentor plans steps around it.' }}</small>
                </div>

                <div class="eh-auth-field">
                    <label for="goal-description">What does success look like?</label>
                    <textarea id="goal-description" name="description" rows="3" maxlength="4000" placeholder="e.g. Apply to 3 companies a week and practise interviews with my mentor" style="width:100%;padding:10px 12px;border:1px solid #d0d5dd;border-radius:10px">{{ old('description') }}</textarea>
                </div>

                <button type="submit" class="eh-auth-submit"><i class="fas fa-floppy-disk"></i> Save goal and continue</button>
            </form>

            <form method="POST" action="{{ route('logout') }}" style="margin-top:16px;text-align:center">
                @csrf
                <button type="submit" class="btn btn-outline" style="background:none;border:0;color:#667085;text-decoration:underline;cursor:pointer">Sign out instead</button>
            </form>
        </div>
    </section>
</div>
@endsection
