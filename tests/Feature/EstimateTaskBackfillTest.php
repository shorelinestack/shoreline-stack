<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstimateTaskBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_restores_missing_items_only_and_preserves_billing_and_edits(): void
    {
        $customer = User::factory()->create();
        $project = $customer->projects()->create(['title'=>'Existing']);
        $project->forceFill(['status'=>'completed'])->save();
        $data = ['user_id'=>$customer->id,'title'=>'Fixed fee','scope'=>'Existing scope',
            'amount_cents'=>50000,'terms'=>'Delivery','due_date'=>'2030-01-01'];
        $fixed = $project->estimates()->create($data);
        $fixed->forceFill(['status'=>'converted'])->save();
        $items = $project->estimates()->create($data + ['lines'=>[
            ['name'=>'Design','subtotal_cents'=>20000,'quantity'=>2],
            ['name'=>'Build','subtotal_cents'=>30000,'description'=>'Original scope'],
        ]]);
        $items->forceFill(['status'=>'converted'])->save();
        foreach (['pending','declined','accepted'] as $status) {
            $project->estimates()->create($data)->forceFill(compact('status'))->save();
        }
        $migration = require database_path('migrations/2026_12_31_000022_backfill_estimate_tasks.php');
        $migration->up();
        $this->assertDatabaseCount('project_tasks',3);
        $this->assertDatabaseHas('project_tasks',['estimate_id'=>$fixed->id,'amount_cents'=>50000,
            'status'=>'completed','description'=>'Existing scope']);
        $tasks = DB::table('project_tasks')->where('estimate_id',$items->id);
        $line = (clone $tasks)->where('position',0);
        $this->assertSame(2,json_decode((clone $line)->value('source_line'))->quantity);
        $line->update(['title'=>'Edited task']);
        (clone $tasks)->where('position',1)->delete();
        $migration->up();
        $migration->up();
        $this->assertDatabaseCount('project_tasks',3);
        $this->assertSame('Edited task',$line->value('title'));
        $this->assertDatabaseHas('project_tasks',['estimate_id'=>$items->id,'position'=>1,'title'=>'Build','amount_cents'=>30000]);
        $this->assertSame(100000,$project->remainingCents());
        $this->assertDatabaseCount('payments',0);
    }
}
