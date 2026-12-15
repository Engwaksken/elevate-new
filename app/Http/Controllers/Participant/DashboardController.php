<?php

namespace App\Http\Controllers\Participant;

use App\Http\Controllers\Controller;
use App\Models\CalendarEvent;
use App\Models\CourseApplication;
use App\Models\CourseCall;
use App\Models\Enrolment;
use App\Models\JobApplication;
use App\Models\MentorMatch;
use App\Models\Resume;
use App\Models\Survey;
use App\Models\SurveyResponse;
use App\Models\UserNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user=$request->user();

        // Mentors, employers and staff have their own home; send them there.
        // Staff landing here (e.g. from a /dashboard link on the public site)
        // would otherwise see the participant page without the admin sidebar.
        if($user->isStaff() && \Illuminate\Support\Facades\Route::has('admin.dashboard')){
            return redirect()->route('admin.dashboard');
        }
        if(in_array(\App\Support\RoleShell::roleFor($user),['mentor','employer'],true)){
            return redirect(\App\Support\RoleShell::homeUrl($user) ?? route('home'));
        }

        $enrolments=Enrolment::query()->active()
            ->with('course')
            ->where('user_id',$user->id)
            ->latest('updated_at')
            ->limit(4)
            ->get();

        $activeMentorship=MentorMatch::query()
            ->with([
                'mentor',
                'sessions'=>fn($query)=>$query
                    ->where('scheduled_at','>=',now())
                    ->orderBy('scheduled_at'),
            ])
            ->where('mentee_user_id',$user->id)
            ->whereIn('status',['pending','active','paused'])
            ->latest('updated_at')
            ->first();

        $jobApplications=JobApplication::query()
            ->with('job.employer')
            ->where('user_id',$user->id)
            ->latest('applied_at')
            ->limit(4)
            ->get();

        // Only events for everyone or for her own cohorts, as on the calendar page.
        $myCohortIds=Enrolment::active()->where('user_id',$user->id)->whereNotNull('cohort_id')->pluck('cohort_id');
        $upcomingEvents=CalendarEvent::query()
            ->where(function($query) use($user){
                $query->whereNull('responsible_user_id')
                    ->orWhere('responsible_user_id',$user->id);
            })
            ->where(fn ($q) => $q->whereNull('cohort_id')->orWhereIn('cohort_id',$myCohortIds))
            ->where(fn ($q) => $q->where('event_type','!=',\App\Models\CareerActionItem::CALENDAR_TYPE)->orWhere('responsible_user_id',$user->id))
            ->where('starts_at','>=',now())
            ->orderBy('starts_at')
            ->limit(5)
            ->get();

        $notifications=UserNotification::query()
            ->visibleToParticipant()
            ->where('user_id',$user->id)
            ->latest()
            ->limit(5)
            ->get();

        // Recent participant chats, so the dashboard offers a direct route into messaging.
        $conversations=\App\Models\ParticipantConversation::query()
            ->whereHas('members',fn($query)=>$query->where('users.id',$user->id))
            ->with(['members:id,name','latestMessage.sender:id,name'])
            ->withCount('messages')
            ->orderByDesc('updated_at')
            ->limit(4)
            ->get();

        $resumes=Resume::query()
            ->where('user_id',$user->id)
            ->latest()
            ->limit(4)
            ->get();

        $courseIds=Enrolment::active()->where('user_id',$user->id)->pluck('course_id');
        $cohortIds=Enrolment::active()->where('user_id',$user->id)
            ->whereNotNull('cohort_id')
            ->pluck('cohort_id');

        $openCourseCalls=CourseCall::query()
            ->with('course')
            ->where('status','published')
            ->where(fn($q)=>$q->whereNull('opens_at')->orWhere('opens_at','<=',now()))
            ->where(fn($q)=>$q->whereNull('closes_at')->orWhere('closes_at','>=',now()))
            ->latest()
            ->limit(4)
            ->get();

        $courseApplicationStatuses=CourseApplication::query()
            ->where('user_id',$user->id)
            ->whereIn('course_call_id',$openCourseCalls->pluck('id'))
            ->pluck('status','course_call_id');

        $assignedSurveys=Survey::query()
            ->where('status','published')
            ->where(fn($q)=>$q->whereNull('opens_at')->orWhere('opens_at','<=',now()))
            ->where(fn($q)=>$q->whereNull('closes_at')->orWhere('closes_at','>=',now()))
            ->where(function($q) use($user,$courseIds,$cohortIds){
                $q->where('access_type','authenticated')
                    ->orWhere(fn($x)=>$x->where('access_type','course')->whereIn('course_id',$courseIds))
                    ->orWhere(fn($x)=>$x->where('access_type','cohort')->whereIn('cohort_id',$cohortIds))
                    ->orWhere(fn($x)=>$x->where('access_type','selected')
                        ->whereHas('assignments',fn($a)=>$a->where('user_id',$user->id)));
            })
            ->latest()
            ->limit(4)
            ->get();

        $surveyStatuses=SurveyResponse::query()
            ->where('user_id',$user->id)
            ->whereIn('survey_id',$assignedSurveys->pluck('id'))
            ->get()
            ->groupBy('survey_id')
            ->map(fn($rows)=>$rows->contains(fn($r)=>$r->status==='submitted')
                ? 'submitted'
                : 'in_progress'
            );

        // AI Career Mentor card at the top of the dashboard: only when AI is on, with her next planned step.
        $aiMentorEnabled=(bool)\App\Models\AiIntegration::activeSystem()?->encrypted_api_key;
        $nextCareerStep=$aiMentorEnabled
            ? \App\Models\CareerActionItem::where('user_id',$user->id)->where('status',\App\Models\CareerActionItem::APPROVED)->orderBy('due_on')->first()
            : null;

        return view('dashboard',[
            'aiMentorEnabled'=>$aiMentorEnabled,
            'nextCareerStep'=>$nextCareerStep,
            'user'=>$user->load('profile'),
            'enrolments'=>$enrolments,
            'activeMentorship'=>$activeMentorship,
            'jobApplications'=>$jobApplications,
            'upcomingEvents'=>$upcomingEvents,
            'notifications'=>$notifications,
            'conversations'=>$conversations,
            'unreadNotifications'=>UserNotification::query()
                ->visibleToParticipant()
                ->where('user_id',$user->id)
                ->whereNull('read_at')
                ->count(),
            'resumes'=>$resumes,
            'resumeCount'=>Resume::query()
                ->where('user_id',$user->id)
                ->count(),
            'openCourseCalls'=>$openCourseCalls,
            'courseApplicationStatuses'=>$courseApplicationStatuses,
            'assignedSurveys'=>$assignedSurveys,
            'surveyStatuses'=>$surveyStatuses,
        ]);
    }
}
