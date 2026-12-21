<?php

namespace App\Http\Controllers;

use App\Billing\Money;
use App\Models\Workspace;
use App\Support\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    public function settings()
    {
        return view('settings');
    }

    private function recipients(?string $value): ?string
    {
        if (! $value) {
            return null;
        }
        $emails = array_unique(array_map('trim', explode(',', $value)));
        foreach ($emails as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['recipients' => 'Use valid email addresses separated by commas.']);
            }
        }

        return implode(', ', $emails);
    }

    public function save(Workspace $w, Request $r)
    {
        $d = $r->validate(['business_name' => 'nullable|string|max:100', 'address' => 'nullable|string|max:500', 'tax_id' => 'nullable|string|max:80', 'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:1024|dimensions:max_width=2400,max_height=2400', 'favicon' => 'nullable|file|max:512|mimes:png,jpg,jpeg,ico,webp', 'bank_details' => 'nullable|string|max:800', 'footer' => 'nullable|string|max:500', 'terms' => 'required|integer|min:0|max:365', 'prefix' => 'required|alpha_dash:ascii|max:12', 'vat' => ['required', Money::RULE, 'numeric', 'max:100'], 'recipients' => 'nullable|string|max:1000']);
        $d += $r->validate(['website_url' => 'nullable|string|max:2048|url:https,http']);
        $d['vat'] = Money::minor($d['vat']);
        $d['prefix'] = strtoupper($d['prefix']);
        $d['auto_send'] = $r->boolean('auto_send');
        $d['recipients'] = $this->recipients($d['recipients'] ?? null);
        unset($d['logo'], $d['favicon']);
        if ($r->hasFile('logo')) {
            $f = $r->file('logo');
            $d['logo'] = 'data:'.$f->getMimeType().';base64,'.base64_encode($f->get());
        } elseif ($r->boolean('remove_logo')) {
            $d['logo'] = null;
        }
        if ($r->hasFile('favicon')) {
            $f = $r->file('favicon');
            if (strtolower($f->getClientOriginalExtension()) !== 'ico') {
                $r->validate(['favicon' => 'dimensions:max_width=512,max_height=512']);
            }
            $mime = $f->getMimeType() ?: 'image/png';
            if (strtolower($f->getClientOriginalExtension()) === 'ico') {
                $mime = 'image/x-icon';
            }
            $d['favicon'] = 'data:'.$mime.';base64,'.base64_encode($f->get());
        } elseif ($r->boolean('remove_favicon')) {
            $d['favicon'] = null;
        }
        $w->update($d);
        $w->audit('workspace', $w->id, 'Updated settings', array_keys($d));

        return back()->with('success', 'Workspace settings saved.');
    }

    public function rotate(Workspace $w)
    {
        abort_unless($w->rows('memberships')->where('user_id', Auth::id())->value('role') === 'Owner', 403);
        $token = Str::random(64);
        $w->update(['webhook_hash' => hash('sha256', $token)]);
        $w->audit('workspace', $w->id, 'Rotated token');

        return back()->with('webhook', $token);
    }

    public function turnstile(Workspace $w, Request $r)
    {
        abort_unless($w->rows('memberships')->where('user_id', Auth::id())->value('role') === 'Owner', 403);
        $data = $r->validate([
            'turnstile_site' => 'nullable|string|max:200',
            'turnstile_secret' => 'nullable|string|max:200',
        ]);
        $site = $data['turnstile_site'] ?? '';
        $secret = filled($data['turnstile_secret'] ?? null) ? $data['turnstile_secret'] : (filled($site) ? config('billing.secret') : '');
        Turnstile::save($site, $secret);
        $w->audit('workspace', $w->id, 'Updated Turnstile');

        return back()->with('success', Turnstile::configured() ? 'Turnstile is protecting the public request form and sign-in.' : 'Turnstile keys were cleared.');
    }

    public function services(Workspace $w, Request $r)
    {
        $r->validate(['q' => 'nullable|string|max:150', 'status' => 'nullable|in:Active,Inactive']);
        $services = $w->rows('services')->where('name', 'like', '%'.$r->q.'%')->when($r->status, fn ($q) => $q->where('active', $r->status === 'Active'))->orderBy('sort_order')->orderBy('id')->get();
        $history = $w->rows('service_price_histories')->join('users', 'users.id', '=', 'changed_by')->orderByDesc('service_price_histories.id')->get(['service_price_histories.*', 'users.name'])->groupBy('service_id');
        $counts = $w->rows('service_requests')->pluck('services')->flatMap(fn ($s) => json_decode($s))->countBy();

        return view('services', compact('services', 'history', 'counts'));
    }

    public function service(Workspace $w, Request $r, ?int $id = null)
    {
        $d = $r->validate(['name' => 'required|string|max:140', 'description' => 'nullable|string|max:1000', 'price' => ['required', Money::RULE], 'unit' => 'required|in:Project,Hour,Month,Item', 'sort_order' => 'required|integer|min:0|max:9999', 'recipients' => 'nullable|string|max:1000']);
        $d['recipients'] = $this->recipients($d['recipients'] ?? null);
        $d['price_minor'] = Money::minor($d['price']);
        unset($d['price']);
        $d['taxable'] = $r->boolean('taxable');
        $d['active'] = $r->boolean('active');
        DB::transaction(function () use ($w, $id, $d) {
            if (! $id) {
                $w->add('services', $d);

                return;
            }
            $s = $w->row('services', $id, true);
            if ($s->price_minor !== $d['price_minor']) {
                $w->add('service_price_histories', ['service_id' => $id, 'changed_by' => Auth::id(), 'old_price' => $s->price_minor, 'new_price' => $d['price_minor']]);
            }
            $w->rows('services')->where('id', $id)->update($d);
        });

        return back()->with('success', 'Service saved.');
    }
}
