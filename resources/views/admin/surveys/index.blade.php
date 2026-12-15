@extends('layouts.admin')
@section('title','M&E Surveys | ElevateHer360')
@section('content')
<div class="admin-page-header"><div><span class="admin-eyebrow">MEAL</span><h1>Survey Builder</h1><p>Create Kobo/Google Forms-style participant surveys.</p></div><div class="admin-page-actions"><x-export-buttons /><button data-modal-open="createSurvey" class="btn btn-primary"><i class="fas fa-plus"></i> New Survey</button></div></div>
<div class="admin-panel"><form method="GET" class="admin-toolbar" data-auto-filter><div class="search-box"><i class="fas fa-search"></i><input name="search" value="{{request('search')}}" placeholder="Search surveys..."></div><select name="status"><option value="">All statuses</option>@foreach(['draft','published','closed','archived'] as $s)<option value="{{$s}}" @selected(request('status')===$s)>{{ucfirst($s)}}</option>@endforeach</select><button class="btn btn-primary btn-sm">Apply</button></form>
@php
$bulkRoute = route('admin.surveys.bulk-destroy');
$bulkTableId = 'surveysTable';
@endphp
@include('partials.admin-bulk-bar', ['bulkRoute' => $bulkRoute, 'bulkTableId' => $bulkTableId])
<div class="admin-table-wrap"><table class="admin-table" id="{{ $bulkTableId }}"><thead><tr><th style="width:34px"><input type="checkbox" data-select-all data-bulk-target="#{{ $bulkTableId }}-bar" aria-label="Select all"></th><th>Survey</th><th>Access</th><th>Status</th><th>Responses</th><th>Link / QR</th><th>Actions</th></tr></thead><tbody>
@forelse($surveys as $survey)<tr><td><input type="checkbox" data-row-select value="{{ $survey->id }}" aria-label="Select {{ $survey->title }}"></td><td><strong>{{$survey->title}}</strong></td><td>{{ucwords($survey->access_type)}}</td><td>{{ucfirst($survey->status)}}</td><td>{{$survey->responses_count}}</td><td>@if($survey->status==='published')<input readonly value="{{route('surveys.public.show',$survey)}}" style="max-width:260px"><a class="btn btn-outline btn-sm" target="_blank" href="{{route('surveys.public.qr',$survey)}}">QR</a>@else - @endif</td><td><a href="{{route('admin.surveys.builder',$survey)}}" class="btn btn-outline btn-sm">Builder</a><a href="{{route('admin.surveys.responses',$survey)}}" class="btn btn-outline btn-sm">Responses</a></td></tr>@empty<tr><td colspan="7">No surveys found.</td></tr>@endforelse
</tbody></table></div>{{$surveys->links()}}</div>
<div class="eh-modal" id="createSurvey"><div class="eh-modal-dialog"><div class="eh-modal-header"><h2>New Survey</h2><button data-modal-close class="eh-modal-close"><i class="fas fa-xmark"></i></button></div><form method="POST" action="{{route('admin.surveys.store')}}">@csrf
@php
$surveyFormTabs = [
    'details' => ['label' => 'Details', 'icon' => 'fa-clipboard-list', 'fields' => ['title', 'description', 'status']],
    'audience' => ['label' => 'Audience', 'icon' => 'fa-users', 'fields' => ['access_type', 'course_id', 'cohort_id']],
    'options' => ['label' => 'Schedule & Options', 'icon' => 'fa-sliders', 'fields' => ['opens_at', 'closes_at', 'allow_draft', 'anonymous_allowed', 'is_scored', 'pass_mark']],
];
@endphp
<div class="eh-modal-body">
<x-form-tabs id="survey-create-tabs" label="Survey details" :tabs="$surveyFormTabs">
<x-form-tab name="details"><div class="eh-form-grid"><div class="full"><label>Title *</label><input name="title" required placeholder="Survey title"></div><div class="full"><label>Description</label><textarea name="description" placeholder="Purpose of this survey"></textarea></div><div><label>Status</label><select name="status"><option value="draft">Draft</option><option value="published">Published</option></select></div></div></x-form-tab>
<x-form-tab name="audience"><div class="eh-form-grid"><div><label>Access</label><select name="access_type"><option value="authenticated">Logged-in participants</option><option value="public">Public link</option><option value="course">Course participants</option><option value="cohort">Cohort participants</option><option value="selected">Selected participants</option></select></div><div><label>Course</label><select name="course_id"><option value="">Select course</option>@foreach($courses as $c)<option value="{{$c->id}}">{{$c->title}}</option>@endforeach</select></div><div><label>Cohort</label><select name="cohort_id"><option value="">Select cohort</option>@foreach($cohorts as $c)<option value="{{$c->id}}">{{$c->name}}</option>@endforeach</select></div></div></x-form-tab>
<x-form-tab name="options"><div class="eh-form-grid"><div><label>Opens</label><input type="datetime-local" name="opens_at"></div><div><label>Closes</label><input type="datetime-local" name="closes_at"></div><div><label><input type="checkbox" name="allow_draft" value="1" checked> Allow draft</label></div><div><label><input type="checkbox" name="anonymous_allowed" value="1"> Anonymous allowed</label></div><div><label><input type="checkbox" name="is_scored" value="1"> Scored survey (entry assessment)</label></div><div><label>Pass mark %</label><input type="number" name="pass_mark" min="0" max="100" step="0.5" placeholder="e.g. 50"></div></div></x-form-tab>
</x-form-tabs>
</div><div class="eh-modal-footer"><button class="btn btn-primary">Create & Build</button></div></form></div></div>
@endsection