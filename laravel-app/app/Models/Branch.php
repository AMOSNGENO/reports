<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Branch extends Model { protected $guarded = []; protected function casts(): array { return ['aliases'=>'array','daily_target'=>'decimal:2','active'=>'boolean','expected_daily_submission'=>'boolean']; } public function staff(){ return $this->hasMany(Staff::class); } public function dailyReports(){ return $this->hasMany(DailySalesReport::class); } }
