<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WhatsApp bot conversation: what you or staff typed, what the bot did, and its reply. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wa_bot_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organization_id')->nullable()->index();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('direction', 3); // in | out
            $t->string('chat_id', 60)->nullable();
            $t->string('wa_message_id', 80)->nullable()->index();
            $t->text('text');
            $t->string('intent', 40)->nullable();
            $t->string('status', 20)->nullable(); // asked, saved, cancelled, answered, error
            $t->string('subject_type', 40)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wa_bot_messages');
    }
};
