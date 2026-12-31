<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // Avoid rebuilding inquiries and resetting its reserved sequence.
            DB::statement('ALTER TABLE inquiries ADD COLUMN project_id INTEGER REFERENCES projects(id) ON DELETE SET NULL');
        } else {
            Schema::table('inquiries', function (Blueprint $table) {
                $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            });
        }
        DB::table('inquiries')->update(['project_id' => DB::table('estimates')
            ->select('project_id')->whereColumn('inquiry_id', 'inquiries.id')
            ->whereColumn('user_id', 'inquiries.user_id')->latest('id')->limit(1)]);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE inquiries DROP COLUMN project_id');
        } else {
            Schema::table('inquiries', fn (Blueprint $table) => $table->dropConstrainedForeignId('project_id'));
        }
    }
};
