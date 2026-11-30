<!doctype html>
<html lang="en">
<meta charset="utf-8">
<title>{{ $payment->reference }}</title>
<style>
body { font: 14px DejaVu Sans, sans-serif; color: #12231a; margin: 36px }
h1 { color: #146346; font-size: 30px }
table { width: 100%; border-collapse: collapse; margin-top: 24px }
td { padding: 12px; border-bottom: 1px solid #ddd }
td:last-child { text-align: right }
</style>
<h1>{{ $snapshot['business'] }}</h1>
<h2>{{ $payment->type === 'refund' ? 'Sales refund receipt' : 'Sales payment receipt' }}</h2>
<p>{{ $payment->reference }} · {{ substr($payment->created_at, 0, 10) }}</p>
<p>{{ $snapshot['customer'] }} · {{ $snapshot['vehicle'] }} · {{ $snapshot['sale'] }}</p>
<table>
<tr><td>Recorded amount</td><td>{{ number_format($payment->amount / 100, 2) }} {{ $payment->currency }}</td></tr>
<tr><td>Type</td><td>{{ ucfirst($payment->type) }}</td></tr>
<tr><td>Method</td><td>{{ ucfirst(str_replace('_', ' ', $payment->method)) }}</td></tr>
<tr><td>Agreed sale price</td><td>{{ number_format($snapshot['agreed_price'] / 100, 2) }} {{ $payment->currency }}</td></tr>
<tr><td>Remaining at issuance</td><td>{{ number_format($snapshot['due'] / 100, 2) }} {{ $payment->currency }}</td></tr>
</table>
</html>
