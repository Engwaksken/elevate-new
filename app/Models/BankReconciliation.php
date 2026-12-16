<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** One bank account compared with its statement at a month end. */
class BankReconciliation extends Model
{
    protected $fillable = ['period', 'account_name', 'currency', 'opening_balance', 'receipts', 'bank_charges', 'deposits_in_transit', 'statement_balance', 'notes', 'status', 'snapshot', 'prepared_by', 'completed_by', 'completed_at'];

    protected $attributes = ['status' => 'draft', 'currency' => 'UGX'];

    protected $casts = ['opening_balance' => 'decimal:2', 'receipts' => 'decimal:2', 'bank_charges' => 'decimal:2', 'deposits_in_transit' => 'decimal:2', 'statement_balance' => 'decimal:2', 'snapshot' => 'array', 'completed_at' => 'datetime'];

    public function preparer(): BelongsTo { return $this->belongsTo(User::class, 'prepared_by'); }
    public function completer(): BelongsTo { return $this->belongsTo(User::class, 'completed_by'); }

    public function isCompleted(): bool { return $this->status === 'completed'; }
    public function monthStart(): Carbon { return Carbon::createFromFormat('!Y-m', $this->period); }
    public function periodLabel(): string { return $this->monthStart()->format('F Y'); }
}
