<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SageSalesReport extends Model { protected $guarded = []; protected function casts(): array { return ['date_from'=>'date','date_to'=>'date','total_quantity'=>'decimal:3','total_sales_amount'=>'decimal:2','total_cost'=>'decimal:2','total_profit'=>'decimal:2','profit_percent'=>'decimal:4','markup_percent'=>'decimal:4','reconciliation_difference'=>'decimal:2','raw_fields'=>'array']; } public function items(){ return $this->hasMany(SageSalesItem::class); } public function sourceAttachment(){ return $this->belongsTo(EmailAttachment::class,'source_attachment_id'); } }
