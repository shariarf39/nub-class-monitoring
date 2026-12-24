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
        {{-- campus photos, slowly crossfading behind the text --}}
        <div class="hero-photos" aria-hidden="true">
            @foreach(['front', 'lab', 'campus'] as $ph)
                <div class="hero-photo" style="background-image:url('{{ asset('images/campus/'.$ph.'.jpg') }}')"></div>
            @endforeach
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="brand-logo"><img src="{{ asset('images/nub-logo.png') }}" alt="Northern University Bangladesh logo"></span>
            <span class="lh-sm">
                <span class="brand-name">{{ config('app.name') }}</span>
                <span class="brand-sub">Northern University Bangladesh</span>
            </span>
        </div>
        <div>
            <div class="hero-logo mb-4"><img src="{{ asset('images/nub-logo.png') }}" alt=""></div>
            <h1 class="hero-title">Every classroom, every slot, at a glance.</h1>
            <p class="hero-text">Academic Program routines, free-room search, booking approvals and utilisation analytics for the TB, MB and Basement buildings.</p>
            <div class="hero-thumbs">
                @foreach(['front' => 'Campus', 'campus' => 'Classroom building', 'lab' => 'Computer lab'] as $ph => $cap)
                    <figure><img src="{{ asset('images/campus/'.$ph.'-sm.jpg') }}" alt="NUB {{ strtolower($cap) }}" loading="lazy"><figcaption>{{ $cap }}</figcaption></figure>
                @endforeach
            </div>
            <ul class="hero-points">
                <li><i class="bi bi-grid-3x3-gap"></i> Live room timetable with program colour codes</li>
                <li><i class="bi bi-bookmark-check"></i> First-come-first-served booking with ACAD approval</li>
                <li><i class="bi bi-graph-up-arrow"></i> Slot frequency and program performance analytics</li>
            </ul>
        </div>
        <div class="hero-foot">© {{ date('Y') }} Northern University Bangladesh</div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <div class="text-center mb-4">
                <img src="{{ asset('images/nub-logo.png') }}" alt="Northern University Bangladesh logo" class="login-card-logo">
                <div class="small text-muted mt-2 d-lg-none">{{ config('app.name') }}</div>
            </div>
            <div class="login-photos d-lg-none" aria-hidden="true">
                @foreach(['front', 'lab', 'campus'] as $ph)
                    <img src="{{ asset('images/campus/'.$ph.'-sm.jpg') }}" alt="">
                @endforeach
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
