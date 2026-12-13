<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LIC controls: premiums the client says they have paid (before LIC's commission bill shows it),
 * and a log of merged policyholders (same person under two names) so a merge can be undone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lic_client_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('lic_policy_id')->index();
            $table->date('due_date');
            $table->date('paid_on');
            $table->decimal('amount', 14, 2)->nullable();
            $table->string('note', 300)->nullable();
            $table->foreignId('marked_by')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'lic_policy_id', 'due_date'], 'lic_client_payments_unique');
        });

        Schema::create('lic_holder_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('kept_holder_id')->index();
            $table->string('merged_name');
            $table->json('merged_holder');
            $table->json('policy_ids');
            $table->foreignId('merged_by')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignId('undone_by')->nullable();
            $table->timestamps();
        });

        Schema::table('lic_policyholders', function (Blueprint $table) {
            $table->json('other_names')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('lic_policyholders', fn (Blueprint $t) => $t->dropColumn('other_names'));
        Schema::dropIfExists('lic_holder_merges');
        Schema::dropIfExists('lic_client_payments');
    }
};
