<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PurchaseOrder extends Model
{
    protected $fillable=['po_number','purchase_request_id','supplier_id','order_date','expected_delivery_date','subtotal','tax_amount','total_amount','currency','status','created_by','sent_at','sent_to','sent_by'];
    protected $casts=['order_date'=>'date','expected_delivery_date'=>'date','subtotal'=>'decimal:2','tax_amount'=>'decimal:2','total_amount'=>'decimal:2','sent_at'=>'datetime'];
    public const DELIVERY_LABELS=['awaiting'=>'Awaiting delivery','overdue'=>'Delivery overdue','partial'=>'Partly delivered','delivered'=>'Delivered','cancelled'=>'Cancelled'];
    public const PAYMENT_LABELS=['none'=>'No payment voucher','requested'=>'Voucher awaiting approval','approved'=>'Approved, not paid','part_paid'=>'Partly paid','paid'=>'Paid'];

    /** A key of DELIVERY_LABELS. */
    public function deliveryStatus(): string
    {
        return match(true){
            $this->status==='cancelled'=>'cancelled',
            in_array($this->status,['received','closed'],true)=>'delivered',
            $this->status==='partially_received'=>'partial',
            (bool)$this->expected_delivery_date?->lt(today())=>'overdue',
            default=>'awaiting',
        };
    }

    public function paidAmount(): float
    {
        return (float)$this->vouchers->where('status','paid')->sum('amount');
    }

    /** A key of PAYMENT_LABELS, from the order's payment vouchers. */
    public function paymentStatus(): string
    {
        $paid=$this->paidAmount();

        return match(true){
            $paid>0 && $paid>=(float)$this->total_amount-0.01=>'paid',
            $paid>0=>'part_paid',
            $this->vouchers->contains('status','approved')=>'approved',
            $this->vouchers->contains('status','draft')=>'requested',
            default=>'none',
        };
    }

    public function items(){ return $this->hasMany(PurchaseOrderItem::class); }
    public function supplier(){ return $this->belongsTo(Supplier::class); }
    public function purchaseRequest(){ return $this->belongsTo(PurchaseRequest::class); }
    public function receipts(){ return $this->hasMany(GoodsReceipt::class); }
    public function creator(){ return $this->belongsTo(User::class,'created_by'); }
    public function vouchers(){ return $this->hasMany(PaymentVoucher::class); }
}
