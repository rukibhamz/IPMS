@extends('layout')
@section('title','Dashboard')
@section('body')
<div class="heading"><h1>Dashboard</h1><div class="actions">
<span class="date"><i data-lucide="calendar-days"></i>{{ now()->format('D, d M Y') }}</span>
<a class="button" href="/invoices/new"><i data-lucide="plus"></i>New invoice</a></div></div>
<div class="metrics">
@foreach($cards as [$label,$icon,$sum,$count,$filter,$color,$trend])
<a class="metric {{ $color }}" href="/invoices?status={{ $filter }}">
<div><i data-lucide="{{ $icon }}"></i>{{ $label }}</div>
<strong>{{ App\Billing\Money::show($sum) }}</strong>
<small>{{ $count }} {{ Str::plural('invoice',$count) }}</small>
@if($trend->count()>1)<svg class="spark" viewBox="0 0 100 38" data-spark="{{ $trend }}" aria-label="Recent invoice amounts"></svg>@endif
</a>
@endforeach
</div>
<div class="charts">
<section class="panel revenue">
<div class="between"><h2>Revenue overview</h2><form><select name="period" aria-label="Revenue period" onchange="this.form.submit()">@foreach([12,6,3] as $m)<option value="{{ $m }}" @selected($months===$m)>Last {{ $m }} months</option>@endforeach</select></form></div>
<div class="legend"><span>Revenue</span><span>Previous period</span></div>
<div id="plot" data-values="{{ json_encode([$series,$previous,$labels]) }}"></div>
</section>
<section class="panel breakdown"><div class="between"><h2>Invoice status</h2><a href="/invoices" aria-label="View all invoices"><i data-lucide="arrow-up-right"></i></a></div>
<div class="donutwrap">
@php($total=array_sum($counts))
@php($offset=0)
<div class="ring"><svg viewBox="0 0 120 120" role="img" aria-label="Invoice status breakdown">
<circle cx="60" cy="60" r="51" fill="none" stroke="{{ $total?'white':'#edf1f3' }}" stroke-width="14"/>
@foreach($counts as $status=>$count)
@php($length=$total?$count*100/$total:0)
@if($count)<a href="/invoices?status={{ $status }}" class="{{ $status }}"><title>{{ $status }} ({{ $count }})</title><circle cx="60" cy="60" r="51" fill="none" pathLength="100" stroke="currentColor" stroke-width="14" stroke-dasharray="{{ max(.1,$length-($length===100?0:.6)) }} 100" stroke-dashoffset="{{ -$offset }}" transform="rotate(-90 60 60)"/></a>@endif
@php($offset+=$length)
@endforeach
</svg><span><strong>{{ $total }}</strong>Total invoices</span></div>
<div class="key">@foreach($counts as $status=>$count)<a href="/invoices?status={{ $status }}"><i class="{{ $status }}"></i>{{ $status }}<b>{{ $count }}</b></a>@endforeach</div>
</div></section></div>
<section class="panel"><div class="between"><h2>Recent invoices</h2><a href="/invoices" class="textlink">View all <i data-lucide="arrow-right"></i></a></div>
@include('table',['invoices'=>$recent])
</section>
@endsection
