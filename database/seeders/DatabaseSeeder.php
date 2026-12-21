<?php

namespace Database\Seeders;

use App\Billing\Money;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || Workspace::whereSlug('demo')->exists()) {
            return;
        }
        DB::transaction(function () {
            $w = Workspace::create(['slug' => 'demo', 'recipients' => 'demo@example.test', 'website_url' => 'https://kilographikservices.com/']);
            $u = User::create(['name' => 'Victor Nsa', 'email' => 'demo@example.test', 'password' => Str::random(40)]);
            $w->add('memberships', ['user_id' => $u->id, 'role' => 'Owner', 'last_login_at' => now()]);
            $names = ['Apex Industries', 'Meridian Energy', 'Crestfield Ltd', 'Nova Logistics', 'Vertex Engineering', 'Forma Studio', 'Atlas Marine', 'Oakline Properties', 'Horizon Group', 'Pinnacle Oil & Gas', 'Landmark Systems', 'Delta Works'];
            foreach ($names as $j => $name) {
                $clients[] = $w->add('clients', ['company_name' => $name, 'full_name' => ['Chioma Obi', 'Tunde Lawal', 'Isa Bello', 'Amara Nwosu'][$j % 4], 'email' => "client$j@example.test", 'phone' => '+234 800 000 0000', 'address' => 'Lagos, Nigeria']);
            }
            $services = ['Technical consultation' => 75000, 'Site inspection' => 150000, 'Design and drafting' => 250000, 'Equipment installation' => 450000, 'Preventive maintenance' => 185000, 'Project support' => 320000];
            foreach ($services as $name => $price) {
                $ids[] = $w->add('services', ['name' => $name, 'unit' => 'Project', 'price_minor' => $price * 100]);
            }
            $numbers = [];
            $n = 0;
            $make = function ($state, $date, $price, $due = null, $request = false) use (&$n, &$numbers, $w, $clients, $services, $u, $ids) {
                $n++;
                $client = $clients[$n % count($clients)];
                $year = $date->year;
                $values = ['client_id' => $client, 'created_at' => $date->toDateTimeString(), 'status' => $state, 'due_date' => $due?->toDateString()] + Money::totals([['description' => array_keys($services)[$n % 6], 'price' => $price * 100, 'taxable' => false, 'quantity' => 1]], 750);
                if ($state !== 'Draft') {
                    $numbers[$year] = ($numbers[$year] ?? 0) + 1;
                    $values['number'] = sprintf('INV-%s-%04d', $year, $numbers[$year]);
                    $values['sent_at'] = $date->toDateTimeString();
                    $values['due_date'] ??= $date->copy()->addDays(14)->toDateString();
                    if ($state === 'Paid') {
                        $values['paid_at'] = $values['sent_at'];
                    }
                    $values['snapshot'] = json_encode(['company' => ['business_name' => null, 'logo' => null, 'address' => null, 'tax_id' => null, 'bank_details' => null, 'footer' => null], 'client' => $w->row('clients', $client), 'invoice' => $values + ['notes' => null]]);
                }
                $id = $w->add('invoices', $values);
                if ($state === 'Paid') {
                    $w->add('payments', ['invoice_id' => $id, 'method' => 'Bank transfer', 'paid_at' => $date->toDateString(), 'amount_minor' => $price * 100, 'recorded_by' => $u->id, 'reference' => "TRF-210$n"]);
                }
                if ($request) {
                    $w->add('service_requests', ['invoice_id' => $id, 'client_id' => $client, 'reference' => $w->number('request'), 'services' => json_encode([$ids[$n % 6]]), 'details' => 'Please confirm availability and share the next steps.', 'created_at' => $date]);
                }
            };
            foreach ([350, 520, 450, 730, 580, 790, 620, 940, 800, 1050, 890, 1200, 520, 870, 680, 1210, 980, 1470, 1150, 1620, 1380, 1950, 1670, 2250] as $j => $total) {
                $date = today()->startOfMonth()->subMonths(23 - $j);
                if ($j === 23) {
                    break;
                }
                $part = intdiv($total, 2);
                $make('Paid', $date, $part * 1000);
                $make('Paid', $date->copy()->addDays(10), ($total - $part) * 1000);
            }
            foreach ([165, 275, 180, 415, 260, 340, 230] as $j => $amt) {
                $make('Sent', today()->subDays(30 - $j), $amt * 1000);
            }
            foreach ([185, 325, 210, 365, 260, 475, 325, 420, 280, 510, 375, 460] as $j => $amt) {
                $make('Sent', today()->subDays(13 - $j), $amt * 1000);
            }
            foreach ([1, 2, 3, 4] as $j) {
                $make('Draft', today()->subDays(2), 150000, $j === 1 ? today()->addWeek() : null, $j <= 2);
            }
            $make('Paid', today()->startOfMonth(), 825000);
            $make('Paid', today()->startOfMonth(), 575000);
            $make('Sent', today()->subDay(), 310000);
            $make('Draft', today()->subDay(), 320000, null, true);
            $make('Sent', today()->subDay(), 485000, today()->subDay());
            $make('Sent', today(), 625000);
            $make('Paid', today(), 850000);
            foreach ($numbers as $year => $last) {
                $w->add('sequences',['year' => $year, 'last_number' => $last, 'kind' => 'invoice']);
            }
        });
    }
}
