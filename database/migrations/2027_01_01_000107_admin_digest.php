<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('admin_digest_counts', function (Blueprint $table) {
            $table->string('kind', 64)->primary();
            $table->unsignedBigInteger('pending')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_digest_counts');
    }
};
