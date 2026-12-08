@extends('layouts.master')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/party_sales.css') }}">
<style>
    @media print {
        .preview-actions,
        nav.navbar {
            display: none !important;
        }
        .denomination-preview {
            page-break-inside: avoid;
        }
    }
    .preview-readonly input {
        pointer-events: none;
    }
</style>
@endpush
@section('content')
    @php
        $filters = $preview['filters'] ?? [];
        $rows = $preview['rows'] ?? [];
        $totals = $preview['totals'] ?? [];
        $denomination = $preview['denomination'] ?? [];
        $filledDenomination = $denomination['filled'] ?? [];
        $selectedSalesmen = $filters['salesmen'] ?? [];
        if (empty($selectedSalesmen)) {
            $selectedSalesmen = $preview['displayed_salesmen'] ?? [];
        }
        $beatNames = $filters['beat_names'] ?? [];
    @endphp

    <div class="container">
        <h2>Sales Man Report Preview</h2>

        @if(session('success'))
            <div class="alert alert-success hide-print">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger hide-print">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger hide-print">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="preview-actions hide-print mb-3 d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-info" onclick="printPage()">Print</button>
            <form method="POST" action="{{ route('bulk-sale-update') }}" id="previewSaveForm" class="d-inline">
                @csrf
                <input type="hidden" name="preview_token" value="{{ $preview['token'] }}">
                <button type="submit" class="btn btn-success" id="previewSaveBtn">Save</button>
            </form>
            <a href="{{ route('sales-report.preview.excel') }}" class="btn btn-success">Download Excel</a>
        </div>

        <div id="printArea" class="preview-readonly">
            <div class="mb-3">
                <div><strong>Selected Salesman:</strong> {{ count($selectedSalesmen) ? implode(', ', $selectedSalesmen) : 'All' }}</div>
                <div><strong>Selected Beats:</strong> {{ count($beatNames) ? implode(', ', $beatNames) : 'All' }}</div>
                <div><strong>Date:</strong> {{ now()->format('d-m-Y') }}</div>
                @if(!empty($filters['from_date']) || !empty($filters['to_date']))
                    <div>
                        <strong>Bill Date:</strong>
                        {{ $filters['from_date'] ?? '' }}
                        @if(!empty($filters['from_date']) && !empty($filters['to_date'])) to @endif
                        {{ $filters['to_date'] ?? '' }}
                    </div>
                @endif
            </div>

            @if(!empty($beatNames))
                <div class="text-center mb-3 print-beat-heading" style="display:block;">
                    <h4>Beats: {{ implode(', ', $beatNames) }}</h4>
                </div>
            @endif

            <table class="table table-bordered">
                <thead>
                    <tr>
                        <th>S.No</th>
                        <th style="min-width: 280px;">Customer Name</th>
                        <th>Bill No</th>
                        <th>Bill Date</th>
                        <th>Aging<br>(days)</th>
                        <th>Amount</th>
                        <th>CD</th>
                        <th>Product Return</th>
                        <th>Online Payment</th>
                        <th>Amount Received</th>
                        <th>Balance</th>
                        <th>Beat</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $currentSalesman = null;
                        $serial = 1;
                    @endphp
                    @forelse($rows as $row)
                        @if($currentSalesman !== $row['salesman'])
                            <tr class="salesman-row">
                                <td colspan="13" class="salesman-cell">{{ $row['salesman'] }}</td>
                            </tr>
                            @php
                                $currentSalesman = $row['salesman'];
                                $serial = 1;
                            @endphp
                        @endif
                        <tr>
                            <td>{{ $serial++ }}</td>
                            <td class="customer-name">
                                {{ $row['customer_name'] }}
                                @if(!empty($row['modified']))
                                    <span class="badge bg-success ms-2">Modified</span>
                                @endif
                            </td>
                            <td class="bill-no">{{ $row['bill_no'] }}</td>
                            <td class="date-col">{{ $row['bill_date_display'] }}</td>
                            <td class="aging-col">{{ $row['aging'] }}</td>
                            <td>{{ $row['amount'] }}</td>
                            <td>
                                <input type="number" class="form-control" value="{{ $row['cd'] }}" readonly disabled>
                            </td>
                            <td>
                                <input type="number" class="form-control" value="{{ $row['product_return'] }}" readonly disabled>
                            </td>
                            <td class="amount-col">
                                <input type="number" class="form-control" value="{{ $row['online_payment'] }}" readonly disabled>
                            </td>
                            <td class="amount-col">
                                <input type="number" class="form-control" value="{{ $row['amount_received'] }}" readonly disabled>
                            </td>
                            <td class="balance-col">
                                <input type="number" class="form-control balance" value="{{ $row['balance'] }}" readonly disabled>
                            </td>
                            <td>{{ $row['beat'] }}</td>
                            <td>{{ $row['remarks'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="13" class="text-center text-muted">No preview data available</td>
                        </tr>
                    @endforelse
                </tbody>
                @if(!empty($rows))
                    <tfoot>
                        <tr style="font-weight:bold; background-color:#f0f0f0;">
                            <td colspan="5" class="text-end">Total:</td>
                            <td>{{ $totals['amount'] ?? 0 }}</td>
                            <td>{{ $totals['cd'] ?? 0 }}</td>
                            <td>{{ $totals['product_return'] ?? 0 }}</td>
                            <td>{{ $totals['online_payment'] ?? 0 }}</td>
                            <td>{{ $totals['amount_received'] ?? 0 }}</td>
                            <td>{{ $totals['balance'] ?? 0 }}</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>

            <div class="denomination-preview mt-4" style="max-width: 420px;">
                <h5>Denomination Details</h5>
                <table class="table table-bordered mb-0">
                    <thead>
                        <tr>
                            <th>Note</th>
                            <th>Count</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($filledDenomination as $note)
                            <tr>
                                <td>{{ $note['label'] }}</td>
                                <td>
                                    <input type="number" class="form-control" value="{{ $note['count'] }}" readonly disabled>
                                </td>
                                <td>{{ $note['amount'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr style="font-weight:bold; background-color:#f0f0f0;">
                            <td colspan="2" class="text-end">Total:</td>
                            <td>{{ $denomination['total'] ?? 0 }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
    <script>
        function printPage() {
            window.print();
        }

        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('previewSaveForm');
            const btn = document.getElementById('previewSaveBtn');
            if (!form || !btn) return;

            form.addEventListener('submit', function (e) {
                if (btn.dataset.submitted === '1') {
                    e.preventDefault();
                    return;
                }
                btn.dataset.submitted = '1';
                btn.disabled = true;
                btn.textContent = 'Saving...';
            });
        });
    </script>
@endpush
