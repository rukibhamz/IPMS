@extends('layout')
@section('title',isset($invite)?'Join workspace':'Sign in')
@section('body')
@if(!isset($invite) && ($blocked ?? false))
<div class="panel block stack auth"><h1>Sign in</h1><p>Sign-in is temporarily unavailable.</p></div>
@else
<form method="post" class="panel block stack auth">@csrf<h1>@yield('title')</h1>
@if(isset($invite))<p>{{ $invite->email }}</p><label>Full name<input required name="name"></label>@else
<label>Email address<input type="email" name="email" required autocomplete="username" value="{{ old('email') }}"></label>@endif
<label>Password<input type="password" name="password" required></label>
@if(isset($invite))<label>Confirm password<input type="password" name="password_confirmation" required></label><small>Use at least 12 characters.</small>@endif
@if(!isset($invite) && ($turnstile ?? false))
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<div class="cf-turnstile" data-sitekey="{{ config('billing.site') }}" data-theme="light"></div>
@endif
<button class="button">@yield('title') <i data-lucide="arrow-right"></i></button></form>
@endif
@if(!isset($invite)&&config('billing.demo')&&app()->environment('local'))<a class="textlink" href="/login?demo=1">Open local demo</a>@endif
@endsection
