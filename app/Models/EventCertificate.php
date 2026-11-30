<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventCertificate extends Model
{
    public const EMAIL_SENT = 'sent';
    public const EMAIL_FAILED = 'failed';
    public const EMAIL_NO_ADDRESS = 'no_email';

    protected $fillable=[
        'event_id','user_id','event_attendance_record_id','certificate_code','issued_at','issued_by',
        'sent_at','sent_by','send_count','email_status','email_error',
        'download_count','first_downloaded_at','last_downloaded_at',
    ];

    protected $casts=[
        'issued_at'=>'datetime','sent_at'=>'datetime',
        'first_downloaded_at'=>'datetime','last_downloaded_at'=>'datetime',
        'send_count'=>'integer','download_count'=>'integer',
    ];

    public function event(){ return $this->belongsTo(Event::class)->withTrashed(); }
    public function user(){ return $this->belongsTo(User::class); }
    public function attendance(){ return $this->belongsTo(EventAttendanceRecord::class,'event_attendance_record_id'); }
    public function issuer(){ return $this->belongsTo(User::class,'issued_by'); }
    public function sender(){ return $this->belongsTo(User::class,'sent_by'); }
}
