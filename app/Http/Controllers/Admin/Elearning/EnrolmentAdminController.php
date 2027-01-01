<?php
namespace App\Http\Controllers\Admin\Elearning;

use App\Http\Controllers\Admin\Concerns\BulkDeletesRecords;
use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\User;
use App\Services\EnrolmentService;
use App\Support\BranchScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EnrolmentAdminController extends Controller
{
    use ExportsTables;
    use BulkDeletesRecords;

    /** Matches the enrolments.status column. */
    private const STATUSES=['enrolled','in_progress','completed','withdrawn','failed'];

    protected function bulkDeleteModel(): string
    {
        return Enrolment::class;
    }

    /** Program Officers can only delete enrolments at their own branches. */
    protected function bulkDeleteExcludedIds(array $ids): array
    {
        $viewer=auth()->user();
        if(!BranchScope::isLimited($viewer)) return [];

        $allowed=BranchScope::scopeEnrolments(Enrolment::query()->whereKey($ids),$viewer)->pluck('id')->map(fn($id)=>(int)$id)->all();

        return array_values(array_diff(array_map('intval',$ids),$allowed));
    }

    public function index(Request $request)
    {
        $viewer=$request->user();
        // Program Officers see the enrolments of participants at their branches.
        $query=BranchScope::scopeEnrolments(Enrolment::with(['course','user','cohort'])->orderBy(User::select('name')->whereColumn('users.id','enrolments.user_id')->limit(1))->latest()->latest('id'),$viewer);
        $scoped=fn()=>BranchScope::scopeEnrolments(Enrolment::query(),$viewer);

        if($search=trim((string)$request->get('search'))){
            $query->where(fn ($q) => $q->where('enrolment_code', 'like', "%{$search}%")
                ->orWhereHas('user',fn($user)=>$user->where('name','like',"%{$search}%")
                    ->orWhere('participant_code','like',"%{$search}%")
                    ->orWhere('email','like',"%{$search}%")));
        }

        if($courseId=$request->get('course_id')) $query->where('course_id',$courseId);
        if($cohortId=$request->get('cohort_id')) $query->where('cohort_id',$cohortId);
        if($status=$request->get('status')) $query->where('status',$status);

        if($format=$this->exportFormat($request)){
            $no=0;

            return $this->exportTable($format,'Enrolments',$query,[
                'No.'=>function() use(&$no){ return ++$no; },
                'Learner'=>'user.name',
                'Email'=>'user.email',
                'Participant code'=>'user.participant_code',
                'Enrolment code'=>'enrolment_code',
                'Course'=>'course.title',
                'Cohort'=>'cohort.name',
                'Status'=>'status',
                'Progress (%)'=>'progress_percent',
                'Enrolled'=>'enrolled_at',
                'Completed'=>'completed_at',
            ],null,['course_id'=>'Course','cohort_id'=>'Cohort']);
        }

        return view('admin.elearning.enrolments.index',[
            'enrolments'=>$query->paginate(25)->withQueryString(),
            'courses'=>Course::orderBy('title')->get(),
            'cohorts'=>BranchScope::scopeCohorts(Cohort::query(),$viewer)->orderBy('name')->get(),
            'learners'=>BranchScope::scopeUsers(User::where('user_type','participant'),$viewer)->orderBy('name')->get(),
            'stats'=>[
                'total'=>$scoped()->count(),
                'active'=>$scoped()->whereIn('status',['enrolled','active','in_progress'])->count(),
                'completed'=>$scoped()->where('status','completed')->count(),
                'withdrawn'=>$scoped()->whereIn('status',['withdrawn','cancelled'])->count(),
            ],
        ]);
    }

    public function store(Request $request, EnrolmentService $enrolments)
    {
        $data=$request->validate([
            'course_id'=>['required','exists:courses,id'],
            'user_id'=>['required','exists:users,id'],
            'cohort_id'=>['nullable','exists:cohorts,id'],
            'status'=>['nullable','in:'.implode(',',self::STATUSES)],
        ]);

        $cohortId=isset($data['cohort_id']) ? (int)$data['cohort_id'] : null;
        $this->authoriseTarget($request,User::findOrFail($data['user_id']),$cohortId);
        $status=$data['status'] ?? 'enrolled';
        $existing=Enrolment::where('course_id',$data['course_id'])->where('user_id',$data['user_id'])->first();

        if($existing){
            // Moving an existing enrolment must still respect one course per cohort.
            if(!in_array($status,EnrolmentService::INACTIVE_STATUSES,true)){
                $enrolments->assertCanEnrol((int)$data['user_id'],(int)$data['course_id'],$cohortId,$existing->id);
            }
            $existing->update(['cohort_id'=>$cohortId,'status'=>$status,'enrolled_at'=>now()]);

            // Re-saving an existing enrolment can happen when admins assign a
            // course that was previously created without its compulsory links.
            // Keep the automatic enrolment cascade in sync in this path too.
            if(!in_array($status,EnrolmentService::INACTIVE_STATUSES,true)){
                $enrolments->enrolCompulsory($existing->user, $existing->course, $cohortId);
            }

            return back()->with('success','Learner enrolment saved.');
        }

        // The service enforces one course per cohort and adds compulsory courses.
        $enrolments->enrol(
            User::findOrFail($data['user_id']),
            Course::findOrFail($data['course_id']),
            ['cohort_id'=>$cohortId,'status'=>$status,'enrolled_at'=>now()]
        );

        return back()->with('success','Learner enrolment saved. Any compulsory courses were added automatically.');
    }

    public function update(Request $request,Enrolment $enrolment,EnrolmentService $enrolments)
    {
        $data=$request->validate([
            'course_id'=>['nullable','exists:courses,id'],
            'cohort_id'=>['nullable','exists:cohorts,id'],
            'status'=>['required','in:'.implode(',',self::STATUSES)],
        ]);

        $cohortId=isset($data['cohort_id']) ? (int)$data['cohort_id'] : null;
        $this->authoriseEnrolment($request,$enrolment);
        $this->authoriseTarget($request,$enrolment->user,$cohortId);
        $courseId=(int)($data['course_id'] ?? $enrolment->course_id);

        if($courseId!==(int)$enrolment->course_id){
            return $this->reassign($enrolment,Course::findOrFail($courseId),$cohortId,$data['status'],$enrolments);
        }

        if(!in_array($data['status'],EnrolmentService::INACTIVE_STATUSES,true)){
            $enrolments->assertCanEnrol($enrolment->user_id,$enrolment->course_id,$cohortId,$enrolment->id,'cohort_id');
        }

        $enrolment->update(['cohort_id'=>$cohortId,'status'=>$data['status']]);

        if(!in_array($data['status'],EnrolmentService::INACTIVE_STATUSES,true)){
            $enrolments->enrolCompulsory($enrolment->user, $enrolment->course, $cohortId);
        }

        return back()->with('success','Enrolment updated.');
    }

    /**
     * Move a participant to another course. Enrolment codes include the course,
     * so the old enrolment is kept as withdrawn (history and progress stay) and
     * the participant is enrolled in the new course, with its compulsory courses.
     */
    private function reassign(Enrolment $enrolment,Course $course,?int $cohortId,string $status,EnrolmentService $enrolments)
    {
        $from=$enrolment->course?->title ?? 'the previous course';

        if(!in_array($status,EnrolmentService::INACTIVE_STATUSES,true)){
            $enrolments->assertCanEnrol($enrolment->user_id,$course->id,$cohortId,$enrolment->id,'course_id');
        }

        DB::transaction(function() use($enrolment,$course,$cohortId,$status,$enrolments){
            $enrolment->update(['status'=>'withdrawn']);

            $existing=Enrolment::where('course_id',$course->id)->where('user_id',$enrolment->user_id)->first();

            if($existing){
                // An earlier enrolment in the target course is reopened rather than duplicated.
                $existing->update(['cohort_id'=>$cohortId,'status'=>$status,'enrolled_at'=>now()]);
                $enrolments->enrolCompulsory($existing->user,$course,$cohortId);
            }else{
                $enrolments->enrol($enrolment->user,$course,['cohort_id'=>$cohortId,'status'=>$status,'enrolled_at'=>now()]);
            }
        });

        return back()->with('success',"Participant moved from \"{$from}\" to \"{$course->title}\". The previous enrolment is kept as withdrawn.");
    }

    public function destroy(Request $request,Enrolment $enrolment)
    {
        $this->authoriseEnrolment($request,$enrolment);
        $enrolment->delete();

        return back()->with('success','Enrolment removed.');
    }

    /** Program Officers change enrolments of participants at their branches only. */
    private function authoriseEnrolment(Request $request,Enrolment $enrolment): void
    {
        abort_unless(
            BranchScope::scopeEnrolments(Enrolment::query()->whereKey($enrolment->getKey()),$request->user())->exists(),
            403,'This enrolment is not at a branch assigned to you.'
        );
    }

    private function authoriseTarget(Request $request,?User $learner,?int $cohortId): void
    {
        $viewer=$request->user();
        abort_unless($learner && BranchScope::coversUser($viewer,$learner),403,'This participant is not at a branch assigned to you.');
        abort_unless(BranchScope::coversCohort($viewer,$cohortId),403,'That cohort does not run at a branch assigned to you.');
    }
}
