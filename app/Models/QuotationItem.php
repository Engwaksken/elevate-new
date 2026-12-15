<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class QuotationItem extends Model
{
    protected $fillable=['quotation_id','purchase_request_item_id','item_name','quantity','unit_price','line_total'];
    protected $casts=['quantity'=>'decimal:2','unit_price'=>'decimal:2','line_total'=>'decimal:2'];
}
