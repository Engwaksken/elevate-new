<?php

namespace App\Models;

use App\Models\Concerns\SelectableListValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** A general ledger code. Requisitions store the code as text in gl_code. */
class GlAccount extends Model
{
    use SelectableListValue;

    protected $fillable = ['code', 'name', 'category', 'description', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /** Requisitions hold the code, not the name, and keep it as issued, so nothing is renamed. */
    public static function textReferences(): array
    {
        return [];
    }

    public function usageCount(): int
    {
        return DB::table('finance_requisitions')->where('gl_code', $this->code)->count()
            + DB::table('budget_lines')->where('gl_code', $this->code)->count()
            + DB::table('payment_vouchers')->where('gl_code', $this->code)->count();
    }
}
