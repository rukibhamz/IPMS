@extends('layout')
@section('title','Settings')
@section('body')
<div class="heading"><h1>Settings</h1><a class="button secondary" href="{{ route('request') }}" target="_blank">Preview request form <i data-lucide="external-link"></i></a></div>
@if(session('webhook'))<div class="notice">Copy your token now. It is only shown once.<br><code>{{ session('webhook') }}</code></div>@endif
<form method="post" enctype="multipart/form-data" class="stack">@csrf
<section class="panel block stack"><h2>Company profile</h2><p>The company name appears in the workspace, on the public request form and on new invoices. A logo replaces that name wherever it is shown.</p>
<div class="fields">
<div class="stack">
<label>Company name<input name="business_name" maxlength="100" placeholder="Workspace" value="{{ old('business_name',$w->business_name) }}"></label>
<label>Website URL<input name="website_url" type="url" maxlength="2048" placeholder="https://example.com" value="{{ old('website_url',$w->website_url) }}"><small>Visitors can return to this site from the request form. After submission, they’ll be redirected in 10 seconds. Leave blank to disable both.</small></label>
<label>Tax ID<input name="tax_id" value="{{ old('tax_id',$w->tax_id) }}"></label>
<label>Business address<textarea name="address">{{ old('address',$w->address) }}</textarea></label>
</div>
<div class="stack"><div id="preview"><img alt="Company logo preview" @if($w->logo) src="{{ $w->logo }}" @else hidden @endif><strong @if($w->logo)hidden @endif>{{ $w->business_name?:'Workspace' }}</strong></div>
<label>Company logo<input type="file" accept="image/png,image/jpeg" name="logo"><small>PNG or JPEG up to 1 MB and 2400 × 2400 pixels.</small></label>
@if($w->logo)<label class="check"><input type="checkbox" name="remove_logo" value="1">Remove logo</label>@endif
<div id="favicon-preview"><img alt="Favicon preview" @if($w->favicon ?? null) src="{{ $w->favicon }}" @else hidden @endif></div>
<label>Favicon<input type="file" accept="image/png,image/jpeg,image/webp,image/x-icon,.ico" name="favicon"><small>PNG, JPEG, WebP or ICO up to 512 KB. Use a square image up to 512 × 512 pixels.</small></label>
@if($w->favicon ?? null)<label class="check"><input type="checkbox" name="remove_favicon" value="1">Remove favicon</label>@endif</div>
</div>
<div class="actions"><button class="button">Save changes</button></div>
</section>
<section class="panel block stack"><h2>Invoice defaults</h2>
<div class="fields three">
<label>Invoice prefix<input name="prefix" maxlength="12" required value="{{ old('prefix',$w->prefix) }}"></label>
<label>Payment terms (days)<input type="number" min="0" max="365" name="terms" required value="{{ old('terms',$w->terms) }}"></label>
<label>VAT (%)<input type="number" min="0" max="100" step=".01" name="vat" required value="{{ old('vat',App\Billing\Money::decimal($w->vat)) }}"></label></div>
<div class="fields"><label>Bank transfer details<textarea name="bank_details">{{ old('bank_details',$w->bank_details) }}</textarea></label>
<label>Invoice footer<textarea name="footer">{{ old('footer',$w->footer) }}</textarea></label></div>
<label>Notification recipients<input name="recipients" value="{{ old('recipients',$w->recipients) }}"><small>Separate team email addresses with commas.</small></label>
<label class="check"><input type="checkbox" name="auto_send" value="1" @checked($w->auto_send)>Automatically send invoices after the client verifies their request</label>
<button class="button">Save invoice settings</button></section>
</form>
@if($member->role==='Owner')
<form method="post" action="/settings/turnstile" class="panel block stack">@csrf
<h2>Cloudflare Turnstile</h2>
<p>The public request form and the sign-in page use these keys to stop automated submissions. Add the site hostname in the Cloudflare Turnstile dashboard.</p>
<label>Site key<input name="turnstile_site" maxlength="200" value="{{ old('turnstile_site', config('billing.site')) }}" autocomplete="off"></label>
<label>Secret key<input type="password" name="turnstile_secret" maxlength="200" autocomplete="off"><small>{{ config('billing.secret') ? 'Leave blank to keep the current secret.' : 'Paste the secret key from Cloudflare.' }}</small></label>
<button class="button">Save Turnstile keys</button>
</form>
<form method="post" action="/settings/token" class="panel block stack" onsubmit="return confirm('Generate a token? Any previous token will stop working.')">@csrf<h2>WordPress integration</h2><p>Request endpoint</p><code>{{ url('/api/w/'.$w->slug.'/requests') }}</code><button class="button secondary">{{ $w->webhook_hash?'Rotate':'Generate' }} webhook token</button></form>
@endif
@endsection
