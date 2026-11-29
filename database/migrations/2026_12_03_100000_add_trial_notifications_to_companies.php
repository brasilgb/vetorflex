<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Controle de envio único dos avisos de fim de teste (aditiva; reaberta ao prorrogar o teste). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->timestamp('trial_reminder_sent_at')->nullable()->after('trial_ends_at');
            $table->timestamp('trial_ended_notified_at')->nullable()->after('trial_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropColumn(['trial_reminder_sent_at', 'trial_ended_notified_at']);
        });
    }
};
