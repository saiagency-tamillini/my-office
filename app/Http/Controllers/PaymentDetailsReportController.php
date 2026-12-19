<?php

namespace App\Http\Controllers;

use App\Models\Beat;
use App\Models\PaymentEntry;
use Illuminate\Http\Request;

class PaymentDetailsReportController extends Controller
{
    private const PAYMENT_TYPE_COLUMNS = [
        'cd',
        'product_return',
        'online_payment',
        'amount_received',
    ];

    public function index(Request $request)
    {
        $beats = Beat::orderBy('name')->get();
        $salesmen = Beat::whereNotNull('salesman')
            ->select('salesman')
            ->distinct()
            ->orderBy('salesman')
            ->pluck('salesman');

        $filtersApplied = $request->boolean('filter');
        $entries = collect();
        $totals = [
            'amount' => 0,
            'cd' => 0,
            'product_return' => 0,
            'online_payment' => 0,
            'received' => 0,
            'balance' => 0,
        ];

        if ($filtersApplied) {
            $query = PaymentEntry::with(['customer', 'partySale.beat', 'partySale.customer']);

            if ($request->filled('salesman')) {
                $query->whereHas('partySale.beat', function ($q) use ($request) {
                    $q->where('salesman', $request->salesman);
                });
            }

            if ($request->filled('beat_ids')) {
                $beatIds = array_filter((array) $request->beat_ids, fn ($v) => $v !== null && $v !== '');
                if (count($beatIds)) {
                    $query->whereHas('partySale.beat', function ($q) use ($beatIds) {
                        $q->whereIn('id', $beatIds);
                    });
                }
            }

            $this->applyPaymentDateFilter($query, $request);
            $this->applyPaymentTypeFilter($query, $request);

            $entries = $query->latest('payment_date')->orderByDesc('id')->get();

            $totals = [
                'amount' => $entries->sum(fn ($entry) => (float) ($entry->amount ?? 0)),
                'cd' => $entries->sum(fn ($entry) => (float) ($entry->cd ?? 0)),
                'product_return' => $entries->sum(fn ($entry) => (float) ($entry->product_return ?? 0)),
                'online_payment' => $entries->sum(fn ($entry) => (float) ($entry->online_payment ?? 0)),
                'received' => $entries->sum(fn ($entry) => (float) ($entry->amount_received ?? 0)),
                'balance' => $entries->sum(fn ($entry) => (float) ($entry->balance ?? 0)),
            ];
        }

        return view('pages.payment_details_report', compact(
            'salesmen',
            'beats',
            'entries',
            'filtersApplied',
            'totals'
        ));
    }

    private function applyPaymentDateFilter($query, Request $request): void
    {
        $startDate = $request->input('start_date');
        $endDate = $request->input('end_date');

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('payment_date', [$startDate, $endDate]);
            return;
        }

        if ($request->filled('start_date')) {
            $query->whereDate('payment_date', $startDate);
            return;
        }

        if ($request->filled('end_date')) {
            $query->whereDate('payment_date', $endDate);
        }
    }

    private function applyPaymentTypeFilter($query, Request $request): void
    {
        $selectedTypes = array_values(array_intersect(
            self::PAYMENT_TYPE_COLUMNS,
            (array) $request->input('payment_types', [])
        ));

        if (!count($selectedTypes)) {
            return;
        }

        $query->where(function ($q) use ($selectedTypes) {
            foreach ($selectedTypes as $column) {
                $q->orWhere(function ($inner) use ($column) {
                    $inner->whereNotNull($column)
                        ->where($column, '!=', '')
                        ->whereRaw('CAST(' . $column . ' AS DECIMAL(12,2)) <> 0');
                });
            }
        });
    }
}
