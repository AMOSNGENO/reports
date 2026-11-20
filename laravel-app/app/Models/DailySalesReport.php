<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class DailySalesReport extends Model { protected $guarded = []; protected function casts(): array { return ['report_date'=>'date','raw_fields'=>'array']; } public function branch(){ return $this->belongsTo(Branch::class); } public function sourceAttachment(){ return $this->belongsTo(EmailAttachment::class,'source_attachment_id'); } public function transactions(){ return $this->hasMany(SalesTransaction::class); } }
