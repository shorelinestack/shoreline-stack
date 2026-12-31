<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 48);
            $table->string('environment', 24);
            $table->string('event_id', 180);
            $table->string('event_type', 150);
            $table->longText('payload');
            $table->string('status', 32)->default('received');
            $table->unsignedInteger('deliveries')->default(0);
            $table->string('result')->nullable();
            $table->timestamp('processed_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['provider','environment','event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
