<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $mysql = DB::getDriverName() === 'mysql';
        if ($mysql) {
            Schema::table('estimates', fn (Blueprint $t) => $t->dropForeign(['project_id','user_id']));
        }
        Schema::table('estimates', fn (Blueprint $t) => $t->foreignId('project_id')->nullable()->change());
        if ($mysql) {
            Schema::table('estimates', fn (Blueprint $t) => $t->foreign(['project_id','user_id'])
                ->references(['id','user_id'])->on('projects')->restrictOnDelete());
        }
        // Previously approved work was already assigned and counted towards billing.
        DB::table('estimates')->whereNotNull('project_id')->where('status','accepted')->update(['status'=>'converted']);
        Schema::table('projects', function (Blueprint $t) {
            $t->text('description')->nullable();
        });
        Schema::create('project_tasks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('estimate_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('position');
            $t->unique(['estimate_id','position']);
            $t->string('title');
            $t->text('description')->nullable();
            $t->unsignedBigInteger('amount_cents');
            $t->json('source_line');
            $t->string('status', 16)->default('pending');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the pre-conversion backup to preserve unassigned estimates and project tasks.');
    }
};
