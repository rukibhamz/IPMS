<?php

namespace App\Http\Controllers;

use App\Billing\Billing;
use App\Billing\Money;
use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InvoiceController extends Controller
{
    private function invoices(Workspace $w)
    {
        return $w->rows('invoices')->join('clients as c', 'invoices.client_id', '=', 'c.id')->where('c.workspace_id', $w->id)
            ->leftJoin('service_requests as r', fn ($join) => $join->on('r.invoice_id', '=', 'invoices.id')->where('r.workspace_id', $w->id))
            ->select('invoices.id', 'invoices.number', 'invoices.status', 'invoices.sent_at', 'invoices.due_date', 'invoices.total', 'c.full_name', 'c.company_name', 'c.email', 'r.reference', 'r.id as request_id')->orderByDesc('invoices.id');
    }

    public function dashboard(Workspace $w, Request $r)
    {
        $months = in_array($r->period, ['6', '12', '3'], true) ? (int) $r->period : 12;
        $start = today()->startOfMonth()->subMonths($months - 1);
        $payments = $w->rows('payments')->where('paid_at', '>=', $start->copy()->subMonths($months))->get()->groupBy(fn ($p) => substr($p->paid_at, 0, 7))->map->sum('amount_minor');
        $series = [];
        $previous = [];
        $labels = [];
        foreach (range(0, $months - 1) as $j) {
            $date = $start->copy()->addMonths($j);
            $labels[] = $date->format('M');
            $series[] = $payments[$date->format('Y-m')] ?? 0;
            $previous[] = $payments[$date->subMonths($months)->format('Y-m')] ?? 0;
        }
        $all = $w->rows('invoices')->where('status', '!=', 'Void')->get(['status', 'total', 'due_date', 'created_at', 'paid_at', 'sent_at']);
        $groups = $all->groupBy(fn ($i) => Money::status($i));
        $counts = [];
        foreach (['Paid', 'Sent', 'Overdue', 'Draft'] as $s) {
            $counts[$s] = $groups->get($s, collect())->count();
        }
        $due = $all->where('status', 'Sent');
        $late = $groups->get('Overdue', collect());
        $paid = $all->where('status', 'Paid');
        $cards = [];
        foreach ([['Total invoiced', 'files', $all->whereNotNull('sent_at'), 'all', 'slate'], ['Total paid', 'circle-check', $paid, 'Paid', 'green'], ['Outstanding', 'clock-3', $due, 'Outstanding', 'orange'], ['Overdue', 'circle-alert', $late, 'Overdue', 'red']] as [$label,$icon,$set,$filter,$color]) {
            $trend = $set->sortBy('created_at')->pluck('total')->take(-14)->values();
            $cards[] = [$label, $icon, $set->sum('total'), $set->count(), $filter, $color, $trend];
        }
        $recent = $this->invoices($w)->limit(6)->get();

        return view('dashboard', compact('cards', 'labels', 'series', 'previous', 'months', 'counts', 'recent'));
    }

    public function index(Workspace $w, Request $r, string $page)
    {
        $r->validate(['q' => 'nullable|string|max:160', 'status' => 'nullable|string|max:32']);
        $term = '%'.$r->q.'%';
        $status = $r->status;
        $clients = $w->rows('clients')->where(fn ($q) => $q->where('full_name', 'like', $term)->orWhere('company_name', 'like', $term)->orWhere('email', 'like', $term))->orderByDesc('id');
        $requests = $w->rows('service_requests')->join('clients as c', 'service_requests.client_id', '=', 'c.id')->where('c.workspace_id', $w->id)
            ->select('service_requests.*', 'c.full_name', 'c.company_name', 'c.email')->where(fn ($q) => $q->where('reference', 'like', $term)->orWhere('full_name', 'like', $term)->orWhere('company_name', 'like', $term))->orderByDesc('service_requests.id');
        $invoices = $this->invoices($w)->where(fn ($q) => $q->where('number', 'like', $term)->orWhere('c.company_name', 'like', $term)->orWhere('c.full_name', 'like', $term)->orWhere('r.reference', 'like', $term)->orWhere('c.email', 'like', $term));
        if ($page === 'requests' && $status) {
            $requests->where('service_requests.status', $status);
        }
        if ($page === 'invoices' && $status && $status !== 'all') {
            if ($status === 'Overdue') {
                $invoices->where('invoices.status', 'Sent')->where('due_date', '<', today()->toDateString());
            } elseif ($status === 'Outstanding') {
                $invoices->where('invoices.status', 'Sent');
            } elseif ($status === 'Sent') {
                $invoices->where('invoices.status', 'Sent')->where('due_date', '>=', today()->toDateString());
            } elseif ($status === 'From request') {
                $invoices->whereNotNull('r.id');
            } else {
                $invoices->where('invoices.status', $status);
            }
        }
        $payments = $w->rows('payments')->join('invoices as i', 'i.id', '=', 'payments.invoice_id')->join('clients as c', 'c.id', '=', 'i.client_id')
            ->where('i.workspace_id', $w->id)->where('c.workspace_id', $w->id)->select('payments.*', 'i.number', 'c.full_name', 'c.company_name')->where(fn ($q) => $q->where('i.number', 'like', $term)->orWhere('full_name', 'like', $term)->orWhere('company_name', 'like', $term)->orWhere('payments.reference', 'like', $term))->orderByDesc('payments.paid_at');
        $data = compact('page', 'status');
        foreach ($page === 'search' ? ['invoices', 'requests', 'clients'] : [$page] as $key) {
            $data[$key] = $$key->paginate(20, ['*'], $key.'Page')->withQueryString();
        }
        if (isset($data['clients'])) {
            $data['balances'] = $w->rows('invoices')->whereIn('status', ['Sent', 'Paid'])->get(['client_id', 'status', 'total'])->groupBy('client_id');
        }
        if ($page === 'invoices') {
            $due = $w->rows('invoices')->where('status', 'Sent');
            $data['outstanding'] = $due->sum('total');
            $data['late'] = $due->where('due_date', '<', today()->toDateString())->sum('total');
        }

        return view('index', $data);
    }

    public function client(Workspace $w, Request $r, ?int $id = null)
    {
        $data = $r->validate(GuestController::CLIENT);
        $data['email'] = strtolower($data['email']);
        if ($w->rows('clients')->where('email', $data['email'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            return back()->withErrors(['email' => 'A client already uses this email.']);
        }
        if ($id) {
            $client = $w->row('clients', $id);
            if ($client->email !== $data['email'] && $w->rows('service_requests')->where('client_id', $id)->exists()) {
                return back()->withErrors(['email' => 'A request is linked to this email. Add a separate client to use another address.']);
            }
            $w->rows('clients')->where('id', $id)->update($data);
        } else {
            $w->add('clients', $data);
        }

        return back()->with('success', 'Client saved.');
    }

    public function edit(Workspace $w, ?int $id = null)
    {
        $i = $id ? $w->row('invoices', $id) : null;
        abort_if($i && $i->status !== 'Draft', 409);

        return view('editor', ['i' => $i, 'clients' => $w->rows('clients')->orderBy('full_name')->get(), 'services' => $w->catalog()->get(), 'locked' => $id && $w->rows('service_requests')->where('invoice_id', $id)->exists()]);
    }

    public function save(Workspace $w, Request $r, Billing $billing, ?int $id = null)
    {
        $rules = ['client_id' => 'required|integer|min:0', 'due_date' => 'nullable|date_format:Y-m-d', 'notes' => 'nullable|string|max:2000', 'items' => 'required|array|min:1|max:50', 'items.*.description' => 'required|string|max:300', 'items.*.quantity' => 'required|integer|min:1|max:999', 'items.*.price' => ['required', Money::RULE], 'items.*.taxable' => 'sometimes|boolean'];
        if (in_array($r->input('client_id'), [0, '0'], true)) {
            $rules += GuestController::CLIENT;
        }
        $d = $r->validate($rules);
        $items = array_map(fn ($l) => ['description' => $l['description'], 'price' => Money::minor($l['price']), 'quantity' => (int) $l['quantity'], 'taxable' => ! empty($l['taxable'])], $d['items']);
        $id = DB::transaction(function () use ($w, $id, $billing, $items, $d) {
            $i = $id ? $w->row('invoices', $id, true) : null;
            abort_if($i && $i->status !== 'Draft', 409);
            $client = $d['client_id'] ? $w->row('clients', $d['client_id'])->id : $billing->client($d);
            if ($id && $w->rows('service_requests')->where('invoice_id', $id)->exists()) {
                abort_unless($client === $i->client_id, 422);
            }
            $values = Money::totals($items, $i->vat ?? $w->vat) + ['client_id' => $client, 'due_date' => $d['due_date'] ?? null, 'notes' => $d['notes'] ?? null];
            if ($id) {
                $w->rows('invoices')->where('id', $id)->update($values);
            } else {
                $id = $w->add('invoices', $values);
            }
            $w->audit('invoice', $id, 'Saved draft', ['total' => $values['total']]);

            return $id;
        });

        return redirect("/invoices/$id")->with('success', 'Draft saved.');
    }

    public function show(Workspace $w, int $id)
    {
        $i = $w->row('invoices', $id);
        $doc = json_decode($i->snapshot ?? '{}', true);

        $req = $w->rows('service_requests')->where('invoice_id', $id)->first();
        $client = (object) ($doc['client'] ?? $w->row('clients', $i->client_id));
        $team = $w->rows('memberships')->join('users', 'users.id', '=', 'memberships.user_id')->where('memberships.active', true)->pluck('users.email');
        $choices = collect([$client->email, ...$w->recipients(json_decode($req->services ?? '[]')), ...$team])->map(fn ($email) => strtolower(trim((string) $email)))->filter()->unique()->values();

        return view('invoice', ['i' => $i, 'client' => $client, 'company' => (object) ($doc['company'] ?? $w), 'req' => $req, 'payment' => $w->rows('payments')->where('invoice_id', $id)->first(), 'choices' => $choices]);
    }

    public function pdf(Workspace $w, int $id)
    {
        $i = $w->row('invoices', $id);
        abort_unless($i->snapshot, 404);

        return response(Billing::pdf(json_decode($i->snapshot, true)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$i->number.'.pdf"']);
    }

    public function action(Request $r, Billing $billing, int $id, string $action)
    {
        if ($action === 'send') {
            $data = $r->validate(['emails' => 'nullable|array|max:30', 'emails.*' => 'required|email|max:180', 'extra_emails' => 'nullable|string|max:1000']);
            $extra = collect(explode(',', (string) ($data['extra_emails'] ?? '')))->map(fn ($email) => strtolower(trim($email)))->filter();
            foreach ($extra as $email) {
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    return back()->withErrors(['extra_emails' => 'Use valid email addresses separated by commas.']);
                }
            }
            $selected = [...($data['emails'] ?? []), ...$extra->all()];
            $billing->send($id, false, $r->exists('emails') || $extra->isNotEmpty() ? $selected : null);
        } else {
            $data = match ($action) {
                'pay' => $r->validate(['method' => 'required|in:Bank transfer,Cash,Cheque,Other', 'reference' => 'nullable|string|max:150', 'paid_at' => 'required|date_format:Y-m-d|before_or_equal:today']),
                'void' => $r->validate(['void_reason' => 'required|string|max:500']),
                default => []
            };
            $id = $billing->transition($id, $action, $data);
        }

        return redirect("/invoices/$id")->with('success', match ($action) {
            'pay' => 'Payment recorded.','send' => 'Invoice issued and email queued.','void' => 'Invoice voided.',default => 'Draft created.'
        });
    }

    public function review(Workspace $w, int $id)
    {
        $req = $w->row('service_requests', $id);

        return view('review', ['req' => $req, 'client' => $w->row('clients', $req->client_id), 'i' => $w->row('invoices', $req->invoice_id)]);
    }

    public function updateRequest(Workspace $w, Billing $billing, int $id, Request $r)
    {
        $r->validate(['status' => 'required|in:In review,Declined']);
        $req = $w->row('service_requests', $id);
        if ($r->status === 'Declined') {
            $billing->transition($req->invoice_id, 'void', ['void_reason' => 'Request declined']);
        } else {
            $w->rows('service_requests')->where('id', $id)->where('status', 'New')->update(['status' => 'In review']);
        }

        return back()->with('success', 'Request updated.');
    }
}
