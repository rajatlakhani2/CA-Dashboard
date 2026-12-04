<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', fn (Blueprint $t) => $t->timestamp('client_whatsapp_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('meetings', fn (Blueprint $t) => $t->dropColumn('client_whatsapp_at'));
    }
};
