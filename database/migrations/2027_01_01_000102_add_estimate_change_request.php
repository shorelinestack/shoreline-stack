<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('estimates', fn (Blueprint $table) => $table->text('change_request')->nullable());
    }

    public function down(): void
    {
        if (DB::table('estimates')->whereNotNull('change_request')->exists()) {
            throw new RuntimeException('Preserve customer change requests before rolling back.');
        }
        Schema::table('estimates', fn (Blueprint $table) => $table->dropColumn('change_request'));
    }
};
