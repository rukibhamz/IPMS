@extends('layout')
@section('title','Service request')
@section('body')
<a href="/requests" class="back">← Requests</a><div class="heading"><h1>{{ $req->reference }}</h1><span class="pill {{ $req->status }}">{{ $req->status }}</span></div>
<section class="panel block stack"><h2>{{ $client->company_name?:$client->full_name }}</h2><p>{{ $client->full_name }} · {{ $client->email }} ({{ $req->verified_at?'Verified':'Unverified' }}) · {{ $client->phone }}
{{ $client->address }}</p><h3>Request details</h3><p>{{ $req->details?:'No additional details.' }}</p>
@foreach(json_decode($i->items) as $l)<div>{{ $l->quantity }} × {{ $l->description }} · {{ App\Billing\Money::show($l->price) }}</div>@endforeach
<h2>{{ App\Billing\Money::show($i->total) }}</h2>
<form class="actions" method="post">@csrf<a class="button" href="/invoices/{{ $i->id }}">Review invoice</a>
@if($req->status==='New')<button class="button secondary" name="status" value="In review">Mark in review</button>@endif
@if($i->status==='Draft')<button class="plain" name="status" value="Declined" onclick="return confirm('Decline request and void the draft?')">Decline</button>@endif</form>
</section>
@endsection
