<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Avoid rebuilding the SQLite table, which resets the inquiry reference sequence.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE inquiries ADD COLUMN employee_id INTEGER REFERENCES users(id) ON DELETE SET NULL');
        } else Schema::table('inquiries', function (Blueprint $table) {
            $table->foreignId('employee_id')->nullable()->constrained('users')->nullOnDelete();
        });
        $admins = DB::table('users')->where('is_admin', true)->where('is_active', true)->limit(2)->pluck('id');
        if ($admins->count() === 1) {
            DB::table('inquiries')->whereNull('employee_id')->whereNotIn('status', ['closed','archived','spam','converted'])
                ->update(['employee_id' => $admins->first()]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE inquiries DROP COLUMN employee_id');
            return;
        }
        Schema::table('inquiries', fn (Blueprint $table) => $table->dropConstrainedForeignId('employee_id'));
    }
};
