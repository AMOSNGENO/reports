<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Reporting operations · Tricom</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root{--ink:#182921;--muted:#718077;--green:#145b43;--green-dark:#0f4835;--mint:#eaf4ee;--line:#e3ebe5;--paper:#f4f7f4;--white:#fff;--amber:#fff4d9;--red:#fff0ec;--blue:#eef2ff}
        *{box-sizing:border-box}
        html{scroll-behavior:smooth}
        body{margin:0;background:var(--paper);color:var(--ink);font:14px/1.5 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
        a{color:var(--green)}
        .shell{max-width:1260px;margin:0 auto;padding:28px 28px 60px}
        .topbar{display:flex;justify-content:space-between;align-items:center;gap:20px;margin-bottom:26px}
        .brand{display:flex;align-items:center;gap:12px;color:var(--ink);text-decoration:none}
        .brand-mark{display:grid;place-items:center;width:42px;height:42px;padding:0;overflow:hidden;border-radius:0;background:transparent;border:0}.brand-mark img{width:100%;height:100%;object-fit:contain}
        .brand-name{font-size:14px;font-weight:750}.brand-caption{display:block;color:var(--muted);font-size:11px;font-weight:500}
        .actions,.top-actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
        .button,button{display:inline-flex;justify-content:center;align-items:center;gap:7px;border:0;border-radius:9px;background:var(--green);color:#fff;padding:10px 14px;font:inherit;font-size:12px;font-weight:700;text-decoration:none;cursor:pointer;transition:background .15s,transform .15s}
        .button:hover,button:hover{background:var(--green-dark);color:#fff}.button:active,button:active{transform:translateY(1px)}
        .button.secondary{background:#fff;color:var(--ink);border:1px solid var(--line)}.button.secondary:hover{background:var(--mint);color:var(--green)}
        .hero{display:flex;justify-content:space-between;align-items:center;gap:22px;padding:28px 30px;border-radius:18px;background:linear-gradient(120deg,#123e30,#1c6548);color:#fff;box-shadow:0 14px 34px #15332316}
        .eyebrow{margin:0 0 6px;color:#c5e0ce;text-transform:uppercase;letter-spacing:.12em;font-size:10px;font-weight:800}
        .hero h1{margin:0;font-size:30px;line-height:1.15;letter-spacing:-.8px}.hero p:last-child{margin:8px 0 0;color:#d7e8dc;font-size:13px}
        .hero-mark{display:grid;place-items:center;width:62px;height:62px;flex:0 0 62px;border:1px solid #ffffff30;border-radius:18px;background:#ffffff12;font-size:27px}
        .section-nav{position:sticky;top:0;z-index:5;display:flex;gap:7px;overflow-x:auto;margin:16px -4px 22px;padding:9px 4px;background:#f4f7f4ee;backdrop-filter:blur(10px)}
        .section-nav a{white-space:nowrap;padding:8px 12px;border:1px solid var(--line);border-radius:30px;background:#fff;color:#42554a;text-decoration:none;font-size:11px;font-weight:700}
        .section-nav a:hover{border-color:#b8d1c1;background:var(--mint);color:var(--green)}
        .flash{margin:0 0 16px;padding:12px 15px;border-radius:10px;font-size:13px}.success{background:#eaf6ed;color:#246044}.error{background:var(--red);color:#963f2a}
        .section{margin:0 0 24px;scroll-margin-top:78px}
        .section-heading{display:flex;align-items:flex-end;justify-content:space-between;gap:15px;margin:0 0 13px}
        .section-heading h2{margin:0;font-size:19px;letter-spacing:-.3px}.section-heading p{margin:3px 0 0;color:var(--muted);font-size:12px}
        .section-index{color:#95a39a;font-size:11px;font-weight:800;letter-spacing:.08em}
        .cards{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
        .card{min-width:0;padding:21px;background:var(--white);border:1px solid var(--line);border-radius:15px;box-shadow:0 5px 18px #14291b07}
        .card h3{margin:0;font-size:15px;letter-spacing:-.2px}.card-intro{margin:5px 0 16px;color:var(--muted);font-size:12px}
        .card-top{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
        .icon{display:grid;place-items:center;width:37px;height:37px;flex:0 0 37px;border-radius:11px;background:var(--mint);color:var(--green);font-size:17px}
        .pill{display:inline-flex;align-items:center;gap:6px;padding:5px 9px;border-radius:20px;background:var(--mint);color:#286146;font-size:10px;font-weight:750}
        .pill.warn{background:var(--amber);color:#785711}.pill.off{background:#f1f3f1;color:#637067}
        .dot{width:6px;height:6px;border-radius:50%;background:#34815b}
        .status-note{margin:0 0 14px;padding:10px 12px;border-radius:9px;background:#f4f7f5;color:#5d6f64;font-size:11px}
        .file-input{display:block;width:100%;margin:12px 0;padding:12px;border:1px dashed #c5d5ca;border-radius:10px;background:#fafcfb;color:#52645a;font:inherit;font-size:12px}
        .file-input:focus,.fields input:focus,.fields select:focus{outline:3px solid #145b4318;border-color:#6ca185}
        .fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
        .fields label{display:grid;gap:5px;color:#47594e;font-size:11px;font-weight:700}
        .fields input,.fields select{width:100%;min-height:39px;padding:8px 10px;border:1px solid #dbe4dd;border-radius:8px;background:#fff;color:var(--ink);font:inherit;font-size:12px}
        .fields .full{grid-column:1/-1}
        .card button{margin-top:13px}
        .table-card{padding:0;overflow:hidden}.table-head{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:18px 20px;border-bottom:1px solid var(--line)}
        .table-wrap{overflow:auto}table{width:100%;border-collapse:collapse;white-space:nowrap}
        th{padding:11px 13px;background:#f8faf8;color:#75837a;text-align:left;text-transform:uppercase;letter-spacing:.07em;font-size:9px}
        td{padding:11px 13px;border-top:1px solid #edf1ee;color:#33443a;font-size:11px;vertical-align:middle}
        tbody tr:hover{background:#fbfdfb}.table-input{min-width:110px;max-width:200px;padding:7px 8px;border:1px solid #dce5df;border-radius:7px;font:inherit;font-size:11px}
        .tag{display:inline-flex;padding:4px 8px;border-radius:20px;background:#f0f4f1;color:#55665b;font-size:10px;font-weight:700}
        .tag.error-tag{background:#fff0ec;color:#963f2a}.tag.good{background:#eaf6ed;color:#246044}
        .empty{padding:24px;text-align:center;color:var(--muted)}
        .section-anchor{display:block;position:relative;top:-75px;visibility:hidden}
        @media(max-width:780px){.shell{padding:18px 15px 40px}.topbar{align-items:flex-start;flex-direction:column}.hero{padding:23px}.hero h1{font-size:26px}.cards{grid-template-columns:1fr}.section-heading{align-items:flex-start;flex-direction:column}.fields{grid-template-columns:1fr}.fields .full{grid-column:auto}}
        @media(max-width:480px){.hero-mark{display:none}.hero{padding:20px}.card{padding:17px}.section-nav{margin-left:-15px;margin-right:-15px;padding-left:15px}.actions{width:100%}.top-actions .button{flex:1}}
    </style>
</head>
<body>
<main class="shell">
    <header class="topbar">
        <a class="brand" href="{{ route('dashboard') }}">
            <span class="brand-mark"><img src="{{ asset('images/tricom-logo.png') }}" alt=""></span>
            <span class="brand-name">Tricom Technologies<span class="brand-caption">Daily Sales Report System</span></span>
        </a>
        <nav class="top-actions" aria-label="Main navigation">
            <a class="button secondary" href="{{ route('dashboard') }}">Dashboard</a>
            <a class="button" href="{{ route('reports.workbook') }}">Download latest Excel</a>
        </nav>
    </header>

    <section class="hero">
        <div>
            <p class="eyebrow">Director workspace</p>
            <h1>Reporting operations</h1>
            <p>Import workbooks, check the reporting inbox, and manage branch submissions.</p>
        </div>
        <div class="hero-mark" aria-hidden="true">↗</div>
    </section>

    <nav class="section-nav" aria-label="Reporting sections">
        <a href="#imports">Import data</a>
        <a href="#mailbox">Email intake</a>
        <a href="#senders">Sender mappings</a>
        <a href="#exceptions">Open exceptions</a>
        <a href="#activity">Recent activity</a>
    </nav>

    @if(session('status'))<div class="flash success">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="flash error">{{ $errors->first() }}</div>@endif

    <section class="section" id="imports">
        <div class="section-heading">
            <div><h2>Import data</h2><p>Choose a starting workbook or upload a branch report directly.</p></div>
            <span class="section-index">01 / DATA</span>
        </div>
        <div class="cards">
            <article class="card">
                <div class="card-top"><div><h3>Existing DSR v2 workbook</h3><p class="card-intro">Use a previously generated or updated Excel as the starting data for future builds.</p></div><span class="icon" aria-hidden="true">▦</span></div>
                @if($workbookBaselineImported)
                    <p class="status-note">A starting workbook is active. Importing another workbook will replace it.</p>
                @else
                    <p class="status-note">The built-in template is currently the starting workbook.</p>
                @endif
                <form method="POST" action="{{ route('reporting.workbook-baseline.import') }}" enctype="multipart/form-data">
                    @csrf
                    <label class="fields">
                        <span class="full">Excel workbook · .xlsx · must include Sales, GP, and Analysis sheets</span>
                        <input class="file-input full" type="file" name="workbook" accept=".xlsx" required>
                    </label>
                    <button type="submit">Import and rebuild workbook</button>
                </form>
            </article>

            <article class="card">
                <div class="card-top"><div><h3>Branch report file</h3><p class="card-intro">Manually process a Daily Sales Return Excel or a Sage / inventory PDF.</p></div><span class="icon" aria-hidden="true">↑</span></div>
                <form method="POST" action="{{ route('reporting.upload') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="fields">
                        <label>Sender email<input name="sender_email" type="email" required placeholder="sender@example.com"></label>
                        <label>Email subject <span style="font-weight:400">(optional)</span><input name="subject" maxlength="998" placeholder="Can be left blank"></label>
                        <label>Report email date<input name="message_date" type="datetime-local" required></label>
                        <label>Report file<input name="attachment" type="file" accept=".xlsx,.xls,.pdf" required></label>
                    </div>
                    <button type="submit">Upload and process report</button>
                </form>
            </article>
        </div>
    </section>

    <section class="section" id="mailbox">
        <div class="section-heading">
            <div><h2>Email intake</h2><p>Check the dedicated reporting inbox and see its connection status.</p></div>
            <span class="section-index">02 / INBOX</span>
        </div>
        <article class="card">
            <div class="card-top">
                <div><h3>Branch reporting mailbox</h3><p class="card-intro">Emails are checked every minute when Laravel’s scheduler is running. Blank subjects are accepted.</p></div>
                <span class="pill {{ $inboxConfigured ? '' : 'warn' }}"><span class="dot"></span>{{ $inboxConfigured ? 'Mailbox configured' : 'Setup required' }}</span>
            </div>
            <div class="actions">
                <span class="status-note" style="margin:0"><strong>{{ $mailbox }}</strong></span>
                <form method="POST" action="{{ route('reporting.inbox.check') }}">
                    @csrf
                    <button type="submit" {{ $inboxConfigured ? '' : 'disabled' }}>{{ $inboxConfigured ? 'Check inbox now' : 'Configure IMAP first' }}</button>
                </form>
            </div>
            <p class="card-intro" style="margin:13px 0 0">Accepted attachments: Daily Sales Return Excel, Sage Sales Analysis PDF, and Inventory Valuation PDF.</p>
            @unless($inboxConfigured)<p class="status-note" style="margin:12px 0 0">Add IMAP_HOST, IMAP_USERNAME, and IMAP_PASSWORD to the server environment to enable mailbox polling.</p>@endunless
        </article>
    </section>

    <section class="section" id="senders">
        <div class="section-heading">
            <div><h2>Sender mappings</h2><p>Map branch email addresses so incoming reports can be matched and reminders delivered.</p></div>
            <span class="section-index">03 / STAFF</span>
        </div>
        <article class="card" style="margin-bottom:15px">
            <h3>Add a sender</h3>
            <p class="card-intro">The sender’s branch and the worksheet’s business unit leader are recorded separately.</p>
            <form method="POST" action="{{ route('reporting.staff.store') }}">
                @csrf
                <div class="fields">
                    <label>Name<input name="name" required maxlength="160"></label>
                    <label>Sender email<input name="email" type="email" required maxlength="254"></label>
                    <label>Branch<select name="branch_id"><option value="">No branch assigned</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }} ({{ $branch->code }})</option>@endforeach</select></label>
                    <label>Business unit leader<select name="is_business_unit_leader"><option value="0">No</option><option value="1">Yes</option></select></label>
                    <label>Expected daily email?<select name="expected_daily_submission"><option value="1">Yes</option><option value="0">No</option></select></label>
                    <label>Account status<select name="active"><option value="1">Active</option><option value="0">Inactive</option></select></label>
                </div>
                <button type="submit">Save sender mapping</button>
            </form>
        </article>
        <article class="card table-card">
            <div class="table-head"><div><h3>Staff and sender mappings</h3><p class="card-intro" style="margin:3px 0 0">{{ $staff->count() }} staff records</p></div></div>
            <div class="table-wrap"><table><thead><tr><th>Name</th><th>Email</th><th>Branch</th><th>BU leader</th><th>Expected</th><th>Active</th><th>Submissions</th><th></th></tr></thead><tbody>
                @forelse($staff as $person)
                    <tr>
                        <td><form id="staff-{{ $person->id }}" method="POST" action="{{ route('reporting.staff.update',$person) }}">@csrf @method('PUT')</form><input class="table-input" form="staff-{{ $person->id }}" name="name" value="{{ $person->name }}" required></td>
                        <td><input class="table-input" form="staff-{{ $person->id }}" name="email" type="email" value="{{ $person->email }}" required></td>
                        <td><select class="table-input" form="staff-{{ $person->id }}" name="branch_id"><option value="">—</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($person->branch_id===$branch->id)>{{ $branch->code }}</option>@endforeach</select></td>
                        <td><select class="table-input" form="staff-{{ $person->id }}" name="is_business_unit_leader"><option value="0" @selected(!$person->is_business_unit_leader)>No</option><option value="1" @selected($person->is_business_unit_leader)>Yes</option></select></td>
                        <td><select class="table-input" form="staff-{{ $person->id }}" name="expected_daily_submission"><option value="1" @selected($person->expected_daily_submission)>Yes</option><option value="0" @selected(!$person->expected_daily_submission)>No</option></select></td>
                        <td><select class="table-input" form="staff-{{ $person->id }}" name="active"><option value="1" @selected($person->active)>Active</option><option value="0" @selected(!$person->active)>Inactive</option></select></td>
                        <td>{{ $person->submissions_count }}</td><td><button form="staff-{{ $person->id }}" type="submit">Save</button></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty">No staff senders mapped yet.</td></tr>
                @endforelse
            </tbody></table></div>
        </article>
    </section>

    <section class="section" id="exceptions">
        <div class="section-heading">
            <div><h2>Open exceptions</h2><p>Review failed, unsupported, and questionable reports before resolving them.</p></div>
            <span class="section-index">04 / REVIEW</span>
        </div>
        <article class="card table-card"><div class="table-wrap"><table><thead><tr><th>Received</th><th>Sender</th><th>Stage</th><th>Attachment</th><th>Issue</th><th>Attempts</th><th>Actions</th></tr></thead><tbody>
            @forelse($openErrors as $error)
                <tr>
                    <td>{{ $error->created_at?->format('d M H:i') }}</td><td>{{ $error->submission?->sender_email ?? '—' }}</td><td><span class="tag error-tag">{{ $error->stage }}</span></td>
                    <td>{{ $error->attachment?->original_filename ?? '—' }}</td><td title="{{ $error->message }}">{{ \Illuminate\Support\Str::limit($error->message,100) }}</td><td>{{ $error->attempts }}</td>
                    <td><div class="actions">@if($error->email_attachment_id && $error->attachment)<a class="button secondary" href="{{ route('reporting.attachments.download',$error->attachment) }}">Original</a>@if(in_array($error->attachment->status,['queued','failed','unsupported'],true))<form method="POST" action="{{ route('reporting.attachments.retry',$error->attachment) }}">@csrf<button type="submit">Retry</button></form>@endif@endif<form method="POST" action="{{ route('reporting.errors.resolve',$error) }}">@csrf<button class="button secondary" type="submit">Resolve</button></form></div></td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No open exceptions. Reports are processing normally.</td></tr>
            @endforelse
        </tbody></table></div></article>
    </section>

    <section class="section" id="activity">
        <div class="section-heading">
            <div><h2>Recent inbox activity</h2><p>Latest {{ $submissions->count() }} messages and their processing status.</p></div>
            <span class="section-index">05 / ACTIVITY</span>
        </div>
        <article class="card table-card"><div class="table-wrap"><table><thead><tr><th>Received</th><th>Sender</th><th>Mapped to</th><th>Subject</th><th>Email status</th><th>Attachment</th><th>Type</th><th>Processing</th></tr></thead><tbody>
            @forelse($submissions as $submission)
                @forelse($submission->attachments as $attachment)
                    <tr><td>{{ $submission->message_date?->format('d M H:i') }}</td><td>{{ $submission->sender_email }}</td><td>{{ $submission->staff?->name ?? 'Unmapped' }}</td><td>{{ \Illuminate\Support\Str::limit($submission->subject ?: '(no subject)',48) }}</td><td><span class="tag">{{ $submission->status }}</span></td><td>{{ $attachment->original_filename }}</td><td>{{ $attachment->reportType?->name ?? 'Unknown' }}</td><td><span class="tag {{ $attachment->status === 'processed' ? 'good' : ($attachment->status === 'failed' ? 'error-tag' : '') }}">{{ $attachment->status }}</span></td></tr>
                @empty
                    <tr><td>{{ $submission->message_date?->format('d M H:i') }}</td><td>{{ $submission->sender_email }}</td><td>{{ $submission->staff?->name ?? 'Unmapped' }}</td><td>{{ \Illuminate\Support\Str::limit($submission->subject ?: '(no subject)',48) }}</td><td><span class="tag">{{ $submission->status }}</span></td><td colspan="3">No attachments</td></tr>
                @endforelse
            @empty
                <tr><td colspan="8" class="empty">No email history is available yet.</td></tr>
            @endforelse
        </tbody></table></div></article>
    </section>
</main>
</body>
</html>
