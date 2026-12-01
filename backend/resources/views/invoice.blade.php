<!doctype html>
<html lang="en">
<meta charset="utf-8">
<title>{{ $invoice->reference }}</title>
<style>
body{font:14px DejaVu Sans, sans-serif;color:#12231a;margin:35px} h1{color:#146346;font-size:30px}
table{margin-top:26px;width:100%;border-collapse:collapse} td{padding:13px;border-bottom:1px solid #ddd} td:last-child{text-align:right} footer{margin-top:24px}
</style>
<h1>{{ $snapshot['business'] }}</h1>
<h2>Rental invoice {{ $invoice->reference }}</h2>
<p>Issued {{ substr($invoice->created_at, 0, 10) }}</p>
<p>{{ $snapshot['customer'] }} · {{ $snapshot['vehicle'] }}</p>
<p>{{ substr($snapshot['pickup'], 0, 10) }} – {{ substr($snapshot['return'], 0, 10) }}</p>
<table>
@foreach (['base' => 'Vehicle rental', 'late_charge' => 'Late return', 'mileage_charge' => 'Additional mileage', 'total' => 'Invoice total', 'balance_at_issue' => 'Balance at issue'] as $key => $label)
    @if ($key === 'late_charge')
        @isset($snapshot['discount'])
            <tr><td>{{ $snapshot['promotion']['name'] }}</td><td>−{{ number_format($snapshot['discount'] / 100, 2) }} {{ $snapshot['currency'] }}</td></tr>
        @endisset
        @foreach ($snapshot['options'] as $option)
            <tr><td>{{ $option['name'] }}</td><td>{{ number_format($option['amount'] / 100, 2) }} {{ $snapshot['currency'] }}</td></tr>
        @endforeach
        @foreach ($snapshot['transport'] ?? [] as $leg => $route)
            <tr><td>{{ $leg === 'delivery' ? 'Vehicle delivery' : 'Return collection' }} · {{ $route['name'] }}</td><td>{{ number_format($route['fee'] / 100, 2) }} {{ $snapshot['currency'] }}</td></tr>
        @endforeach
    @endif
    <tr><td>{{ $label }}</td><td>{{ number_format($snapshot[$key] / 100, 2) }} {{ $snapshot['currency'] }}</td></tr>
@endforeach
</table>
<footer>Refundable security deposits are tracked independently of rental charges.</footer>
</html>
