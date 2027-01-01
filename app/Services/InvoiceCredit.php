<?php

namespace App\Services;

use App\Support\Usd;
use Illuminate\Validation\ValidationException;

final class InvoiceCredit
{
    public const RULES = [
        'credit_amount'=>['nullable','string','regex:/^[0-9]{1,8}([.][0-9]{1,2})?$/D'],
        'credit_label'=>'nullable|string|max:100',
    ];

    public static function parse(array $fields, ?object $previous = null): array
    {
        $amount = $previous->credit_cents ?? 0;
        if (array_key_exists('credit_amount', $fields)) {
            $raw = $fields['credit_amount'] ?? '0';
            $amount = preg_match('/^0+([.]0{1,2})?$/D',$raw) ? 0 : Usd::cents($raw);
        }
        $label = array_key_exists('credit_label',$fields) ? $fields['credit_label'] : ($previous->credit_label ?? null);
        if ($amount && !strlen((string)$label)) {
            throw ValidationException::withMessages(['credit_label'=>'Give the credit a customer-facing reason or coupon code.']);
        }
        if (!$amount && $label && array_key_exists('credit_label',$fields)) {
            throw ValidationException::withMessages(['credit_amount'=>'Enter a positive credit amount or clear the credit label.']);
        }
        return ['credit_cents'=>$amount, 'credit_label'=>$amount ? $label : null];
    }

    public static function totals(array $inputs, int $net, int $credit): array
    {
        $warranty = 0;
        foreach ($inputs as $line) {
            if ($line['warranty']) $warranty += ServiceLines::value($line);
        }
        return ['gross_cents'=>$net + $credit + $warranty + Discounts::total(Discounts::price($inputs)),'warranty_cents'=>$warranty];
    }
}
