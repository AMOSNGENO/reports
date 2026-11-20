<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class EmailAttachment extends Model { protected $guarded = []; protected function casts(): array { return ['size_bytes'=>'integer','processed_at'=>'datetime','parser_metadata'=>'array']; } public function submission(){ return $this->belongsTo(EmailSubmission::class,'email_submission_id'); } public function reportType(){ return $this->belongsTo(ReportType::class); } public function errors(){ return $this->hasMany(ProcessingError::class); } }
