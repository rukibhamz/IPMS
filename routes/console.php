<?php

use App\Billing\Billing;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('app:create-owner {slug} {email}', function () {
    $data = ['slug' => $this->argument('slug'), 'email' => $this->argument('email'), 'business_name' => $this->ask('Company name (optional)'), 'name' => $this->ask('Your name'), 'password' => $this->secret('Password (at least 12 characters)')];
    validator($data, ['slug' => 'required|alpha_dash|unique:workspaces', 'name' => 'required|max:120', 'business_name' => 'nullable|max:100', 'email' => 'required|email|unique:users', 'password' => 'required|min:12|max:72'])->validate();
    DB::transaction(function () use ($data) {
        $w = Workspace::create(['slug' => $data['slug'], 'business_name' => $data['business_name'], 'recipients' => $data['email']]);
        $user = User::create(['email' => strtolower($data['email']), 'name' => $data['name'], 'password' => $data['password']]);
        $w->add('memberships', ['user_id' => $user->id, 'role' => 'Owner']);
    });
    $this->info('Workspace created.');
});
Artisan::command('app:void-expired-invoices', function () {
    $count = 0;
    foreach (Workspace::all() as $workspace) {
        $count += (new Billing($workspace))->voidExpired();
    }
    $this->info($count.' unpaid invoice'.($count === 1 ? '' : 's').' voided.');
})->purpose('Void unpaid sent invoices 7 days after they were issued');
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('app:void-expired-invoices')->hourly();
