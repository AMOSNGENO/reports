<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class EmailSubmission extends Model { protected $guarded = []; protected function casts(): array { return ['recipients'=>'array','message_date'=>'datetime','processed_at'=>'datetime']; } public function staff(){ return $this->belongsTo(Staff::class); } public function attachments(){ return $this->hasMany(EmailAttachment::class); } public function errors(){ return $this->hasMany(ProcessingError::class); } }
