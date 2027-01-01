<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('customer_security', function (Blueprint $table) {
            $table->string('access_mode', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('customer_security', fn (Blueprint $table) => $table->dropColumn('access_mode'));
    }
};
