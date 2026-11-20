<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InventoryValuationReport extends Model { protected $guarded = []; protected function casts(): array { return ['report_date'=>'date','snapshot_at'=>'datetime','total_inventory_value'=>'decimal:2','item_value_sum'=>'decimal:2','raw_fields'=>'array']; } public function items(){ return $this->hasMany(InventoryValuationItem::class); } public function sourceAttachment(){ return $this->belongsTo(EmailAttachment::class,'source_attachment_id'); } }
