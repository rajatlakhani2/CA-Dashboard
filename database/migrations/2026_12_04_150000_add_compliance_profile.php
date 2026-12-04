<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->json('compliance_profile')->nullable();
        });
        Schema::table('recurring_reminders', function (Blueprint $table) {
            $table->json('months')->nullable();
            $table->string('auto_key', 40)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $t) => $t->dropColumn('compliance_profile'));
        Schema::table('recurring_reminders', function (Blueprint $table) {
            $table->dropColumn(['months', 'auto_key']);
        });
    }
};
