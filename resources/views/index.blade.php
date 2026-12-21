@extends('layout')
@section('title',ucfirst($page))
@section('body')
<div class="heading"><h1>{{ $page==='search'?'Search results':ucfirst($page) }}</h1>
@if($page==='invoices')<a class="button" href="/invoices/new"><i data-lucide="plus"></i>New invoice</a>
@elseif($page==='clients')<button class="button" data-open="client"><i data-lucide="plus"></i>New client</button>
@elseif($page==='requests')<a class="button" href="{{ route('request',$w->slug) }}">Open request form <i data-lucide="arrow-up-right"></i></a>@endif</div>
@if(isset($outstanding))<div class="row summary">Outstanding <b>{{ App\Billing\Money::show($outstanding) }}</b> · Overdue <b>{{ App\Billing\Money::show($late) }}</b></div>@endif
<form class="row filter"><input aria-label="Search" type="search" name="q" placeholder="Search {{ $page==='search'?'workspace':$page }}" value="{{ request('q') }}">
@if(in_array($page,['invoices','requests']))<select name="status" aria-label="Status" onchange="this.form.submit()"><option value="">All statuses</option>
@foreach($page==='invoices'?['Draft','Sent','Outstanding','Overdue','Paid','Void','From request']:['New','In review','Invoiced','Declined'] as $s)<option @selected($status===$s)>{{ $s }}</option>@endforeach</select>@endif
<button class="button secondary">Search</button></form>
@foreach(['invoices','requests','clients','payments'] as $name)
@isset($$name)
@php($rows=$$name)
<section class="panel">
<div class="between"><h2>{{ ucfirst($name) }} ({{ $rows->total() }})</h2></div>
@if($name==='invoices')@include('table')
@else
<div class="scroll"><table><thead><tr>
@foreach(match($name){'requests'=>['Reference','Client','Date','Status','Email'],'payments'=>['Invoice','Client','Date paid','Method','Reference','Amount'],default=>['Client','Email','Phone','Billed','Outstanding','']} as $col)<th>{{ $col }}</th>@endforeach
</tr></thead><tbody>
@forelse($rows as $row)
@if($name==='requests')<tr data-go="/requests/{{ $row->id }}"><td><a href="/requests/{{ $row->id }}">{{ $row->reference }}</a></td><td>{{ $row->company_name?:$row->full_name }}</td><td>{{ date('d M Y',strtotime($row->created_at)) }}</td><td><span class="pill {{ $row->status }}">{{ $row->status }}</span></td><td>{{ $row->verified_at?'Verified':'Unverified' }}</td></tr>
@elseif($name==='payments')<tr data-go="/invoices/{{ $row->invoice_id }}"><td><a href="/invoices/{{ $row->invoice_id }}">{{ $row->number }}</a></td><td>{{ $row->company_name?:$row->full_name }}</td><td>{{ $row->paid_at }}</td><td>{{ $row->method }}</td><td>{{ $row->reference?:'—' }}</td><td>{{ App\Billing\Money::show($row->amount_minor) }}</td></tr>
@else
@php($bills=$balances->get($row->id,collect()))
<tr><td>{{ $row->company_name?:$row->full_name }}@if($row->company_name)<small>{{ $row->full_name }}</small>@endif</td><td>{{ $row->email }}</td><td>{{ $row->phone }}</td><td>{{ App\Billing\Money::show($bills->sum('total')) }}</td><td>{{ App\Billing\Money::show($bills->where('status','Sent')->sum('total')) }}</td><td><button class="textlink" data-open="client{{ $row->id }}">Edit</button></td></tr>
@endif
@empty<tr><td colspan="6">No {{ $name }} found.</td></tr>@endforelse
</tbody></table></div>
@endif
@if($rows->hasPages())<div class="between">@if($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">Previous</a>@endif Page {{ $rows->currentPage() }} of {{ $rows->lastPage() }} @if($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Next</a>@endif</div>@endif
</section>
@endisset
@endforeach
@isset($clients)
@foreach($clients->getCollection()->prepend(null) as $person)
<dialog id="client{{ $person->id??'' }}"><form method="post" action="/clients{{ $person?'/'.$person->id:'' }}" class="stack">@csrf<div class="between"><h2>{{ $person?'Edit':'New' }} client</h2><button type="button" data-close aria-label="Close"><i data-lucide="x"></i></button></div><div class="fields">@include('contact')</div><button class="button">Save client</button></form></dialog>
@endforeach
@endisset
@endsection
