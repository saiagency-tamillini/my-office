@extends('layouts.master')

@section('title', 'Customer Wise Report')

@section('content')
<div class="container py-4">
    <div class="mb-3">
        <h4 class="mb-0">Customer Wise Report</h4>
        <small class="text-muted">Customer ledger of bills (debit) and payments (credit)</small>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('customer.wise.report') }}" id="filterForm">
                <input type="hidden" name="filter" value="1">

                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-3">
                        <label class="form-label fw-semibold">Customer <span class="text-danger">*</span></label>
                        <select name="customer_id" class="form-select customer-select {{ $customerError ? 'is-invalid' : '' }}">
                            <option value="">-- Select Customer --</option>
                            @foreach($customers as $customer)
                                <option value="{{ $customer->id }}" {{ (string) request('customer_id') === (string) $customer->id ? 'selected' : '' }}>
                                    {{ $customer->name }}{{ $customer->beat ? ' (' . $customer->beat->name . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                        @if($customerError)
                            <div class="text-danger small mt-1">{{ $customerError }}</div>
                        @endif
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

                <div class="row g-3 mt-1">
                    <div class="col-12 col-md-4 ms-auto d-flex gap-2">
                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                        <a href="{{ route('customer.wise.report') }}" class="btn btn-outline-secondary w-100">Reset</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @if($filtersApplied)
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                <div>
                    <div class="fw-semibold">{{ $selectedCustomer->name }}</div>
                    <div class="text-muted small d-flex flex-wrap gap-2 mt-1">
                        @if($selectedCustomer->beat)
                            <span class="badge bg-light text-dark border">Beat: {{ $selectedCustomer->beat->name }}</span>
                        @endif
                        @if(request('start_date'))
                            <span class="badge bg-light text-dark border">Start: {{ request('start_date') }}</span>
                        @endif
                        @if(request('end_date'))
                            <span class="badge bg-light text-dark border">End: {{ request('end_date') }}</span>
                        @endif
                        <span class="badge bg-light text-dark border">{{ $rows->count() - 2 }} {{ \Illuminate\Support\Str::plural('entry', $rows->count() - 2) }}</span>
                    </div>
                </div>
                <a href="{{ route('customer.wise.report.download', request()->except('filter')) }}" class="btn btn-success">
                    <i class="bi bi-file-earmark-excel"></i> Download Excel
                </a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-striped align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Date</th>
                                <th>Bill Number</th>
                                <th>Particulars</th>
                                <th class="text-end">Debit</th>
                                <th class="text-end">Credit</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $i => $row)
                                <tr class="{{ $row['is_balance'] ? 'fw-bold' : '' }}">
                                    <td class="text-muted">{{ $i + 1 }}</td>
                                    <td class="fw-semibold">{{ optional($row['date'])->format('d M Y') ?? '-' }}</td>
                                    <td>{{ $row['bill_no'] ?? '-' }}</td>
                                    <td>{{ $row['particulars'] }}</td>
                                    <td class="text-end">{{ $row['debit'] !== null ? number_format($row['debit'], 2) : '' }}</td>
                                    <td class="text-end">{{ $row['credit'] !== null ? number_format($row['credit'], 2) : '' }}</td>
                                    <td class="text-truncate" style="max-width: 280px;">{{ $row['remarks'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="4" class="text-end">Totals:</th>
                                <th class="text-end">{{ number_format($totals['debit'], 2) }}</th>
                                <th class="text-end">{{ number_format($totals['credit'], 2) }}</th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>

<script>
    $(function () {
        $('.customer-select').select2({
            width: '100%',
            placeholder: 'Type to search customer...',
            allowClear: false
        });
    });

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
