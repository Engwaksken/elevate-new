<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class FinanceRequisitionItem extends Model
{
    protected $fillable=['finance_requisition_id','description','quantity','unit_cost','amount'];
    protected $casts=['quantity'=>'decimal:2','unit_cost'=>'decimal:2','amount'=>'decimal:2'];
}
