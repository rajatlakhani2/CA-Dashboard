<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mutual fund commission (Prudent Partner Desk): monthly bills, the trail lines behind each bill
 * (folio, scheme, average assets, rate, brokerage), clawbacks, and a client master.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mf_clients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->nullable()->index();
            $t->string('name');
            $t->string('family')->nullable();
            $t->json('other_names')->nullable();
            $t->string('mobile', 20)->nullable();
            $t->string('email')->nullable();
            $t->string('pan', 10)->nullable();
            $t->foreignId('lic_policyholder_id')->nullable()->index();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('mf_bills', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->nullable()->index();
            $t->string('source', 20)->default('prudent');
            $t->string('bill_ref', 64);
            $t->date('pay_month');
            $t->decimal('amount', 14, 2)->nullable();
            $t->string('broker_code', 30)->nullable();
            $t->string('payee')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('cheque_no', 40)->nullable();
            $t->decimal('trail_total', 14, 2)->default(0);
            $t->decimal('clawback_total', 14, 2)->default(0);
            $t->decimal('avg_assets_total', 16, 2)->default(0);
            $t->unsignedInteger('line_count')->default(0);
            $t->date('period_from')->nullable();
            $t->date('period_to')->nullable();
            $t->string('content_hash', 64)->nullable();
            $t->string('file_name')->nullable();
            $t->foreignId('imported_by')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'bill_ref'], 'mf_bills_ref_unique');
            $t->index(['organization_id', 'pay_month']);
        });

        Schema::create('mf_trail_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->nullable();
            $t->foreignId('mf_bill_id');
            $t->foreignId('mf_client_id')->nullable();
            $t->date('pay_month');
            $t->string('folio', 40);
            $t->string('family')->nullable();
            $t->string('client_name');
            $t->string('scheme');
            $t->string('amc', 80)->nullable();
            $t->string('tran_type', 10)->nullable();
            $t->date('tran_date')->nullable();
            $t->decimal('tran_amount', 14, 2)->nullable();
            $t->date('date_from')->nullable();
            $t->date('date_to')->nullable();
            $t->unsignedSmallInteger('days')->nullable();
            $t->decimal('avg_assets', 16, 2)->default(0);
            $t->decimal('rate', 8, 4)->default(0);
            $t->decimal('brokerage', 12, 2)->default(0);
            $t->string('pay_type', 20)->nullable();
            $t->index(['organization_id', 'pay_month']);
            $t->index(['organization_id', 'mf_client_id', 'pay_month']);
            $t->index(['organization_id', 'folio', 'scheme']);
            $t->index('mf_bill_id');
        });

        Schema::create('mf_clawbacks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->nullable()->index();
            $t->foreignId('mf_bill_id')->index();
            $t->foreignId('mf_client_id')->nullable()->index();
            $t->date('pay_month');
            $t->string('folio', 40);
            $t->date('tran_date')->nullable();
            $t->date('redeemed_on')->nullable();
            $t->string('client_name');
            $t->string('scheme');
            $t->decimal('units', 16, 4)->nullable();
            $t->string('tran_type', 10)->nullable();
            $t->decimal('amount', 12, 2)->default(0);
        });

        Schema::create('mf_client_merges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->nullable()->index();
            $t->foreignId('kept_client_id')->index();
            $t->string('merged_name');
            $t->json('merged_client');
            $t->foreignId('merged_by')->nullable();
            $t->timestamp('undone_at')->nullable();
            $t->foreignId('undone_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['mf_client_merges', 'mf_clawbacks', 'mf_trail_lines', 'mf_bills', 'mf_clients'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
