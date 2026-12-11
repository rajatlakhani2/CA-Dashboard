<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Invoice line descriptions can run over several lines. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', fn (Blueprint $t) => $t->text('description')->change());
    }

    public function down(): void
    {
        Schema::table('invoice_items', fn (Blueprint $t) => $t->string('description')->change());
    }
};
