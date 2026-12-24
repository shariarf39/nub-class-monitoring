<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}" rel="stylesheet">
    @stack('head')
</head>
@php
    $u = auth()->user();
    $nav = function (string $route, string $icon, string $label, $active = null, $badge = null) {
        $on = request()->routeIs($active ?? $route);
        return '<a class="side-link'.($on ? ' active' : '').'" href="'.route($route).'"><i class="bi bi-'.$icon.'"></i><span>'.e($label).'</span>'
            .($badge ? '<span class="side-badge">'.$badge.'</span>' : '').'</a>';
    };
    $initials = collect(explode(' ', $u->name))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join('');
@endphp
<body class="app-body">

<aside class="sidebar offcanvas-lg offcanvas-start d-print-none" tabindex="-1" id="sidebar">
    <div class="side-brand">
        <a href="{{ route('dashboard') }}" class="d-flex align-items-center gap-2 text-decoration-none">
            <span class="brand-logo"><img src="{{ asset('images/nub-logo.png') }}" alt="Northern University Bangladesh logo"></span>
            <span class="lh-sm">
                <span class="brand-name">{{ config('app.name') }}</span>
                <span class="brand-sub">Northern University Bangladesh</span>
            </span>
        </a>
        <button type="button" class="btn-close btn-close-white d-lg-none ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close"></button>
    </div>

    @php
        $editor = $u->canEditSchedules();
        $groups = [
            ['key' => 'routine', 'label' => 'Routine', 'icon' => 'calendar3-week', 'items' => array_filter([
                ['routine', 'eye', 'Routine viewer', null],
                $editor ? ['schedules.create', 'plus-square', 'Add classes', ['schedules.create', 'schedules.create-one']] : null,
                $editor ? ['schedules.index', 'calendar-week', 'Class schedule', ['schedules.index', 'schedules.edit']] : null,
                $editor ? ['imports.create', 'cloud-arrow-up', 'Bulk upload', ['imports.create']] : null,
                $editor ? ['imports.index', 'clock-history', 'Upload history', ['imports.index', 'imports.show']] : null,
                $editor ? ['cancellations.index', 'calendar-x', 'Cancelled classes', 'cancellations.*'] : null,
            ])],
            ['key' => 'rooms', 'label' => 'Rooms', 'icon' => 'door-open', 'items' => array_filter([
                ['find-room', 'search', 'Find free room', null],
                ['timetable', 'grid-3x3-gap', 'Room timetable', ['timetable', 'rooms.show']],
                ['reports.free', 'file-earmark-text', 'Free-slot report', ['reports.free', 'reports.department']],
                ['reports.allocation', 'diagram-3', 'Room allocation', null],
                $editor ? ['my-rooms', 'door-open', $u->hasGlobalAccess() ? 'Assign rooms to programs' : 'My program rooms', null] : null,
            ])],
            ['key' => 'hours', 'single' => ['reports.hours', 'hourglass-split', 'Teaching hours', 'reports.hours*']],
            ['key' => 'seats', 'label' => 'Seat check', 'icon' => 'people', 'items' => array_filter([
                ['seats.index', 'clipboard2-pulse', 'Room fit analysis', null],
                ['seats.report', 'bar-chart-line', 'Detailed analysis', null],
                $editor ? ['seats.enrollments', 'person-lines-fill', 'Registered students', 'seats.enrollments*'] : null,
                $editor ? ['seats.import', 'cloud-arrow-up', 'Bulk upload students', ['seats.import', 'seats.template']] : null,
            ])],
            ['key' => 'exams', 'label' => config('features.teacher_load') ? 'Exams & teachers' : 'Exams', 'icon' => 'journal-check', 'items' => array_filter([
                ['exams.index', 'journal-text', 'Exam routine', ['exams.index']],
                $editor ? ['exams.create', 'journal-plus', 'Add exams', ['exams.create']] : null,
                config('features.teacher_load') ? ['reports.faculty-load', 'person-workspace', 'Teacher load', 'reports.faculty-load*'] : null,
            ])],
        ];
        if ($editor) {
            $groups[] = ['key' => 'bookings', 'label' => 'Bookings', 'icon' => 'bookmark-check', 'badge' => $navPending ?: null, 'items' => [
                ['bookings.create', 'bookmark-plus', 'Book a room', null],
                ['bookings.index', 'bookmark-check', 'All bookings', ['bookings.index', 'bookings.show']],
                ['bookings.approvals', 'inbox', 'My approvals', null, $navPending ?: null],
            ]];
        }
        if ($u->hasGlobalAccess()) {
            $groups[] = ['key' => 'admin', 'label' => 'Administration', 'icon' => 'gear', 'items' => array_filter([
                ['admin.semesters.index', 'calendar3', 'Semesters', 'admin.semesters.*'],
                ['admin.rooms.index', 'door-closed', 'Rooms & labs', 'admin.rooms.*'],
                ['admin.allocations', 'sliders', 'Allocate rooms', 'admin.allocations*'],
                $u->isSuperAdmin() ? ['admin.departments.index', 'palette', 'Academic Programs', 'admin.departments.*'] : null,
                $u->isSuperAdmin() ? ['admin.users.index', 'people', 'Users', 'admin.users.*'] : null,
                $u->isSuperAdmin() ? ['admin.time-slots.index', 'clock', 'Time slots', 'admin.time-slots.*'] : null,
                $u->isSuperAdmin() ? ['admin.settings', 'hourglass-bottom', 'Counting hours', 'admin.settings*'] : null,
                $u->isSuperAdmin() ? ['admin.activity', 'activity', 'Activity log', 'admin.activity*'] : null,
            ])];
        }
    @endphp
    <nav class="side-nav">
        {!! $nav('dashboard', 'speedometer2', 'Dashboard') !!}
        {!! $nav('now', 'broadcast', 'Live now') !!}
        {!! $nav('analytics', 'graph-up-arrow', 'Analytics') !!}

        @foreach($groups as $g)
            @if(! empty($g['single']))
                {!! $nav(...$g['single']) !!}
                @continue
            @endif
            @php
                $open = collect($g['items'])->contains(fn ($i) => request()->routeIs($i[3] ?? $i[0]));
            @endphp
            <div class="side-section" data-group="{{ $g['key'] }}">
                <button class="side-toggle {{ $open ? 'has-active' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#grp-{{ $g['key'] }}" aria-expanded="{{ $open ? 'true' : 'false' }}">
                    <i class="bi bi-{{ $g['icon'] }}"></i><span>{{ $g['label'] }}</span>
                    @if(! empty($g['badge']))<span class="side-badge">{{ $g['badge'] }}</span>@endif
                    <i class="bi bi-chevron-down chev"></i>
                </button>
                <div class="collapse {{ $open ? 'show' : '' }}" id="grp-{{ $g['key'] }}" data-active="{{ $open ? '1' : '0' }}">
                    <div class="side-sub">
                        @foreach($g['items'] as $i)
                            {!! $nav($i[0], $i[1], $i[2], $i[3] ?? null, $i[4] ?? null) !!}
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach
    </nav>

    <div class="side-foot">
        <div class="d-flex align-items-center gap-2">
            <span class="avatar">{{ $initials }}</span>
            <div class="lh-sm overflow-hidden">
                <div class="text-white text-truncate fw-semibold small">{{ $u->name }}</div>
                <div class="side-role">{{ $u->roleLabel() }}</div>
            </div>
        </div>
    </div>
</aside>

<div class="app-main">
    <header class="topbar d-print-none">
        <button class="btn btn-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="Menu"><i class="bi bi-list fs-4"></i></button>
        <div class="topbar-title d-none d-md-block">@yield('title', config('app.name'))</div>
        <div class="ms-auto d-flex align-items-center gap-2">
            <form method="POST" action="{{ route('semester.switch') }}" class="semester-switch">
                @csrf
                <i class="bi bi-calendar3"></i>
                <select name="semester_id" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Semester">
                    @foreach($navSemesters as $s)
                        <option value="{{ $s->id }}" @selected($navSemester?->id === $s->id)>{{ $s->name }}{{ $s->is_active ? ' · active' : '' }}</option>
                    @endforeach
                </select>
            </form>
            @if($u->canEditSchedules() && $navPending)
                <a href="{{ route('bookings.approvals') }}" class="btn btn-icon position-relative" title="Waiting for my approval">
                    <i class="bi bi-bell fs-5"></i><span class="notif-dot">{{ $navPending }}</span>
                </a>
            @endif
            <div class="dropdown">
                <button class="btn user-btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                    <span class="avatar avatar-sm">{{ $initials }}</span>
                    <span class="d-none d-sm-inline">{{ \Illuminate\Support\Str::limit($u->name, 22) }}</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0">
                    <li class="px-3 py-2">
                        <div class="fw-semibold">{{ $u->name }}</div>
                        <div class="small text-muted">{{ $u->email }}</div>
                        <span class="badge text-bg-light border mt-1">{{ $u->roleLabel() }}</span>
                        @if($u->isDeptAdmin())
                            <div class="mt-1">@foreach($u->departments as $d){!! $d->badge() !!} @endforeach</div>
                        @endif
                    </li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="{{ route('dashboard') }}"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
                    <li><form method="POST" action="{{ route('logout') }}">@csrf<button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Sign out</button></form></li>
                </ul>
            </div>
        </div>
    </header>

    <main class="content">
        <div class="print-head d-none d-print-flex">
            <img src="{{ asset('images/nub-logo.png') }}" alt="">
            <div><strong>Northern University Bangladesh</strong><br><span>{{ config('app.name') }} · {{ $navSemester?->name }}</span></div>
        </div>
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show d-print-none"><i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show d-print-none"><i class="bi bi-exclamation-triangle-fill me-1"></i> {{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger d-print-none">
                <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        @yield('content')
    </main>

    <footer class="app-footer d-print-none">
        <span>© {{ date('Y') }} Northern University Bangladesh</span>
        <span class="d-none d-sm-inline">{{ config('app.name') }} · {{ $navSemester?->name }}</span>
    </footer>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
    // sidebar groups: remember which ones the user opened; the current page's group is always open
    (() => {
        const KEY = 'nub.sidebar.open';
        const saved = new Set(JSON.parse(localStorage.getItem(KEY) || '[]'));
        document.querySelectorAll('.side-nav .collapse').forEach(el => {
            const id = el.id;
            if (saved.has(id) && el.dataset.active !== '1') {
                el.classList.add('show');
                document.querySelector(`[data-bs-target="#${id}"]`)?.classList.remove('collapsed');
                document.querySelector(`[data-bs-target="#${id}"]`)?.setAttribute('aria-expanded', 'true');
            }
            el.addEventListener('shown.bs.collapse', () => { saved.add(id); localStorage.setItem(KEY, JSON.stringify([...saved])); });
            el.addEventListener('hidden.bs.collapse', () => { saved.delete(id); localStorage.setItem(KEY, JSON.stringify([...saved])); });
        });
    })();
    if (window.Chart) {
        Chart.defaults.font.family = "'Inter', system-ui, sans-serif";
        Chart.defaults.color = '#64748b';
    }
</script>
@stack('scripts')
</body>
</html>
