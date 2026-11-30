<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

/**
 * A person registered for an event: a signed-in user (user_id) or a guest
 * without an account (guest_* details), who registered via the portal, the
 * shared registration link / QR code, an invitation, or as a walk-in at check-in.
 */
class EventRegistration extends Model{
 public const SOURCES=['portal'=>'Events page','link'=>'Registration link / QR','walk_in'=>'Walk-in at check-in','admin'=>'Added by staff'];

 protected $fillable=['event_id','user_id','status','registered_at','guest_name','guest_email','guest_phone','guest_organisation','source'];
 protected $casts=['registered_at'=>'datetime'];
 public function event(){return $this->belongsTo(Event::class);}
 public function user(){return $this->belongsTo(User::class);}
 public function attendance(){return $this->hasOne(EventAttendanceRecord::class);}

 public function isGuest(): bool { return $this->user_id === null; }
 public function displayName(): string { return $this->user?->name ?: ($this->guest_name ?: 'Guest'); }
 public function displayEmail(): ?string { return $this->user?->email ?: $this->guest_email; }
 public function displayPhone(): ?string { return $this->user?->phone ?: $this->guest_phone; }
 public function sourceLabel(): string { return self::SOURCES[$this->source] ?? 'Events page'; }
}
