<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Daily Sales Overview · Tricom Technologies</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root{--ink:#183126;--muted:#6b7c72;--green:#145b43;--green-dark:#0f4835;--line:#e2eae4;--paper:#f4f7f4;--mint:#eaf4ee;--white:#fff;--amber:#fff5df;--red:#fff0ed}
        *{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:15px/1.5 Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif}a{color:inherit}
        .shell{width:min(1120px,100%);margin:0 auto;padding:24px 28px 64px}.topbar{display:flex;align-items:center;justify-content:space-between;gap:20px;padding-bottom:20px;border-bottom:1px solid var(--line)}
        .brand{display:flex;align-items:center;gap:12px;text-decoration:none}.brand-mark{display:grid;width:42px;height:42px;place-items:center;border-radius:13px;background:var(--green);color:white;font-size:17px;font-weight:850}.brand-title{display:block;font-size:14px;font-weight:800;line-height:1.2}.brand-caption{display:block;margin-top:4px;color:var(--muted);font-size:11px}
        .actions{display:flex;align-items:center;gap:12px}.username{color:var(--muted);font-size:12px}.button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:9px 14px;border:1px solid transparent;border-radius:10px;background:var(--green);color:white;text-decoration:none;font:inherit;font-size:12px;font-weight:750;cursor:pointer;transition:.15s}.button:hover{background:var(--green-dark);color:white}.button.secondary{border-color:#d7e3da;background:white;color:var(--green)}.button.secondary:hover{background:var(--mint)}.logout{margin:0}.logout button{border:0;background:none;color:var(--muted);font:inherit;font-size:12px;font-weight:650;cursor:pointer}.logout button:hover{color:var(--ink)}
        .intro{display:flex;align-items:flex-end;justify-content:space-between;gap:20px;margin:26px 0 18px;padding:30px 32px;border:1px solid #17583f;border-radius:20px;background:linear-gradient(115deg,#123c2e,#176448);box-shadow:0 15px 34px #123c2e18}.eyebrow{margin:0 0 7px;color:#bfe0ca;text-transform:uppercase;letter-spacing:.14em;font-size:10px;font-weight:800}.intro h1{margin:0;color:white;font-size:clamp(27px,4vw,36px);line-height:1.12;letter-spacing:-1px}.intro p{max-width:600px;margin:10px 0 0;color:#deeee4;font-size:13px}.today{padding:9px 12px;border:1px solid #ffffff38;border-radius:10px;background:#ffffff14;color:white;font-size:11px;font-weight:700;white-space:nowrap}
        .stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:13px;margin:0 0 18px}.stat,.panel{border:1px solid var(--line);border-radius:15px;background:var(--white);box-shadow:0 5px 18px #14291b06}.stat{padding:17px 19px}.stat-label{display:block;color:var(--muted);font-size:10px;font-weight:750;text-transform:uppercase;letter-spacing:.08em}.stat-value{display:block;margin-top:5px;font-size:22px;font-weight:800;letter-spacing:-.5px}.stat-note{display:block;margin-top:2px;color:var(--muted);font-size:11px}
        .downloads{display:grid;grid-template-columns:1fr 1.2fr;gap:14px;margin-bottom:18px}.panel{padding:21px}.panel-head{margin-bottom:14px}.panel-head h2{margin:0;font-size:16px;letter-spacing:-.2px}.panel-head p{margin:4px 0 0;color:var(--muted);font-size:11px}.latest-state{display:flex;align-items:center;gap:7px;margin:16px 0 13px;color:var(--muted);font-size:11px}.dot{width:8px;height:8px;border-radius:50%;background:#31a46c}.dot.waiting{background:#d49b25}.updated{margin:10px 0 0;color:var(--muted);font-size:10px}.range-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:15px}.range-form label,.field{display:grid;gap:5px;color:var(--muted);font-size:10px;font-weight:700}.range-form input,.field input,.field select{width:100%;min-width:0;height:39px;padding:7px 9px;border:1px solid var(--line);border-radius:8px;background:white;color:var(--ink);font:inherit;font-size:12px}.range-form button{grid-column:1/-1;justify-self:start;margin-top:2px}
        .columns{display:grid;grid-template-columns:1fr 1.35fr;gap:14px}.branch-list{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;margin:14px 0 0;padding:0;list-style:none}.branch-list li{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 11px;border:1px solid #edf1ed;border-radius:9px;background:#fbfcfb}.branch-name{font-size:11px;font-weight:700}.branch-code{margin-left:5px;color:var(--muted);font-size:10px}.branch-target{color:var(--muted);font-size:10px;white-space:nowrap}
        .flash{margin:0 0 12px;padding:10px 12px;border-radius:9px;background:var(--mint);color:var(--green-dark);font-size:11px}.flash.error{background:var(--red);color:#9a362a}.account-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}.account-form .button{justify-self:start;grid-column:1/-1}.account-table{width:100%;margin-top:17px;border-collapse:collapse;font-size:11px}.account-table th,.account-table td{padding:9px 7px;border-bottom:1px solid #edf1ed;text-align:left}.account-table th{color:var(--muted);font-size:9px;text-transform:uppercase;letter-spacing:.06em}.role{display:inline-block;padding:3px 7px;border-radius:20px;background:var(--mint);color:var(--green);font-size:9px;font-weight:750}.empty{margin:12px 0 0;color:var(--muted);font-size:11px}
        @media(max-width:760px){.downloads,.columns{grid-template-columns:1fr}.intro{align-items:flex-start;flex-direction:column;padding:24px}.stats{gap:8px}.stat{padding:14px}.stat-value{font-size:19px}}
        @media(max-width:520px){.shell{padding:15px 14px 40px}.topbar{align-items:flex-start}.actions{gap:8px}.username{display:none}.brand-mark{width:37px;height:37px}.intro h1{font-size:28px}.stats{grid-template-columns:1fr 1fr}.stat:last-child{grid-column:1/-1}.panel{padding:17px}.branch-list{grid-template-columns:1fr}.account-form{grid-template-columns:1fr}.account-form .button{grid-column:auto}.range-form{gap:8px}}
    </style>
</head>
<body>
<main class="shell">
    <header class="topbar">
        <a class="brand" href="{{ route('dashboard') }}" aria-label="Tricom Daily Sales home">
            <span class="brand-mark" aria-hidden="true">T</span>
            <span><span class="brand-title">Tricom Technologies</span><span class="brand-caption">Daily sales reporting</span></span>
        </a>
        <div class="actions">
            <span class="username">{{ $user->name }}</span>
            <a class="button secondary" href="{{ route('profile.edit') }}">Settings</a>
            <form class="logout" method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form>
        </div>
    </header>

    <section class="intro">
        <div><p class="eyebrow">Director workspace</p><h1>Daily sales overview</h1><p>Download consolidated reports, choose a date range, and manage access for your reporting team.</p></div>
        <span class="today">{{ now(config('dsr.timezone'))->format('l, d F Y') }} EAT</span>
    </section>

    <section class="stats" aria-label="Reporting overview">
        <article class="stat"><span class="stat-label">Active branches</span><span class="stat-value">{{ $branches->count() }}</span><span class="stat-note">Configured for reporting</span></article>
        <article class="stat"><span class="stat-label">Workbook</span><span class="stat-value">{{ $workbookExists ? 'Ready' : 'Preparing' }}</span><span class="stat-note">{{ $workbookExists ? 'Latest consolidated Excel is available' : 'The first workbook will appear after processing' }}</span></article>
        <article class="stat"><span class="stat-label">Last refresh</span><span class="stat-value" style="font-size:17px">{{ $workbookUpdatedAt?->format('d M, H:i') ?? '—' }}</span><span class="stat-note">East Africa Time</span></article>
    </section>

    <section class="downloads" aria-label="Workbook downloads">
        <article class="panel">
            <div class="panel-head"><h2>Latest workbook</h2><p>Download the automatically consolidated report.</p></div>
            <div class="latest-state"><span class="dot {{ $workbookExists ? '' : 'waiting' }}"></span>{{ $workbookExists ? 'Workbook available' : 'Waiting for the first workbook' }}</div>
            @if($workbookExists)
                <a class="button" href="{{ route('reports.workbook') }}">Download latest Excel</a>
                <p class="updated">Last updated {{ $workbookUpdatedAt?->format('d M Y · H:i') ?? 'recently' }} EAT</p>
            @else
                <p class="empty">The workbook will be available after its first successful build.</p>
            @endif
        </article>
        <article class="panel">
            <div class="panel-head"><h2>Download by date</h2><p>The selected start and end dates are included in the export.</p></div>
            @if($errors->has('from'))<div class="flash error">{{ $errors->first('from') }}</div>@endif
            @if($errors->has('to'))<div class="flash error">{{ $errors->first('to') }}</div>@endif
            <form class="range-form" method="GET" action="{{ route('reports.workbook') }}">
                <label>From date<input type="date" name="from" value="{{ request('from', now(config('dsr.timezone'))->startOfMonth()->toDateString()) }}" max="{{ now(config('dsr.timezone'))->toDateString() }}" required></label>
                <label>To date<input type="date" name="to" value="{{ request('to', now(config('dsr.timezone'))->toDateString()) }}" max="{{ now(config('dsr.timezone'))->toDateString() }}" required></label>
                <button class="button secondary" type="submit">Download date range</button>
            </form>
        </article>
    </section>

    <section class="columns">
        <article class="panel">
            <div class="panel-head"><h2>Configured branches</h2><p>Active branches and daily gross profit targets.</p></div>
            <ul class="branch-list">
                @forelse($branches as $branch)
                    <li><span><span class="branch-name">{{ $branch->name }}</span><span class="branch-code">{{ $branch->code }}</span></span><span class="branch-target">KSh {{ number_format((float) $branch->daily_target, 0) }} / day</span></li>
                @empty
                    <li class="empty">No active branches are configured.</li>
                @endforelse
            </ul>
        </article>

        <article class="panel" id="accounts">
            <div class="panel-head"><h2>Manage accounts</h2><p>Create director or branch access for the reporting team.</p></div>
            @if(session('status'))<div class="flash">{{ session('status') }}</div>@endif
            @if($errors->any() && !$errors->has('from') && !$errors->has('to'))<div class="flash error">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('accounts.store') }}" class="account-form">
                @csrf
                <label class="field">Name<input name="name" value="{{ old('name') }}" required maxlength="100"></label>
                <label class="field">Username<input name="username" value="{{ old('username') }}" required minlength="3" maxlength="40" autocomplete="off"></label>
                <label class="field">Email (optional)<input name="email" type="email" value="{{ old('email') }}" maxlength="254"></label>
                <label class="field">Temporary password<input name="password" type="password" required minlength="4" pattern="[0-9]{4,}" title="Use at least four digits" maxlength="200" autocomplete="new-password"></label>
                <label class="field">Role<select name="role" required><option value="director">Director</option><option value="branch">Branch</option></select></label>
                <label class="field">Branch<select name="branch"><option value="">No branch (director)</option>@foreach(config('dsr.branches') as $code => $target)<option value="{{ $code }}">{{ $code }}</option>@endforeach</select></label>
                <button class="button" type="submit">Create account</button>
            </form>
            <table class="account-table"><thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th></tr></thead><tbody>
                @forelse($accounts as $account)
                    <tr><td>{{ $account->name }}</td><td>{{ $account->username }}</td><td><span class="role">{{ ucfirst($account->role) }}</span></td><td>{{ $account->active ? 'Active' : 'Inactive' }}</td></tr>
                @empty
                    <tr><td colspan="4">No user accounts found.</td></tr>
                @endforelse
            </tbody></table>
        </article>
    </section>
</main>
</body>
</html>
