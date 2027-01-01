<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $t) {
            $t->id();
            $t->string('description',120);
            $t->string('type',10);
            $t->string('value',11);
            $t->boolean('active')->default(true);
        });
        Schema::create('customer_discounts', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('discount_id')->constrained()->cascadeOnDelete();
            $t->primary(['user_id','discount_id']);
        });
        Schema::create('estimate_version_discounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('estimate_version_id')->constrained()->cascadeOnDelete();
            $t->foreignId('estimate_version_item_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('discount_id')->nullable()->constrained()->nullOnDelete();
            $t->string('description',120);
            $t->string('type',10);
            $t->string('value',11);
            $t->unsignedBigInteger('amount_cents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimate_version_discounts');
        Schema::dropIfExists('customer_discounts');
        Schema::dropIfExists('discounts');
    }
};
