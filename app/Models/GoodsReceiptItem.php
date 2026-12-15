<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class GoodsReceiptItem extends Model
{
    protected $fillable=['goods_receipt_id','purchase_order_item_id','quantity_received','quantity_accepted','quantity_rejected','condition_notes'];
    protected $casts=['quantity_received'=>'decimal:2','quantity_accepted'=>'decimal:2','quantity_rejected'=>'decimal:2'];
    public function orderItem(){ return $this->belongsTo(PurchaseOrderItem::class,'purchase_order_item_id'); }
}
