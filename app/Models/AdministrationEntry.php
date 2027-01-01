<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of an office administration register. The registers are described in config/administration.php. */
class AdministrationEntry extends Model
{
    use \App\Models\Concerns\HasMoreFiles;
    protected $guarded = ['id'];

    protected $casts = ['data' => 'array', 'entry_date' => 'date', 'due_date' => 'date', 'amount' => 'decimal:2', 'repeat_months' => 'integer', 'reminded_at' => 'datetime', 'renewed_at' => 'datetime'];

    public function building(): BelongsTo { return $this->belongsTo(self::class, 'building_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function responsible(): BelongsTo { return $this->belongsTo(User::class, 'responsible_user_id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }

    /** The register's description; an entry of a register that was taken out of the config stays readable. */
    public function definition(): array
    {
        return config("administration.registers.{$this->register}") ?? ['label' => $this->register, 'title' => 'Title', 'done' => [], 'statuses' => [$this->status], 'fields' => []];
    }

    public function isOpen(): bool { return ! in_array($this->status, $this->definition()['done'], true); }

    public function isOverdue(): bool { return $this->due_date !== null && $this->isOpen() && $this->due_date->lt(today()); }

    /** Entries that still need attention. Which statuses are finished differs by register. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where(function ($q) {
            foreach (config('administration.registers') as $key => $register) {
                $q->orWhere(fn ($r) => $r->where('register', $key)->whereNotIn('status', $register['done']));
            }
        });
    }

    /** [button, new status, field stamped], or null when there is no quick next step. */
    public function step(): ?array { return $this->definition()['steps'][$this->status] ?? null; }

    /** When a repeating entry is finished, the next one is scheduled, once. */
    public function renew(?User $by): ?self
    {
        if (! $this->repeat_months || ! $this->due_date || $this->renewed_at || $this->isOpen()) {
            return null;
        }
        $months = $this->repeat_months;
        $due = $this->due_date->copy()->addMonthsNoOverflow($months);
        while ($due->lt(today())) {
            $due = $this->due_date->copy()->addMonthsNoOverflow($months += $this->repeat_months);
        }
        $next = $this->replicate(['entry_date', 'amount', 'data', 'notes', 'file_path', 'file_name', 'reminded_at', 'renewed_at'])
            ->fill(['status' => $this->definition()['statuses'][0], 'due_date' => $due, 'created_by' => $by?->id]);
        $next->save();
        $this->update(['renewed_at' => now()]);

        return $next;
    }
}
