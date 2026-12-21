<?php

namespace App\Http\Controllers;

use App\Support\Installer;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class InstallController extends Controller
{
    public function show(Request $request)
    {
        $step = $this->step($request);

        return view('install', [
            'step' => $step,
            'requirements' => Installer::requirements(),
            'ready' => Installer::requirementsPass(),
            'database' => session('install.database', [
                'driver' => extension_loaded('pdo_mysql') ? 'mysql' : 'sqlite',
                'host' => '127.0.0.1',
                'port' => '3306',
                'database' => 'ipms',
                'username' => 'root',
                'password' => '',
            ]),
            'site' => session('install.site', [
                'app_url' => $request->getSchemeAndHttpHost(),
                'website_url' => '',
                'company' => '',
                'turnstile_site' => '',
                'turnstile_secret' => '',
            ]),
            'mail' => session('install.mail', [
                'mailer' => 'resend',
                'from_address' => '',
                'from_name' => '',
                'resend_key' => '',
            ]),
        ]);
    }

    public function requirements()
    {
        abort_unless(Installer::requirementsPass(), 422);

        return redirect('/install?step=database');
    }

    public function database(Request $request)
    {
        $driver = $request->validate(['driver' => 'required|in:sqlite,mysql'])['driver'];
        $database = $driver === 'sqlite'
            ? ['driver' => 'sqlite', 'database' => config('billing.sqlite_path')]
            : $request->validate([
                'host' => 'required|string|max:120',
                'port' => 'required|integer|min:1|max:65535',
                'database' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_]+$/'],
                'username' => 'required|string|max:120',
                'password' => 'nullable|string|max:200',
            ]) + ['driver' => 'mysql', 'password' => $request->input('password', '')];
        try {
            Installer::testDatabase($database);
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['database' => 'Could not connect: '.$e->getMessage()]);
        }
        $request->session()->put('install.database', $database);

        return redirect('/install?step=site');
    }

    public function site(Request $request)
    {
        abort_unless(session()->has('install.database'), 409);
        $data = $request->validate([
            'app_url' => 'required|url|max:2048',
            'website_url' => 'nullable|url|max:2048',
            'company' => 'nullable|string|max:100',
            'turnstile_site' => 'nullable|string|max:200',
            'turnstile_secret' => 'nullable|string|max:200',
        ]);
        $local = Installer::isLocalUrl($data['app_url']);
        if (! $local && (! filled($data['turnstile_site'] ?? null) || ! filled($data['turnstile_secret'] ?? null))) {
            throw ValidationException::withMessages(['turnstile_site' => 'Production installs need Cloudflare Turnstile site and secret keys for the request form and sign-in.']);
        }
        if (filled($data['turnstile_site'] ?? null) xor filled($data['turnstile_secret'] ?? null)) {
            throw ValidationException::withMessages(['turnstile_secret' => 'Enter both the Turnstile site key and secret key.']);
        }
        $request->session()->put('install.site', $data);

        return redirect('/install?step=mail');
    }

    public function mail(Request $request)
    {
        abort_unless(session()->has('install.site'), 409);
        $data = $this->mailData($request);
        $request->session()->put('install.mail', $data);
        if ($request->boolean('send_test')) {
            try {
                Installer::sendTest($data, $data['from_address']);
            } catch (Throwable $e) {
                throw ValidationException::withMessages(['resend_key' => 'The test email could not be sent. '.$e->getMessage()]);
            }

            return back()->with('success', 'Test email sent to '.$data['from_address'].'.');
        }

        return redirect('/install?step=admin');
    }

    public function finish(Request $request)
    {
        abort_unless(session()->has('install.database') && session()->has('install.site') && session()->has('install.mail'), 409);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:180',
            'password' => 'required|string|min:12|max:72|confirmed',
            'slug' => ['required', 'alpha_dash', 'max:60'],
        ]);
        try {
            Installer::install([
                'database' => session('install.database'),
                'app_url' => session('install.site.app_url'),
                'website_url' => session('install.site.website_url'),
                'company' => session('install.site.company'),
                'turnstile_site' => session('install.site.turnstile_site'),
                'turnstile_secret' => session('install.site.turnstile_secret'),
                'mail' => session('install.mail'),
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'slug' => Str::lower($data['slug']),
            ]);
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['email' => 'Installation failed. '.$e->getMessage()]);
        }
        $request->session()->forget('install');

        return redirect('/login')->with('success', 'Installation complete. Sign in with the owner account.');
    }

    private function mailData(Request $request): array
    {
        $data = $request->validate([
            'mailer' => 'required|in:resend,log',
            'from_address' => 'required|email|max:180',
            'from_name' => 'required|string|max:120',
            'resend_key' => [Rule::requiredIf($request->mailer === 'resend'), 'nullable', 'string', 'max:200'],
        ]);
        $data['resend_key'] = $data['mailer'] === 'resend' ? $data['resend_key'] : '';

        return $data;
    }

    private function step(Request $request): string
    {
        $wanted = $request->query('step', 'requirements');
        $order = ['requirements', 'database', 'site', 'mail', 'admin'];
        if (! in_array($wanted, $order, true)) {
            $wanted = 'requirements';
        }
        if ($wanted !== 'requirements' && ! Installer::requirementsPass()) {
            return 'requirements';
        }
        if (in_array($wanted, ['site', 'mail', 'admin'], true) && ! session()->has('install.database')) {
            return 'database';
        }
        if (in_array($wanted, ['mail', 'admin'], true) && ! session()->has('install.site')) {
            return 'site';
        }
        if ($wanted === 'admin' && ! session()->has('install.mail')) {
            return 'mail';
        }

        return $wanted;
    }
}
