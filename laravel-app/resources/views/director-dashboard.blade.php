<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Daily Sales Overview · Tricom Technologies</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root{--ink:#183126;--muted:#66786d;--green:#145b43;--green-dark:#0f4835;--line:#e2eae4;--paper:#f5f8f5;--mint:#eaf4ee;--white:#fff;--amber:#fff5df;--red:#fff0ed;--blue:#eef2ff}
        *{box-sizing:border-box}
        body{margin:0;background:var(--paper);color:var(--ink);font:15px/1.5 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}
        a{color:inherit}
        .shell{width:min(1120px,100%);margin:0 auto;padding:24px 28px 64px}
        .topbar{display:flex;align-items:center;justify-content:space-between;gap:20px;padding-bottom:23px;border-bottom:1px solid var(--line)}
        .brand{display:flex;align-items:center;gap:12px;color:var(--ink);font-weight:750;text-decoration:none}
        .brand-logo{width:43px;height:43px;object-fit:contain}
        .brand-name{font-size:15px;line-height:1.2}.brand-caption{display:block;margin-top:4px;color:var(--muted);font-size:11px;font-weight:500}
        .top-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.user-name{margin-right:5px;color:var(--muted);font-size:13px}
        .button{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:40px;padding:9px 14px;border:1px solid transparent;border-radius:10px;background:var(--green);color:#fff;text-decoration:none;font:inherit;font-size:12px;font-weight:750;cursor:pointer;transition:background .15s,border-color .15s,transform .15s}
        .button:hover{background:var(--green-dark);color:#fff}.button:focus-visible{outline:3px solid #2f896344;outline-offset:2px}
        .button.secondary{background:#fff;color:var(--green);border-color:#d7e3da}.button.secondary:hover{background:var(--mint);border-color:#bcd3c3;color:var(--green-dark)}
        .logout{margin:0}.logout button{min-height:40px;padding:8px 5px;border:0;background:transparent;color:var(--muted);font:inherit;font-size:12px;font-weight:650;cursor:pointer}.logout button:hover{color:var(--ink)}
        .intro{position:relative;isolation:isolate;display:flex;align-items:flex-end;justify-content:space-between;gap:24px;overflow:hidden;margin:27px 0 22px;padding:34px 36px;border:1px solid #17583f;border-radius:22px;background:linear-gradient(118deg,#123c2e 0%,#145b43 58%,#267153 100%);box-shadow:0 16px 36px #123c2e20}
        .intro:after{position:absolute;z-index:-1;right:-55px;bottom:-170px;width:360px;height:360px;border:1px solid #ffffff18;border-radius:50%;box-shadow:0 0 0 35px #ffffff08,0 0 0 75px #ffffff06;content:""}
        .eyebrow{margin:0 0 8px;color:#bfe0ca;text-transform:uppercase;letter-spacing:.14em;font-size:10px;font-weight:800}
        h1,h2,h3,p{margin-top:0}.intro h1{margin:0;color:#fff;font-size:clamp(28px,4vw,38px);line-height:1.12;letter-spacing:-1.3px}.intro-copy{max-width:560px;margin:10px 0 0;color:#e0eee5;font-size:14px}
        .date-chip{display:flex;align-items:center;gap:9px;padding:9px 13px;border:1px solid #ffffff38;border-radius:12px;background:#ffffff14;color:#fff;font-size:12px;font-weight:700;white-space:nowrap;backdrop-filter:blur(8px)}.date-icon{display:grid;place-items:center;width:27px;height:27px;border-radius:8px;background:#ffffff1a;color:#fff}
        .quick-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:6px 0 26px}
        .quick-card{display:flex;align-items:flex-start;gap:15px;min-width:0;padding:21px;background:var(--white);border:1px solid var(--line);border-radius:15px;box-shadow:0 5px 18px #14291b06;transition:transform .16s,box-shadow .16s,border-color .16s}.quick-card:hover{transform:translateY(-2px);border-color:#cbdcd0;box-shadow:0 12px 26px #14291b0c}
        .quick-icon{display:grid;place-items:center;width:42px;height:42px;flex:0 0 42px;border-radius:12px;background:var(--mint);color:var(--green);font-size:18px;font-weight:800}
        .quick-body{flex:1;min-width:0}.quick-card h2{margin:0;font-size:15px;letter-spacing:-.2px}.quick-card p{margin:5px 0 13px;color:var(--muted);font-size:12px}.quick-card .button{min-height:36px;padding:7px 11px;font-size:11px}
        .range-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px;margin-top:12px}.range-form label{display:grid;gap:4px;color:var(--muted);font-size:10px;font-weight:700}.range-form input{width:100%;min-width:0;height:36px;padding:6px 8px;border:1px solid var(--line);border-radius:8px;background:#fff;color:var(--ink);font:inherit;font-size:11px}.range-form button{grid-column:1/-1;justify-self:start}
        .updated{margin:10px 0 0!important;font-size:11px!important;color:#78877d!important}
        .panel{margin:0 0 22px;padding:22px;background:var(--white);border:1px solid var(--line);border-radius:15px;box-shadow:0 5px 18px #14291b06}
        .panel-head{display:flex;align-items:flex-start;justify-content:space-between;gap:15px;margin-bottom:15px}.panel-head h2{margin:0;font-size:18px;letter-spacing:-.3px}.panel-head p{margin:4px 0 0;color:var(--muted);font-size:12px}
        .coverage{display:flex;align-items:center;gap:10px;color:#52665a;font-size:11px;font-weight:750;white-space:nowrap}.coverage strong{color:var(--green);font-size:13px}.progress{height:6px;overflow:hidden;margin:0 0 16px;border-radius:20px;background:#edf2ee}.progress span{display:block;height:100%;border-radius:inherit;background:#29916a}
        .calendar-panel{margin:0 0 22px;background:#fff;border:1px solid var(--line);border-radius:15px;box-shadow:0 5px 18px #14291b06}.calendar-toggle{display:flex;align-items:center;justify-content:space-between;gap:15px;padding:16px 19px;cursor:pointer;list-style:none}.calendar-toggle::-webkit-details-marker{display:none}.calendar-toggle:focus-visible{outline:3px solid #145b4333;outline-offset:3px;border-radius:12px}.calendar-toggle-copy{display:grid;gap:3px}.calendar-toggle-copy strong{font-size:14px}.calendar-toggle-copy span{color:var(--muted);font-size:11px}.calendar-toggle-action{display:flex;align-items:center;gap:12px;color:var(--green);font-size:12px;font-weight:750}.calendar-toggle-action .calendar-month-label{color:var(--muted);font-weight:600}.calendar-action-hide{display:none}.calendar-panel[open] .calendar-action-open{display:none}.calendar-panel[open] .calendar-action-hide{display:inline}.calendar-chevron{display:grid;width:28px;height:28px;place-items:center;border:1px solid var(--line);border-radius:8px;font-size:17px;transition:transform .15s}.calendar-panel[open] .calendar-chevron{transform:rotate(180deg)}.calendar-content{padding:0 19px 19px}.calendar-content .panel-head{padding-top:16px;border-top:1px solid #edf1ed}.calendar-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:7px}.calendar-weekday{text-align:center;padding:5px;color:var(--muted);font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.06em}.calendar-day{display:flex;min-height:78px;flex-direction:column;align-items:flex-start;gap:6px;padding:10px;border:1px solid #e8eee9;border-radius:10px;background:#fff;color:var(--ink);text-decoration:none;transition:border-color .15s,background .15s}.calendar-day:hover{border-color:#92bba1;background:#f6fbf7}.calendar-day.selected{border-color:var(--green);box-shadow:inset 0 0 0 1px var(--green);background:#f2f8f3}.calendar-day.muted-day{background:#f8faf8;color:#a3ada5}.calendar-day.future{opacity:.55;pointer-events:none}.calendar-day-number{font-size:13px;font-weight:800}.calendar-day-count{color:var(--muted);font-size:10px}.calendar-day.has-reports .calendar-day-count{color:var(--green);font-weight:750}.calendar-nav{display:flex;align-items:center;gap:8px}.calendar-nav a{display:grid;width:34px;height:34px;place-items:center;border:1px solid var(--line);border-radius:9px;color:var(--green);text-decoration:none;font-size:18px}.calendar-nav a:hover{background:var(--mint)}
        .table-wrap{overflow-x:auto;border:1px solid #edf1ed;border-radius:11px}table{width:100%;border-collapse:collapse;white-space:nowrap}th{padding:11px 13px;background:#f8faf8;color:#718077;text-align:left;text-transform:uppercase;letter-spacing:.07em;font-size:9px;font-weight:800}td{padding:11px 13px;border-top:1px solid #edf1ed;color:#34463b;font-size:12px}tbody tr:hover{background:#fbfdfb}.branch-code{font-weight:800;color:var(--ink)}
        .status{display:inline-flex;align-items:center;gap:7px;padding:5px 9px;border-radius:30px;font-size:10px;font-weight:750}.status:before{width:6px;height:6px;border-radius:50%;background:currentColor;content:""}.received{background:#eaf6ed;color:#246044}.pending{background:var(--amber);color:#815915}.overdue{background:var(--red);color:#9a362a}.partial{background:var(--blue);color:#4a5784}
        .accounts-head{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin:34px 0 14px}.accounts-head h2{margin:0;font-size:21px;letter-spacing:-.4px}.accounts-head p{margin:4px 0 0;color:var(--muted);font-size:12px}
        .account-grid{display:grid;grid-template-columns:minmax(280px,.8fr) minmax(0,1.2fr);gap:16px;align-items:start}.subpanel{min-width:0;padding:20px;background:#fff;border:1px solid var(--line);border-radius:14px}.subpanel h3{margin:0;font-size:14px}.subpanel .hint{margin:5px 0 16px;color:var(--muted);font-size:11px}
        .form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}.form-grid label{display:grid;gap:5px;color:#485b4f;font-size:11px;font-weight:700}.form-grid label.full{grid-column:1/-1}.form-grid input{width:100%;height:39px;padding:8px 10px;border:1px solid #dbe4dd;border-radius:8px;background:#fff;color:var(--ink);font:inherit;font-size:12px}.form-grid input:focus{outline:3px solid #145b4318;border-color:#6ca185}.form-grid small{color:var(--muted);font-size:10px;font-weight:500}.form-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:13px}.form-actions .button{min-height:38px}.note{margin:12px 0 0;color:var(--muted);font-size:10px}
        .flash{margin:0 0 14px;padding:11px 13px;border-radius:10px;font-size:12px}.success{background:#eaf6ed;color:#246044}.error{background:var(--red);color:#963f2a}
        .accounts-table th,.accounts-table td{padding:10px 9px}.account-status{display:inline-flex;padding:4px 8px;border-radius:20px;background:#eaf6ed;color:#246044;font-size:10px;font-weight:750}.account-status.inactive{background:#f1f3f1;color:#66746a}
        @media(max-width:760px){.shell{padding:18px 18px 44px}.topbar{align-items:flex-start;flex-direction:column}.top-actions{width:100%;gap:8px}.user-name{display:none}.intro{align-items:flex-start;flex-direction:column;padding-top:27px}.quick-grid{grid-template-columns:1fr}.account-grid{grid-template-columns:1fr}}
        @media(max-width:520px){.shell{padding:14px 13px 34px}.top-actions .button{flex:1;padding:8px 9px;font-size:11px}.logout button{padding:8px}.intro{margin-top:19px;padding:25px 21px;border-radius:18px}.intro h1{font-size:29px}.intro-copy{font-size:13px}.date-chip{font-size:11px}.panel{padding:16px}.panel-head{align-items:flex-start;flex-direction:column}.coverage{white-space:normal}.form-grid{grid-template-columns:1fr}.form-grid label.full{grid-column:auto}.subpanel{padding:16px}.accounts-head{align-items:flex-start;flex-direction:column}.quick-card{padding:16px}}
        #branch-field[hidden]{display:none}
    </style>
</head>
<body>
<main class="shell">
    <header class="topbar">
        <a class="brand" href="{{ route('dashboard') }}">
            <img class="brand-logo" src="{{ asset('images/tricom-logo.png') }}" alt="">
            <span class="brand-name">Tricom Technologies<span class="brand-caption">Daily Sales Report System</span></span>
        </a>
        <nav class="top-actions" aria-label="Director shortcuts">
            <span class="user-name">{{ $user->name }}</span>
            <a class="button" href="{{ route('reporting.admin') }}">Reporting &amp; imports <span aria-hidden="true">→</span></a>
            <a class="button secondary" href="{{ route('reports.workbook') }}">Download Excel</a>
            <a class="button secondary" href="{{ route('profile.edit') }}">Settings</a>
            <form class="logout" method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
        </nav>
    </header>

    <section class="intro" aria-labelledby="page-title">
        <div>
            <p class="eyebrow">Director workspace</p>
            <h1 id="page-title">Daily sales overview</h1>
            <p class="intro-copy">Check branch submissions, open reporting tools, and download the latest workbook.</p>
        </div>
        <div class="date-chip"><span class="date-icon" aria-hidden="true">◷</span>Report date {{ $reportDate->format('d M Y') }}</div>
    </section>

    @if(session('status'))<div class="flash success">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="flash error">{{ $errors->first() }}</div>@endif

    <section class="quick-grid" aria-label="Quick actions">
        <article class="quick-card">
            <div class="quick-icon" aria-hidden="true">↗</div>
            <div class="quick-body">
                <h2>Reporting operations</h2>
                <p>Review email intake, upload reports, manage sender mappings, and resolve exceptions.</p>
                <a class="button" href="{{ route('reporting.admin') }}">Open reporting center <span aria-hidden="true">→</span></a>
            </div>
        </article>
        <article class="quick-card">
            <div class="quick-icon" aria-hidden="true">↓</div>
            <div class="quick-body">
                <h2>Latest Excel workbook</h2>
                <p>The workbook updates as report data is processed.</p>
                @if($workbookExists)
                    <a class="button secondary" href="{{ route('reports.workbook') }}">Download workbook</a>
                    <p class="updated">Last updated {{ $workbookUpdatedAt?->format('d M Y · H:i') ?? 'recently' }} EAT</p>
                    @if($workbookRefreshFailed)<div class="flash error">The workbook could not be refreshed. Showing the last saved copy.</div>@endif
                @else
                    <p class="flash" style="background:var(--amber);color:#815915">The first workbook is being prepared.</p>
                @endif
            </div>
        </article>
        <article class="quick-card">
            <div class="quick-icon" aria-hidden="true">XLS</div>
            <div class="quick-body">
                <h2>Download reports by date</h2>
                <p>Download the DSR Excel workbook for the selected dates.</p>
                <form class="range-form" method="GET" action="{{ route('reports.workbook') }}">
                    <label>From date<input type="date" name="from" value="{{ $reportDate->copy()->startOfMonth()->toDateString() }}" max="{{ $today->toDateString() }}" required></label>
                    <label>To date<input type="date" name="to" value="{{ $reportDate->toDateString() }}" max="{{ $today->toDateString() }}" required></label>
                    <button class="button secondary" type="submit">Download Excel</button>
                </form>
            </div>
        </article>
    </section>

    @php
        $receivedCount = $reportStatuses->where('received', true)->count();
        $branchCount = $reportStatuses->count();
        $receivedPercent = $branchCount ? (int) round(($receivedCount / $branchCount) * 100) : 0;
    @endphp
    <details class="calendar-panel" {{ $calendarOpen ? 'open' : '' }}>
        <summary class="calendar-toggle" aria-controls="report-calendar-content">
            <span class="calendar-toggle-copy"><strong>Report calendar</strong><span>Select a date to review branch submissions.</span></span>
            <span class="calendar-toggle-action"><span class="calendar-month-label">{{ $calendarMonth->format('F Y') }}</span><span class="calendar-action-open">Open calendar</span><span class="calendar-action-hide">Hide calendar</span><span class="calendar-chevron" aria-hidden="true">⌄</span></span>
        </summary>
        <div class="calendar-content" id="report-calendar-content">
        <div class="panel-head">
            <div><h2>Report calendar</h2><p>Select a date to review which branches submitted their daily report.</p></div>
            <div class="calendar-nav" aria-label="Calendar month navigation">
                <a href="{{ route('dashboard', ['calendar_month' => $previousCalendarMonth, 'date' => $reportDate->toDateString(), 'calendar_open' => 1]) }}" aria-label="Previous month">‹</a>
                <strong>{{ $calendarMonth->format('F Y') }}</strong>
                <a href="{{ route('dashboard', ['calendar_month' => $nextCalendarMonth, 'date' => $reportDate->toDateString(), 'calendar_open' => 1]) }}" aria-label="Next month">›</a>
            </div>
        </div>
        <div class="calendar-grid" role="grid" aria-label="{{ $calendarMonth->format('F Y') }} report calendar">
            @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)<div class="calendar-weekday" role="columnheader">{{ $weekday }}</div>@endforeach
            @foreach($calendarDays as $calendarDay)
                @php
                    $calendarDate = $calendarDay->toDateString();
                    $dayReports = count($calendarReports[$calendarDate] ?? []);
                    $dayExpected = $calendarDay->isSunday() ? 1 : $calendarBranchCount;
                    $inDisplayedMonth = $calendarDay->format('Y-m') === $calendarMonth->format('Y-m');
                    $isFuture = $calendarDay->gt($today);
                @endphp
                @if($inDisplayedMonth && !$isFuture)
                    <a class="calendar-day {{ $calendarDate === $reportDate->toDateString() ? 'selected' : '' }} {{ $dayReports ? 'has-reports' : '' }}" role="gridcell" aria-label="{{ $calendarDay->format('l, j F Y') }}: {{ $dayReports }} of {{ $dayExpected }} branches with reports" aria-current="{{ $calendarDate === $reportDate->toDateString() ? 'date' : 'false' }}" href="{{ route('dashboard', ['calendar_month' => $calendarMonth->format('Y-m'), 'date' => $calendarDate, 'calendar_open' => 1]) }}">
                        <span class="calendar-day-number">{{ $calendarDay->day }}</span><span class="calendar-day-count">{{ $dayReports }} / {{ $dayExpected }} reports</span>
                    </a>
                @else
                    <div class="calendar-day muted-day {{ $isFuture ? 'future' : '' }}" role="gridcell" aria-hidden="true"><span class="calendar-day-number">{{ $calendarDay->day }}</span></div>
                @endif
            @endforeach
        </div>
        </div>
    </details>
    <section class="panel" aria-labelledby="branches-title">
        <div class="panel-head">
            <div>
                <h2 id="branches-title">Branch report status</h2>
                <p>Reports are due by 11:59 p.m. East Africa Time. On Sundays, only VIL is expected.</p>
            </div>
            <div class="coverage"><strong>{{ $receivedCount }} / {{ $branchCount }}</strong> branches received</div>
        </div>
        <div class="progress" role="progressbar" aria-label="Branches received" aria-valuemin="0" aria-valuemax="{{ $branchCount }}" aria-valuenow="{{ $receivedCount }}"><span style="width:{{ $receivedPercent }}%"></span></div>
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Branch</th><th scope="col">Report status</th></tr></thead>
                <tbody>
                    @forelse($reportStatuses as $status)
                        @php($late = !$status['received'] && now(config('dsr.timezone'))->greaterThan($reportDate->copy()->endOfDay()))
                        <tr>
                            <td class="branch-code">{{ $status['branch']->code }}</td>
                            <td><span class="status {{ $status['received'] ? 'received' : ($status['sage_received'] ? 'partial' : ($late ? 'overdue' : 'pending')) }}">{{ $status['received'] ? 'Daily sales return received' : ($status['sage_received'] ? 'Sage received · daily return due' : ($late ? 'Overdue' : 'Awaiting report')) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="2">No branches are currently expected to report.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section aria-labelledby="accounts-title">
        <div class="accounts-head">
            <div><h2 id="accounts-title">Account management</h2><p>Create director or branch accounts and review existing access.</p></div>
        </div>
        <div class="account-grid">
            <article class="subpanel">
                <h3>Create an account</h3>
                <p class="hint">New users can sign in at <a href="{{ route('login') }}">the sign-in page</a>.</p>
                <form method="POST" action="{{ route('accounts.store') }}">
                    @csrf
                    <div class="form-grid">
                        <label>Name<input name="name" value="{{ old('name') }}" required maxlength="100"></label>
                        <label>Username<input name="username" value="{{ old('username') }}" required minlength="3" maxlength="40" autocomplete="off"></label>
                        <label class="full">Email (optional)<input name="email" type="email" value="{{ old('email') }}" maxlength="254"></label>
                        <label class="full">Temporary password<input name="password" type="password" required minlength="4" maxlength="200" autocomplete="new-password"><small>Use at least 4 characters.</small></label>
                        <label class="full">Account type<select name="role" id="account-role"><option value="director">Director</option><option value="branch">Branch reporter</option></select></label>
                        <label class="full" id="branch-field" hidden>Branch<select name="branch" id="account-branch"><option value="">Choose a branch</option>@foreach(config('dsr.branches') as $branchCode => $target)<option value="{{ $branchCode }}">{{ $branchCode }}</option>@endforeach</select></label>
                    </div>
                    <div class="form-actions"><button class="button" type="submit">Create account</button></div>
                </form>
                <p class="note">Public self-registration is disabled. Only directors can create accounts.</p>
            </article>
            <article class="subpanel">
                <h3>Existing accounts</h3>
                <p class="hint">Current user access and account status.</p>
                <div class="table-wrap">
                    <table class="accounts-table">
                        <thead><tr><th scope="col">Name</th><th scope="col">Username</th><th scope="col">Role</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            @forelse($accounts as $account)
                                <tr><td>{{ $account->name }}</td><td>{{ $account->username }}</td><td>{{ $account->isDirector() ? 'Director' : 'Branch · '.$account->branch }}</td><td><span class="account-status {{ $account->active ? '' : 'inactive' }}">{{ $account->active ? 'Active' : 'Paused' }}</span></td></tr>
                            @empty
                                <tr><td colspan="4">No accounts found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </article>
        </div>
    </section>
</main>
<script>
    const accountRole = document.getElementById('account-role');
    const branchField = document.getElementById('branch-field');
    const accountBranch = document.getElementById('account-branch');
    const updateBranchField = () => {
        const isBranch = accountRole.value === 'branch';
        branchField.hidden = !isBranch;
        accountBranch.required = isBranch;
    };
    accountRole.addEventListener('change', updateBranchField);
    updateBranchField();
</script>
</body>
</html>
