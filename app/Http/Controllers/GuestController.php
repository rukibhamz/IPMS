<?php

namespace App\Http\Controllers;

use App\Billing\Billing;
use App\Models\Workspace;
use App\Support\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

class GuestController extends Controller
{
    private function workspace(string $slug)
    {
        return Workspace::whereSlug($slug)->firstOrFail();
    }

    public function catalog(string $slug)
    {
        return response()->json($this->workspace($slug)->catalog()->get(['id', 'name', 'description', 'price_minor', 'unit']))->setCache(['public' => true, 'max_age' => 300]);
    }

    public function form()
    {
        $w = Workspace::query()->firstOrFail();

        return view('guest', [
            'w' => $w,
            'services' => $w->catalog()->get(),
            'confirmation' => session('confirmed_'.$w->id),
            'turnstile' => Turnstile::configured(),
            'blocked' => Turnstile::enforce() && ! Turnstile::configured(),
        ]);
    }

    public function legacyForm(string $slug)
    {
        $this->workspace($slug);

        return redirect()->route('request', status: 301);
    }

    public function api(Request $r, string $slug)
    {
        $w = $this->workspace($slug);
        abort_unless($w->webhook_hash && $r->bearerToken() && hash_equals($w->webhook_hash, hash('sha256', $r->bearerToken())), 401);
        abort_unless(RateLimiter::attempt('hook:'.$w->id, 60, fn () => true), 429);

        return response()->json(['reference' => $this->submit($r, $w)], 201);
    }

    public function store(Request $r)
    {
        $w = Workspace::query()->firstOrFail();
        $r->validate(['website' => 'prohibited', 'services' => 'required|array|max:50']);
        Turnstile::verify($r);
        $r->merge(['services' => array_filter($r->input('services'), fn ($s) => isset($s['id']))]);

        return redirect()->route('request')->with('confirmed_'.$w->id, $this->submit($r, $w));
    }

    public function legacyStore(Request $r, string $slug)
    {
        $this->workspace($slug);

        return $this->store($r);
    }

    public const CLIENT = ['full_name' => 'required|string|max:120', 'company_name' => 'nullable|string|max:120', 'phone' => 'required|string|max:40', 'email' => 'required|email|max:200', 'address' => 'required|string|max:500'];

    private function submit(Request $r, Workspace $w)
    {
        $data = $r->validate(self::CLIENT + ['details' => 'nullable|string|max:2000', 'services' => 'required|array|min:1|max:50', 'services.*.id' => 'required|integer|distinct', 'services.*.quantity' => 'required|integer|min:1|max:999']);
        abort_unless(RateLimiter::attempt('request:'.$w->id.':'.strtolower($data['email']), 8, fn () => true, 3600), 429);

        return (new Billing($w))->request($data);
    }

    public function verify(string $slug, int $id)
    {
        $w = $this->workspace($slug);
        DB::transaction(function () use ($w, $id) {
            $record = $w->row('service_requests', $id, true);
            if ($record->verified_at) {
                return;
            }
            $w->rows('service_requests')->where('id', $id)->update(['verified_at' => now()]);
            if ($w->auto_send) {
                (new Billing($w))->send($record->invoice_id, true);
            }
        }, 3);

        return redirect()->route('request')->with('confirmed_'.$w->id, 'Email verified');
    }
}
