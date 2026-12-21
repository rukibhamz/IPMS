<?php

namespace App\Billing;

use App\Mail\Notice;
use App\Models\Workspace;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class Billing
{
    public function __construct(public Workspace $w) {}

    public static function pdf(array $document): string
    {
        return Pdf::loadView('pdf', $document)->setPaper('a4')->output();
    }

    public function client(array $data): int
    {
        $email = strtolower($data['email']);

        return $this->w->rows('clients')->where('email', $email)->value('id') ?? $this->w->add('clients', ['email' => $email] + Arr::only($data, ['full_name', 'company_name', 'phone', 'address']));
    }

    public function request(array $data): string
    {
        $w = $this->w;

        return DB::transaction(function () use ($w, $data) {
            $reference = $w->number('request');
            $client = $this->client($data);
            $items = [];
            $ids = [];
            foreach ($data['services'] as $choice) {
                $s = $w->catalog()->where('id', $choice['id'])->first();
                if (! $s) {
                    throw ValidationException::withMessages(['services' => 'Select an available service.']);
                }
                $items[] = ['description' => $s->name, 'quantity' => (int) $choice['quantity'], 'price' => $s->price_minor, 'taxable' => (bool) $s->taxable];
                $ids[] = $s->id;
            }
            $invoice = $w->add('invoices', ['client_id' => $client] + Money::totals($items, $w->vat));
            $id = $w->add('service_requests', ['client_id' => $client, 'invoice_id' => $invoice, 'services' => json_encode($ids), 'reference' => $reference, 'details' => $data['details'] ?? null]);
            $link = URL::temporarySignedRoute('verify', now()->addHours(48), [$w->slug, $id]);
            Mail::to($data['email'])->queue(new Notice("Request received · $reference", 'Confirm your email within 48 hours to verify this service request.', $link));
            foreach ($w->recipients($ids) as $email) {
                Mail::to($email)->queue(new Notice("New service request · $reference", $data['full_name'].' requested '.implode(', ', array_column($items, 'description')).'.', url("/requests/$id")));
            }

            return $reference;
        }, 3);
    }

    public function send(int $id, bool $automatic = false, ?array $emails = null): void
    {
        $w = $this->w;
        DB::transaction(function () use ($w, $id, $automatic, $emails) {
            $inv = $w->row('invoices', $id, true);
            if ($automatic && $inv->status !== 'Draft') {
                return;
            }
            abort_unless($inv->status === 'Draft', 409);
            $req = $w->rows('service_requests')->where('invoice_id', $id)->first();
            if ($automatic && (! $req?->verified_at || ! $w->auto_send)) {
                return;
            }
            if ($req && $req->status === 'Declined') {
                abort(409);
            }
            $client = $w->row('clients', $inv->client_id);
            $number = $w->number('invoice');
            $changes = ['number' => $number, 'sent_at' => now()->toDateTimeString(), 'status' => 'Sent', 'due_date' => $inv->due_date ?? today()->addDays($w->terms)->toDateString()];
            $doc = ['company' => $w->only(['business_name', 'address', 'logo', 'tax_id', 'bank_details', 'footer']), 'client' => (array) $client, 'invoice' => $changes + (array) $inv];
            $w->rows('invoices')->where('id', $id)->update($changes + ['snapshot' => json_encode($doc)]);
            if ($req) {
                $w->rows('service_requests')->where('id', $req->id)->update(['status' => 'Invoiced']);
            }
            $chosen = $emails ?? $w->recipients(json_decode($req->services ?? '[]'));
            $recipients = collect([$client->email, ...$chosen])->map(fn ($email) => strtolower(trim((string) $email)))->filter()->unique()->values();
            $w->audit('invoice', $id, 'Sent', ['number' => $number, 'emails' => $recipients->all()]);
            foreach ($recipients as $email) {
                Mail::to($email)->queue(new Notice("Invoice $number", 'Your invoice for '.Money::show($inv->total).' is attached. Payment is due on '.$changes['due_date'].'.', null, $doc));
            }
        }, 3);
    }

    public function voidExpired(): int
    {
        $count = 0;
        $ids = $this->w->rows('invoices')->where('status', 'Sent')->where('sent_at', '<=', now()->subDays(7)->toDateTimeString())->pluck('id');
        foreach ($ids as $id) {
            $this->transition((int) $id, 'void', ['void_reason' => 'Automatically voided after 7 days unpaid']);
            $count++;
        }

        return $count;
    }

    public function transition(int $id, string $action, array $data): int
    {
        $w = $this->w;

        return DB::transaction(function () use ($w, $id, $action, $data) {
            $i = $w->row('invoices', $id, true);
            if ($action === 'duplicate') {
                $new = $w->add('invoices', Arr::only((array) $i, ['client_id', 'items', 'subtotal', 'vat', 'tax', 'total', 'notes']));
                $w->audit('invoice', $new, 'Duplicated', ['from' => $id]);

                return $new;
            }
            if ($action === 'pay') {
                abort_unless($i->status === 'Sent', 409);
                $w->add('payments', ['invoice_id' => $id, 'amount_minor' => $i->total, 'recorded_by' => Auth::id()] + $data);
                $changes = ['status' => 'Paid', 'paid_at' => $data['paid_at']];
            } else {
                abort_unless(in_array($i->status, ['Sent', 'Draft']), 409);
                $changes = ['status' => 'Void', 'void_reason' => $data['void_reason']];
                $w->rows('service_requests')->where('invoice_id', $id)->update(['status' => 'Declined']);
            }
            $w->rows('invoices')->where('id', $id)->update($changes);
            $w->audit('invoice', $id, $changes['status'], $data);

            return $id;
        });
    }
}
