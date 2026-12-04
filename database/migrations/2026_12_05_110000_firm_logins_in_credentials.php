<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Passwords: allow the firm's own logins (no client) and make sure every row carries its workspace. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_credentials', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable()->change();
        });
        if (Schema::hasColumn('client_credentials', 'organization_id')) {
            DB::table('client_credentials')->whereNull('organization_id')->whereNotNull('client_id')->orderBy('id')->chunkById(500, function ($rows) {
                foreach ($rows as $r) {
                    $org = DB::table('clients')->where('id', $r->client_id)->value('organization_id');
                    DB::table('client_credentials')->where('id', $r->id)->update(['organization_id' => $org]);
                }
            });
        }
    }

    public function down(): void
    {
        DB::table('client_credentials')->whereNull('client_id')->delete();
        Schema::table('client_credentials', function (Blueprint $table) {
            $table->foreignId('client_id')->nullable(false)->change();
        });
    }
};
