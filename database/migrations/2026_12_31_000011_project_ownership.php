<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('projects as p')->join('estimates as e','e.id','=','p.estimate_id')
            ->whereColumn('p.user_id','<>','e.user_id')->exists()) {
            throw new RuntimeException('Resolve conflicting project owners before migrating.');
        }
        Schema::table('projects', function (Blueprint $table) {
            $table->string('title', 160)->nullable();
            $table->uuid('request_id')->nullable()->unique();
            $table->foreignId('estimate_id')->nullable()->change();
        });
        Schema::table('estimates', fn (Blueprint $table) => $table->foreignId('project_id')->nullable());

        DB::transaction(function () {
            foreach (DB::table('estimates')->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', ['accepted'])->orderBy('id')->lazy() as $e) {
                $id = DB::table('projects')->where('estimate_id', $e->id)->value('id');
                if ($id) {
                    DB::table('projects')->where('id', $id)->update(['title' => $e->title]);
                } else {
                    if ($e->inquiry_id) {
                        $id = DB::table('estimates')->where('user_id', $e->user_id)
                            ->where('inquiry_id', $e->inquiry_id)->whereNotNull('project_id')->value('project_id');
                    }
                    $id ??= DB::table('projects')->insertGetId([
                        'title' => $e->title, 'user_id' => $e->user_id,
                        'created_at' => $e->created_at, 'updated_at' => $e->updated_at,
                    ]);
                }
                DB::table('estimates')->where('id', $e->id)->update(['project_id' => $id]);
            }
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropForeign(['estimate_id']);
            $table->dropUnique(['estimate_id']);
        });
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('estimate_id');
            $table->string('title', 160)->nullable(false)->change();
            $table->unique(['id', 'user_id']);
        });
        Schema::table('estimates', function (Blueprint $table) {
            $table->foreignId('project_id')->nullable(false)->change();
            $table->foreign(['project_id', 'user_id'])->references(['id', 'user_id'])->on('projects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Multiple estimates cannot be represented in the old schema. Restore the pre-migration backup.');
    }
};
