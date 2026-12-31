<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained();
            $table->uuid('request_id')->unique();
            $table->string('label',100);
            $table->json('lines');
            $table->unsignedBigInteger('amount_cents');
            $table->unsignedInteger('version')->default(1);
            $table->string('source', 10);
            $table->foreignId('payment_id')->nullable()->unique()->constrained();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_drafts');
    }
};
