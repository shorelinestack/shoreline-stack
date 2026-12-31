<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('customer_security', function (Blueprint $t) {
            $t->id();
            $t->boolean('require_email')->default(false);
            $t->boolean('require_totp')->default(false);
            $t->unsignedInteger('revision')->default(1);
        });
        DB::table('customer_security')->insert(['id'=>1]);
        Schema::create('customer_factors', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->text('secret');
            $t->text('recovery_hashes');
            $t->unsignedBigInteger('last_step');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_factors');
        Schema::dropIfExists('customer_security');
    }
};
