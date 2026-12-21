@extends('layout')
@section('title','Services')
@section('body')
<div class="heading"><h1>Services</h1><button data-open="service" class="button"><i data-lucide="plus"></i>New service</button></div>
<form class="filter row"><input name="q" type="search" aria-label="Search services" placeholder="Search services" value="{{ request('q') }}"><select name="status" aria-label="Filter services" onchange="this.form.submit()"><option value="">All statuses</option><option @selected(request('status')==='Active')>Active</option><option @selected(request('status')==='Inactive')>Inactive</option></select><button class="button secondary">Search</button></form>
<section class="panel scroll"><table><thead><tr><th>Service</th><th>Price</th><th>Unit</th><th>Requests</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($services as $s)<tr><td>{{ $s->name }}</td><td>{{ App\Billing\Money::show($s->price_minor) }}</td><td>{{ $s->unit }}</td><td>{{ $counts[$s->id]??0 }}</td><td><span class="pill {{ $s->active?'Active':'Deactivated' }}">{{ $s->active?'Active':'Inactive' }}</span></td><td><button data-open="service{{ $s->id }}" class="textlink">Edit</button></td></tr>
@empty<tr><td colspan="6">No services found.</td></tr>@endforelse</tbody></table></section>
@foreach($services->prepend(null) as $s)
<dialog id="service{{ $s->id??'' }}"><form method="post" action="/services{{ $s?'/'.$s->id:'' }}" class="stack">@csrf
<div class="between"><h2>{{ $s?'Edit':'New' }} service</h2><button type="button" data-close aria-label="Close"><i data-lucide="x"></i></button></div>
<label>Service name<input name="name" required value="{{ $s->name??'' }}"></label>
<label>Description<textarea name="description">{{ $s->description??'' }}</textarea></label>
<div class="fields three">
<label>Price (₦)<input name="price" type="number" step=".01" min="0" required value="{{ $s?App\Billing\Money::decimal($s->price_minor):'' }}"></label>
<label>Unit<select name="unit">@foreach(['Project','Hour','Month','Item'] as $unit)<option @selected(($s->unit??'')===$unit)>{{ $unit }}</option>@endforeach</select></label>
<label>Display order<input type="number" name="sort_order" min="0" required value="{{ $s->sort_order??0 }}"></label></div>
<label>Additional recipients<input name="recipients" value="{{ $s->recipients??'' }}" placeholder="Comma-separated emails"></label>
<div class="row"><label class="check"><input type="checkbox" name="taxable" value="1" @checked($s->taxable??true)>Taxable</label><label class="check"><input type="checkbox" name="active" value="1" @checked($s->active??true)>Active</label></div>
<button class="button">Save service</button>
@if($s)<h3>Price history</h3>@forelse($history[$s->id]??[] as $h)<small>{{ $h->created_at }} · {{ $h->name }} · {{ App\Billing\Money::show($h->old_price) }} → {{ App\Billing\Money::show($h->new_price) }}</small>@empty<small>No price changes.</small>@endforelse @endif
</form></dialog>
@endforeach
@endsection
