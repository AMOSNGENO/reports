<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\DailySalesReport;
use App\Models\EmailAttachment;
use App\Models\EmailSubmission;
use App\Models\ProcessingError;
use App\Models\Staff;
use App\Services\Reports\AttachmentIngestionService;
use App\Services\Reports\DsrV2Workbook;
use App\Services\Reports\Parsing\DailySalesReturnParser;
use App\Services\Mail\ReportingInboxProcessor;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Artisan;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ReportingAdminController extends Controller
{
    public function uploadBranchSales(Request $request, AttachmentIngestionService $ingestion, DailySalesReturnParser $parser)
    {
        $user=$request->user();
        abort_if($user->isDirector(),403,'Use the director reporting console to upload company workbooks.');
        $data=$request->validate(['attachment'=>['required','file','max:25600','mimes:xlsx,xls']]);
        $branch=Branch::where('code',$user->branch)->where('active',true)->firstOrFail();
        $sender=mb_strtolower($user->email ?: 'manual-'.$user->id.'@upload.local.invalid');
        $staff=Staff::where('user_id',$user->id)->first();
        if(!$staff){
            $staff=Staff::firstOrCreate(['email'=>$sender],['name'=>$user->name,'branch_id'=>$branch->id,'user_id'=>$user->id,'active'=>true,'expected_daily_submission'=>true]);
            if($staff->user_id!==null&&(int)$staff->user_id!==(int)$user->id)abort(409,'This email address is already mapped to another staff account. Ask a director to correct the sender mapping.');
        }
        $staff->update(['user_id'=>$user->id,'branch_id'=>$branch->id,'active'=>true]);
        $file=$data['attachment'];$content=file_get_contents($file->getRealPath());
        $path='mail-attachments/'.now()->format('Y/m').'/'.Str::uuid().'.'.strtolower($file->getClientOriginalExtension());
        Storage::disk('local')->put($path,$content);
        $submission=EmailSubmission::create([
            'mailbox'=>config('imap.accounts.company_reporting.username'),'folder'=>'BRANCH_UPLOAD','sender_email'=>$sender,
            'staff_id'=>$staff->id,'subject'=>'Branch dashboard upload: '.$file->getClientOriginalName(),
            'message_date'=>now(config('dsr.timezone')),'body_excerpt'=>'Uploaded by '.$user->name.' from the '.$branch->code.' branch dashboard.',
            'status'=>'processing','attempt_count'=>1,
        ]);
        $attachment=EmailAttachment::create([
            'email_submission_id'=>$submission->id,'original_filename'=>mb_substr(\App\Support\MimeHeader::decode($file->getClientOriginalName()),0,255),
            'mime_type'=>$file->getMimeType(),'size_bytes'=>strlen($content),'sha256'=>hash('sha256',$content),
            'storage_path'=>$path,'status'=>'queued',
        ]);

        try{
            $parsed=$parser->parse($file->getRealPath());
            foreach($parsed as $record){
                if($record['branch']->id!==$branch->id)throw new \RuntimeException('This workbook contains a different branch. Upload only your own branch reports.');
                if($record['report_date']>now(config('dsr.timezone'))->toDateString())throw new \RuntimeException('The workbook contains a future report date.');
            }
            $ingestion->process($attachment,$parsed);
            $status=$attachment->fresh()->status;
            $submission->update(['status'=>in_array($status,['review','duplicate'],true)?'needs_review':($status==='processed'?'processed':'processed_with_errors'),'processed_at'=>now()]);
            Audit::record($user->id,'branch_sales_workbook.uploaded','email_attachment',$attachment->id,null,['branch'=>$branch->code,'filename'=>$attachment->original_filename,'status'=>$status]);
            $message=match($status){'review'=>'Workbook uploaded. Some figures need director review.','duplicate'=>'This workbook was already processed; no duplicate sales were added.',default=>'Sales workbook uploaded and processed.'};
            return redirect()->route('dashboard')->with('status',$message);
        }catch(Throwable $exception){
            $attachment->update(['status'=>'failed']);
            ProcessingError::create(['email_submission_id'=>$submission->id,'email_attachment_id'=>$attachment->id,'stage'=>'branch_upload','status'=>'open','error_class'=>class_basename($exception),'message'=>mb_substr($exception->getMessage(),0,60000),'attempts'=>1,'last_attempt_at'=>now()]);
            $submission->update(['status'=>'failed','last_error'=>mb_substr($exception->getMessage(),0,60000)]);
            return back()->withErrors(['attachment'=>'Upload was saved for review, but processing failed: '.$exception->getMessage()]);
        }
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->isDirector(), 403);
        $staff = Staff::with('branch')->withCount('submissions')->orderBy('name')->get();
        $branches = Branch::where('active',true)->orderBy('name')->get();
        $submissions = EmailSubmission::with(['staff.branch','attachments.reportType'])->latest('message_date')->limit(100)->get();
        $openErrors = ProcessingError::with(['submission','attachment'])->where('status','open')->latest()->limit(100)->get();
        $imap = config('imap.accounts.company_reporting', []);
        $mailbox = $imap['username'] ?? env('REPORTING_MAILBOX', 'auto@tricom.co.ke');
        $inboxConfigured = !empty($imap['host']) && !empty($imap['username']) && !empty($imap['password']);
        $workbookBaselineImported = Storage::disk('local')->exists('reports/source-baseline.xlsx');
        return view('reporting-admin', compact('staff','branches','submissions','openErrors','mailbox','inboxConfigured','workbookBaselineImported'));
    }

    public function importWorkbookBaseline(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isDirector(), 403);
        $data = $request->validate(['workbook' => ['required', 'file', 'max:51200', 'mimes:xlsx']]);

        try {
            $book = IOFactory::load($data['workbook']->getRealPath());
            $missingSheets = array_diff(['Sales', 'GP', 'Analysis'], $book->getSheetNames());
            $book->disconnectWorksheets();
            unset($book);
            if ($missingSheets) {
                return back()->withErrors(['workbook' => 'The workbook must contain Sales, GP, and Analysis sheets.']);
            }

            $disk = Storage::disk('local');
            $baselinePath = 'reports/source-baseline.xlsx';
            $previousBaseline = $disk->exists($baselinePath) ? $disk->get($baselinePath) : null;
            if (!$disk->put($baselinePath, file_get_contents($data['workbook']->getRealPath()))) {
                throw new \RuntimeException('The uploaded workbook could not be saved to private storage.');
            }
            try {
                if (Artisan::call('reports:build-workbook') !== 0) {
                    throw new \RuntimeException('The generated report could not be rebuilt.');
                }
            } catch (Throwable $exception) {
                if ($previousBaseline === null) $disk->delete($baselinePath);
                else $disk->put($baselinePath, $previousBaseline);
                throw new \RuntimeException('The workbook could not be rebuilt. The previous starting workbook has been restored.', 0, $exception);
            }
            Audit::record($user->id, 'workbook.baseline.imported', 'workbook_baseline', null, null, [
                'filename' => $data['workbook']->getClientOriginalName(),
                'size_bytes' => $data['workbook']->getSize(),
            ]);

            return back()->with('status', 'Workbook imported as the starting data and the latest Excel was rebuilt.');
        } catch (Throwable $exception) {
            report($exception);
            return back()->withErrors(['workbook' => 'The workbook could not be imported: '.$exception->getMessage()]);
        }
    }

    public function checkInbox(Request $request, ReportingInboxProcessor $processor)
    {
        abort_unless($request->user()->isDirector(), 403);

        try {
            $counts = $processor->run();
            Audit::record($request->user()->id, 'reporting.inbox.checked', 'reporting_inbox', null, null, $counts);
            return back()->with('status', sprintf(
                'Inbox checked: %d messages found, %d processed, %d needing review, %d failed.',
                $counts['seen'], $counts['processed'], $counts['review'], $counts['failed'],
            ));
        } catch (Throwable $exception) {
            return back()->withErrors(['inbox' => 'Inbox check failed: '.$exception->getMessage()]);
        }
    }

    public function saveStaff(Request $request, ?Staff $staff = null)
    {
        abort_unless($request->user()->isDirector(), 403);
        $data = $request->validate([
            'name'=>['required','string','max:160'], 'email'=>['required','email','max:254',Rule::unique('staff','email')->ignore($staff?->id)],
            'branch_id'=>['nullable','exists:branches,id'], 'is_business_unit_leader'=>['required','boolean'],
            'expected_daily_submission'=>['required','boolean'], 'active'=>['required','boolean'],
        ]);
        if ($staff) $staff->update($data); else $staff=Staff::create($data);
        $submissionIds=EmailSubmission::whereRaw('LOWER(sender_email) = ?', [mb_strtolower($staff->email)])->pluck('id');
        EmailSubmission::whereIn('id',$submissionIds)->update(['staff_id'=>$staff->id]);
        $attachmentIds=EmailAttachment::whereIn('email_submission_id',$submissionIds)->pluck('id');
        \App\Models\DailySalesReport::whereIn('source_attachment_id',$attachmentIds)->update(['staff_submitter_id'=>$staff->id]);
        Audit::record($request->user()->id, $staff->wasRecentlyCreated?'staff.created':'staff.updated','staff',$staff->id,null,['email'=>$staff->email,'branch_id'=>$staff->branch_id,'active'=>$staff->active]);
        return back()->with('status','Staff sender mapping saved.');
    }

    public function retry(Request $request, EmailAttachment $attachment, AttachmentIngestionService $ingestion)
    {
        abort_unless($request->user()->isDirector(),403);
        abort_unless(in_array($attachment->status,['queued','failed','unsupported'],true),422,'This attachment was already ingested; review or resolve its exception without reprocessing it.');
        $attachment->update(['status'=>'queued','processed_at'=>null]);
        try {
            $ingestion->process($attachment->fresh());
            $attachment->errors()->where('status','open')->update(['status'=>'resolved','resolved_by'=>$request->user()->id,'resolved_at'=>now()]);
            $submission=$attachment->submission;
            $hasFailures=$submission->attachments()->whereIn('status',['failed','unsupported'])->exists();
            $hasReview=$submission->attachments()->whereIn('status',['review','duplicate'])->exists();
            $hasOpenErrors=$submission->errors()->where('status','open')->exists();
            $submission->update(['status'=>$hasFailures?'failed':($hasReview||$hasOpenErrors?'needs_review':'processed'),'processed_at'=>$hasFailures?null:now(),'last_error'=>null]);
            $request->user()->isDirector() && Audit::record($request->user()->id,'attachment.retried','email_attachment',$attachment->id,null,['status'=>$attachment->fresh()->status]);
            return back()->with('status','Attachment retry finished: '.$attachment->fresh()->status.'.');
        } catch (Throwable $exception) {
            $attachment->update(['status'=>'failed']);
            ProcessingError::create(['email_submission_id'=>$attachment->email_submission_id,'email_attachment_id'=>$attachment->id,'stage'=>'manual_retry','status'=>'open','error_class'=>class_basename($exception),'message'=>mb_substr($exception->getMessage(),0,60000),'attempts'=>1,'last_attempt_at'=>now()]);
            return back()->withErrors(['retry'=>'Retry failed: '.$exception->getMessage()]);
        }
    }

    public function upload(Request $request, AttachmentIngestionService $ingestion)
    {
        abort_unless($request->user()->isDirector(),403);
        $data=$request->validate([
            'sender_email'=>['required','email','max:254'], 'subject'=>['nullable','string','max:998'],
            'message_date'=>['required','date'], 'attachment'=>['required','file','max:25600','mimes:xlsx,xls,pdf'],
        ]);
        $file=$data['attachment']; $content=file_get_contents($file->getRealPath());
        $path='mail-attachments/'.now()->format('Y/m').'/'.Str::uuid().'.'.strtolower($file->getClientOriginalExtension());
        Storage::disk('local')->put($path,$content);
        $sender=mb_strtolower($data['sender_email']);
        $staff=Staff::whereRaw('LOWER(email) = ?',[$sender])->where('active',true)->first();
        $submission=EmailSubmission::create([
            'mailbox'=>config('imap.accounts.company_reporting.username'),'folder'=>'MANUAL_UPLOAD','sender_email'=>$sender,
            'staff_id'=>$staff?->id,'subject'=>$data['subject']??'Manual report upload','message_date'=>$data['message_date'],
            'body_excerpt'=>'Manually uploaded by director '.$request->user()->name,'status'=>'processing','attempt_count'=>1,
        ]);
        $attachment=EmailAttachment::create([
            'email_submission_id'=>$submission->id,'original_filename'=>mb_substr(\App\Support\MimeHeader::decode($file->getClientOriginalName()),0,255),
            'mime_type'=>$file->getMimeType(),'size_bytes'=>strlen($content),'sha256'=>hash('sha256',$content),
            'storage_path'=>$path,'status'=>'queued',
        ]);
        if (!$staff) {
            ProcessingError::create(['email_submission_id'=>$submission->id,'email_attachment_id'=>$attachment->id,'stage'=>'sender_mapping','status'=>'open','error_class'=>'UnmappedSender','message'=>"Sender email '{$sender}' is not mapped to active staff.",'attempts'=>1,'last_attempt_at'=>now()]);
        }
        try {
            $ingestion->process($attachment);
            $status=$attachment->fresh()->status;
            $submission->update(['status'=>!$staff||$status==='review'?'needs_review':(in_array($status,['processed'],true)?'processed':'processed_with_errors'),'processed_at'=>now()]);
            Audit::record($request->user()->id,'attachment.manually_uploaded','email_attachment',$attachment->id,null,['filename'=>$attachment->original_filename,'status'=>$status]);
            return back()->with('status','Uploaded report processed: '.$status.'.');
        } catch (Throwable $exception) {
            $attachment->update(['status'=>'failed']);
            ProcessingError::create(['email_submission_id'=>$submission->id,'email_attachment_id'=>$attachment->id,'stage'=>'manual_upload','status'=>'open','error_class'=>class_basename($exception),'message'=>mb_substr($exception->getMessage(),0,60000),'attempts'=>1,'last_attempt_at'=>now()]);
            $submission->update(['status'=>'failed','last_error'=>mb_substr($exception->getMessage(),0,60000)]);
            return back()->withErrors(['upload'=>'Report saved to exceptions for review: '.$exception->getMessage()]);
        }
    }

    public function resolve(Request $request, ProcessingError $error)
    {
        abort_unless($request->user()->isDirector(),403);
        $error->update(['status'=>'resolved','resolved_by'=>$request->user()->id,'resolved_at'=>now()]);
        Audit::record($request->user()->id,'processing_error.resolved','processing_error',$error->id,null,['status'=>'resolved']);
        return back()->with('status','Exception marked as resolved.');
    }

    public function downloadAttachment(Request $request, EmailAttachment $attachment)
    {
        abort_unless($request->user()->isDirector(),403);
        abort_unless(Storage::disk('local')->exists($attachment->storage_path),404);
        Audit::record($request->user()->id,'attachment.downloaded','email_attachment',$attachment->id);
        return Storage::disk('local')->download($attachment->storage_path,$attachment->original_filename);
    }

    public function workbook(Request $request, DsrV2Workbook $generator)
    {
        abort_unless($request->user()->isDirector(),403);
        $user=$request->user();
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today'],
        ]);
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;
        if (($from === null) !== ($to === null)) {
            return back()->withErrors(['from' => 'Choose both a From date and a To date for the Excel report.']);
        }
        if ($from !== null) {
            $workbook = $generator->generate($from, $to);
            $downloadName = 'DSR_'.$from.'_to_'.$to.'.xlsx';
            Audit::record($user->id,'workbook.downloaded','report_export',null,null,['template'=>'dsr_v2','from'=>$from,'to'=>$to]);
            return response()->streamDownload(function () use ($generator, $workbook): void {
                $generator->write($workbook, 'php://output');
                $workbook->disconnectWorksheets();
            }, $downloadName, ['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }
        $cachedPath='reports/consolidated.xlsx';
        $downloadName=now(config('dsr.timezone'))->subDay()->format('dmy').' DSR.xlsx';
        Artisan::call('reports:build-workbook');
        Audit::record($user->id,'workbook.downloaded','report_export',null,null,['template'=>'dsr_v2','cached'=>false]);
        return Storage::disk('local')->download($cachedPath,$downloadName,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
