<?php

namespace Tests\Feature;

use App\Support\Installer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InstallTest extends TestCase
{
    private string $env;

    private string $lock;

    private string $sqlite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->env = tempnam(sys_get_temp_dir(), 'env');
        $this->lock = sys_get_temp_dir().DIRECTORY_SEPARATOR.'install-'.uniqid();
        $this->sqlite = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ipms-'.uniqid().'.sqlite';
        copy(base_path('.env.example'), $this->env);
        config([
            'billing.force_install' => true,
            'billing.env_path' => $this->env,
            'billing.install_lock' => $this->lock,
            'billing.sqlite_path' => $this->sqlite,
        ]);
    }

    protected function tearDown(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'billing.force_install' => false,
        ]);
        DB::purge();
        @unlink($this->env);
        @unlink($this->lock);
        @unlink($this->sqlite);
        parent::tearDown();
    }

    public function test_fresh_app_opens_the_installer(): void
    {
        $this->get('/login')->assertRedirect('/install');
        $this->get('/install')->assertOk()->assertSee('Install the workspace');
        $this->get('/dashboard')->assertRedirect('/install');
    }

    public function test_installer_creates_database_owner_and_locks(): void
    {
        Mail::fake();
        $this->post('/install/requirements')->assertRedirect('/install?step=database');
        $this->post('/install/database', ['driver' => 'sqlite'])->assertRedirect('/install?step=site');
        $this->post('/install/site', [
            'app_url' => 'http://127.0.0.1:8018',
            'website_url' => 'https://example.com',
            'company' => 'North Studio',
            'turnstile_site' => 'site-key',
            'turnstile_secret' => 'secret-key',
        ])->assertRedirect('/install?step=mail');
        $this->post('/install/mail', [
            'mailer' => 'log',
            'from_address' => 'hello@example.com',
            'from_name' => 'North Studio',
        ])->assertRedirect('/install?step=admin');
        $this->post('/install/finish', [
            'name' => 'Ada Owner',
            'email' => 'ada@example.com',
            'slug' => 'north',
            'password' => 'correct-horse-1',
            'password_confirmation' => 'correct-horse-1',
        ])->assertRedirect('/login');

        $this->assertFileExists($this->lock);
        $this->assertStringContainsString('MAIL_MAILER=log', file_get_contents($this->env));
        $this->assertStringContainsString('TURNSTILE_SITE_KEY=site-key', file_get_contents($this->env));
        $this->assertStringContainsString('TURNSTILE_SECRET=secret-key', file_get_contents($this->env));
        $this->assertDatabaseHas('users', ['email' => 'ada@example.com']);
        $this->assertDatabaseHas('workspaces', ['slug' => 'north', 'website_url' => 'https://example.com']);
        $this->assertDatabaseHas('memberships', ['role' => 'Owner']);
        $this->get('/install')->assertNotFound();
    }

    public function test_public_install_requires_turnstile_keys(): void
    {
        $this->post('/install/database', ['driver' => 'sqlite']);
        $this->post('/install/site', [
            'app_url' => 'https://billing.example.com',
            'company' => 'Public Co',
        ])->assertSessionHasErrors('turnstile_site');
    }

    public function test_resend_mail_requires_an_api_key(): void
    {
        $this->post('/install/database', ['driver' => 'sqlite']);
        $this->post('/install/site', ['app_url' => 'http://localhost', 'company' => 'Mail Co']);
        $this->post('/install/mail', [
            'mailer' => 'resend',
            'from_address' => 'hello@example.com',
            'from_name' => 'Mail Co',
        ])->assertSessionHasErrors('resend_key');
    }

    public function test_installed_app_hides_the_installer(): void
    {
        config(['billing.force_install' => false]);
        Installer::markComplete();
        $this->get('/install')->assertNotFound();
    }
}
