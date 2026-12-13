<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * LIC agency module: policyholder master, policies, commission bills and their
 * policy lines (read from LIC's commission bill PDFs), and premium reminders sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lic_policyholders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->string('name');
            $table->string('greet_as', 100)->nullable();
            $table->string('mobile', 20)->nullable();
            $table->string('email')->nullable();
            $table->date('dob')->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 100)->nullable();
            $table->string('pan', 10)->nullable();
            $table->string('language', 2)->default('en');
            $table->boolean('reminders_enabled')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('lic_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('lic_policyholder_id')->nullable()->index();
            $table->string('policy_no', 20);
            $table->string('holder_name')->nullable();
            $table->string('plan_no', 6)->nullable();
            $table->string('plan_name')->nullable();
            $table->unsignedSmallInteger('term')->nullable();
            $table->date('commencement_date')->nullable();
            $table->decimal('premium', 14, 2)->default(0);
            $table->string('mode', 20)->nullable();
            $table->string('mode_source', 20)->nullable();
            $table->string('agent_code', 20)->nullable();
            $table->string('status', 20)->default('active');
            $table->boolean('reminders_enabled')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'policy_no']);
        });

        Schema::create('lic_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->string('agent_code', 20)->nullable();
            $table->date('bill_month');
            $table->unsignedTinyInteger('batch');
            $table->date('processed_on')->nullable();
            $table->decimal('total_premium', 14, 2)->default(0);
            $table->decimal('total_commission', 14, 2)->default(0);
            $table->decimal('bonus', 14, 2)->default(0);
            $table->decimal('tds', 14, 2)->default(0);
            $table->decimal('net_payable', 14, 2)->nullable();
            $table->string('source', 20)->default('upload');
            $table->string('file_name')->nullable();
            $table->string('file_hash', 64)->nullable();
            $table->json('issues')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'agent_code', 'bill_month', 'batch'], 'lic_bills_unique');
        });

        Schema::create('lic_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('lic_bill_id')->index();
            $table->foreignId('lic_policy_id')->index();
            $table->string('holder_name')->nullable();
            $table->date('due_date');
            $table->date('risk_date')->nullable();
            $table->date('adj_date')->nullable();
            $table->decimal('premium', 14, 2)->default(0);
            $table->decimal('commission', 14, 2)->default(0);
            $table->unsignedSmallInteger('policy_year')->nullable();
            $table->string('premium_type', 30)->nullable();
            $table->string('fy_ren', 12)->nullable();
            $table->timestamps();
        });

        Schema::create('lic_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->string('source', 20);
            $table->string('ref', 120);
            $table->string('file_name')->nullable();
            $table->string('status', 20);
            $table->string('message', 500)->nullable();
            $table->foreignId('lic_bill_id')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'source', 'ref']);
        });

        Schema::create('lic_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('lic_policy_id')->index();
            $table->date('due_date');
            $table->string('kind', 20);
            $table->string('lang', 2)->default('en');
            $table->foreignId('sent_by')->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lic_reminder_logs');
        Schema::dropIfExists('lic_imports');
        Schema::dropIfExists('lic_bill_lines');
        Schema::dropIfExists('lic_bills');
        Schema::dropIfExists('lic_policies');
        Schema::dropIfExists('lic_policyholders');
    }
};
