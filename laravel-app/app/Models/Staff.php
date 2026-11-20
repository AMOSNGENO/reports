<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Staff extends Model { protected $guarded = []; protected function casts(): array { return ['active'=>'boolean','is_business_unit_leader'=>'boolean','expected_daily_submission'=>'boolean']; } public function branch(){ return $this->belongsTo(Branch::class); } public function user(){ return $this->belongsTo(User::class); } public function submissions(){ return $this->hasMany(EmailSubmission::class); } }
