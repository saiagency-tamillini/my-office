@extends('layouts.master')

@section('title', 'Payment Details Report')

@section('content')
<div class="container py-4">
    <div class="mb-3">
        <h4 class="mb-0">Payment Details Report</h4>
        <small class="text-muted">Filter payment entries by salesman, beat, payment date, and payment type</small>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('payment.details.report') }}" id="filterForm">
                <input type="hidden" name="filter" value="1">

                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold">Salesman</label>
                        <select name="salesman" class="form-select">
                            <option value="">All Salesmen</option>
                            @foreach($salesmen as $salesman)
                                <option value="{{ $salesman }}" {{ request('salesman') == $salesman ? 'selected' : '' }}>
                                    {{ $salesman }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-md-5">
                        <label class="form-label fw-semibold">Beat</label>
                        <div class="d-flex gap-2">
                            @php
                                $selectedBeats = array_filter((array) request('beat_ids'));
                            @endphp

                            <div id="beat-container" class="flex-grow-1">
                                @forelse($selectedBeats as $selectedBeat)
                                    <div class="d-flex align-items-center gap-2 beat-row mt-2">
                                        <select name="beat_ids[]" class="form-select beat-select">
                                            <option value="">-- Select Beat --</option>
                                            @foreach($beats as $beat)
                                                <option value="{{ $beat->id }}"
                                                    {{ $beat->id == $selectedBeat ? 'selected' : '' }}>
                                                    {{ $beat->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="button"
                                                class="btn btn-outline-danger btn-sm remove-beat">
                                            ❌
                                        </button>
                                    </div>
                                @empty
                                    <div class="d-flex align-items-center gap-2 beat-row">
                                        <select name="beat_ids[]" class="form-select beat-select">
                                            <option value="">-- Select Beat --</option>
                                            @foreach($beats as $beat)
                                                <option value="{{ $beat->id }}">{{ $beat->name }}</option>
                                            @endforeach
                                        </select>
                                        <button type="button"
                                                class="btn btn-outline-danger btn-sm remove-beat d-none">
                                            ❌
                                        </button>
                                    </div>
                                @endforelse
                            </div>

                            <button type="button"
                                    class="btn btn-sm btn-outline-primary h-fit"
                                    id="add-beat">
                                + Add
                            </button>
                        </div>
                    </div>

                    <div class="col-12 col-md-2">
                        <label class="form-label fw-semibold">Start Date</label>
                        <input type="date"
                               name="start_date"
                               class="form-control"
                               value="{{ request('start_date') }}">
                    </div>

                    <div class="col-12 col-md-2">
                        <label class="form-label fw-semibold">End Date</label>
                        <input type="date"
                               name="end_date"
                               class="form-control"
                               value="{{ request('end_date') }}">
                    </div>
                </div>

                <div class="row g-3 mt-1 align-items-end">
                    <div class="col-12 col-md-8">
                        <label class="form-label fw-semibold d-block">Payment Types</label>
                        @php
                            $selectedPaymentTypes = (array) request('payment_types', []);
                            $paymentTypeOptions = [
                                'cd' => 'CD',
                                'product_return' => 'Product Return',
                                'online_payment' => 'Online Payment',
                                'amount_received' => 'Amount Received',
                            ];
                        @endphp
                        <div class="d-flex flex-wrap gap-3">
                            @foreach($paymentTypeOptions as $value => $label)
                                <div class="form-check">
                                    <input class="form-check-input"
                                           type="checkbox"
                                           name="payment_types[]"
                                           value="{{ $value }}"
                                           id="payment_type_{{ $value }}"
                                           {{ in_array($value, $selectedPaymentTypes, true) ? 'checked' : '' }}>
                                    <label class="form-check-label" for="payment_type_{{ $value }}">
                                        {{ $label }}
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="col-12 col-md-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                        <a href="{{ route('payment.details.report') }}" class="btn btn-outline-secondary w-100">Reset</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @if($filtersApplied)
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                <div class="fw-semibold">Payment Entries</div>
                <div class="text-muted small d-flex flex-wrap gap-2">
                    @if(request('salesman'))
                        <span class="badge bg-light text-dark border">Salesman: {{ request('salesman') }}</span>
                    @endif
                    @if(request('start_date'))
                        <span class="badge bg-light text-dark border">Start: {{ request('start_date') }}</span>
                    @endif
                    @if(request('end_date'))
                        <span class="badge bg-light text-dark border">End: {{ request('end_date') }}</span>
                    @endif
                    <span class="badge bg-light text-dark border">{{ $entries->count() }} {{ \Illuminate\Support\Str::plural('entry', $entries->count()) }}</span>
                </div>
            </div>
            <div class="card-body p-0">
                @if($entries->count())
                    <div class="table-responsive">
                        <table class="table table-hover table-striped align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>Payment Date</th>
                                    <th>Salesman</th>
                                    <th>Beat</th>
                                    <th>Customer</th>
                                    <th>Bill No</th>
                                    <th class="text-end">Amount</th>
                                    <th class="text-end">CD</th>
                                    <th class="text-end">Return</th>
                                    <th class="text-end">Online</th>
                                    <th class="text-end">Received</th>
                                    <th class="text-end">Balance</th>
                                    <th>Remarks</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($entries as $i => $entry)
                                    @php
                                        $salesmanName = optional(optional(optional($entry->partySale)->beat))->salesman;
                                        $beatName = optional(optional($entry->partySale)->beat)->name;
                                        $customerName = optional($entry->customer)->name
                                            ?? optional(optional($entry->partySale)->customer)->name
                                            ?? '-';
                                        $statusText = $entry->status ?? 'N/A';
                                        $status = strtolower((string) $statusText);
                                        $badge = match(true) {
                                            in_array($status, ['paid', 'success', 'completed', 'complete']) => 'success',
                                            in_array($status, ['pending', 'open']) => 'warning',
                                            in_array($status, ['failed', 'cancelled', 'canceled', 'cancel']) => 'danger',
                                            default => 'secondary',
                                        };
                                    @endphp
                                    <tr>
                                        <td class="text-muted">{{ $i + 1 }}</td>
                                        <td class="fw-semibold">{{ optional($entry->payment_date)->format('d M Y') ?? '-' }}</td>
                                        <td>{{ $salesmanName ?? '-' }}</td>
                                        <td>{{ $beatName ?? '-' }}</td>
                                        <td class="text-truncate" style="max-width: 220px;">{{ $customerName }}</td>
                                        <td>{{ $entry->bill_no ?? '-' }}</td>
                                        <td class="text-end">{{ number_format((float) ($entry->amount ?? 0), 2) }}</td>
                                        <td class="text-end">{{ number_format((float) ($entry->cd ?? 0), 2) }}</td>
                                        <td class="text-end">{{ number_format((float) ($entry->product_return ?? 0), 2) }}</td>
                                        <td class="text-end">{{ number_format((float) ($entry->online_payment ?? 0), 2) }}</td>
                                        <td class="text-end fw-semibold">{{ number_format((float) ($entry->amount_received ?? 0), 2) }}</td>
                                        <td class="text-end fw-semibold">{{ number_format((float) ($entry->balance ?? 0), 2) }}</td>
                                        <td class="text-truncate" style="max-width: 240px;">{{ $entry->remarks ?? '-' }}</td>
                                        <td>
                                            <span class="badge bg-{{ $badge }}">{{ $statusText }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="table-light">
                                @php
                                    $selectedPaymentTypes = (array) request('payment_types', []);
                                @endphp
                                <tr>
                                    <th colspan="6" class="text-end">Totals:</th>
                                    <th class="text-end">{{ number_format($totals['amount'], 2) }}</th>
                                    <th class="text-end">{{ in_array('cd', $selectedPaymentTypes, true) ? number_format($totals['cd'], 2) : '' }}</th>
                                    <th class="text-end">{{ in_array('product_return', $selectedPaymentTypes, true) ? number_format($totals['product_return'], 2) : '' }}</th>
                                    <th class="text-end">{{ in_array('online_payment', $selectedPaymentTypes, true) ? number_format($totals['online_payment'], 2) : '' }}</th>
                                    <th class="text-end">{{ number_format($totals['received'], 2) }}</th>
                                    <th class="text-end">{{ number_format($totals['balance'], 2) }}</th>
                                    <th colspan="2"></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @else
                    <div class="p-4 text-center">
                        <div class="text-muted">No records found for selected filters.</div>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>

<script>
    const beats = @json($beats);
    const beatContainer = document.getElementById('beat-container');
    const addBeatBtn = document.getElementById('add-beat');

    function getSelectedBeats() {
        return Array.from(document.querySelectorAll('.beat-select'))
            .map(select => select.value)
            .filter(val => val !== "");
    }

    function refreshOptions() {
        const selected = getSelectedBeats();

        document.querySelectorAll('.beat-select').forEach(select => {
            const current = select.value;
            select.innerHTML = '<option value="">-- Select Beat --</option>';

            beats.forEach(beat => {
                if (!selected.includes(String(beat.id)) || String(beat.id) === current) {
                    const option = document.createElement('option');
                    option.value = beat.id;
                    option.text = beat.name;
                    option.selected = String(beat.id) === current;
                    select.appendChild(option);
                }
            });
        });
    }

    function createBeatRow() {
        const row = document.createElement('div');
        row.className = 'd-flex align-items-center gap-2 mt-2 beat-row';

        row.innerHTML = `
            <select name="beat_ids[]" class="form-select beat-select">
                <option value="">-- Select Beat --</option>
            </select>
            <button type="button" class="btn btn-outline-danger btn-sm remove-beat">
                ❌
            </button>
        `;

        beatContainer.appendChild(row);
        refreshOptions();
    }

    addBeatBtn.addEventListener('click', () => {
        createBeatRow();
    });

    beatContainer.addEventListener('change', function (e) {
        if (e.target.classList.contains('beat-select')) {
            refreshOptions();
        }
    });

    beatContainer.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-beat')) {
            e.target.closest('.beat-row').remove();
            refreshOptions();
        }
    });
</script>
@endsection
