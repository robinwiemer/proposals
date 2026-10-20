<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#167c67">
    <title>@yield('title', 'Übersicht') · proposals</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data="{ menuOpen: false }">
    <div class="mobile-overlay" :class="{'is-open': menuOpen}" @click="menuOpen=false"></div>
    <aside class="sidebar" :class="{'is-open': menuOpen}">
        <a href="{{ route('dashboard') }}" class="wordmark"><span class="brand-symbol">p</span>proposals<span style="color:#a8c6b8">.</span></a>
        <a href="{{ route('proposals.create') }}" class="btn btn-primary new-document"><i data-lucide="plus"></i> Neues Angebot</a>
        <div class="nav-label">ARBEITSBEREICH</div>
        <nav aria-label="Hauptnavigation">
            @foreach([['dashboard','layout-dashboard','Übersicht'],['proposals.*','file-text','Angebote'],['templates.*','layers','Vorlagen & Inhalte'],['customers.*','users','Kunden'],['products.*','package','Leistungen']] as [$pattern,$icon,$label])
                @php($href = $pattern === 'dashboard' ? route('dashboard') : route(str_replace('.*','.index',$pattern)))
                <a href="{{ $href }}" class="nav-link {{ request()->routeIs($pattern) ? 'active' : '' }}"><i data-lucide="{{ $icon }}"></i>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="sidebar-bottom">
            @if(auth()->user()->role === 'admin')
            <nav aria-label="Verwaltung">
                <a href="{{ route('team.index') }}" class="nav-link {{ request()->routeIs('team.*') ? 'active' : '' }}"><i data-lucide="users-round"></i>Team</a>
                <a href="{{ route('settings.edit') }}" class="nav-link {{ request()->routeIs('settings.*') ? 'active' : '' }}"><i data-lucide="settings-2"></i>Einstellungen</a>
            </nav>
            @endif
            <div class="workspace-card"><div class="row"><span style="width:7px;height:7px;border-radius:50%;background:#78ad92"></span><strong>{{ $brand['company'] }}</strong></div><p class="muted" style="font-size:10px;margin-top:5px">Ein Team. Gute Zusammenarbeit.</p></div>
            <div class="row profile-link">
                <a href="{{ route('profile.edit') }}" class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</a>
                <a href="{{ route('profile.edit') }}" class="grow"><p>{{ auth()->user()->name }}</p><small class="muted" style="font-size:10px">{{ auth()->user()->role === 'admin' ? 'Administrator' : 'Mitarbeiter' }}</small></a>
                <form method="post" action="{{ route('logout') }}">@csrf<button class="icon-btn" aria-label="Abmelden" title="Abmelden"><i data-lucide="log-out"></i></button></form>
            </div>
        </div>
    </aside>
    <div class="app-main">
        <header class="topbar">
            <div class="row"><button class="icon-btn mobile-menu" @click="menuOpen=!menuOpen" aria-label="Navigation öffnen"><i data-lucide="menu"></i></button><div class="breadcrumb"><span>Arbeitsbereich</span><i data-lucide="chevron-right" style="width:12px"></i><span>@yield('title', 'Übersicht')</span></div></div>
            <div class="row"><span class="pill">{{ now()->translatedFormat('D, d. M Y') }}</span><a href="{{ route('profile.edit') }}" class="avatar" style="width:30px;height:30px">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</a></div>
        </header>
        <main class="workspace">
            @if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
            @if($errors->any())<div class="notice error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @yield('content')
        </main>
    </div>
    @stack('scripts')
</body>
</html>
