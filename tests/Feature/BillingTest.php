<?php

namespace Tests\Feature;

use App\Billing\Money;
use App\Mail\Notice;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private Workspace $w;

    private User $owner;

    private int $client;

    private int $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->w = Workspace::create(['slug' => 'studio', 'recipients' => 'team@example.test']);
        $this->owner = User::factory()->create();
        $this->w->add('memberships', ['user_id' => $this->owner->id, 'role' => 'Owner']);
        $this->service = $this->w->add('services', ['name' => 'Consulting', 'unit' => 'Hour', 'price_minor' => 10020]);
        $this->client = $this->w->add('clients', ['email' => 'client@example.test', 'full_name' => 'Original']);
    }

    private function guest()
    {
        return ['email' => 'client@example.test', 'full_name' => 'Guest', 'address' => 'Abuja', 'phone' => '123', 'services' => [['id' => $this->service, 'quantity' => 1]]];
    }

    private function draft()
    {
        return ['client_id' => $this->client, 'items' => [['quantity' => 2, 'description' => 'Design', 'price' => '125.25', 'taxable' => '1']]];
    }

    public function test_root_opens_the_request_form()
    {
        $this->get('/')->assertRedirect('/request');
        $this->get('/request')->assertOk()->assertSee('Request a service');
        $this->get('/w/studio/request')->assertRedirect('/request');
    }

    public function test_pages_load_before_the_favicon_column_exists()
    {
        Schema::table('workspaces', fn ($table) => $table->dropColumn('favicon'));
        $this->get('/request')->assertOk()->assertSee('Request a service');
        $this->get('/login')->assertOk();
    }

    public function test_guest_and_verification()
    {
        Mail::fake();
        $this->w->update(['auto_send' => true]);
        $this->post('/request', $this->guest())->assertRedirect()->assertSessionHasNoErrors();
        $this->w->update(['website_url' => 'https://example.com']);
        $this->get('/request')->assertSee('Your request has been submitted.')->assertSee('https://example.com')->assertSee('Returning to the website in');
        $this->assertDatabaseHas('clients', ['full_name' => 'Original']);
        $this->assertDatabaseHas('invoices', ['total' => 10772, 'status' => 'Draft', 'number' => null]);
        Mail::assertQueued(Notice::class, 2);
        Mail::assertNotQueued(Notice::class, fn ($m) => $m->document !== null);
        $url = URL::temporarySignedRoute('verify', now()->addHour(), ['studio', 1]);
        $this->get($url)->assertRedirect();
        $this->get($url)->assertRedirect();
        Mail::assertQueued(Notice::class, 4);
        $this->assertDatabaseHas('invoices', ['status' => 'Sent']);
    }

    public function test_settings_and_immutable_paid_invoice()
    {
        Mail::fake();
        $this->actingAs($this->owner);
        $this->post('/settings', ['logo' => UploadedFile::fake()->image('logo.png', 20, 20), 'business_name' => 'Sky Studio', 'prefix' => 'SK', 'terms' => 14, 'vat' => '7.50'])->assertSessionHasNoErrors();
        $this->get('/settings')->assertSee('Sky Studio')->assertSee('data:image/png')->assertSee('<strong hidden >Sky Studio</strong>', false);
        $this->get('/request')->assertSee('data:image/png')->assertDontSee('>Sky Studio<', false);
        $this->get('/dashboard')->assertSee('data:image/png')->assertDontSee('<span>Sky Studio</span>', false);
        $this->post('/settings', ['favicon' => UploadedFile::fake()->image('favicon.png', 800, 600), 'prefix' => 'SK', 'terms' => 14, 'vat' => '7.50'])->assertSessionHasNoErrors();
        $this->assertStringStartsWith('data:image/png', $this->w->fresh()->favicon);
        $this->get('/settings')->assertSee('Favicon preview')->assertSee($this->w->fresh()->favicon, false);
        $this->get('/request')->assertSee($this->w->fresh()->favicon, false);
        $this->post('/logout');
        $this->get('/login')->assertSee($this->w->fresh()->favicon, false);
        $this->get('/favicon.ico')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->owner)->post('/settings', ['remove_favicon' => 1, 'prefix' => 'SK', 'terms' => 14, 'vat' => '7.50'])->assertSessionHasNoErrors();
        $this->assertNull($this->w->fresh()->favicon);
        $this->post('/invoices/new', $this->draft())->assertSessionHasNoErrors()->assertRedirect('/invoices/1');
        $this->assertDatabaseHas('invoices', ['total' => 26929]);
        $this->post('/invoices/1/send')->assertRedirect();
        Mail::assertQueued(Notice::class, function ($mail) {
            $mail->build();

            return $mail->hasTo('client@example.test') && str_starts_with($mail->rawAttachments[0]['data'], '%PDF');
        });
        $this->get('/invoices/1/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post('/settings', ['remove_logo' => 1, 'prefix' => 'SK', 'terms' => 14, 'vat' => '7.5', 'business_name' => 'Updated'])->assertSessionHasNoErrors();
        $this->get('/invoices/1')->assertSee('data:image/png')->assertDontSee('<h2>Sky Studio</h2>', false);
        $this->get('/settings')->assertSee('Updated')->assertDontSee('data:image/png');
        $this->post('/invoices/1/edit', $this->draft())->assertStatus(409);
        $this->post('/invoices/1/pay', ['paid_at' => today()->toDateString(), 'method' => 'Cash'])->assertRedirect();
        $this->post('/invoices/1/pay', ['paid_at' => today()->toDateString(), 'method' => 'Cash'])->assertStatus(409);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_tenant_and_roles()
    {
        $other = Workspace::create(['slug' => 'other']);
        $id = $other->add('invoices', ['client_id' => $other->add('clients', ['email' => 'other@example.test', 'full_name' => 'Elsewhere'])] + Money::totals([], 0));
        $this->actingAs($this->owner)->get('/invoices/'.$id)->assertNotFound();
        $this->post('/invoices/'.$id.'/edit', $this->draft())->assertNotFound();
        $this->post('/users/1', ['role' => 'Admin', 'active' => 0])->assertForbidden();
        $admin = User::factory()->create();
        $this->w->add('memberships', ['user_id' => $admin->id, 'role' => 'Admin']);
        $this->actingAs($admin)->post('/users/1', ['role' => 'Admin', 'active' => 1])->assertForbidden();
        $this->post('/settings/token')->assertForbidden();
        $this->post('/settings', ['business_name' => 'New name', 'terms' => 15, 'prefix' => 'INV', 'vat' => '0', 'logo' => UploadedFile::fake()->image('logo.jpg')])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspaces', ['business_name' => 'New name']);
        $this->assertStringStartsWith('data:image/jpeg', $this->w->fresh()->logo);
        $this->actingAs($this->owner)->post('/users/2', ['role' => 'Admin', 'active' => 0])->assertRedirect();
        $this->actingAs($admin)->get('/dashboard')->assertRedirect('/login');
    }

    public function test_api_and_service_history()
    {
        Mail::fake();
        $this->w->update(['webhook_hash' => hash('sha256', 'test')]);
        $this->postJson('/api/w/studio/requests', $this->guest())->assertUnauthorized();
        $this->withToken('bad')->postJson('/api/w/studio/requests', $this->guest())->assertUnauthorized();
        $this->withToken('test')->postJson('/api/w/studio/requests', [])->assertUnprocessable();
        $this->withToken('test')->postJson('/api/w/studio/requests', $this->guest())->assertCreated();
        $this->actingAs($this->owner)->post('/services/1', ['name' => 'Design', 'price' => '250000.52', 'unit' => 'Hour', 'sort_order' => 2])->assertSessionHasNoErrors();
        $this->getJson('/api/w/studio/services')->assertExactJson([]);
        $this->assertDatabaseHas('service_price_histories', ['new_price' => 25000052, 'old_price' => 10020]);
        $this->assertDatabaseHas('invoices', ['subtotal' => 10020]);
    }

    public function test_numbering_and_overdue()
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/invoices/new', $this->draft() + ['due_date' => today()->subDay()->toDateString()])->assertRedirect();
        $this->post('/invoices/1/send')->assertRedirect();
        $this->post('/invoices/1/send')->assertStatus(409);
        $this->get('/invoices?status=Overdue')->assertSee('INV-'.now()->year.'-0001');
        $this->post('/invoices/1/void', ['void_reason' => 'Error'])->assertRedirect();
        $this->post('/invoices/1/duplicate')->assertRedirect('/invoices/2');
        $this->post('/invoices/2/send')->assertRedirect();
        $this->assertDatabaseHas('invoices', ['number' => 'INV-'.now()->year.'-0002']);
    }

    public function test_invitation_is_single_use()
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/users', ['email' => 'new@example.test', 'role' => 'Admin'])->assertSessionHasNoErrors();
        $link = Mail::queued(Notice::class)->first()->link;
        $this->post($link, ['name' => 'New', 'password' => 'abc123456789', 'password_confirmation' => 'abc123456789'])->assertRedirect('/login');
        $this->get($link)->assertStatus(410);
        $this->assertDatabaseCount('memberships', 2);
    }

    public function test_send_uses_selected_emails_and_always_includes_the_client()
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/invoices/new', $this->draft())->assertRedirect();
        $this->get('/invoices/1')->assertSee('client@example.test')->assertSee('team@example.test')->assertSee('PDF is always emailed to the client');
        $this->post('/invoices/1/send', ['emails' => ['copy@example.test'], 'extra_emails' => 'accounts@example.test'])->assertRedirect();
        Mail::assertQueued(Notice::class, function ($mail) {
            $mail->build();

            return $mail->hasTo('client@example.test') && str_starts_with($mail->rawAttachments[0]['data'], '%PDF');
        });
        Mail::assertQueued(Notice::class, fn ($mail) => $mail->hasTo('copy@example.test'));
        Mail::assertQueued(Notice::class, fn ($mail) => $mail->hasTo('accounts@example.test'));
        Mail::assertNotQueued(Notice::class, fn ($mail) => $mail->hasTo('team@example.test'));
    }

    public function test_unpaid_invoices_void_after_seven_days()
    {
        Mail::fake();
        $this->actingAs($this->owner)->post('/invoices/new', $this->draft())->assertRedirect();
        $this->post('/invoices/1/send')->assertRedirect();
        $this->travel(6)->days();
        $this->artisan('app:void-expired-invoices')->assertSuccessful();
        $this->assertDatabaseHas('invoices', ['id' => 1, 'status' => 'Sent']);
        $this->travel(2)->days();
        $this->artisan('app:void-expired-invoices')->expectsOutputToContain('1 unpaid invoice')->assertSuccessful();
        $this->assertDatabaseHas('invoices', ['id' => 1, 'status' => 'Void', 'void_reason' => 'Automatically voided after 7 days unpaid']);
        $this->post('/invoices/new', $this->draft())->assertRedirect();
        $this->post('/invoices/2/send')->assertRedirect();
        $this->post('/invoices/2/pay', ['paid_at' => today()->toDateString(), 'method' => 'Cash'])->assertRedirect();
        $this->travel(8)->days();
        $this->artisan('app:void-expired-invoices')->assertSuccessful();
        $this->assertDatabaseHas('invoices', ['id' => 2, 'status' => 'Paid']);
    }

    public function test_public_form_and_token_limits()
    {
        Mail::fake();
        $this->post('/request', $this->guest() + ['website' => 'spam'])->assertSessionHasErrors('website');
        $this->assertDatabaseCount('invoices', 0);
        $this->get('/request')->assertSee('name="full_name"', false)->assertSee('name="phone"', false)->assertSee('name="email"', false)->assertSee('required', false);
        foreach (['full_name', 'phone', 'email'] as $field) {
            $payload = $this->guest();
            unset($payload[$field]);
            $this->post('/request', $payload)->assertSessionHasErrors($field);
        }
        $this->assertDatabaseCount('invoices', 0);
        $this->actingAs($this->owner)->post('/settings/token')->assertSessionHas('webhook');
        $key = session('webhook');
        $this->assertSame(hash('sha256', $key), $this->w->fresh()->webhook_hash);
        RateLimiter::increment('hook:'.$this->w->id, 60, 60);
        $this->withToken($key)->postJson('/api/w/studio/requests', $this->guest())->assertTooManyRequests();
    }

    public function test_turnstile_protects_the_public_request_form()
    {
        Mail::fake();
        config(['billing.site' => 'site-key', 'billing.secret' => 'secret-key']);
        $this->get('/request')->assertSee('cf-turnstile')->assertSee('site-key');
        $this->post('/request', $this->guest())->assertSessionHasErrors('cf-turnstile-response');
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        $this->post('/request', $this->guest() + ['cf-turnstile-response' => 'token'])->assertSessionHasErrors('captcha');
        $this->assertDatabaseCount('invoices', 0);
        $this->post('/request', $this->guest() + ['cf-turnstile-response' => 'token'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('invoices', 1);
        $this->withToken('missing')->postJson('/api/w/studio/requests', $this->guest())->assertUnauthorized();
    }

    public function test_turnstile_protects_login()
    {
        config(['billing.site' => 'site-key', 'billing.secret' => 'secret-key']);
        $this->get('/login')->assertSee('cf-turnstile')->assertSee('site-key');
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password'])->assertSessionHasErrors('cf-turnstile-response');
        $this->assertGuest();
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password', 'cf-turnstile-response' => 'token'])->assertSessionHasErrors('captcha');
        $this->assertGuest();
        $this->post('/login', ['email' => $this->owner->email, 'password' => 'password', 'cf-turnstile-response' => 'token'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($this->owner);
        $this->get('/login')->assertRedirect('/dashboard');
    }

    public function test_owner_can_save_turnstile_keys()
    {
        $env = tempnam(sys_get_temp_dir(), 'env');
        copy(base_path('.env.example'), $env);
        config(['billing.env_path' => $env]);
        $this->actingAs($this->owner)->get('/settings')->assertSee('Cloudflare Turnstile');
        $this->post('/settings/turnstile', ['turnstile_site' => 'live-site', 'turnstile_secret' => 'live-secret'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('live-site', config('billing.site'));
        $this->assertStringContainsString('TURNSTILE_SITE_KEY=live-site', file_get_contents($env));
        $this->assertStringContainsString('TURNSTILE_SECRET=live-secret', file_get_contents($env));
        @unlink($env);
    }
}
