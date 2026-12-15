<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $fillable=['name','category','registration_number','tin','contact_person','phone','email','address','bank_name','bank_account_name','bank_account_number_encrypted','status','performance_score','performance_notes','prequalified_at','prequalification_expires_on','prequalified_by','prequalification_notes'];
    protected $casts=['performance_score'=>'decimal:2','bank_account_number_encrypted'=>'encrypted','prequalified_at'=>'datetime','prequalification_expires_on'=>'date'];

    /** Pre-qualified suppliers: approved and not past their pre-qualification expiry. */
    public function scopePrequalified(Builder $query): Builder
    {
        return $query->where('status','approved')
            ->where(fn($q)=>$q->whereNull('prequalification_expires_on')->orWhereDate('prequalification_expires_on','>=',today()));
    }

    public function isPrequalified(): bool
    {
        return $this->status==='approved' && (! $this->prequalification_expires_on || ! $this->prequalification_expires_on->isPast() || $this->prequalification_expires_on->isToday());
    }

    public function prequalifier(){ return $this->belongsTo(User::class,'prequalified_by'); }
    public function quotations(){ return $this->hasMany(Quotation::class); }
}
