<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProcurementEvaluationScore extends Model
{
    protected $fillable=['procurement_evaluator_id','quotation_id','procurement_evaluation_criterion_id','score','comment'];
    protected $casts=['score'=>'decimal:2'];
}
