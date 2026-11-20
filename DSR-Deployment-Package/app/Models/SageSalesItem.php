<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SageSalesItem extends Model { protected $guarded = []; protected function casts(): array { return ['quantity_sold'=>'decimal:3','sales_amount'=>'decimal:2','cost'=>'decimal:2','profit'=>'decimal:2','profit_percent'=>'decimal:4','markup_percent'=>'decimal:4']; } public function report(){ return $this->belongsTo(SageSalesReport::class,'sage_sales_report_id'); } }
