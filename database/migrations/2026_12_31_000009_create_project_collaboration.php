<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->text('production_url')->nullable();
            $table->text('preview_url')->nullable();
        });
        Schema::create('project_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('title', 160);
            $table->date('due_date')->nullable();
            $table->string('status', 16)->default('pending');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'due_date']);
        });
        Schema::create('project_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('milestone_id')->nullable()->constrained('project_milestones')->restrictOnDelete();
            $table->uuid('request_id');
            $table->text('body');
            $table->timestamps();
            $table->unique(['project_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_comments');
        Schema::dropIfExists('project_milestones');
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn(['production_url', 'preview_url']));
    }
};
