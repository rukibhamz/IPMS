<?php

namespace Tests\Feature;

use App\Billing\Money;
use App\Models\Workspace;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentSendTest extends TestCase
{
    public function test_simultaneous_sends_get_distinct_consecutive_numbers(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'billing');
        $env = ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $path, 'APP_ENV' => 'testing', 'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array'];
        config(['database.connections.sqlite.database' => $path]);
        DB::purge('sqlite');
        $workers = [];
        try {
            Artisan::call('migrate', ['--force' => true]);
            $w = Workspace::create(['slug' => 'concurrent']);
            $client = $w->add('clients', ['full_name' => 'Client', 'email' => 'test@example.test']);
            for ($n = 0; $n < 3; $n++) {
                $id = $w->add('invoices', ['client_id' => $client] + Money::totals([['description' => 'Item', 'price' => 100, 'quantity' => 1, 'taxable' => true]], 750));
                $p = new Process([PHP_BINARY, base_path('tests/send-worker.php'), $path, (string) $id], base_path(), $env, null, 90);
                $p->start();
                $workers[] = $p;
            }
            foreach ($workers as $p) {
                $this->assertSame(0, $p->wait(), $p->getErrorOutput().$p->getOutput());
            }
            $this->assertSame(array_map(fn ($n) => 'INV-'.now()->year.'-000'.$n, [1, 2, 3]), $w->rows('invoices')->orderBy('number')->pluck('number')->all());
        } finally {
            foreach ($workers as $p) {
                $p->stop();
            }
            DB::disconnect('sqlite');
            @unlink($path);
        }
    }
}
