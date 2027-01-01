<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Read encrypted legacy drafts before changing the schema. Never discard their contents.
        $updates = $claimed = [];
        foreach (DB::table('estimate_drafts')->orderByDesc('updated_at')->orderByDesc('id')->get() as $row) {
            $data = decrypt($row->payload);
            if (empty($data['revision_of'])) continue;
            $id = (int)$data['revision_of'];
            $version = DB::table('estimates')->where('id',$id)->where('user_id',$row->user_id)->value('current_version');
            if (!$version || ($data['base_version'] ?? 1) != $version || isset($claimed[$id])) {
                $updates[$row->id] = ['archived_at'=>now()];
                continue;
            }
            $claimed[$id] = true;
            $updates[$row->id] = ['estimate_id'=>$id,'pending_version'=>$version+1];
        }
        Schema::table('estimate_drafts',function (Blueprint $t) {
            $t->foreignId('estimate_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $t->unsignedInteger('pending_version')->nullable();
            $t->timestamp('archived_at')->nullable();
        });
        foreach ($updates as $id=>$values) DB::table('estimate_drafts')->where('id',$id)->update($values);
    }

    public function down(): void
    {
        Schema::table('estimate_drafts',function (Blueprint $t) {
            $t->dropForeign(['estimate_id']);
            $t->dropUnique(['estimate_id']);
            $t->dropColumn(['estimate_id','pending_version','archived_at']);
        });
    }
};
