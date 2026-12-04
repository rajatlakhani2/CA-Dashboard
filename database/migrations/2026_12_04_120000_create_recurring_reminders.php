<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->string('title');
            $table->text('message_en');
            $table->text('message_gu')->nullable();
            $table->unsignedTinyInteger('send_day');
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->foreignId('assigned_to')->nullable()->index();
            $table->boolean('create_task')->default(true);
            $table->boolean('notify_staff')->default(true);
            $table->boolean('notify_me')->default(true);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('recurring_reminder_clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_reminder_id')->index();
            $table->foreignId('client_id')->index();
            $table->unique(['recurring_reminder_id', 'client_id'], 'rrc_unique');
        });

        Schema::create('recurring_reminder_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('recurring_reminder_id')->index();
            $table->foreignId('client_id')->index();
            $table->string('period', 7);
            $table->date('send_date');
            $table->date('due_date')->nullable();
            $table->foreignId('task_id')->nullable();
            $table->timestamp('wa_sent_at')->nullable();
            $table->foreignId('wa_sent_by')->nullable();
            $table->string('wa_lang', 2)->nullable();
            $table->timestamps();
            $table->unique(['recurring_reminder_id', 'client_id', 'period'], 'rrr_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_reminder_runs');
        Schema::dropIfExists('recurring_reminder_clients');
        Schema::dropIfExists('recurring_reminders');
    }
};
