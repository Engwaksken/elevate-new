<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Certificate extends Model
{
    protected $fillable = [
        'course_id',
        'event_id',
        'user_id',
        'certificate_template_id',
        'certificate_number',
        'recipient_name',
        'issued_on',
        'period_start',
        'period_end',
        'pdf_path',
        'verification_token',
    ];

    protected $casts = [
        'issued_on' => 'date',
        'period_start' => 'date',
        'period_end' => 'date',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'certificate_template_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
