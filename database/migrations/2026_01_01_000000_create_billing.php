<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            foreach (['business_name', 'tax_id', 'webhook_hash'] as $key) {
                $t->string($key)->nullable();
            }
            foreach (['address', 'bank_details', 'footer', 'recipients'] as $key) {
                $t->text($key)->nullable();
            }
            $t->longText('logo')->nullable();
            $t->string('prefix')->default('INV');
            $t->integer('terms')->default(14);
            $t->integer('vat')->default(750);
            $t->boolean('auto_send')->default(false);
        });
        $this->table('memberships', function ($t) {
            $t->foreignId('user_id')->unique()->constrained();
            $t->string('role');
            $t->boolean('active')->default(true);
            $t->timestamp('last_login_at')->nullable();
        });
        $this->table('invitations', function ($t) {
            $t->string('email');
            $t->string('role');
            $t->string('token_hash')->unique();
            $t->timestamp('expires_at');
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('invited_by')->constrained('users');
        });
        $this->table('clients', function ($t) {
            $t->string('full_name');
            $t->string('company_name')->nullable();
            $t->string('email');
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->unique(['workspace_id', 'email']);
        });
        $this->table('services', function ($t) {
            $t->string('name');
            $t->text('description')->nullable();
            $t->bigInteger('price_minor');
            $t->string('unit');
            $t->boolean('taxable')->default(true);
            $t->integer('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->text('recipients')->nullable();
        });
        $this->table('service_price_histories', function ($t) {
            $t->foreignId('service_id')->constrained();
            $t->bigInteger('old_price');
            $t->bigInteger('new_price');
            $t->foreignId('changed_by')->constrained('users');
        });
        $this->table('invoices', function ($t) {
            $t->foreignId('client_id')->constrained();
            $t->string('status')->default('Draft');
            $t->string('number')->nullable();
            $t->unique(['workspace_id', 'number']);
            $t->date('due_date')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->text('notes')->nullable();
            $t->text('void_reason')->nullable();
            $t->json('items');
            $t->integer('vat');
            $t->bigInteger('subtotal');
            $t->bigInteger('tax');
            $t->bigInteger('total');
            $t->longText('snapshot')->nullable();
        });
        $this->table('service_requests', function ($t) {
            $t->foreignId('client_id')->constrained();
            $t->foreignId('invoice_id')->unique()->constrained();
            $t->string('reference');
            $t->unique(['workspace_id', 'reference']);
            $t->text('details')->nullable();
            $t->string('status')->default('New');
            $t->json('services');
            $t->timestamp('verified_at')->nullable();
        });
        $this->table('sequences', function ($t) {
            $t->integer('year');
            $t->string('kind');
            $t->integer('last_number');
            $t->unique(['workspace_id', 'year', 'kind']);
        });
        $this->table('payments', function ($t) {
            $t->foreignId('invoice_id')->unique()->constrained();
            $t->string('method');
            $t->string('reference')->nullable();
            $t->date('paid_at');
            $t->bigInteger('amount_minor');
            $t->foreignId('recorded_by')->constrained('users');
        });
        $this->table('audit_logs', function ($t) {
            $t->foreignId('actor_id')->nullable()->constrained('users');
            $t->string('entity');
            $t->unsignedBigInteger('entity_id');
            $t->string('action');
            $t->json('changes')->nullable();
        });
    }

    private function table($name, $fields)
    {
        Schema::create($name, function (Blueprint $t) use ($fields) {
            $t->id();
            $t->foreignId('workspace_id')->constrained();
            $t->timestamp('created_at')->useCurrent();
            $fields($t);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'payments', 'sequences', 'service_requests', 'invoices', 'service_price_histories', 'services', 'clients', 'invitations', 'memberships', 'workspaces'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
