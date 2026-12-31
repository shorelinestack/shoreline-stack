<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $table = DB::selectOne("SHOW TABLE STATUS WHERE Name = 'inquiries'");
            if ($table->Auto_increment < 3388) {
                DB::statement('ALTER TABLE inquiries AUTO_INCREMENT = 3388');
            }
        } elseif (DB::getDriverName() === 'sqlite') {
            if (!DB::table('sqlite_sequence')->where('name', 'inquiries')->exists()) {
                DB::table('sqlite_sequence')->insert(['name' => 'inquiries', 'seq' => 3387]);
            } else {
                DB::table('sqlite_sequence')->where('name', 'inquiries')->where('seq', '<', 3387)->update(['seq' => 3387]);
            }
        }
    }

    public function down(): void
    {
        // Never reuse references already issued to customers.
    }
};
