<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Null identifies legacy invoices with unknown tax treatment.
            $table->unsignedBigInteger('tax_cents')->nullable();
            $table->string('tax_jurisdiction', 100)->nullable();
            $table->string('tax_treatment', 24)->nullable();
            $table->string('tax_basis', 500)->nullable();
            $table->unsignedBigInteger('tax_reviewer_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn([
            'tax_cents', 'tax_jurisdiction', 'tax_treatment', 'tax_basis', 'tax_reviewer_id',
        ]));
    }
};
