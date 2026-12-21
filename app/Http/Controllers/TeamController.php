<?php

namespace App\Http\Controllers;

use App\Mail\Notice;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TeamController extends Controller
{
    public function loginPage(Request $r)
    {
        if ($r->boolean('demo') && app()->environment('local') && config('billing.demo') && in_array($r->ip(), ['127.0.0.1', '::1'], true)) {
            $r->session()->forget('signed_out');

            return redirect('/dashboard');
        }
        if (Auth::check()) {
            return redirect('/dashboard');
        }

        return view('auth', [
            'turnstile' => Turnstile::configured(),
            'blocked' => Turnstile::enforce() && ! Turnstile::configured(),
        ]);
    }

    public function login(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string']);
        Turnstile::verify($r);
        $d['email'] = strtolower($d['email']);
        if (! Auth::attempt($d)) {
            return back()->withErrors(['email' => 'Check your email and password.']);
        }
        $membership = DB::table('memberships')->where('user_id', Auth::id())->where('active', true);
        if (! $membership->exists()) {
            Auth::logout();

            return back()->withErrors(['email' => 'Account inactive.']);
        }
        $membership->update(['last_login_at' => now()]);
        $r->session()->regenerate();
        $r->session()->forget('signed_out');

        return redirect()->intended('/dashboard');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        $r->session()->put('signed_out', true);

        return redirect('/login');
    }

    public function index(Workspace $w)
    {
        $members = $w->rows('memberships')->join('users', 'user_id', '=', 'users.id')->get(['memberships.*', 'users.email', 'users.name']);
        $invites = $w->rows('invitations')->whereNull('closed_at')->get();

        return view('users', compact('members', 'invites'));
    }

    private function allowed(Workspace $w, string $role)
    {
        abort_if($role === 'Owner' && $w->rows('memberships')->where('user_id', Auth::id())->value('role') !== 'Owner', 403);
    }

    private function issue(Workspace $w, string $email, string $role)
    {
        $token = Str::random(64);
        $id = $w->add('invitations', ['email' => $email, 'role' => $role, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addWeek(), 'invited_by' => Auth::id()]);
        $w->audit('invitation', $id, 'Invited', compact('email', 'role'));
        Mail::to($email)->queue(new Notice('Workspace invitation', "You have been invited as $role. Accept within seven days.", url('/join/'.$token)));
    }

    public function invite(Workspace $w, Request $r)
    {
        $d = $r->validate(['email' => 'required|email|max:180', 'role' => 'required|in:Owner,Admin']);
        $this->allowed($w, $d['role']);
        $email = strtolower($d['email']);
        DB::transaction(function () use ($w, $email, $d) {
            Workspace::whereKey($w->id)->lockForUpdate()->first();
            if (User::whereEmail($email)->exists() || $w->rows('invitations')->where('email', $email)->whereNull('closed_at')->exists()) {
                throw ValidationException::withMessages(['email' => 'This address already has an account or invitation.']);
            }
            $this->issue($w, $email, $d['role']);
        });

        return back()->with('success', 'Invitation queued.');
    }

    public function manage(Workspace $w, Request $r, int $id)
    {
        DB::transaction(function () use ($w, $id, $r) {
            $i = $w->row('invitations', $id, true);
            abort_if($i->closed_at, 409);
            $this->allowed($w, $i->role);
            $w->rows('invitations')->where('id', $id)->update(['closed_at' => now()]);
            $w->audit('invitation', $id, 'Revoked');
            if ($r->action === 'resend') {
                $this->issue($w, $i->email, $i->role);
            }
        });

        return back()->with('success', 'Invitation updated.');
    }

    public function join(Request $r, string $token)
    {
        return DB::transaction(function () use ($r, $token) {
            $i = DB::table('invitations')->where('token_hash', hash('sha256', $token))->whereNull('closed_at')->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($i !== null, 410);
            if ($r->isMethod('get')) {
                return view('auth', ['invite' => $i]);
            }
            $d = $r->validate(['name' => 'required|string|max:120', 'password' => 'required|string|min:12|max:72|confirmed']);
            abort_if(User::whereEmail($i->email)->exists(), 409);
            $u = User::create(['email' => $i->email] + $d);
            $w = Workspace::findOrFail($i->workspace_id);
            $w->add('memberships', ['user_id' => $u->id, 'role' => $i->role]);
            $w->rows('invitations')->where('id', $i->id)->update(['closed_at' => now()]);
            $w->audit('invitation', $i->id, 'Accepted');

            return redirect('/login')->with('success', 'Account created. Sign in to continue.');
        });
    }

    public function change(Workspace $w, Request $r, int $id)
    {
        $d = $r->validate(['role' => 'required|in:Owner,Admin', 'active' => 'required|boolean']);
        DB::transaction(function () use ($w, $id, $d) {
            Workspace::whereKey($w->id)->lockForUpdate()->first();
            $m = $w->row('memberships', $id, true);
            abort_if($m->user_id === Auth::id(), 403);
            $this->allowed($w, $m->role);
            $this->allowed($w, $d['role']);
            if ($m->role === 'Owner' && ! $w->rows('memberships')->where('role', 'Owner')->where('active', true)->where('id', '!=', $id)->exists()) {
                abort(409);
            }
            $w->rows('memberships')->where('id', $id)->update($d);
            if (! $d['active']) {
                DB::table('sessions')->where('user_id', $m->user_id)->delete();
            }
            $w->audit('member', $id, 'Changed', ['before' => [$m->role, $m->active], 'after' => $d]);
        });

        return back()->with('success', 'User updated.');
    }
}
