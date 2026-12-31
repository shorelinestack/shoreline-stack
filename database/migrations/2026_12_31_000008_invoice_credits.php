<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoice_drafts','payments'] as $name) {
            Schema::table($name, function (Blueprint $t) use ($name) {
                $t->unsignedBigInteger('gross_cents')->nullable();
                $t->unsignedBigInteger('warranty_cents')->default(0);
                $t->unsignedBigInteger('credit_cents')->default(0);
                $t->string('credit_label',100)->nullable();
                if ($name === 'invoice_drafts') $t->timestamp('recorded_at')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (['invoice_drafts','payments'] as $name) {
            Schema::table($name, function (Blueprint $t) use ($name) {
                if ($name === 'invoice_drafts') {
                    $t->dropIndex(['recorded_at']);
                    $t->dropColumn('recorded_at');
                }
                $t->dropColumn(['gross_cents','warranty_cents','credit_cents','credit_label']);
            });
        }
    }
};
