<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class Turnstile
{
    public static function configured(): bool
    {
        return filled(config('billing.site')) && filled(config('billing.secret'));
    }

    public static function enforce(): bool
    {
        return self::configured() || app()->environment('production');
    }

    public static function verify(Request $request): void
    {
        if (! self::enforce()) {
            return;
        }
        abort_unless(self::configured(), 503, 'The request form is not accepting submissions yet.');
        $request->validate(['cf-turnstile-response' => 'required|string|max:2048']);
        try {
            $pending = Http::asForm()->timeout(8);
            if ($bundle = self::caBundle()) {
                $pending = $pending->withOptions(['verify' => $bundle]);
            }
            $result = $pending->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('billing.secret'),
                'response' => $request->input('cf-turnstile-response'),
                'remoteip' => $request->ip(),
            ]);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['captcha' => 'Complete the verification again.']);
        }
        if (! $result->successful() || ! $result->json('success')) {
            throw ValidationException::withMessages(['captcha' => 'Complete the verification again.']);
        }
    }

    public static function caBundle(): ?string
    {
        foreach ([ini_get('curl.cainfo'), ini_get('openssl.cafile'), 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt', '/etc/ssl/certs/ca-certificates.crt', '/etc/pki/tls/certs/ca-bundle.crt'] as $path) {
            if (is_string($path) && $path !== '' && is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function save(?string $site, ?string $secret): void
    {
        $site = trim((string) $site);
        $secret = trim((string) $secret);
        if ($site === '' && $secret === '') {
            if (app()->environment('production')) {
                throw ValidationException::withMessages(['turnstile_site' => 'Production request forms need Cloudflare Turnstile keys.']);
            }
        } elseif ($site === '' || $secret === '') {
            throw ValidationException::withMessages(['turnstile_secret' => 'Enter both the Turnstile site key and secret key.']);
        }
        Installer::writeEnv([
            'TURNSTILE_SITE_KEY' => $site,
            'TURNSTILE_SECRET' => $secret,
        ]);
        config(['billing.site' => $site, 'billing.secret' => $secret]);
        if (! app()->environment('testing') && is_file(base_path('bootstrap/cache/config.php'))) {
            Artisan::call('config:clear');
            config(['billing.site' => $site, 'billing.secret' => $secret]);
        }
    }
}
