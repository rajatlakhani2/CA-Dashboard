<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_renewals', function (Blueprint $table) {
            if (! Schema::hasColumn('personal_renewals', 'remind_time')) {
                $table->string('remind_time', 5)->nullable()->after('due_date'); // HH:MM India time; empty = 9:00 AM
            }
            if (! Schema::hasColumn('personal_renewals', 'reminded_at')) {
                $table->timestamp('reminded_at')->nullable();
            }
            if (! Schema::hasColumn('personal_renewals', 'pre_reminded_at')) {
                $table->timestamp('pre_reminded_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('personal_renewals', function (Blueprint $table) {
            $table->dropColumn(['remind_time', 'reminded_at', 'pre_reminded_at']);
        });
    }
};
