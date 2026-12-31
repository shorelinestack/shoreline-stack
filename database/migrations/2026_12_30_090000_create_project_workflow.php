<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('inquiry_id')->nullable()->constrained()->restrictOnDelete();
            $table->uuid('request_id')->nullable()->unique();
            $table->string('title', 160);
            $table->text('scope');
            $table->unsignedBigInteger('amount_cents');
            $table->text('terms');
            $table->date('due_date');
            $table->string('status', 16)->default('pending')->index();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estimate_id')->unique()->constrained()->restrictOnDelete();
            $table->date('start_date')->nullable();
            $table->text('admin_notes')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('pending')->index();
            $table->timestamps();
        });

        Schema::create('project_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id')->nullable()->unique();
            $table->string('status', 16);
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id')->nullable()->unique();
            $table->string('label', 100);
            $table->unsignedBigInteger('amount_cents');
            $table->text('invoice_url');
            $table->char('invoice_key', 64)->unique();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::dropIfExists('project_updates');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('estimates');
    }
};
