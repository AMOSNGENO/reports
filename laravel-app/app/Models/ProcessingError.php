<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProcessingError extends Model { protected $guarded = []; protected function casts(): array { return ['attempts'=>'integer','last_attempt_at'=>'datetime','resolved_at'=>'datetime']; } public function submission(){ return $this->belongsTo(EmailSubmission::class,'email_submission_id'); } public function attachment(){ return $this->belongsTo(EmailAttachment::class,'email_attachment_id'); } }
