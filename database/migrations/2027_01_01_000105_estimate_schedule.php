<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        foreach (['estimates','estimate_versions'] as $table) {
            Schema::table($table,function (Blueprint $t) {
                $t->text('requirements')->nullable();
                $t->text('blockers')->nullable();
                $t->date('estimated_start')->nullable();
                $t->json('milestones')->nullable();
            });
        }
        Schema::table('project_milestones',fn(Blueprint $t)=>$t->unsignedInteger('days_from_start')->nullable());
    }

    public function down(): void
    {
        Schema::table('project_milestones',fn(Blueprint $t)=>$t->dropColumn('days_from_start'));
        foreach (['estimates','estimate_versions'] as $table) {
            Schema::table($table,fn(Blueprint $t)=>$t->dropColumn(['requirements','blockers','estimated_start','milestones']));
        }
    }
};
