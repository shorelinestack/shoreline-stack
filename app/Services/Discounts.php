<?php

namespace App\Services;

use App\Support\Usd;
use Illuminate\Validation\ValidationException;

final class Discounts
{
    public const RULES = [
        'description'=>'required|string|max:120',
        'type'=>'required|in:percent,fixed',
        'value'=>['required','string','numeric','gt:0','regex:/^\d{1,8}(\.\d{1,2})?$/D'],
    ];

    public static function amount(int $base, array $discount): int
    {
        $units = Usd::cents($discount['value']);
        if ($discount['type'] === 'fixed') return $units;
        if ($units > 10000) {
            throw ValidationException::withMessages(['value'=>'A percentage cannot exceed 100%.']);
        }
        return intdiv($base * $units + 5000, 10000);
    }

    // Compute from original prices on every edit and retry. Apply item discounts
    // first, then approved estimate groups, then the whole invoice.
    public static function price(array $lines): array
    {
        $balances = $groups = [];
        foreach ($lines as $i=>$line) {
            $balances[$i] = $line['warranty'] ? 0 : ServiceLines::value($line);
            foreach ($line['discounts'] ?? [] as $j=>$d) {
                $scope = $d['scope'];
                $key = match ($scope) {
                    'item'=>$i,
                    'estimate'=>$line['estimate_id'] ?? throw ValidationException::withMessages(['lines'=>'Choose a source estimate.']),
                    'document'=>0,
                };
                $groups[$scope][$key][] = [$i,$j];
            }
        }
        foreach (['item','estimate','document'] as $scope) {
            foreach ($groups[$scope] ?? [] as $key=>$refs) {
                $indices = array_filter(array_keys($lines), fn($i)=>match ($scope) {
                    'item'=>$i === $key,
                    'estimate'=>($lines[$i]['estimate_id'] ?? null) === $key,
                    'document'=>true,
                });
                $base = array_sum(array_intersect_key($balances,array_flip($indices)));
                $remaining = 0;
                foreach ($refs as [$i,$j]) {
                    $amount = self::amount($base,$lines[$i]['discounts'][$j]);
                    $remaining += $amount;
                    if (!$amount || $remaining > $base) {
                        throw ValidationException::withMessages(["lines.$i.discounts.$j.value"=>'Discounts must deduct at least one cent and cannot exceed the eligible amount.']);
                    }
                    $lines[$i]['discounts'][$j]['amount_cents'] = $amount;
                }
                // Allocate in service order so task budgets reconcile to the cent.
                foreach ($indices as $i) {
                    $take = min($balances[$i],$remaining);
                    $balances[$i] -= $take;
                    $remaining -= $take;
                }
            }
        }
        foreach ($balances as $i=>$balance) $lines[$i]['subtotal_cents'] = $balance;
        return $lines;
    }

    public static function total(array $lines): int
    {
        return collect($lines)->sum(fn($line)=>array_sum(array_column($line['discounts'] ?? [],'amount_cents')));
    }
}
