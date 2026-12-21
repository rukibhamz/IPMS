<div class="scroll"><table class="invoice-list"><thead><tr><th>Invoice number</th><th>Client</th><th>Issue date</th><th>Due date</th><th>Amount</th><th>Status</th><th></th></tr></thead><tbody>
@forelse($invoices as $invoice)
@php($statusLabel=App\Billing\Money::status($invoice))
<tr data-go="/invoices/{{ $invoice->id }}"><td><a href="/invoices/{{ $invoice->id }}">{{ $invoice->number?:'Draft #'.$invoice->id }}</a>@if($invoice->reference)<small>From {{ $invoice->reference }}</small>@endif</td>
<td>{{ $invoice->company_name?:$invoice->full_name }}</td><td>{{ $invoice->sent_at?date('d M Y',strtotime($invoice->sent_at)):'—' }}</td><td>{{ $invoice->due_date?date('d M Y',strtotime($invoice->due_date)):'—' }}</td><td><strong>{{ App\Billing\Money::show($invoice->total) }}</strong></td><td><span class="pill {{ $statusLabel }}">{{ $statusLabel }}</span></td>
<td><a href="/invoices/{{ $invoice->id }}" aria-label="Open invoice"><i data-lucide="chevron-right"></i></a></td></tr>
@empty<tr><td colspan="7">No invoices found.</td></tr>@endforelse
</tbody></table></div>
