<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') · {{ isset($w) ? ($w->business_name ?: 'Invoicing') : 'Invoicing' }}</title>
@php
    $favicon = isset($w) ? $w->favicon : null;
    if (! $favicon && ! App\Support\Installer::guarding()) {
        $favicon = App\Models\Workspace::query()->value('favicon');
    }
@endphp
<link rel="icon" href="{{ $favicon ?: '/favicon.ico' }}">
@vite('resources/js/app.js')</head>
<body class="{{ isset($member)?'team':'public' }} @yield('bodyClass')">
@if(isset($member))
<aside id="side">
<a class="brand" href="/settings" title="Workspace settings">@if($w->logo)<img src="{{ $w->logo }}" alt="{{ $w->business_name ?: 'Company logo' }}">@else<span>{{ $w->business_name?:'Workspace' }}</span>@endif<i data-lucide="chevrons-up-down"></i></a>
<nav>
@foreach(['Workspace'=>['dashboard'=>['layout-dashboard','Dashboard'],'invoices'=>['file-text','Invoices'],'requests'=>['inbox','Requests'],'clients'=>['users','Clients'],'payments'=>['wallet','Payments']],'Management'=>['services'=>['layers','Services'],'users'=>['user-round-cog','Users'],'settings'=>['settings','Settings']]] as $section=>$links)
<small>{{ $loop->first?'Main menu':$section }}</small>
@foreach($links as $key=>[$icon,$label])
<a href="/{{ $key }}" @if(request()->segment(1)===$key) aria-current="page" @endif><i data-lucide="{{ $icon }}"></i>{{ $label }}@if($key==='requests'&&$pending)<span class="badge">{{ $pending }}</span>@endif</a>
@endforeach
@endforeach
</nav>
<div class="sidefoot"><a href="{{ route('request',$w->slug) }}" target="_blank"><i data-lucide="square-arrow-out-up-right"></i>Public request form</a></div>
</aside>
<button id="shade" aria-label="Close navigation"></button>
<header>
<button class="plain" aria-label="Toggle navigation" id="menu"><i data-lucide="panel-left"></i></button>
<form class="search" action="/search"><i data-lucide="search"></i><input type="search" name="q" aria-label="Search workspace" placeholder="Search invoices, clients..." value="{{ request()->is('search')?request('q'):'' }}"><kbd>Ctrl K</kbd></form>
<details class="dropdown"><summary aria-label="Notifications" class="bell"><i data-lucide="bell"></i>@if($pending)<b></b>@endif</summary>
<div><strong>Notifications</strong><a href="/requests?status=New">{{ $pending?:'No' }} new {{ Str::plural('request', (int) $pending) }} <i data-lucide="arrow-right"></i></a></div></details>
<details class="dropdown profile"><summary><span class="avatar">{{ collect(explode(' ',$user->name))->take(2)->map(fn($s)=>mb_substr($s,0,1))->join('') }}</span><span>{{ $user->name }}<small>{{ $member->role }}</small></span><i data-lucide="chevron-down"></i></summary>
<div><a href="/settings">Workspace settings</a><a href="/users">Manage users</a><form method="post" action="/logout">@csrf<button class="plain">Sign out</button></form></div></details>
</header>
@endif
<main>
@if($errors->any() && View::getSection('bodyClass') !== 'enquiry')<div class="notice error" role="alert">{{ $errors->first() }}</div>@endif
@if(session('success'))<div class="notice" role="status">{{ session('success') }}</div>@endif
@yield('body')
</main>
</body></html>
