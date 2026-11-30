<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\SaleFinance;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalePaymentController extends Controller
{
    private const COLUMNS = ['id', 'reference', 'type', 'method', 'amount', 'currency', 'created_at'];

    public function index(Request $request, int $sale, SaleFinance $finance): array
    {
        $record = $this->authorizeSale($request, $sale);
        return [
            'currency' => $record->agreed_currency ?: config('autosphere.currency'),
            'agreed_price' => $record->agreed_price, 'required_deposit' => $record->required_deposit,
            'balance' => $finance->balance($record),
            'transactions' => DB::table('sale_payments')->where('sale_id', $sale)->orderByDesc('id')->get(self::COLUMNS),
        ];
    }

    public function store(Request $request, int $sale, SaleFinance $finance)
    {
        Access::roles($request->user(), ['accountant', 'branch_manager']);
        $data = $request->validate([
            'request_key' => 'required|uuid', 'type' => 'required|in:deposit,balance,refund',
            'amount' => 'required|integer|min:1|max:1000000000', 'method' => 'required|in:cash,bank_transfer',
            'reason' => 'required_if:type,refund|nullable|string|max:255',
        ]);
        $payment = $finance->record($request->user(), $sale, $data);
        return response()->json(array_intersect_key((array) $payment, array_flip(self::COLUMNS)));
    }

    public function receipt(Request $request, int $sale, int $payment)
    {
        $this->authorizeSale($request, $sale);
        $payment = DB::table('sale_payments')->where('sale_id', $sale)->find($payment);
        abort_unless($payment, 404);
        $snapshot = json_decode($payment->snapshot, true, flags: JSON_THROW_ON_ERROR);
        $pdf = new Dompdf();
        $pdf->loadHtml(view('sale_receipt', compact('payment', 'snapshot'))->render());
        $pdf->setPaper('A4');
        $pdf->render();
        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$payment->reference.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function authorizeSale(Request $request, int $sale): object
    {
        $actor = $request->user();
        $record = DB::table('sales')->find($sale);
        abort_unless($record, 404);
        if ($request->is('api/v1/staff/*')) {
            Access::roles($actor, ['accountant', 'branch_manager', 'sales_agent']);
            Access::branch($actor, $record->branch_id);
        } else {
            abort_unless($record->user_id === $actor->id, 404);
        }
        return $record;
    }
}
