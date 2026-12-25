<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}" rel="stylesheet">
</head>
<body class="login-body">
<div class="login-shell">
    <section class="login-hero d-none d-lg-flex">
        {{-- campus, classroom building and lab photos crossfade full-bleed; the text sits on a soft gradient --}}
        <div class="hero-photos" aria-hidden="true">
            @foreach(['front', 'campus', 'lab'] as $ph)
                <div class="hero-photo" style="background-image:url('{{ asset('images/campus/'.$ph.'.jpg') }}')"></div>
            @endforeach
        </div>
        <div class="hero-copy">
            <h1 class="hero-title">Every classroom, every slot, at a glance.</h1>
            <p class="hero-text">Academic Program routines, free-room search, booking approvals and utilisation analytics for the TB, MB and Basement buildings.</p>
            <div class="hero-steps" aria-hidden="true">
                @foreach(['Campus', 'Classroom building', 'Computer lab'] as $cap)
                    <span class="hero-step"><i></i>{{ $cap }}</span>
                @endforeach
            </div>
        </div>
        <div class="hero-foot">© {{ date('Y') }} Northern University Bangladesh</div>
    </section>

    <section class="login-panel" style="--login-bg:url('{{ asset('images/campus/front.jpg') }}')">
        <div class="login-card">
            <div class="text-center mb-4">
                <img src="{{ asset('images/nub-logo.png') }}" alt="Northern University Bangladesh logo" class="login-card-logo">
                <div class="small text-muted mt-2 d-lg-none">{{ config('app.name') }}</div>
            </div>
            <h2 class="fw-bold mb-1">Sign in</h2>
            <p class="text-muted mb-4">For Super Admin, Honorable VC, Dean of the Faculties, Heads / Coordinators and ACAD.</p>

            @if($errors->any())
                <div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-circle me-1"></i>{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login') }}" novalidate>
                @csrf
                <div class="mb-3">
                    <label class="form-label" for="email">Email address</label>
                    <div class="input-icon">
                        <i class="bi bi-envelope"></i>
                        <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control form-control-lg" placeholder="you@nub.ac.bd" required autofocus autocomplete="username">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Password</label>
                    <div class="input-icon">
                        <i class="bi bi-lock"></i>
                        <input type="password" id="password" name="password" class="form-control form-control-lg" placeholder="••••••••" required autocomplete="current-password">
                    </div>
                </div>
                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember">
                    <label class="form-check-label" for="remember">Keep me signed in</label>
                </div>
                <button class="btn btn-primary btn-lg w-100">Sign in <i class="bi bi-arrow-right ms-1"></i></button>
            </form>
            <p class="small text-muted mt-4 mb-0"><i class="bi bi-shield-lock me-1"></i>Access is limited to authorised university staff. Contact the ACAD office for an account.</p>
        </div>
    </section>
</div>
</body>
</html>
