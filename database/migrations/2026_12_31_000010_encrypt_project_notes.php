<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->convert(fn ($text) => Crypt::encryptString($text));
    }

    public function down(): void
    {
        $this->convert(fn ($text) => Crypt::decryptString($text));
    }

    private function convert(Closure $convert): void
    {
        DB::transaction(function () use ($convert) {
            DB::table('projects')->whereNotNull('admin_notes')->lockForUpdate()
                ->chunkById(100, function ($rows) use ($convert) {
                    foreach ($rows as $row) {
                        DB::table('projects')->where('id', $row->id)
                            ->update(['admin_notes' => $convert($row->admin_notes)]);
                    }
                });
        });
    }
};
