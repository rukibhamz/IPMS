@extends('layout')
@section('title',$i->number?:'Draft invoice')
@section('body')
@php($base='/invoices/'.$i->id)
@php($state=App\Billing\Money::status($i))
<a href="/invoices" class="back">← Invoices</a><div class="heading"><div class="row"><h1>@yield('title')</h1><span class="pill {{ $state }}">{{ $state }}</span></div>
<div class="actions">
@if($i->snapshot)<a class="button secondary" href="{{ $base }}/pdf"><i data-lucide="download"></i>Download PDF</a>@endif
@if($i->status==='Draft')<a class="button secondary" href="{{ $base }}/edit">Edit draft</a><button class="button" data-open="send"><i data-lucide="send"></i>Send invoice</button>
@elseif($i->status==='Sent')<button class="button" data-open="pay">Mark as paid</button>@endif</div></div>
@if($req)<a class="back" href="/requests/{{ $req->id }}">From request · {{ $req->reference }} · {{ $req->verified_at?'Email verified':'Email unverified' }} →</a>@endif
<section class="panel block stack sheet">
<div class="between"><div>@if($company->logo)<img class="logo" alt="{{ $company->business_name ?: 'Company logo' }}" src="{{ $company->logo }}">@else<h2>{{ $company->business_name }}</h2>@endif<p>{{ $company->address }}</p>@if($company->tax_id)<small>Tax ID {{ $company->tax_id }}</small>@endif</div>
<div><h2>Invoice</h2><p>{{ $i->number?:'Number assigned on sending' }}</p></div></div>
<div class="between"><div><small>Bill to</small><h3>{{ $client->company_name?:$client->full_name }}</h3><p>{{ $client->full_name }} · {{ $client->email }}
{{ $client->address }}</p></div>
<div><p>Issued {{ $i->sent_at?substr($i->sent_at,0,10):'—' }}</p><strong>Due {{ $i->due_date?:$w->terms.' days after sending' }}</strong></div></div>
<div class="scroll"><table><thead><tr><th>Description</th><th>Qty</th><th>Unit price</th><th>Amount</th></tr></thead><tbody>
@foreach(json_decode($i->items) as $l)<tr><td>{{ $l->description }}{{ $l->taxable?'':' (exempt)' }}</td><td>{{ $l->quantity }}</td><td>{{ App\Billing\Money::show($l->price) }}</td><td>{{ App\Billing\Money::show($l->price*$l->quantity) }}</td></tr>@endforeach
</tbody></table></div>
<div class="fields"><div>@if($company->bank_details)<h3>Bank transfer details</h3><p>{{ $company->bank_details }}</p>@endif<p>{{ $i->notes }}</p></div>
<div class="sums"><div>Subtotal <b>{{ App\Billing\Money::show($i->subtotal) }}</b></div><div>VAT ({{ App\Billing\Money::decimal($i->vat) }}%) <b>{{ App\Billing\Money::show($i->tax) }}</b></div><h2>Total <span>{{ App\Billing\Money::show($i->total) }}</span></h2></div></div>
@if($payment)<p>Paid on {{ $payment->paid_at }} by {{ $payment->method }} · {{ $payment->reference }}</p>@endif
@if($i->void_reason)<p>Voided · {{ $i->void_reason }}</p>@endif
@if($i->status==='Sent')<small>Unpaid invoices void automatically 7 days after sending.</small>@endif
<p>{{ $company->footer }}</p></section>
<div class="actions"><form method="post" action="{{ $base }}/duplicate">@csrf<button class="button secondary"><i data-lucide="copy"></i>Duplicate</button></form>
@if(in_array($i->status,['Draft','Sent']))<button class="textlink" data-open="void">Void invoice</button>@endif</div>
@foreach(['send'=>'Send invoice','pay'=>'Mark as paid','void'=>'Void invoice'] as $action=>$name)
<dialog id="{{ $action }}"><form method="post" class="stack" action="{{ $base }}/{{ $action }}">@csrf<h2>{{ $name }}</h2>
@if($action==='send')<p>Issue this invoice and lock it for editing. The PDF is always emailed to the client.</p>
<label class="check"><input type="checkbox" checked disabled> {{ $client->email }} · Client</label>
<input type="hidden" name="emails[]" value="{{ $client->email }}">
@foreach($choices as $email)@continue(strtolower($email)===strtolower($client->email))
<label class="check"><input type="checkbox" name="emails[]" value="{{ $email }}" checked> {{ $email }}</label>
@endforeach
<label>Additional emails<input name="extra_emails" maxlength="1000" placeholder="accounts@example.com, finance@example.com"><small>Separate extra addresses with commas. Each selected address receives the invoice PDF.</small></label>
@if($req&&!$req->verified_at)<strong>This request’s email is unverified. Check the address before sending.</strong>@endif
@if(config('mail.default')==='log')<small>Local mail is logged only.</small>@endif
@elseif($action==='pay')<p>Record full payment of {{ App\Billing\Money::show($i->total) }}.</p><label>Payment date<input name="paid_at" type="date" required max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}"></label>
<label>Method<select name="method">@foreach(['Bank transfer','Cash','Cheque','Other'] as $method)<option>{{ $method }}</option>@endforeach</select></label><label>Reference<input name="reference"></label>
@else<label>Reason for voiding<textarea name="void_reason" required></textarea></label>@endif
<div class="actions"><button class="button">{{ $name }}</button><button type="button" data-close class="button secondary">Cancel</button></div></form></dialog>
@endforeach
@endsection
