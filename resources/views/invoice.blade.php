<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $reference }} · Shoreline Stack</title>
<style>
*{box-sizing:border-box}
body{font:15px/1.55 system-ui,sans-serif;color:#18313e;margin:auto;max-width:850px;padding:6%;overflow-wrap:anywhere}
header,footer,dl div{display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap}
header{border-bottom:3px solid #14695d;padding-bottom:18px;align-items:center}
header strong{font-size:22px}button{background:#116557;color:white;border:0;border-radius:7px;padding:12px 18px;cursor:pointer}
h1{font-size:26px;margin:32px 0 0}small{display:block;color:#445e6a}
table{margin:32px 0;width:100%;border-collapse:collapse}
tr,dl,footer{break-inside:avoid}th,td{text-align:right;padding:12px 4px;border-bottom:1px solid #cedade}
td:first-child,th:first-child{text-align:left}
dl{max-width:390px;margin-left:auto}dl div{margin-top:9px}dd{margin:0}
dl div:last-child{font-weight:bold;font-size:20px;border-top:2px solid;padding-top:12px}
footer{margin-top:60px;border-top:1px solid #cedade;padding-top:12px}
@media print{button{display:none}body{padding:0}}
@media(max-width:510px){body{padding:4%;font-size:13px}h1{font-size:22px}}
</style>
</head>
<body>
@php
    $money = fn ($cents) => '$'.number_format($cents/100,2);
    $itemSavings = 0;
    $paid = !$covered && $invoice->paid_at;
    $tax = $invoice->tax_cents ?? 0;
    $gross = $invoice->gross_cents ?? ($invoice->amount_cents - $tax);
@endphp
<header><strong>Shoreline Stack</strong><button onclick="window.print()">Print or save PDF</button></header>
<h1>{{ $paid ? 'Payment receipt' : 'Invoice' }} {{ $reference }}</h1>
<small>{{ substr($covered ? $invoice->recorded_at : $invoice->created_at,0,10) }} · {{ $covered ? 'No charge' : ($paid ? 'Paid' : 'Unpaid') }} · USD</small>
<p>Bill to <strong>{{ $project->customer->name }}</strong><br>
Project #{{ $project->id }} · {{ $project->title }} @if($invoice->estimate_id) · Estimate #{{ $invoice->estimate_id }} @endif</p>
<h2>{{ $invoice->label }}</h2>
<table><thead><tr><th>Service</th><th>Units</th><th>Rate</th><th>Value</th></tr></thead><tbody>
@forelse($invoice->lines ?? [] as $line)
<tr><td>{{ $line['name'] }}@if(!$invoice->estimate_id && isset($line['estimate_id']))<small>Estimate #{{ $line['estimate_id'] }}</small>@endif<small>{{ $line['description'] ?? '' }}</small>
@if($line['warranty'] ?? false)<small>Warranty work</small>@endif</td>
<td>{{ $line['quantity'] }} {{ $line['unit'] }}</td><td>{{ $money($line['rate_cents']) }}</td>
<td>{{ $money($line['value_cents'] ?? $line['subtotal_cents']) }}</td></tr>
@php($itemTotal = 0)
@foreach($line['discounts'] ?? [] as $discount)
@continue($discount['scope'] !== 'item')
@php($itemTotal += $discount['amount_cents'])
<tr><td colspan="3">{{ $discount['description'] }} @if($discount['type']==='percent')({{ $discount['value'] }}%)@endif</td><td>−{{ $money($discount['amount_cents']) }}</td></tr>
@endforeach
@if($itemTotal)
@php($itemSavings += $itemTotal)
<tr><th colspan="3">Adjusted line total</th><td>{{ $money(($line['value_cents'] ?? $line['subtotal_cents']) - $itemTotal) }}</td></tr>
@endif
@empty
<tr><td colspan="3">{{ $invoice->label }}</td><td>{{ $money($gross) }}</td></tr>
@endforelse
</tbody></table>
<dl>
<div><dt>Service value</dt><dd>{{ $money($gross) }}</dd></div>
@if($itemSavings)<div><dt>After item discounts</dt><dd>{{ $money($gross - $itemSavings) }}</dd></div>@endif
@foreach($invoice->lines ?? [] as $line)
@foreach($line['discounts'] ?? [] as $discount)
@continue($discount['scope']==='item')
<div><dt>{{ $discount['description'] }} @if($discount['type']==='percent')({{ $discount['value'] }}%)@endif @if($discount['scope']==='estimate') · Estimate #{{ $line['estimate_id'] }} @endif</dt><dd>−{{ $money($discount['amount_cents']) }}</dd></div>
@endforeach
@endforeach
@if($invoice->warranty_cents)<div><dt>90-day warranty credit</dt><dd>−{{ $money($invoice->warranty_cents) }}</dd></div>@endif
@if($invoice->credit_cents)<div><dt>{{ $invoice->credit_label }}</dt><dd>−{{ $money($invoice->credit_cents) }}</dd></div>@endif
@if(isset($invoice->tax_cents))<div><dt>Sales tax{{ $invoice->tax_jurisdiction ? ' · '.$invoice->tax_jurisdiction : '' }}</dt><dd>{{ $money($tax) }}</dd></div>@endif
<div><dt>Invoice total</dt><dd>{{ $money($invoice->amount_cents) }}</dd></div>
@if($paid)<div><dt>Paid {{ substr($invoice->paid_at,0,10) }}</dt><dd>−{{ $money($invoice->amount_cents) }}</dd></div>@endif
<div><dt>Balance due</dt><dd>{{ $money($paid ? 0 : $invoice->amount_cents) }}</dd></div>
</dl>
<footer>Shoreline Stack <span>contact@shorelinestack.com</span></footer>
</body></html>