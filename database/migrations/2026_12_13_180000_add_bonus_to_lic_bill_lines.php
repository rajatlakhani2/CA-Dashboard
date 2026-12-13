<?php

use App\Services\Lic\LicBonus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Bonus commission credited to each first-year policy line (LIC prints it once per bill). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lic_bill_lines', function (Blueprint $table) {
            $table->decimal('bonus', 14, 2)->default(0)->after('commission');
        });
        Schema::table('lic_bills', function (Blueprint $table) {
            $table->decimal('bonus_unallocated', 14, 2)->default(0)->after('bonus');
        });
        LicBonus::allocateAll();
    }

    public function down(): void
    {
        Schema::table('lic_bill_lines', fn (Blueprint $t) => $t->dropColumn('bonus'));
        Schema::table('lic_bills', fn (Blueprint $t) => $t->dropColumn('bonus_unallocated'));
    }
};
