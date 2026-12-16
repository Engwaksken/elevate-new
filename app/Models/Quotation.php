<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Quotation extends Model
{
    /** Files one quotation can carry. */
    public const MAX_FILES=10;

    protected $fillable=['purchase_request_id','supplier_id','quotation_number','quotation_date','valid_until','subtotal','tax_amount','total_amount','currency','document_path','documents','status'];
    protected $casts=['quotation_date'=>'date','valid_until'=>'date','subtotal'=>'decimal:2','tax_amount'=>'decimal:2','total_amount'=>'decimal:2','documents'=>'array'];
    /** The supplier's files as [{path, name}], including the single file of older quotations. */
    public function files(): array
    {
        if($this->documents) return $this->documents;

        return $this->document_path ? [['path'=>$this->document_path,'name'=>'Quotation.'.pathinfo($this->document_path,PATHINFO_EXTENSION)]] : [];
    }
    public function supplier(){ return $this->belongsTo(Supplier::class); }
    public function items(){ return $this->hasMany(QuotationItem::class); }
    public function purchaseRequest(){ return $this->belongsTo(PurchaseRequest::class); }
}
