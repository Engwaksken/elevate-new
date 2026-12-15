<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class GoodsReceipt extends Model
{
    protected $fillable=['receipt_number','purchase_order_id','received_date','received_by','delivery_note_reference','remarks','status'];
    protected $casts=['received_date'=>'date'];
    public function items(){ return $this->hasMany(GoodsReceiptItem::class); }
    public function receiver(){ return $this->belongsTo(User::class,'received_by'); }
    public function purchaseOrder(){ return $this->belongsTo(PurchaseOrder::class); }
}
