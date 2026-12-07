<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->timestamp('subscription_paid_until')->nullable();
        });

        Schema::create('subscription_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('reference', 32)->unique();
            $table->decimal('amount', 15, 2);
            $table->json('items');
            $table->string('method', 24);
            $table->string('provider_charge_id', 64)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['method', 'provider_charge_id']);
            $table->index(['company_id', 'paid_at', 'cancelled_at'], 'subscription_invoices_open_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_invoices');
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn('subscription_paid_until');
        });
    }
};
