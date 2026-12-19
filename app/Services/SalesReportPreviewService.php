<?php

namespace App\Services;

use App\Models\Beat;
use App\Models\PaymentEntry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesReportPreviewService
{
    public const SESSION_PREFIX = 'sales_report_preview';

    public const DENOMINATION_MULTIPLIERS = [
        'den10' => 10,
        'den20' => 20,
        'den50' => 50,
        'den100' => 100,
        'den200' => 200,
        'den500' => 500,
        'den2000' => 2000,
        'den_coins' => 1,
        'den_others' => 1,
    ];

    public function __construct(protected SalesReportService $salesReportService)
    {
    }

    public function sessionKey(?int $userId = null): string
    {
        return self::SESSION_PREFIX . '.' . ($userId ?? Auth::id());
    }

    public function buildAndStore(Request $request): array
    {
        $this->validateRequest($request);

        $payload = $this->buildPayload($request);
        session([$this->sessionKey() => $payload]);

        return $payload;
    }

    public function getPayload(): ?array
    {
        $payload = session($this->sessionKey());

        if (!is_array($payload) || ($payload['user_id'] ?? null) !== Auth::id()) {
            return null;
        }

        return $payload;
    }

    public function forget(): void
    {
        session()->forget($this->sessionKey());
    }

    public function saveFromPreview(Request $request): void
    {
        $payload = $this->getPayload();

        if (!$payload) {
            throw ValidationException::withMessages([
                'preview' => 'Your preview has expired. Please enter the report again.',
            ]);
        }

        $token = (string) $request->input('preview_token', '');
        if ($token === '' || !hash_equals((string) $payload['token'], $token)) {
            throw ValidationException::withMessages([
                'preview' => 'Invalid preview session. Please enter the report again.',
            ]);
        }

        if (!empty($payload['saved'])) {
            return;
        }

        $lockKey = 'sales_report_save_' . Auth::id() . '_' . $payload['token'];
        if (!Cache::add($lockKey, 1, 120)) {
            throw ValidationException::withMessages([
                'preview' => 'This report is already being saved. Please wait.',
            ]);
        }

        try {
            DB::transaction(function () use ($payload) {
                foreach ($payload['rows'] as $row) {
                    if (empty($row['has_changes'])) {
                        continue;
                    }

                    $sale = \App\Models\PartySale::find($row['id']);
                    if (!$sale) {
                        continue;
                    }

                    PaymentEntry::create([
                        'part_sale_id' => $sale->id,
                        'customer_id' => $sale->customer_id,
                        'bill_no' => $sale->bill_no,
                        'amount' => $sale->amount,
                        'cd' => $row['changed_fields']['cd'] ?? null,
                        'product_return' => $row['changed_fields']['product_return'] ?? null,
                        'online_payment' => $row['changed_fields']['online_payment'] ?? null,
                        'amount_received' => $row['changed_fields']['amount_received'] ?? null,
                        'balance' => $row['balance'],
                        'remarks' => null,
                        'status' => $row['balance'] == 0 ? 'complete' : 'pending',
                    ]);
                }
            });

            $payload['saved'] = true;
            session([$this->sessionKey() => $payload]);
        } catch (\Throwable $e) {
            Cache::forget($lockKey);
            throw $e;
        }
    }

    public function streamExcel(array $payload): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sales Man Report Preview');

        $rowNo = 1;
        $beatNames = $payload['filters']['beat_names'] ?? [];
        $salesmen = $payload['filters']['salesmen'] ?? [];

        $sheet->mergeCells("A{$rowNo}:M{$rowNo}");
        $sheet->setCellValue("A{$rowNo}", 'Sales Man Report Preview');
        $sheet->getStyle("A{$rowNo}")->getFont()->setBold(true)->setSize(14);
        $rowNo++;

        $sheet->mergeCells("A{$rowNo}:M{$rowNo}");
        $sheet->setCellValue(
            "A{$rowNo}",
            'Selected Salesman: ' . (count($salesmen) ? implode(', ', $salesmen) : implode(', ', $payload['displayed_salesmen'] ?? ['All']))
        );
        $rowNo++;

        $sheet->mergeCells("A{$rowNo}:M{$rowNo}");
        $sheet->setCellValue(
            "A{$rowNo}",
            'Selected Beats: ' . (count($beatNames) ? implode(', ', $beatNames) : 'All')
        );
        $rowNo++;

        $dateRange = trim(
            ($payload['filters']['from_date'] ?? '')
            . (($payload['filters']['from_date'] ?? '') && ($payload['filters']['to_date'] ?? '') ? ' to ' : '')
            . ($payload['filters']['to_date'] ?? '')
        );
        if ($dateRange !== '') {
            $sheet->mergeCells("A{$rowNo}:M{$rowNo}");
            $sheet->setCellValue("A{$rowNo}", 'Bill Date: ' . $dateRange);
            $rowNo++;
        }

        $rowNo++;

        $headers = [
            'S.No',
            'Customer Name',
            'Bill No',
            'Bill Date',
            'Aging (days)',
            'Amount',
            'CD',
            'Product Return',
            'Online Payment',
            'Amount Received',
            'Balance',
            'Beat',
            'Remarks',
        ];
        $sheet->fromArray($headers, null, "A{$rowNo}");
        $sheet->getStyle("A{$rowNo}:M{$rowNo}")->getFont()->setBold(true);
        $rowNo++;

        $currentSalesman = null;
        $serial = 1;

        foreach ($payload['rows'] as $row) {
            if ($currentSalesman !== $row['salesman']) {
                $sheet->mergeCells("A{$rowNo}:M{$rowNo}");
                $sheet->setCellValue("A{$rowNo}", $row['salesman']);
                $sheet->getStyle("A{$rowNo}:M{$rowNo}")->applyFromArray([
                    'font' => ['bold' => true],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'A3A1A1'],
                    ],
                ]);
                $rowNo++;
                $currentSalesman = $row['salesman'];
                $serial = 1;
            }

            $sheet->fromArray([
                $serial++,
                $row['customer_name'],
                $row['bill_no'],
                $row['bill_date_display'],
                $row['aging'],
                $row['amount'],
                $row['cd'],
                $row['product_return'],
                $row['online_payment'],
                $row['amount_received'],
                $row['balance'],
                $row['beat'],
                $row['remarks'],
            ], null, "A{$rowNo}");
            $rowNo++;
        }

        $totals = $payload['totals'];
        $sheet->fromArray([
            'Total',
            '',
            '',
            '',
            '',
            $totals['amount'],
            $totals['cd'],
            $totals['product_return'],
            $totals['online_payment'],
            $totals['amount_received'],
            $totals['balance'],
            '',
            '',
        ], null, "A{$rowNo}");
        $sheet->getStyle("A{$rowNo}:M{$rowNo}")->getFont()->setBold(true);
        $rowNo += 2;

        $sheet->mergeCells("A{$rowNo}:C{$rowNo}");
        $sheet->setCellValue("A{$rowNo}", 'Denomination Details');
        $sheet->getStyle("A{$rowNo}")->getFont()->setBold(true);
        $rowNo++;

        $sheet->fromArray(['Note', 'Count', 'Amount'], null, "A{$rowNo}");
        $sheet->getStyle("A{$rowNo}:C{$rowNo}")->getFont()->setBold(true);
        $rowNo++;

        $filledDenomination = $payload['denomination']['filled']
            ?? $this->filledDenominationRows($payload['denomination'] ?? []);

        foreach ($filledDenomination as $note) {
            $sheet->fromArray([$note['label'], $note['count'], $note['amount']], null, "A{$rowNo}");
            $rowNo++;
        }

        $sheet->fromArray(['Total', '', $payload['denomination']['total'] ?? 0], null, "A{$rowNo}");
        $sheet->getStyle("A{$rowNo}:C{$rowNo}")->getFont()->setBold(true);

        foreach (range('A', 'M') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'Sales_Man_Report_Preview.xlsx');
    }

    public function reportFilterQuery(array $filters): array
    {
        return array_filter([
            'from_date' => $filters['from_date'] ?? null,
            'to_date' => $filters['to_date'] ?? null,
            'salesmen' => $filters['salesmen'] ?? null,
            'beat_ids' => $filters['beat_ids'] ?? null,
            'sort' => $filters['sort'] ?? null,
        ], function ($value) {
            if (is_array($value)) {
                return count(array_filter($value, fn ($v) => $v !== null && $v !== '')) > 0;
            }
            return $value !== null && $value !== '';
        });
    }

    protected function validateRequest(Request $request): void
    {
        $request->validate([
            'sales' => 'required|array|min:1',
            'sales.*' => 'array',
            'sales.*.cd' => 'nullable|numeric|min:0',
            'sales.*.product_return' => 'nullable|numeric|min:0',
            'sales.*.online_payment' => 'nullable|numeric|min:0',
            'sales.*.amount_received' => 'nullable|numeric',
            'sales.*.balance' => 'nullable|numeric',
            'denomination' => 'required|array',
            'denomination.den10' => 'nullable|integer|min:0',
            'denomination.den20' => 'nullable|integer|min:0',
            'denomination.den50' => 'nullable|integer|min:0',
            'denomination.den100' => 'nullable|integer|min:0',
            'denomination.den200' => 'nullable|integer|min:0',
            'denomination.den500' => 'nullable|integer|min:0',
            'denomination.den2000' => 'nullable|integer|min:0',
            'denomination.den_coins' => 'nullable|integer|min:0',
            'denomination.den_others' => 'nullable|integer|min:0',
            'filter_salesmen' => 'nullable|array',
            'filter_salesmen.*' => 'nullable|string',
            'filter_beat_ids' => 'nullable|array',
            'filter_beat_ids.*' => 'nullable',
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date',
            'sort' => 'nullable|in:asc,desc',
        ]);
    }

    protected function buildPayload(Request $request): array
    {
        $submittedSales = $request->input('sales', []);
        $saleIds = array_map('intval', array_keys($submittedSales));

        $beatIds = array_values(array_filter(
            (array) $request->input('filter_beat_ids', []),
            fn ($v) => $v !== null && $v !== ''
        ));
        $salesmenFilter = array_values(array_filter((array) $request->input('filter_salesmen', [])));

        $filterRequest = Request::create('/', 'GET', [
            'from_date' => $request->input('from_date'),
            'to_date' => $request->input('to_date'),
            'salesmen' => $salesmenFilter,
            'beat_ids' => $beatIds,
            'sort' => $request->input('sort'),
        ]);

        $authorizedSales = $this->salesReportService
            ->buildReportQuery($filterRequest)
            ->with('customer')
            ->whereIn('party_sales.id', $saleIds)
            ->get()
            ->keyBy('id');

        $unauthorized = array_diff($saleIds, $authorizedSales->keys()->map(fn ($id) => (int) $id)->all());
        if (count($unauthorized) > 0) {
            throw ValidationException::withMessages([
                'sales' => 'One or more bills are not available for update.',
            ]);
        }

        $rows = [];
        $totals = [
            'amount' => 0,
            'cd' => 0,
            'product_return' => 0,
            'online_payment' => 0,
            'amount_received' => 0,
            'balance' => 0,
        ];
        $displayedSalesmen = [];

        foreach ($saleIds as $saleId) {
            $sale = $authorizedSales->get($saleId);
            if (!$sale) {
                continue;
            }

            $data = $submittedSales[$saleId] ?? $submittedSales[(string) $saleId] ?? [];
            $cdRaw = $data['cd'] ?? '';
            $productReturnRaw = $data['product_return'] ?? '';
            $onlinePaymentRaw = $data['online_payment'] ?? '';
            $amountReceivedRaw = $data['amount_received'] ?? '';

            $cd = $this->numericOrZero($cdRaw);
            $productReturn = $this->numericOrZero($productReturnRaw);
            $onlinePayment = $this->numericOrZero($onlinePaymentRaw);
            $amountReceived = $this->numericOrZero($amountReceivedRaw);

            $latestBalance = (float) ($sale->latest_balance ?? 0);
            $balance = $latestBalance - ($cd + $productReturn + $onlinePayment + $amountReceived);

            $changedFields = [];
            if ($cdRaw !== '' && $cdRaw !== null) {
                $changedFields['cd'] = $cdRaw;
            }
            if ($productReturnRaw !== '' && $productReturnRaw !== null) {
                $changedFields['product_return'] = $productReturnRaw;
            }
            if ($onlinePaymentRaw !== '' && $onlinePaymentRaw !== null) {
                $changedFields['online_payment'] = $onlinePaymentRaw;
            }
            if ($amountReceivedRaw !== '' && $amountReceivedRaw !== null) {
                $changedFields['amount_received'] = $amountReceivedRaw;
            }

            $billDate = $sale->bill_date
                ? Carbon::parse($sale->bill_date)
                : null;
            $aging = $billDate
                ? $billDate->diffInDays(Carbon::today(), false)
                : 0;

            $hasChanges = count($changedFields) > 0;
            if (!$hasChanges) {
                continue;
            }

            $salesmanName = optional($sale->beat)->salesman ?? 'No Salesman';
            $displayedSalesmen[$salesmanName] = $salesmanName;

            $rows[] = [
                'id' => $sale->id,
                'salesman' => $salesmanName,
                'customer_name' => optional($sale->customer)->name ?? ($sale->customer_name ?? ''),
                'modified' => (bool) $sale->modified,
                'bill_no' => $sale->bill_no,
                'bill_date' => $sale->bill_date,
                'bill_date_display' => $billDate ? $billDate->format('d-m-Y') : '',
                'aging' => $aging,
                'amount' => $sale->amount,
                'cd' => $cdRaw,
                'product_return' => $productReturnRaw,
                'online_payment' => $onlinePaymentRaw,
                'amount_received' => $amountReceivedRaw,
                'balance' => $balance,
                'beat' => optional($sale->beat)->name ?? '',
                'remarks' => $sale->remarks ?? '',
                'has_changes' => true,
                'changed_fields' => $changedFields,
            ];

            $totals['amount'] += (float) $sale->amount;
            $totals['cd'] += $cd;
            $totals['product_return'] += $productReturn;
            $totals['online_payment'] += $onlinePayment;
            $totals['amount_received'] += $amountReceived;
            $totals['balance'] += $balance;
        }

        $denomination = $this->normalizeDenomination($request->input('denomination', []));
        $computedDenomTotal = $this->computeDenominationTotal($denomination);

        // Preserve existing client check: PrevTotalAmount + totalDen === totalAmountReceived
        // PrevTotalAmount on the report page is the starting footer total (always 0).
        $prevTotalAmount = 0;
        $totalAmountReceived = (int) $totals['amount_received'];
        if (($prevTotalAmount + $computedDenomTotal) !== $totalAmountReceived) {
            throw ValidationException::withMessages([
                'denomination' => 'Total of denominations does not match the amount received!',
            ]);
        }

        $denomination['total'] = $computedDenomTotal;
        $denomination['filled'] = $this->filledDenominationRows($denomination);

        $selectedBeats = collect();
        if (count($beatIds)) {
            $selectedBeats = Beat::whereIn('id', $beatIds)->orderBy('name')->get(['id', 'name']);
        }

        return [
            'user_id' => Auth::id(),
            'token' => (string) Str::uuid(),
            'created_at' => now()->toIso8601String(),
            'saved' => false,
            'filters' => [
                'from_date' => $request->input('from_date'),
                'to_date' => $request->input('to_date'),
                'salesmen' => $salesmenFilter,
                'beat_ids' => $beatIds,
                'beat_names' => $selectedBeats->pluck('name')->all(),
                'sort' => $request->input('sort'),
            ],
            'displayed_salesmen' => array_values($displayedSalesmen),
            'rows' => $rows,
            'totals' => $totals,
            'denomination' => $denomination,
            'prev_total_amount' => $prevTotalAmount,
        ];
    }

    protected function normalizeDenomination(array $input): array
    {
        $normalized = [];
        foreach (array_keys(self::DENOMINATION_MULTIPLIERS) as $key) {
            $normalized[$key] = (int) ($input[$key] ?? 0);
        }

        return $normalized;
    }

    protected function filledDenominationRows(array $denomination): array
    {
        $labels = [
            'den10' => '10',
            'den20' => '20',
            'den50' => '50',
            'den100' => '100',
            'den200' => '200',
            'den500' => '500',
            'den2000' => '2000',
            'den_coins' => 'Coins',
            'den_others' => 'Others',
        ];

        $filled = [];
        foreach ($labels as $key => $label) {
            $count = (int) ($denomination[$key] ?? 0);
            if ($count <= 0) {
                continue;
            }

            $filled[] = [
                'key' => $key,
                'label' => $label,
                'count' => $count,
                'amount' => $count * self::DENOMINATION_MULTIPLIERS[$key],
            ];
        }

        return $filled;
    }

    protected function computeDenominationTotal(array $denomination): int
    {
        $total = 0;
        foreach (self::DENOMINATION_MULTIPLIERS as $key => $multiplier) {
            $total += ((int) ($denomination[$key] ?? 0)) * $multiplier;
        }

        return $total;
    }

    protected function numericOrZero($value): float
    {
        if ($value === '' || $value === null) {
            return 0;
        }

        return (float) $value;
    }
}
