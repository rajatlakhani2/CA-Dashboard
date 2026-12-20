<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mail tracker: connected mailboxes and every email read from them (inbox + sent). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->nullable()->index();
            $t->string('email');
            $t->string('provider', 20)->default('imap'); // gmail | imap
            $t->string('host');
            $t->unsignedSmallInteger('port')->default(993);
            $t->string('username');
            $t->text('secret'); // encrypted password / app password
            $t->string('sent_folder')->nullable();
            $t->json('state')->nullable(); // per folder: uidvalidity, last uid
            $t->unsignedSmallInteger('first_days')->default(30);
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_synced_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();
        });

        Schema::create('mail_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->nullable()->index();
            $t->foreignId('mail_account_id')->index();
            $t->string('folder', 5); // in | sent
            $t->unsignedBigInteger('uid');
            $t->string('message_id', 255)->nullable();
            $t->string('thread_key', 255)->nullable();
            $t->string('in_reply_to', 255)->nullable();
            $t->string('from_email')->nullable();
            $t->string('from_name')->nullable();
            $t->text('to_emails')->nullable();
            $t->text('cc_emails')->nullable();
            $t->string('subject', 500)->nullable();
            $t->text('snippet')->nullable();
            $t->mediumText('body_text')->nullable();
            $t->json('attachments')->nullable();
            $t->dateTime('sent_at')->nullable();
            $t->foreignId('client_id')->nullable()->index();
            $t->string('category', 20)->default('other'); // client | notice | other
            $t->string('notice_type', 40)->nullable();
            $t->string('status', 20)->default('new'); // new | action | waiting | done | ignored  (inbox)
            $t->foreignId('assigned_to')->nullable();
            $t->date('due_date')->nullable();
            $t->foreignId('task_id')->nullable();
            $t->dateTime('replied_at')->nullable();      // inbox: you replied
            $t->dateTime('answered_at')->nullable();     // sent: the other side replied
            $t->text('note')->nullable();
            $t->timestamps();
            $t->unique(['mail_account_id', 'folder', 'uid'], 'mail_messages_uid_unique');
            $t->index(['organization_id', 'folder', 'sent_at']);
            $t->index(['organization_id', 'thread_key']);
            $t->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_messages');
        Schema::dropIfExists('mail_accounts');
    }
};
