@extends('layout')
@section('title',isset($invite)?'Join workspace':'Sign in')
@section('body')
<form method="post" class="panel block stack auth">@csrf<h1>@yield('title')</h1>
@if(isset($invite))<p>{{ $invite->email }}</p><label>Full name<input required name="name"></label>@else
<label>Email address<input type="email" name="email" required autocomplete="username"></label>@endif
<label>Password<input type="password" name="password" required></label>
@if(isset($invite))<label>Confirm password<input type="password" name="password_confirmation" required></label><small>Use at least 12 characters.</small>@endif
<button class="button">@yield('title') <i data-lucide="arrow-right"></i></button></form>
@if(!isset($invite)&&config('billing.demo')&&app()->environment('local'))<a class="textlink" href="/">Open local demo</a>@endif
@endsection
