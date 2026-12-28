<?php

namespace App\Http\Controllers;

use App\Models\Beat;
use App\Models\Customer;
use App\Models\PartySale;
use App\Models\PaymentEntry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class CustomerWiseReportController extends Controller
{
    private const PAYMENT_TYPES = [
        'amount_received' => 'Amount Received',
        'cd' => 'CD',
        'product_return' => 'Product Return',
        'online_payment' => 'Online Payment',
    ];

    public function index(Request $request)
    {
        $customers = Customer::with('beat')->orderBy('name')->get();
        $beats = Beat::orderBy('name')->get();

        $filtersApplied = false;
        $customerError = null;
        $selectedCustomer = null;
        $rows = collect();
        $totals = ['debit' => 0, 'credit' => 0];

        if ($request->boolean('filter')) {
            $selectedCustomer = $customers->firstWhere('id', (int) $request->customer_id);

            if (!$selectedCustomer) {
                $customerError = 'Please select a customer.';
            } else {
                $filtersApplied = true;
                ['rows' => $rows, 'totals' => $totals] = $this->buildLedger($request);
            }
        }

        return view('pages.customer_wise_report', compact(
            'customers',
            'beats',
            'filtersApplied',
            'customerError',
            'selectedCustomer',
            'rows',
            'totals'
        ));
    }

    public function download(Request $request)
    {
        $request->validate([
            'customer_id' => 'required|exists:customers,id',
        ]);

        $customer = Customer::findOrFail($request->customer_id);
        ['rows' => $rows, 'totals' => $totals] = $this->buildLedger($request);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->fromArray(['Date', 'Bill Number', 'Particulars', 'Debit', 'Credit', 'Remarks'], null, 'A1');
        $sheet->getStyle('A1:F1')->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'E9ECEF'],
            ],
        ]);

        $rowNo = 2;
        foreach ($rows as $row) {
            $sheet->fromArray([
                $row['date'] ? $row['date']->format('d-m-Y') : '',
                $row['bill_no'] ?? '',
                $row['particulars'],
                $row['debit'],
                $row['credit'],
                $row['remarks'] ?? '',
            ], null, "A{$rowNo}");
            if ($row['is_balance']) {
                $sheet->getStyle("A{$rowNo}:F{$rowNo}")->getFont()->setBold(true);
            }
            $rowNo++;
        }

        $sheet->fromArray(['', '', 'Totals', $totals['debit'], $totals['credit'], ''], null, "A{$rowNo}");
        $sheet->getStyle("A{$rowNo}:F{$rowNo}")->applyFromArray([
            'font' => ['bold' => true],
        ]);
        $sheet->getStyle("D2:E{$rowNo}")->getNumberFormat()->setFormatCode('#,##0.00');

        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        $fileName = 'Customer_Report_'
            . Str::slug($customer->name, '_') . '_'
            . ($request->input('start_date') ?: 'All') . '_'
            . ($request->input('end_date') ?: ($request->input('start_date') ?: 'All'))
            . '.xlsx';

        return Response::streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $fileName);
    }

    private function buildLedger(Request $request): array
    {
        $customerId = (int) $request->customer_id;
        $beatIds = array_values(array_filter((array) $request->input('beat_ids', []), fn ($v) => $v !== null && $v !== ''));

        $salesQuery = fn () => PartySale::where('customer_id', $customerId)
            ->when(count($beatIds), fn ($q) => $q->whereIn('beat_id', $beatIds));
        $paymentsQuery = fn () => PaymentEntry::where('customer_id', $customerId)
            ->when(count($beatIds), fn ($q) => $q->whereHas('partySale', fn ($p) => $p->whereIn('beat_id', $beatIds)));

        $debitQuery = $salesQuery();
        $this->applyDateFilter($debitQuery, 'bill_date', $request);

        $debitRows = $debitQuery->get()->map(fn ($sale) => [
            'date' => $sale->bill_date,
            'bill_no' => $sale->bill_no,
            'particulars' => 'Sales',
            'debit' => (float) ($sale->amount ?? 0),
            'credit' => null,
            'remarks' => $sale->remarks,
            'is_balance' => false,
            'sort_type' => 0,
            'sort_id' => $sale->id,
            'sort_sub' => 0,
        ]);

        $creditQuery = $paymentsQuery();
        $this->applyDateFilter($creditQuery, 'payment_date', $request);

        $creditRows = $creditQuery->get()->flatMap(function ($entry) {
            $rows = [];
            $sub = 0;
            foreach (self::PAYMENT_TYPES as $column => $label) {
                $sub++;
                $value = (float) ($entry->{$column} ?? 0);
                if ($value == 0) {
                    continue;
                }
                $rows[] = [
                    'date' => $entry->payment_date,
                    'bill_no' => $entry->bill_no,
                    'particulars' => $label,
                    'debit' => null,
                    'credit' => $value,
                    'remarks' => $entry->remarks,
                    'is_balance' => false,
                    'sort_type' => 1,
                    'sort_id' => $entry->id,
                    'sort_sub' => $sub,
                ];
            }
            return $rows;
        });

        $rows = $debitRows->concat($creditRows)
            ->sortBy([
                fn ($a, $b) => optional($a['date'])->timestamp <=> optional($b['date'])->timestamp,
                fn ($a, $b) => strcmp((string) $a['bill_no'], (string) $b['bill_no']),
                fn ($a, $b) => $a['sort_type'] <=> $b['sort_type'],
                fn ($a, $b) => $a['sort_id'] <=> $b['sort_id'],
                fn ($a, $b) => $a['sort_sub'] <=> $b['sort_sub'],
            ])
            ->values();

        $periodStart = $request->input('start_date') ?: $request->input('end_date');
        $oldBalance = 0.0;
        if ($periodStart) {
            $pastDebit = (float) $salesQuery()->whereDate('bill_date', '<', $periodStart)->sum('amount');
            $pastCredit = $paymentsQuery()->whereDate('payment_date', '<', $periodStart)->get()
                ->sum(fn ($entry) => $this->paymentTotal($entry));
            $oldBalance = $pastDebit - $pastCredit;
        }

        $periodDebit = $rows->sum(fn ($row) => (float) ($row['debit'] ?? 0));
        $periodCredit = $rows->sum(fn ($row) => (float) ($row['credit'] ?? 0));
        $closingBalance = $oldBalance + $periodDebit - $periodCredit;

        $closingDate = $request->input('end_date') ?: ($request->input('start_date') ?: now()->toDateString());

        $openingRow = $this->balanceRow(
            $periodStart ? Carbon::parse($periodStart) : null,
            'Old Balance',
            $oldBalance >= 0 ? $oldBalance : null,
            $oldBalance < 0 ? abs($oldBalance) : null
        );
        $closingRow = $this->balanceRow(
            Carbon::parse($closingDate),
            'Closing Balance',
            $closingBalance < 0 ? abs($closingBalance) : null,
            $closingBalance >= 0 ? $closingBalance : null
        );

        $rows = collect([$openingRow])->concat($rows)->push($closingRow)->values();

        return [
            'rows' => $rows,
            'totals' => [
                'debit' => $rows->sum(fn ($row) => (float) ($row['debit'] ?? 0)),
                'credit' => $rows->sum(fn ($row) => (float) ($row['credit'] ?? 0)),
            ],
        ];
    }

    private function balanceRow(?Carbon $date, string $particulars, ?float $debit, ?float $credit): array
    {
        return [
            'date' => $date,
            'bill_no' => null,
            'particulars' => $particulars,
            'debit' => $debit,
            'credit' => $credit,
            'remarks' => null,
            'is_balance' => true,
        ];
    }

    private function paymentTotal(PaymentEntry $entry): float
    {
        return collect(array_keys(self::PAYMENT_TYPES))
            ->sum(fn ($column) => (float) ($entry->{$column} ?? 0));
    }

    private function applyDateFilter($query, string $column, Request $request): void
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween($column, [$startDate, $endDate]);
            return;
        }

        if ($request->filled('start_date')) {
            $query->whereDate($column, $startDate);
            return;
        }

        if ($request->filled('end_date')) {
            $query->whereDate($column, $endDate);
        }
    }
}
