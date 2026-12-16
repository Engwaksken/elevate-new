<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PurchaseOrderItem extends Model
{
    protected $fillable=['purchase_order_id','purchase_request_item_id','item_name','specification','quantity','unit_price','line_total','is_asset'];
    protected $casts=['quantity'=>'decimal:2','unit_price'=>'decimal:2','line_total'=>'decimal:2','is_asset'=>'boolean'];
    public function receiptItems(){ return $this->hasMany(GoodsReceiptItem::class); }
    /** Quantity accepted so far, over all deliveries. */
    public function accepted(): float { return (float)$this->receiptItems->sum('quantity_accepted'); }
}
