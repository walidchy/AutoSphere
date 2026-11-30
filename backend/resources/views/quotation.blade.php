<!doctype html>
<html lang="en">
<meta charset="utf-8">
<title>{{ $quote['reference'] }}</title>
<style>
body{font:14px DejaVu Sans,sans-serif;color:#12231a;margin:35px} h1{color:#146346;font-size:30px}
table{margin-top:24px;width:100%;border-collapse:collapse} td{padding:13px;border-bottom:1px solid #ddd} td:last-child{text-align:right}
section{margin-top:24px}
</style>
@php($snapshot = $quote['snapshot'])
<h1>{{ $snapshot['business'] }}</h1>
<h2>Vehicle quotation {{ $quote['reference'] }}</h2>
<p>Revision {{ $quote['revision'] }} · {{ ucfirst($quote['status']) }} · Valid through {{ substr($quote['valid_until'], 0, 10) }}</p>
<p>{{ $snapshot['customer'] }} · {{ $snapshot['branch'] }}</p>
<p>{{ $snapshot['vehicle'] }} · {{ $snapshot['year'] }} · {{ $snapshot['inventory'] }}</p>
<table>
@foreach (['base' => 'Vehicle base price', 'discount' => 'Discount', 'charges' => 'Additional charges', 'total' => 'Quotation total', 'deposit' => 'Proposed reservation deposit'] as $key => $label)
    <tr><td>{{ $label }}</td><td>{{ $key === 'discount' && $snapshot[$key] ? '−' : '' }}{{ number_format($snapshot[$key] / 100, 2) }} {{ $snapshot['currency'] }}</td></tr>
@endforeach
</table>
<section><h3>Terms</h3><p>{{ $snapshot['terms'] }}</p></section>
</html>
