<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f4f7f5">
    <title>Sign in &middot; Daily Sales Report</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <style>
        :root {
            color-scheme: light;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            color: #172820;
            background: #f4f7f5;
            font-synthesis: none;
            text-rendering: optimizeLegibility;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        * { box-sizing: border-box; }

        body {
            display: grid;
            min-height: 100vh;
            min-height: 100svh;
            place-items: center;
            margin: 0;
            padding: 24px;
            background:
                radial-gradient(ellipse at 12% 8%, #e1eee6 0, transparent 34%),
                radial-gradient(ellipse at 92% 94%, #e5efe9 0, transparent 30%),
                #f4f7f5;
        }

        .login-card {
            width: min(460px, 100%);
            padding: 42px 44px 34px;
            border: 1px solid #e1e9e3;
            border-radius: 22px;
            background: #fff;
            box-shadow: 0 28px 80px #163b2917, 0 3px 12px #163b2908;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 38px;
            color: #1b3828;
            font-size: 15px;
            font-weight: 750;
            letter-spacing: -.01em;
            text-decoration: none;
        }

        .brand-mark {
            display: grid;
            width: 48px;
            height: 48px;
            flex: 0 0 48px;
            place-items: center;
            overflow: hidden;
            border: 1px solid #e4ebe5;
            border-radius: 14px;
            background: #f8faf8;
        }

        .brand-mark img { display: block; width: 42px; height: 42px; object-fit: contain; }
        .eyebrow { margin: 0 0 9px; color: #4e8065; font-size: 11px; font-weight: 750; letter-spacing: .14em; line-height: 1.4; text-transform: uppercase; }
        h1 { margin: 0; color: #1a2c22; font-size: 30px; font-weight: 680; letter-spacing: -.045em; line-height: 1.2; }
        .intro { margin: 10px 0 28px; color: #748078; font-size: 14px; line-height: 1.65; }
        .notice { margin-bottom: 18px; padding: 11px 13px; border: 1px solid #f0d3ce; border-radius: 10px; background: #fff5f3; color: #963d32; font-size: 13px; line-height: 1.5; }
        .notice-success { border-color: #cfe5d5; background: #f1f8f2; color: #286044; }
        .field { margin-bottom: 18px; }
        .field label { display: block; margin-bottom: 7px; color: #33443a; font-size: 12px; font-weight: 700; }
        .field input { width: 100%; height: 48px; border: 1px solid #dbe4dd; border-radius: 10px; outline: none; padding: 0 13px; background: #fff; color: #172820; font: inherit; font-size: 14px; transition: border-color .15s ease, box-shadow .15s ease; }
        .field input::placeholder { color: #a0aaa3; }
        .field input:hover { border-color: #b9cabe; }
        .field input:focus { border-color: #438363; box-shadow: 0 0 0 4px #4383631b; }
        .field input[aria-invalid="true"] { border-color: #c96c5f; }
        .form-options { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 1px 0 23px; }
        .remember { display: inline-flex; align-items: center; gap: 9px; color: #59675e; font-size: 12px; cursor: pointer; }
        .remember input { width: 15px; height: 15px; margin: 0; accent-color: #16583f; }
        .forgot { color: #286849; font-size: 12px; font-weight: 650; text-decoration: none; }
        .forgot:hover { color: #174a35; text-decoration: underline; }
        .submit { display: inline-flex; width: 100%; min-height: 49px; align-items: center; justify-content: center; border: 0; border-radius: 10px; background: #15583f; color: #fff; font: inherit; font-size: 14px; font-weight: 700; cursor: pointer; transition: background .15s ease, transform .15s ease, box-shadow .15s ease; }
        .submit:hover { transform: translateY(-1px); background: #104a35; box-shadow: 0 8px 18px #14583f22; }
        .submit:focus-visible, .forgot:focus-visible, .brand:focus-visible { outline: 3px solid #7db596; outline-offset: 3px; }
        .security { display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 25px; color: #89948d; font-size: 11px; }
        .security-mark { color: #397755; font-size: 13px; }

        @media (max-width: 520px) {
            body { padding: 14px; }
            .login-card { padding: 32px 25px 26px; border-radius: 18px; }
            .brand { margin-bottom: 32px; }
        }

        @media (max-width: 360px) {
            .login-card { padding-inline: 20px; }
            h1 { font-size: 27px; }
            .form-options { align-items: flex-start; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; }
        }
    </style>
</head>
<body>
    <main class="login-card">
        <a class="brand" href="{{ route('home') }}" aria-label="Tricom Technologies home">
            <span class="brand-mark"><img src="{{ asset('images/tricom-logo.png') }}" alt=""></span>
            <span>Tricom Technologies</span>
        </a>

        <p class="eyebrow">Welcome back</p>
        <h1 id="login-title">Sign in to your workspace</h1>
        <p class="intro">Use your reporting username or email and password.</p>

        @if (session('status'))
            <div class="notice notice-success" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="notice" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <div class="field">
                <label for="username">Username or email</label>
                <input id="username" name="username" type="text" value="{{ old('username') }}" autocomplete="username" autofocus required placeholder="Your username or email" @if ($errors->has('username')) aria-invalid="true" @endif>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" autocomplete="current-password" required placeholder="Your password" @if ($errors->has('password')) aria-invalid="true" @endif>
            </div>

            <div class="form-options">
                <label class="remember"><input type="checkbox" name="remember" value="1">Keep me signed in</label>
                @if (Route::has('password.request'))
                    <a class="forgot" href="{{ route('password.request') }}">Forgot password?</a>
                @endif
            </div>

            <button class="submit" type="submit">Sign in to dashboard</button>
        </form>

        <div class="security"><span class="security-mark" aria-hidden="true">&#9679;</span>Protected team access<span aria-hidden="true">&middot;</span>Tricom reporting</div>
    </main>
</body>
</html>
