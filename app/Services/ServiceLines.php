<?php

namespace App\Services;

use App\Support\Usd;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class ServiceLines
{
    public const RULES = [
        'lines' => 'sometimes|array|list|max:25',
        'lines.*' => 'array:service_id,quantity,rate,description,discounts,warranty',
        'lines.*.discounts'=>'sometimes|array|list|max:100',
        'lines.*.discounts.*'=>'array:scope,description,type,value,discount_id',
        'lines.*.discounts.*.scope'=>'required|in:item,document',
        'lines.*.discounts.*.discount_id'=>'nullable|integer|exists:discounts,id',
        'lines.*.discounts.*.description'=>Discounts::RULES['description'],
        'lines.*.discounts.*.type'=>Discounts::RULES['type'],
        'lines.*.discounts.*.value'=>Discounts::RULES['value'],
        'lines.*.warranty' => 'sometimes|boolean',
        'lines.*.service_id' => 'required|integer|min:0',
        'lines.*.quantity' => ['required','numeric','between:0.01,999','regex:/^\d{1,3}(\.\d{1,2})?$/D'],
        'lines.*.rate' => 'required|string|max:11',
        'lines.*.description' => 'nullable|string|max:250',
    ];

    public const INVOICE_RULES = [
        ...self::RULES,
        'lines.*.discounts.*.scope'=>'required|in:item,estimate,document',
        'lines.*' => 'array:service_id,quantity,rate,description,discounts,warranty,estimate_id',
        'lines.*.estimate_id' => 'sometimes|integer|min:1',
        'lines.*.service_id' => 'required|integer|min:0',
    ];

    // Compare the submitted financial terms on a retry, even after the service is retired.
    public static function inputs(array $lines): array
    {
        return array_map(static fn ($line) => [
            'service_id' => (int) $line['service_id'],
            ...(isset($line['estimate_id']) ? ['estimate_id'=>(int)$line['estimate_id']] : []),
            ...(!empty($line['discounts']) ? ['discounts'=>array_map(fn($d)=>[
                'scope'=>$d['scope'], 'description'=>$d['description'], 'type'=>$d['type'],
                'value'=>$d['value'], 'discount_id'=>isset($d['discount_id']) ? (int)$d['discount_id'] : null,
            ],$line['discounts'])] : []),
            'quantity' => ((float)$line['quantity'] == (int)$line['quantity'] ? (int)$line['quantity'] : (float)$line['quantity']),
            'warranty' => (bool) ($line['warranty'] ?? false),
            'description' => $line['description'] ?? null,
            'rate_cents' => (int) ($line['rate_cents'] ?? Usd::cents($line['rate'])),
        ], $lines);
    }

    public static function value(array $line): int
    {
        $hundredths = (int) round(100 * $line['quantity']);
        return intdiv($hundredths * $line['rate_cents'] + 50, 100);
    }

    public static function validateSubtotal(array $lines, int $subtotal): ?array
    {
        if (!$lines) return null;
        try {
            $lines = self::inputs($lines);
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['lines' => $error->getMessage()]);
        }
        $total = array_sum(array_column(Discounts::price($lines),'subtotal_cents'));
        if ($total !== $subtotal) {
            throw ValidationException::withMessages(['amount' => 'The subtotal must equal the sum of the service lines.']);
        }
        return $lines;
    }

    public static function snapshot(?array $lines, ?\App\Models\Project $project = null): ?array
    {
        if (!$lines) return null;
        $catalog = DB::table('service_catalog')->whereIn('id', array_column($lines, 'service_id'))
            ->where('active', true)->orderBy('id')->sharedLock()->get(['id','name','code','unit'])->keyBy('id');
        $ids = array_unique(array_column($lines, 'estimate_id'));
        $offers = $ids && $project ? $project->estimates()->where('status','converted')->whereIn('id',$ids)->get()->keyBy('id') : collect();
        foreach ($lines as $index => $line) {
            $service = $catalog->get($line['service_id']);
            if (!$project && $line['service_id'] === 0) {
                $service = (object)['name'=>'Fixed price','code'=>'FIXED','unit'=>'fixed'];
            }
            if (isset($line['estimate_id'])) {
                $offer = $offers->get($line['estimate_id']);
                if (!$offer) {
                    throw ValidationException::withMessages(['estimate_id'=>'Select approved estimates from this project.']);
                }
                // A fixed quote or a remaining balance has no catalog item.
                if ($line['service_id'] === 0) {
                    $service = (object)['name'=>$offer->title, 'code'=>'EST-'.$offer->id, 'unit'=>'fixed'];
                } elseif ($original = collect($offer->lines)->firstWhere('service_id', $line['service_id'])) {
                    $service = (object)$original;
                }
            }
            if (!$service) {
                throw ValidationException::withMessages(["lines.$index.service_id" => 'Choose an active service.']);
            }
            if ($service->unit !== 'hour' && ($line['warranty'] || !is_int($line['quantity']))) {
                $field = $line['warranty'] ? 'warranty' : 'quantity';
                throw ValidationException::withMessages(["lines.$index.$field" => 'Only hourly work supports fractional quantities or warranty time.']);
            }
            $value = self::value($line);
            if (!$value) throw ValidationException::withMessages(["lines.$index.rate" => 'Each service must be worth at least one cent.']);
            $lines[$index] += [
                'name' => $service->name, 'code' => $service->code, 'unit' => $service->unit,
                'value_cents' => $value, 'subtotal_cents' => $line['warranty'] ? 0 : $value,
            ];
        }
        return Discounts::price($lines);
    }
}
