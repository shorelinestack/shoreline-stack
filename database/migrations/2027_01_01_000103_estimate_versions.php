<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('estimates', fn (Blueprint $t) => $t->unsignedInteger('current_version')->default(1));
        Schema::create('estimate_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('estimate_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('version');
            $t->unique(['estimate_id','version']);
            $t->unsignedBigInteger('legacy_id')->nullable()->unique();
            $t->uuid('request_id')->nullable()->unique();
            $t->string('title',160);
            $t->text('scope');
            $t->text('terms');
            $t->date('due_date');
            $t->unsignedBigInteger('amount_cents');
            $t->timestamp('sent_at')->nullable();
            $t->unsignedInteger('restored_from')->nullable();
            $t->string('status',16);
            $t->timestamp('decided_at')->nullable();
            $t->json('declines')->nullable();
            $t->text('change_request')->nullable();
        });
        Schema::create('estimate_version_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('estimate_version_id')->constrained()->restrictOnDelete();
            $t->unsignedInteger('position');
            $t->unique(['estimate_version_id','position']);
            $t->unsignedBigInteger('service_id')->nullable();
            $t->string('code')->nullable();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('unit');
            $t->decimal('quantity',14,2);
            $t->unsignedBigInteger('rate_cents');
            $t->unsignedBigInteger('value_cents');
            $t->unsignedBigInteger('subtotal_cents');
            $t->boolean('warranty')->default(false);
        });
        Schema::create('project_estimate_baselines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('project_id')->constrained()->restrictOnDelete();
            $t->foreignId('estimate_id')->unique()->constrained()->restrictOnDelete();
            $t->foreignId('estimate_version_id')->unique()->constrained()->restrictOnDelete();
            $t->json('snapshot');
            $t->timestamp('created_at')->nullable();
        });

        DB::transaction(function () {
            $roots = [];
            $fields = array_flip(['title','scope','terms','lines','due_date','amount_cents']);
            foreach (DB::table('estimates')->orderBy('id')->get() as $row) {
                $id = $row->id;
                $root = $row->revision_of ? ($roots[$row->revision_of] ?? throw new RuntimeException('Missing parent estimate')) : $id;
                $roots[$id] = $root;
                $master = DB::table('estimates')->find($root);
                if ($row->user_id != $master->user_id || $row->inquiry_id != $master->inquiry_id ||
                    ($id != $root && in_array($master->status, ['accepted','converted'], true))) {
                    throw new RuntimeException("Review estimate $id before merging versions");
                }
                $version = $id === $root ? 1 : $master->current_version + 1;
                $details = array_intersect_key((array)$row, $fields);
                $details['lines'] = json_decode($row->lines ?? '[]', true, 512, JSON_THROW_ON_ERROR);
                $snapshot = json_encode($details, JSON_THROW_ON_ERROR);
                $vid = DB::table('estimate_versions')->insertGetId([
                    'estimate_id'=>$root,'version'=>$version,'legacy_id'=>$id,'request_id'=>$row->request_id,
                    ...array_diff_key($details,['lines'=>true]),'sent_at'=>$row->created_at,'decided_at'=>$row->decided_at,
                    'status'=>match ($row->status) {'converted'=>'accepted','revised'=>'needs_revision',default=>$row->status},
                    'declines'=>$row->declines,'change_request'=>$row->change_request,
                ]);
                foreach ($details['lines'] as $pos=>$line) {
                    DB::table('estimate_version_items')->insert([
                        'estimate_version_id'=>$vid,'position'=>$pos,'service_id'=>$line['service_id'] ?? null,
                        'code'=>$line['code'] ?? null,'name'=>$line['name'],'description'=>$line['description'] ?? null,
                        'unit'=>$line['unit'],'quantity'=>$line['quantity'],'rate_cents'=>$line['rate_cents'],
                        'value_cents'=>$line['value_cents'] ?? $line['subtotal_cents'],
                        'subtotal_cents'=>$line['subtotal_cents'],'warranty'=>$line['warranty'] ?? false,
                    ]);
                }
                if ($id !== $root) {
                    foreach (['project_tasks','payments','invoice_drafts'] as $table) {
                        DB::table($table)->where('estimate_id',$id)->update(['estimate_id'=>$root]);
                    }
                    DB::table('estimates')->where('id',$id)->delete();
                    $values = (array)$row;
                    unset($values['id'],$values['revision_of'],$values['created_at']);
                    $values['current_version'] = $version;
                    DB::table('estimates')->where('id',$root)->update($values);
                }
                if ($row->status === 'converted') {
                    DB::table('project_estimate_baselines')->insert([
                        'project_id'=>$row->project_id,'estimate_id'=>$root,'estimate_version_id'=>$vid,
                        'snapshot'=>$snapshot,'created_at'=>$row->updated_at,
                    ]);
                }
            }
            $aliases = array_filter($roots,fn ($root,$id)=>$root !== $id,ARRAY_FILTER_USE_BOTH);
            if (!$aliases) return;
            foreach (['payments','invoice_drafts'] as $table) {
                foreach (DB::table($table)->whereNotNull('lines')->get(['id','lines']) as $record) {
                    $lines = json_decode($record->lines,true,512,JSON_THROW_ON_ERROR);
                    $changed = false;
                    foreach ($lines as $index=>$line) {
                        if (isset($aliases[$line['estimate_id'] ?? 0])) {
                            $lines[$index]['estimate_id'] = $aliases[$line['estimate_id']];
                            $changed = true;
                        }
                    }
                    if ($changed) DB::table($table)->where('id',$record->id)->update(['lines'=>json_encode($lines,JSON_THROW_ON_ERROR)]);
                }
            }
            foreach (DB::table('estimate_drafts')->get() as $draft) {
                $data = decrypt($draft->payload);
                if (isset($aliases[$data['revision_of'] ?? 0])) {
                    $data['revision_of'] = $aliases[$data['revision_of']];
                    $data['base_version'] = DB::table('estimates')->where('id',$data['revision_of'])->value('current_version');
                    DB::table('estimate_drafts')->where('id',$draft->id)->update(['payload'=>encrypt($data)]);
                }
            }
        });
    }

    public function down(): void
    {
        if (DB::table('estimate_versions')->where('version','>',1)->exists()) {
            throw new RuntimeException('Restore the pre-migration backup to preserve version history.');
        }
        Schema::dropIfExists('project_estimate_baselines');
        Schema::dropIfExists('estimate_version_items');
        Schema::dropIfExists('estimate_versions');
        Schema::table('estimates', fn (Blueprint $t) => $t->dropColumn('current_version'));
    }
};
