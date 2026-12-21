@extends('layout')
@section('title', $confirmation ? ($confirmation === 'Email verified' ? 'Email verified' : 'Request received') : 'Request a service')
@section('bodyClass', 'enquiry')
@section('body')
<div class="enquiry-banner">
    <div class="enquiry-width">
        <div class="enquiry-top">
            @if($w->website_url)
                <a href="{{ $w->website_url }}" class="back-site" target="_top" rel="noreferrer">
                    <i data-lucide="arrow-left"></i> Return to website
                </a>
            @endif
            @if($w->logo || $w->business_name)
                <div class="publicbrand">
                    @if($w->logo)<img src="{{ $w->logo }}" alt="{{ $w->business_name ? '' : 'Company logo' }}">@endif
                    {{ $w->business_name }}
                </div>
            @endif
        </div>
        <h1>@yield('title')<span>.</span></h1>
        @unless($confirmation)
            <p>Choose the services you need and tell us about your project.</p>
        @endunless
    </div>
</div>
<div class="enquiry-width enquiry-body">
    @if($confirmation)
        <section class="acknowledgement stack">
            <i data-lucide="circle-check"></i>
            @if($confirmation === 'Email verified')
                <h2>Thank you for confirming your email.</h2>
            @else
                <h2>Your request has been submitted.</h2>
                <p>Keep this reference for your records.</p>
                <strong class="reference">{{ $confirmation }}</strong>
                @if(config('mail.default') === 'log')
                    <p>Local preview only. The confirmation was saved to the mail log.</p>
                @else
                    <p>Check your inbox and confirm your email address within 48 hours.</p>
                @endif
                @if($w->website_url)
                    <div id="return-timer" hidden>
                        Returning to the website in <span>10</span> seconds.
                        <button type="button" class="textlink">Stay here</button>
                    </div>
                @endif
            @endif
            <div class="actions">
                @if($w->website_url)
                    <a class="button" id="return-link" href="{{ $w->website_url }}" target="_top" rel="noreferrer">Return to website <i data-lucide="arrow-right"></i></a>
                @endif
                <a class="button secondary" href="{{ route('request',$w->slug) }}">Request another service</a>
            </div>
        </section>
    @elseif($blocked)
        <h2>This form is temporarily unavailable.</h2>
    @elseif($services->isEmpty())
        <h2>No services are available right now.</h2>
    @else
        @if($errors->any())<div role="alert" class="notice error">{{ $errors->first() }}</div>@endif
        <form class="enquiry-columns" method="post" id="request-form">
            @csrf
            <section>
                <div class="section-title"><span>01</span><h2>Select services</h2></div>
                <div class="catalog-grid">
                    @foreach($services as $s)
                        @php
                            $icon = match (true) {
                                Str::contains(strtolower($s->name), 'consult') => 'messages-square',
                                Str::contains(strtolower($s->name), 'inspection') => 'clipboard-check',
                                Str::contains(strtolower($s->name), ['design','draft']) => 'drafting-compass',
                                Str::contains(strtolower($s->name), 'install') => 'settings-2',
                                Str::contains(strtolower($s->name), ['maintenance','repair']) => 'wrench',
                                Str::contains(strtolower($s->name), 'support') => 'hard-hat',
                                default => 'layers',
                            };
                        @endphp
                        <div class="service" data-price="{{ $s->price_minor }}" data-vat="{{ $s->taxable ? $w->vat : 0 }}">
                            <label class="service-choice">
                                <span class="choice-top">
                                    <i data-lucide="{{ $icon }}"></i>
                                    <input type="checkbox" name="services[{{ $s->id }}][id]" value="{{ $s->id }}" @checked(old("services.$s->id.id"))>
                                </span>
                                <strong>{{ $s->name }}</strong>
                                @if($s->description)<small>{{ $s->description }}</small>@endif
                                <span class="rate">{{ App\Billing\Money::show($s->price_minor) }} <small>/ {{ strtolower($s->unit) }}{{ $s->taxable && $w->vat ? ' + VAT' : '' }}</small></span>
                            </label>
                            <label class="quantity">Qty
                                <input type="number" name="services[{{ $s->id }}][quantity]" min="1" max="999" value="{{ old('services.'.$s->id.'.quantity',1) }}" aria-label="Quantity for {{ $s->name }}">
                            </label>
                        </div>
                    @endforeach
                </div>
                <p class="selection-note" aria-live="polite">Select one or more services.</p>
            </section>
            <section>
                <div class="section-title"><span>02</span><h2>Contact details</h2></div>
                <div class="fields">
                    @include('contact')
                    <label class="wide">Request details (optional)
                        <textarea name="details" rows="4" placeholder="Describe the work, location and preferred timeline.">{{ old('details') }}</textarea>
                    </label>
                </div>
                <input name="website" hidden tabindex="-1" autocomplete="off">
                @if($turnstile)
                    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
                    <div class="cf-turnstile" data-sitekey="{{ config('billing.site') }}" data-theme="light"></div>
                @endif
                <button class="button">Submit request <i data-lucide="arrow-right"></i></button>
            </section>
        </form>
    @endif
</div>
@endsection
