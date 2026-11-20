<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SalesTransaction extends Model { protected $guarded = []; protected function casts(): array { return ['quantity'=>'decimal:3','amount'=>'decimal:2','raw_fields'=>'array']; } public function report(){ return $this->belongsTo(DailySalesReport::class,'daily_sales_report_id'); } }
