<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - meetings: client meetings booked from the calendar / quick add, with reminders.
 * - tasks: how a completed task was settled in the Billing Queue (invoiced, billed outside, free of cost).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('meetings')) {
            Schema::create('meetings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->constrained()->cascadeOnDelete();
                $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();      // who attends / gets reminded
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('title');
                $table->dateTime('starts_at');
                $table->dateTime('ends_at')->nullable();
                $table->string('location')->nullable();     // office / client address / online link
                $table->text('notes')->nullable();
                $table->unsignedInteger('remind_minutes')->default(30);
                $table->timestamp('reminded_at')->nullable();
                $table->string('status', 20)->default('scheduled'); // scheduled, done, cancelled
                $table->timestamps();
                $table->index(['organization_id', 'starts_at']);
                $table->index(['status', 'reminded_at', 'starts_at']);
            });
        }

        Schema::table('tasks', function (Blueprint $table) {
            if (! Schema::hasColumn('tasks', 'billing_outcome')) {
                $table->string('billing_outcome', 20)->nullable()->after('is_billed'); // invoiced, billed_outside, foc
                $table->string('billing_reference')->nullable()->after('billing_outcome');
                $table->timestamp('billed_at')->nullable()->after('billing_reference');
            }
        });

        // Tasks already settled before this change: linked to an invoice = invoiced; otherwise unknown (left blank).
        if (Schema::hasColumn('tasks', 'invoice_id')) {
            DB::table('tasks')->where('is_billed', true)->whereNotNull('invoice_id')->whereNull('billing_outcome')->update(['billing_outcome' => 'invoiced']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meetings');
        Schema::table('tasks', function (Blueprint $table) {
            foreach (['billing_outcome', 'billing_reference', 'billed_at'] as $c) {
                if (Schema::hasColumn('tasks', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
