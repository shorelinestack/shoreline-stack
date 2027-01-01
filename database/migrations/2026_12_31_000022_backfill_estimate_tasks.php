<?php

use App\Models\Estimate;
use App\Services\EstimateTasks;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Estimate::where('status','converted')->whereNotNull('project_id')->select('id')
            ->chunkById(100, function ($batch) {
                DB::transaction(function () use ($batch) {
                    $offers = Estimate::whereKey($batch->modelKeys())->where('status','converted')
                        ->with('project:id,user_id,status')->orderBy('id')->lockForUpdate()->get();
                    foreach ($offers as $offer) {
                        if (!$offer->project || $offer->project->user_id !== $offer->user_id) {
                            throw new RuntimeException("Check project ownership for estimate #{$offer->id}.");
                        }
                        $status = $offer->project->status;
                        EstimateTasks::copyMissing($offer, in_array($status, ['completed','cancelled'],true) ? $status : 'pending');
                    }
                }, 3);
            });
    }

    public function down(): void
    {
        // Tasks may have been edited after migration. Retain them on rollback.
    }
};
