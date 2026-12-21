@extends('layout')
@section('title', 'Install')
@section('bodyClass', 'install')
@section('body')
<div class="install-shell">
    <p class="install-kicker">First-time setup</p>
    <h1>Install the workspace<span>.</span></h1>
    <p>Connect the database, set up Resend, and create the owner account.</p>
    <ol class="install-steps">
        @foreach(['requirements' => 'Checks', 'database' => 'Database', 'site' => 'Site', 'mail' => 'Email', 'admin' => 'Owner'] as $key => $label)
            <li class="{{ $step === $key ? 'current' : '' }}">{{ $label }}</li>
        @endforeach
    </ol>

    @if($step === 'requirements')
        <section class="panel block stack">
            <h2>Server checks</h2>
            <ul class="install-checks">
                @foreach($requirements as $check)
                    <li class="{{ $check['ok'] ? 'ok' : 'bad' }}">{{ $check['label'] }}</li>
                @endforeach
            </ul>
            @if($ready)
                <form method="post" action="/install/requirements">@csrf<button class="button">Continue</button></form>
            @else
                <p>Fix the failed checks, then refresh this page.</p>
            @endif
        </section>
    @elseif($step === 'database')
        <form method="post" action="/install/database" class="panel block stack" id="install-database">
            @csrf
            <h2>Database</h2>
            <p>Use MySQL on XAMPP or a server. SQLite is available for a local preview.</p>
            <label>Database type
                <select name="driver" id="install-driver">
                    <option value="mysql" @selected(($database['driver'] ?? '') === 'mysql') @disabled(!extension_loaded('pdo_mysql'))>MySQL</option>
                    <option value="sqlite" @selected(($database['driver'] ?? '') === 'sqlite') @disabled(!extension_loaded('pdo_sqlite'))>SQLite</option>
                </select>
            </label>
            <div class="fields" data-mysql>
                <label>Host<input name="host" value="{{ old('host', $database['host'] ?? '127.0.0.1') }}"></label>
                <label>Port<input name="port" value="{{ old('port', $database['port'] ?? '3306') }}"></label>
                <label>Database name<input name="database" value="{{ old('database', $database['database'] ?? 'ipms') }}"><small>Created automatically if it does not exist.</small></label>
                <label>Username<input name="username" value="{{ old('username', $database['username'] ?? 'root') }}"></label>
                <label class="wide">Password<input type="password" name="password" value="{{ old('password', $database['password'] ?? '') }}" autocomplete="new-password"><small>Leave blank if the local MySQL account has no password.</small></label>
            </div>
            <p data-sqlite hidden>The installer will create <code>database/database.sqlite</code>.</p>
            <button class="button">Test and continue</button>
        </form>
    @elseif($step === 'site')
        <form method="post" action="/install/site" class="panel block stack">
            @csrf
            <h2>Site</h2>
            <label>Application URL<input type="url" name="app_url" required value="{{ old('app_url', $site['app_url']) }}"><small>Use the address people will open, including https in production.</small></label>
            <label>Company name<input name="company" maxlength="100" value="{{ old('company', $site['company']) }}"></label>
            <label>Website URL<input type="url" name="website_url" maxlength="2048" value="{{ old('website_url', $site['website_url']) }}" placeholder="https://example.com"><small>After a request is submitted, visitors see a confirmation and return here in 10 seconds.</small></label>
            <label>Turnstile site key<input name="turnstile_site" maxlength="200" value="{{ old('turnstile_site', $site['turnstile_site'] ?? '') }}" autocomplete="off"><small>Required for a public HTTPS site so the request form and sign-in page can block bots. Leave blank for a local preview.</small></label>
            <label>Turnstile secret key<input type="password" name="turnstile_secret" maxlength="200" value="{{ old('turnstile_secret', $site['turnstile_secret'] ?? '') }}" autocomplete="off"></label>
            <button class="button">Continue</button>
        </form>
    @elseif($step === 'mail')
        <form method="post" action="/install/mail" class="panel block stack" id="install-mail">
            @csrf
            <h2>Email</h2>
            <p>Request confirmations, invitations and invoices are sent with Resend.</p>
            <label>Mailer
                <select name="mailer" id="install-mailer">
                    <option value="resend" @selected(($mail['mailer'] ?? '') === 'resend')>Resend</option>
                    <option value="log" @selected(($mail['mailer'] ?? '') === 'log')>Log only, for local preview</option>
                </select>
            </label>
            <div class="fields">
                <label>From name<input name="from_name" required value="{{ old('from_name', $mail['from_name'] ?: ($site['company'] ?: 'Invoicing')) }}"></label>
                <label>From email<input type="email" name="from_address" required value="{{ old('from_address', $mail['from_address']) }}"><small>Use an address on a domain verified in Resend.</small></label>
            </div>
            <label data-resend>Resend API key<input type="password" name="resend_key" value="{{ old('resend_key', $mail['resend_key']) }}" autocomplete="off"></label>
            <div class="actions">
                <button class="button">Continue</button>
                <button class="button secondary" name="send_test" value="1">Send test email</button>
            </div>
        </form>
    @else
        <form method="post" action="/install/finish" class="panel block stack">
            @csrf
            <h2>Owner account</h2>
            <label>Your name<input name="name" required maxlength="120" value="{{ old('name') }}"></label>
            <label>Email address<input type="email" name="email" required value="{{ old('email') }}"></label>
            <label>Workspace slug<input name="slug" required value="{{ old('slug', 'studio') }}"><small>After install, the site root opens the public request form. The same form is also at /w/this-slug/request.</small></label>
            <label>Password<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
            <label>Confirm password<input type="password" name="password_confirmation" required minlength="12" autocomplete="new-password"><small>Use at least 12 characters.</small></label>
            <button class="button">Install</button>
        </form>
    @endif
</div>
@endsection
