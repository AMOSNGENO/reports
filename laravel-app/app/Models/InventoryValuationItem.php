<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InventoryValuationItem extends Model { protected $guarded = []; protected function casts(): array { return ['unit_cost'=>'decimal:4','quantity_on_hand'=>'decimal:3','inventory_value'=>'decimal:2']; } public function report(){ return $this->belongsTo(InventoryValuationReport::class,'inventory_valuation_report_id'); } }
