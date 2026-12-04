<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doc_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->string('title');
            $table->string('category', 40)->default('Other');
            $table->json('items')->nullable();
            $table->text('notes')->nullable();
            $table->string('seed_key', 40)->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('client_doc_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('client_id')->index();
            $table->foreignId('doc_list_id')->nullable()->index();
            $table->string('title');
            $table->json('items');
            $table->json('received')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_doc_lists');
        Schema::dropIfExists('doc_lists');
    }
};
