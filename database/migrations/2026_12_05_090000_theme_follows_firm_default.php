<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Layout themes A/B/C: users who never chose one now follow the firm's default. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'theme')) {
            DB::table('users')->whereNull('theme')->orWhere('theme', 'modern')->update(['theme' => 'firm']);
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'theme')) {
            DB::table('users')->where('theme', 'firm')->update(['theme' => 'modern']);
        }
    }
};
