<?php

namespace App\Services;

use App\Models\Estimate;
use Illuminate\Support\Facades\DB;

final class EstimateTasks
{
    // Call with the estimate locked. Existing tasks may already contain delivery edits.
    public static function copyMissing(Estimate $offer, string $status = 'pending'): void
    {
        $existing = DB::table('project_tasks')->where('estimate_id',$offer->id)->pluck('position');
        $lines = $offer->lines ?: [['name'=>$offer->title, 'description'=>$offer->scope,
            'quantity'=>1, 'unit'=>'fixed', 'subtotal_cents'=>$offer->amount_cents]];
        foreach (array_values($lines) as $position=>$line) {
            if ($existing->contains($position)) continue;
            DB::table('project_tasks')->insert([
                'status'=>$status,
                'project_id'=>$offer->project_id, 'estimate_id'=>$offer->id, 'position'=>$position,
                'title'=>$line['name'], 'description'=>$line['description'] ?? null,
                'amount_cents'=>$line['subtotal_cents'], 'source_line'=>json_encode($line, JSON_THROW_ON_ERROR),
                'created_at'=>now(), 'updated_at'=>now(),
            ]);
        }
    }
}
