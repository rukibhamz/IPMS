@extends('layout')
@section('title',$i?'Edit draft':'New invoice')
@section('body')
<a class="back" href="/invoices">← Invoices</a><div class="heading"><h1>@yield('title')</h1></div>
<form class="stack" method="post" id="editor" data-vat="{{ $i->vat??$w->vat }}">@csrf
<section class="panel stack block"><div class="fields">
<label>Client<select name="client_id" required>
@if(!$locked)<option value="">Select a client</option><option value="0" @selected(old('client_id')==='0')>+ New client</option>@endif
@foreach($clients as $c)@if(!$locked||$c->id===$i->client_id)<option value="{{ $c->id }}" @selected(old('client_id',$i->client_id??null)==$c->id)>{{ $c->company_name?:$c->full_name }} · {{ $c->email }}</option>@endif @endforeach</select></label>
<label>Due date<input type="date" name="due_date" value="{{ old('due_date',$i->due_date??'') }}"><small>Leave blank for {{ $w->terms }} days after sending.</small></label></div>
<fieldset hidden class="fields">@include('contact')</fieldset>
</section>
<section class="panel stack block"><div class="between"><h2>Line items</h2>
<select aria-label="Add a service" id="catalog"><option value="">Add from services</option>@foreach($services as $s)<option value="{{ $s->id }}" data-price="{{ App\Billing\Money::decimal($s->price_minor) }}" data-tax="{{ $s->taxable }}">{{ $s->name }}</option>@endforeach</select></div>
<div id="lines" class="stack">
@php($items=old('items',$i?array_map(fn($l)=>['price'=>App\Billing\Money::decimal($l['price'])]+$l,json_decode($i->items,true)):[['taxable'=>true]]))
@foreach($items as $k=>$line)
<div class="line">
<label>Description<input name="items[{{ $k }}][description]" value="{{ $line['description']??'' }}" required maxlength="300"></label>
<label>Qty<input type="number" min="1" max="999" required name="items[{{ $k }}][quantity]" value="{{ $line['quantity']??1 }}"></label>
<label>Unit price (₦)<input type="number" min="0" max="999999999.99" step=".01" required placeholder="0.00" name="items[{{ $k }}][price]" value="{{ $line['price']??'' }}"></label>
<label>VAT<input type="checkbox" name="items[{{ $k }}][taxable]" value="1" @checked(!empty($line['taxable']))></label>
<output></output>
<button type="button" class="plain" aria-label="Remove item"><i data-lucide="trash-2"></i></button></div>
@endforeach
</div>
<button id="add" type="button" class="textlink"><i data-lucide="plus"></i>Add item</button>
<div class="fields"><label>Notes<textarea name="notes" rows="4">{{ old('notes',$i->notes??'') }}</textarea></label>
<div class="sums"><div>Subtotal <output></output></div><div>VAT ({{ App\Billing\Money::decimal($i->vat??$w->vat) }}%) <output></output></div><h2>Total <output></output></h2></div></div></section>
<div class="actions"><button class="button">Save draft <i data-lucide="arrow-right"></i></button><a class="button secondary" href="/invoices{{ $i?'/'.$i->id:'' }}">Cancel</a></div>
</form>
@endsection
