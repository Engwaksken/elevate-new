<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What the organization aims to bring in during a year, per currency. */
class IncomeTarget extends Model
{
    protected $fillable = ['year', 'currency', 'amount', 'set_by'];

    protected $casts = ['year' => 'integer', 'amount' => 'decimal:2'];
}
