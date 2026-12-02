<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Dec 2026: no sign-out for inactivity (0 = off); a 3-hourly Workspace ID check is used instead. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'auto_logout_minutes')->update(['value' => '0']);
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'auto_logout_minutes')->where('value', '0')->update(['value' => '5']);
    }
};
