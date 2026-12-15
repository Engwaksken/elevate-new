<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProcurementEvaluationCriterion extends Model
{
    protected $table='procurement_evaluation_criteria';
    protected $fillable=['procurement_evaluation_id','name','description','weight','position'];
    protected $casts=['weight'=>'decimal:2'];
}
