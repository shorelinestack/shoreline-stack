<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoice_drafts','payments'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('estimate_id')->nullable()->constrained()->restrictOnDelete());
        }
    }

    public function down(): void
    {
        foreach (['invoice_drafts','payments'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('estimate_id'));
        }
    }
};
