<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->string('quotation_number', 40);
            $table->foreignId('client_id')->nullable()->index();
            $table->string('client_name');
            $table->text('address')->nullable();
            $table->string('gstin_pan', 40)->nullable();
            $table->string('attention', 120)->nullable();
            $table->date('quote_date');
            $table->unsignedSmallInteger('valid_days')->default(30);
            $table->string('fy', 10)->nullable();
            $table->text('intro')->nullable();
            $table->json('items');
            $table->string('amount_mode', 10)->default('both'); // both | items | total
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->boolean('total_overridden')->default(false);
            $table->text('terms')->nullable();
            $table->string('status', 20)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'quotation_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotations');
    }
};
