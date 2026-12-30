<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Event extends Model
{
    use SoftDeletes;

    protected $fillable=[
        'title','event_type','description','starts_at','ends_at','venue','district',
        'delivery_mode','meeting_url','capacity','registration_required','is_published',
        'cohort_id','course_id','programme_id','project_id','created_by','checkin_token','feedback_enabled',
        'certificate_enabled','certificate_requires_feedback','certificate_title',
        'certificate_signatory_name','certificate_signatory_title','certificate_signatory_user_id'
    ];

    protected $casts=[
        'starts_at'=>'datetime','ends_at'=>'datetime','registration_required'=>'boolean',
        'is_published'=>'boolean','feedback_enabled'=>'boolean','certificate_enabled'=>'boolean',
        'certificate_requires_feedback'=>'boolean',
    ];

    /** Every event has its own registration and check-in links (and QR codes). */
    protected static function booted(): void
    {
        static::creating(function (Event $event) {
            $event->checkin_token ??= (string) \Illuminate\Support\Str::uuid();
            $event->registration_token ??= (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function programme(){ return $this->belongsTo(Programme::class); }
    public function project(){ return $this->belongsTo(Project::class); }

    /** Fill in missing link tokens (events created before tokens were set automatically). */
    public function ensureLinkTokens(): void
    {
        if (! $this->checkin_token || ! $this->registration_token) {
            $this->forceFill([
                'checkin_token' => $this->checkin_token ?: (string) \Illuminate\Support\Str::uuid(),
                'registration_token' => $this->registration_token ?: (string) \Illuminate\Support\Str::uuid(),
            ])->saveQuietly();
        }
    }

    public function registrationUrl(): string
    {
        $this->ensureLinkTokens();

        return route('events.join', [$this, $this->registration_token]);
    }

    public function checkinUrl(): string
    {
        $this->ensureLinkTokens();

        return route('events.checkin', [$this, $this->checkin_token]);
    }

    /** Check-in opens 3 hours before the start and closes at the end of the event's last day. */
    public function checkinOpen(): bool
    {
        $opens = $this->starts_at->copy()->subHours(3);
        $closes = ($this->ends_at ?: $this->starts_at)->copy()->endOfDay();

        return now()->between($opens, $closes);
    }

    public function registrations(){ return $this->hasMany(EventRegistration::class); }
    public function attendanceRecords(){ return $this->hasMany(EventAttendanceRecord::class); }
    public function reminders(){ return $this->hasMany(EventReminder::class); }
    public function feedbackResponses(){ return $this->hasMany(EventFeedbackResponse::class); }
    public function certificates(){ return $this->hasMany(EventCertificate::class); }
    public function invitations(){ return $this->hasMany(EventInvitation::class); }
    public function cohort(){ return $this->belongsTo(Cohort::class); }
    public function course(){ return $this->belongsTo(Course::class); }
    public function creator(){ return $this->belongsTo(User::class,'created_by'); }
    /** Whose saved signature is printed on this event's certificates. */
    public function certificateSignatory(){ return $this->belongsTo(User::class,'certificate_signatory_user_id'); }

    /** Staff assigned to the event; they may upload its certificate template and send certificates. */
    public function staff(){ return $this->belongsToMany(User::class,'event_staff')->withPivot('assigned_by')->withTimestamps(); }

    public function certificateTemplates(){ return $this->hasMany(CertificateTemplate::class)->where('context_type','event'); }
}
