<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Daily Sales Report · Tricom Technologies</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body{margin:0;background:#f4f7f4;color:#17251f;font:15px/1.5 Inter,system-ui,sans-serif}.shell{max-width:960px;margin:auto;padding:32px 24px}.top{display:flex;justify-content:space-between;align-items:center;gap:18px;margin-bottom:50px}.brand{display:flex;align-items:center;gap:11px;font-weight:750;font-size:16px}.brand-logo{width:42px;height:42px;object-fit:contain}.top-actions{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.name{color:#627268;font-size:13px}.button{display:inline-flex;align-items:center;justify-content:center;padding:11px 16px;border-radius:9px;background:#145b43;color:white;text-decoration:none;font-weight:700;border:0;cursor:pointer}.button:hover{background:#0e4835}.logout button{border:0;background:none;color:#526359;font:inherit;cursor:pointer}.report{max-width:560px;margin:0 auto 28px;text-align:center;padding:42px 38px;background:white;border:1px solid #e4ebe6;border-radius:20px;box-shadow:0 12px 40px #173e2810}.mark{width:54px;height:54px;display:grid;place-items:center;margin:0 auto 22px;border-radius:16px;background:#e6f2eb;color:#145b43;font-size:25px}.eyebrow{color:#718078;text-transform:uppercase;letter-spacing:.12em;font-size:11px;font-weight:750}.report h1{margin:8px 0;font-size:30px;letter-spacing:-1px}.description{margin:0 auto 28px;color:#6b7971;max-width:390px}.updated{margin:18px 0 0;color:#75827a;font-size:12px}.wait{color:#8a681a;background:#fff5dc;border-radius:9px;padding:13px;font-size:13px}.card{max-width:760px;margin:0 auto 24px;padding:26px;background:white;border:1px solid #e4ebe6;border-radius:16px;box-shadow:0 8px 28px #173e2808}.card h2{margin:0;font-size:20px}.hint{color:#718078;font-size:13px;margin:5px 0 18px}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.grid label{display:grid;gap:5px;color:#52635a;font-size:12px;font-weight:650}.grid input,.grid select{height:42px;padding:0 10px;border:1px solid #dce5df;border-radius:8px;font:inherit;color:#17251f;background:white}.card button{margin-top:16px}.note,.success,.error{padding:10px 12px;border-radius:8px;font-size:13px;margin:10px 0}.note{background:#f1f5f2;color:#627268}.success{background:#eaf6ed;color:#246044}.error{background:#fff0ed;color:#9a362a}.users{width:100%;border-collapse:collapse;margin-top:15px;font-size:13px}.users th,.users td{text-align:left;padding:10px 8px;border-bottom:1px solid #edf0ed}.users th{color:#718078;font-size:11px;text-transform:uppercase;letter-spacing:.06em}.status{display:inline-flex;padding:4px 9px;border-radius:20px;font-size:11px;font-weight:700}.received{background:#eaf6ed;color:#246044}.pending{background:#fff5dc;color:#815915}.overdue{background:#fff0ed;color:#9a362a}.branches{max-width:760px}.branch-code{font-weight:750}@media(max-width:560px){.shell{padding:20px 14px}.top{margin-bottom:34px;align-items:flex-start;flex-direction:column}.top-actions{width:100%;gap:8px}.top-actions .button{flex:1}.name{display:none}.report{padding:32px 20px}.report h1{font-size:25px}.card{padding:20px}.grid{grid-template-columns:1fr}.users{font-size:11px}.users th,.users td{padding:8px 4px}}
        .partial{background:#eef1ff;color:#4a5784}
    </style>
</head>
<body>
<main class="shell">
    <header class="top">
        <div class="brand"><img class="brand-logo" src="{{ asset('images/tricom-logo.png') }}" alt="Tricom Technologies logo">Tricom Technologies</div>
        <div class="top-actions"><span class="name">{{ $user->name }}</span><a class="button" href="{{ route('profile.edit') }}">Settings</a><form class="logout" method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form></div>
    </header>
    <section class="report" aria-labelledby="report-title">
        <div class="mark" aria-hidden="true">↓</div>
        <div class="eyebrow">Automated daily sales report</div>
        <h1 id="report-title">Your Excel report</h1>
        <p class="description">The workbook updates automatically as branch reports arrive by email.</p>
        @if($workbookExists)
            <a class="button" href="{{ route('reports.workbook') }}">Download latest Excel</a>
            <p class="updated">Last updated {{ $workbookUpdatedAt?->format('d M Y · H:i') ?? 'recently' }} EAT</p>
            @if($workbookRefreshFailed)<p class="error">The workbook could not be refreshed on this visit. Showing the last saved copy.</p>@endif
        @else
            <p class="wait">The first Excel report is being prepared. It will appear here after the next scheduled update.</p>
        @endif
    </section>
    <section class="card branches" aria-labelledby="branches-title">
        <h2 id="branches-title">Branch report status</h2>
        <p class="hint">Report date {{ $reportDate->format('d M Y') }} · Due by 11:59 PM the same day (East Africa Time). On Sundays, only VIL is expected.</p>
        <table class="users"><thead><tr><th>Branch</th><th>Report status</th></tr></thead><tbody>
            @forelse($reportStatuses as $status)
                @php($late = !$status['received'] && now(config('dsr.timezone'))->greaterThan($reportDate->copy()->endOfDay()))
                <tr><td class="branch-code">{{ $status['branch']->code }}</td><td><span class="status {{ $status['received'] ? 'received' : ($status['sage_received'] ? 'partial' : ($late ? 'overdue' : 'pending')) }}">{{ $status['received'] ? 'Daily sales return received' : ($status['sage_received'] ? 'Sage received - daily return overdue' : ($late ? 'Overdue' : 'Awaiting - due 11:59 PM')) }}</span></td></tr>
            @empty
                <tr><td colspan="2">No branches are currently expected to report.</td></tr>
            @endforelse
        </tbody></table>
    </section>
    <section class="card" id="users">
        <h2>Director accounts</h2>
        <p class="hint">Add another director or create a branch login. New users sign in at <a href="{{ route('login') }}">the sign-in page</a>.</p>
        @if(session('status'))<div class="success">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="error">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('accounts.store') }}">
            @csrf
            <div class="grid">
                <label>Name<input name="name" value="{{ old('name') }}" required maxlength="100"></label>
                <label>Username<input name="username" value="{{ old('username') }}" required minlength="3" maxlength="40" autocomplete="off"></label>
                <label>Email (optional)<input name="email" type="email" value="{{ old('email') }}" maxlength="254"></label>
                <label>Temporary password<input name="password" type="password" required pattern="[0-9]{4,}" inputmode="numeric" autocomplete="new-password"><small>Use at least 4 digits.</small></label>
                <input type="hidden" name="role" value="director">
            </div>
            <button class="button" type="submit">Create user account</button>
        </form>
        <div class="note">Public self-registration is disabled. Only a signed-in director can create accounts.</div>
        <table class="users"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th></tr></thead><tbody>
            @foreach($accounts as $account)<tr><td>{{ $account->name }}</td><td>{{ $account->username }}</td><td>{{ ucfirst($account->role) }}</td><td>{{ $account->active ? 'Active' : 'Inactive' }}</td></tr>@endforeach
        </tbody></table>
    </section>
</main>
</body>
</html>
