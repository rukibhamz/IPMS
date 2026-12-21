<?php

use App\Billing\Billing;
use App\Models\Workspace;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Mail;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! app()->environment('testing') || config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $argv[1]) {
    exit(2);
}
Mail::fake();
$workspace = Workspace::whereSlug('concurrent')->firstOrFail();
(new Billing($workspace))->send((int) $argv[2]);
