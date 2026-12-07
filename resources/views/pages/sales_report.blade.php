@extends('layouts.master')
@include('modals.denomination_modal')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/party_sales.css') }}">
@endpush
@section('content')
    <div class="container">
        <h2>Sales Man Report</h2>
        <div class="mb-3">
            <!-- Filter Header (clickable) -->
            <button class="btn btn-outline-primary w-100 text-start d-flex justify-content-between align-items-center"
                    type="button" data-bs-toggle="collapse" data-bs-target="#filterPanel"
                    aria-expanded="false" aria-controls="filterPanel">
                Filters
                <i class="bi bi-chevron-down" id="filterIcon"></i>
            </button>

            <!-- Collapsible Filters -->
            <div class="collapse mt-2" id="filterPanel">
                <form method="GET" action="{{ route('reportTable') }}">
                    <div class="d-flex flex-column p-3 border rounded bg-light">
                        <div class="d-flex gap-5 flex-wrap">

                            <!-- Date Range -->
                            <div class="mb-2 d-flex h-fit gap-2 align-items-center flex-wrap">
                                <label class="form-label fw-bold mb-0">Bill Date:</label>

                                <input
                                    type="date"
                                    name="from_date"
                                    class="form-control w-auto"
                                    value="{{ request('from_date') }}"
                                    onclick="this.showPicker()"
                                    onfocus="this.showPicker()"
                                    placeholder="From">

                                <span class="fw-bold">to</span>

                                <input
                                    type="date"
                                    name="to_date"
                                    class="form-control w-auto"
                                    value="{{ request('to_date') }}"
                                    onclick="this.showPicker()"
                                    onfocus="this.showPicker()"
                                    placeholder="To">
                            </div>

                            <!-- Salesman -->
                            <div class="d-flex flex-wrap h-fit flex-column mb-2">
                                <div class="fw-bold">Filter by Salesman:</div>
                                @foreach($salesmen as $salesman)
                                    <div class="form-check me-3 cursor-pointer">
                                        <input class="form-check-input border border-dark" type="checkbox" name="salesmen[]" 
                                            value="{{ $salesman }}" id="salesman_{{ $loop->index }}"
                                            {{ is_array(request('salesmen')) && in_array($salesman, request('salesmen')) ? 'checked' : '' }}>
                                        <label class="form-check-label cursor-pointer" for="salesman_{{ $loop->index }}">
                                            {{ $salesman }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>

                            <!-- Beat -->
                            <div>
                                <label class="form-label fw-bold">Filter by Beat:</label>
                                <div class="d-flex gap-2">
                                    @php
                                        $filteredBeats = array_filter((array) request('beat_ids'));
                                    @endphp

                                    <div id="beat-container">
                                        @forelse($filteredBeats as $filteredBeat)
                                            <div class="d-flex align-items-center gap-2 beat-row mb-2">
                                                <select name="beat_ids[]" class="form-select beat-select mb-2">
                                                    <option value="">-- Select Beat --</option>
                                                    @foreach($beats as $beat)
                                                        <option value="{{ $beat->id }}"
                                                            {{ $beat->id == $filteredBeat ? 'selected' : '' }}>
                                                            {{ $beat->name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                <button type="button" class="btn btn-outline-danger btn-sm remove-beat">❌</button>
                                            </div>
                                        @empty
                                            <div class="d-flex align-items-center gap-2 beat-row">
                                                <select name="beat_ids[]" class="form-select beat-select">
                                                    <option value="">-- Select Beat --</option>
                                                    @foreach($beats as $beat)
                                                        <option value="{{ $beat->id }}">{{ $beat->name }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="button" class="btn btn-outline-danger btn-sm remove-beat d-none">❌</button>
                                            </div>
                                        @endforelse
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-primary h-fit" id="add-beat">
                                        + Add More
                                    </button>
                                </div>
                            </div>

                        </div>

                        <!-- Filter Buttons -->
                        <div class="mt-3">
                            <button type="submit" class="btn btn-primary me-2">Filter</button>
                            <a href="{{ route('reportTable') }}" class="btn btn-secondary">Reset</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- <a href="{{ route('party-sales.create') }}" class="btn btn-primary mb-3">Add New</a> --}}
        @if($sales->isNotEmpty())
            <a href="{{ route('sales-report.download', request()->all()) }}" class="btn btn-success mb-3">Download Excel</a>
            <button type="button" class="btn btn-info mb-3" onclick="printPage()">Print</button>
            <button type="button" class="btn btn-secondary mb-3" id="calcBalanceBtnSalesReport" data-balance-calc-toggle aria-pressed="false">Calculate Total</button>
        @endif

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="row mb-3">
            <div class="col-md-4">
                <input type="text" id="customerSearch" class="form-control" placeholder="Search by Customer Name...">
            </div>
            <div class="col-md-4">
                <input type="text" id="billNoSearch" class="form-control" placeholder="Search by Bill No...">
            </div>
            <div  class="col-md-2">
            </div>
            <div class="col-md-2 hide-print">
                <div class="fw-bold">
                    Total Records: {{ $sales->count() }}
                </div>
            </div>
        </div>

        @php
            $sort = request('sort') === 'asc' ? 'desc' : 'asc';
            $currentSalesman = null;
            $serial = 1;
        @endphp
        <form method="POST" action="{{ route('sales-report.preview.store') }}">
            @csrf
            @foreach((array) request('salesmen') as $selectedSalesman)
                <input type="hidden" name="filter_salesmen[]" value="{{ $selectedSalesman }}">
            @endforeach
            @foreach(array_filter((array) request('beat_ids')) as $selectedBeatId)
                <input type="hidden" name="filter_beat_ids[]" value="{{ $selectedBeatId }}">
            @endforeach
            @if(request()->filled('from_date'))
                <input type="hidden" name="from_date" value="{{ request('from_date') }}">
            @endif
            @if(request()->filled('to_date'))
                <input type="hidden" name="to_date" value="{{ request('to_date') }}">
            @endif
            @if(request()->filled('sort'))
                <input type="hidden" name="sort" value="{{ request('sort') }}">
            @endif
            <div id="denominationHiddenFields"></div>
            <div id="printArea">
                @if($selectedBeats->isNotEmpty())
                    <div class="text-center mb-3 print-beat-heading">
                        <h4>
                            Beats:
                            {{ $selectedBeats->pluck('name')->implode(', ') }}
                        </h4>
                    </div>
                @endif
                <table class="table table-bordered" data-balance-calc="sales_report">
                    <thead>
                        <tr>
                            <th>S.No</th>
                            <th style="min-width: 280px;">
                                <a href="{{ route('reportTable', array_merge(request()->all(), ['sort' => $sort])) }}">
                                    Customer Name
                                    @if(request('sort') === 'asc') &#9650; @elseif(request('sort') === 'desc') &#9660; @endif
                                </a>
                            </th>
                            <th>Bill No</th>
                            <th>Bill Date</th>
                            <th>Aging<br>(days)</th>
                            <th>Amount</th>
                            <th>CD</th>
                            <th>Product Return</th>
                            <th>Online Payment</th>
                            <th>Amount Received</th>
                            <th >Balance</th>
                            <th class="hide-print">Beat</th>
                            <th class="hide-print">Remarks</th>
                            {{-- <th class="hide-print">Action</th> --}}
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $totalProductReturn = 0;
                            $totalOnlinePayment = 0;
                            $totalAmountReceived = 0;
                            $totalBalance = 0;
                        @endphp
                        @forelse($sales as $sale)
                            @if($currentSalesman !== $sale->beat->salesman)
                                <tr class="salesman-row">
                                    <td colspan="14" class="salesman-cell">{{ $sale->beat->salesman }}</td>
                                </tr>
                                @php
                                    $currentSalesman = $sale->beat->salesman;
                                    $serial = 1;
                                @endphp
                            @endif
                            @php
                                $billDate = \Carbon\Carbon::parse(date('Y-m-d', strtotime($sale->bill_date)));
                                $aging = $billDate->diffInDays(\Carbon\Carbon::today(), false);
                                // $totalProductReturn += $sale->product_return ?? 0;
                                // $totalOnlinePayment += $sale->online_payment ?? 0;
                                // $totalAmountReceived += $sale->amount_received ?? 0;
                                $totalBalance += $sale->latest_balance ?? 0;
                            @endphp
                            <tr>
                                <td>{{ $serial++ }}</td>
                                <td class="customer-name">
                                    {{ $sale->customer->name }}
                                    @if($sale->modified)
                                        <span class="badge bg-success ms-2">Modified</span>
                                    @endif
                                </td>
                                <td class="bill-no">{{ $sale->bill_no }}</td>
                                <td class="date-col">{{ $sale->bill_date ? \Carbon\Carbon::parse($sale->bill_date)->format('d-m-Y') : '' }}
                                    <input type="hidden"
                                        name="sales[{{ $sale->id }}][bill_date]"
                                        value="{{ $sale->bill_date }}">
                                </td>
                                <td class="aging-col">{{ $aging }}</td>
                                <td>{{ $sale->amount }}</td>
                                <td>
                                    <input type="number" class="form-control"
                                        name="sales[{{ $sale->id }}][cd]"
                                        value="{{ old('sales.'.$sale->id.'.cd') }}"
                                        max="{{ $sale->amount }}"
                                        oninput="validateMax(this, {{ $sale->latest_balance }}); updateBalance({{ $sale->id }}, {{ $sale->latest_balance }})">
                                </td>
                                <td>
                                    <input type="number" class="form-control"
                                        name="sales[{{ $sale->id }}][product_return]"
                                        value="{{ old('sales.'.$sale->id.'.product_return') }}"
                                        max="{{ $sale->amount }}"
                                        oninput="validateMax(this, {{ $sale->latest_balance }}); updateBalance({{ $sale->id }}, {{ $sale->latest_balance }})">
                                </td>
                                <td class="amount-col">
                                    <input type="number" class="form-control"
                                        name="sales[{{ $sale->id }}][online_payment]"
                                        value="{{ old('sales.'.$sale->id.'.online_payment') }}"
                                        oninput="updateBalance({{ $sale->id }}, {{ $sale->latest_balance }})">
                                </td>
                                <td class="amount-col">
                                    <input type="number" class="form-control"
                                        name="sales[{{ $sale->id }}][amount_received]"
                                        value="{{ old('sales.'.$sale->id.'.amount_received') }}"
                                        oninput="updateBalance({{ $sale->id }}, {{ $sale->latest_balance }})">
                                </td>
                                <td class="balance-col">
                                    <input type="number" class="form-control balance" 
                                        style="width: 100px;" 
                                        id="balance-{{ $sale->id }}" 
                                        name="sales[{{ $sale->id }}][balance]"
                                        data-amount="{{ $sale->latest_balance }}"
                                        value="{{ $sale->latest_balance }}" 
                                        readonly>
                                </td>
                                <td class="hide-print">{{ $sale->beat->name }}</td>
                                <td class="hide-print">{{ $sale->remarks }}</td>
                                {{-- <td class="hide-print">
                                    <a href="{{ route('party-sales.edit', $sale->id) }}" class="btn btn-sm btn-warning icon-btn" title="Edit">
                                        <i class="fas fa-edit"></i>
                                        <span class="btn-text">Edit</span>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-danger icon-btn" onclick="deleteSale({{ $sale->id }})" title="Delete">
                                        <i class="fas fa-trash"></i>
                                        <span class="btn-text">Delete</span>
                                    </button>
                                </td> --}}

                            </tr>
                        @empty
                            <tr>
                                <td colspan="14" class="text-center text-muted">
                                    No data available
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($sales->isNotEmpty())
                        <tfoot >
                            <tr style="font-weight:bold; background-color:#f0f0f0;">
                                <td colspan="7" class="text-end">Total:</td>
                                <td id="totalProductReturn">{{ $totalProductReturn }}</td>
                                <td id="totalOnlinePayment">{{ $totalOnlinePayment }}</td>
                                <td id="totalAmountReceived">{{ $totalAmountReceived }}</td>
                                <td id="totalBalance">{{ $totalBalance }}</td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
            @if($sales->isNotEmpty())
                <div class="text-end mt-3">
                    <button type="submit" class="btn btn-success">
                        Save Changes
                    </button>
                </div>
            @endif
        </form>
    </div>
@endsection
@push('scripts')
    <script>
        window.__balanceCalc_sales_report = {
            toggleButton: '#calcBalanceBtnSalesReport',
            skipRowSelector: '.salesman-row',
            columns: [
                { key: 'amount', label: 'Amount', nthChild: 6 },
                { key: 'cd', label: 'CD', nthChild: 7 },
                { key: 'product_return', label: 'Product Return', nthChild: 8 },
                { key: 'online_payment', label: 'Online Payment', nthChild: 9 },
                { key: 'amount_received', label: 'Amount Received', nthChild: 10 },
                { key: 'balance', label: 'Balance', nthChild: 11 },
            ]
        };
    </script>
    <script>
        function deleteSale(id) {
            if (!confirm('Are you sure you want to delete this record?')) return;

            fetch(`/party-sales/${id}`, {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                }
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Delete failed');
                }
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    alert('Record deleted successfully!');
                    window.location.reload();

                } else {
                    alert('Delete failed: ' + data.message);
                }
            })
            .catch(error => {
                alert('Something went wrong!');
                console.error(error);
            });
        }
        function validateMax(input, maxValue) {
            let value = parseFloat(input.value) || 0;
            if (value > maxValue) {
                input.value = maxValue; 
                alert('Value cannot exceed ' + maxValue);
            } else if (value < 0) {
                input.value = 0; 
            }
        }
        function updateBalance(saleId, amount) {
            const cd = parseFloat(document.querySelector(`input[name='sales[${saleId}][cd]']`).value) || 0;
            const productReturnInput = document.querySelector(`input[name='sales[${saleId}][product_return]']`);
            const onlinePaymentInput = document.querySelector(`input[name='sales[${saleId}][online_payment]']`);
            const amountReceivedInput = document.querySelector(`input[name='sales[${saleId}][amount_received]']`);

            const productReturn = parseFloat(productReturnInput.value) || 0;
            const onlinePayment = parseFloat(onlinePaymentInput.value) || 0;
            const amountReceived = parseFloat(amountReceivedInput.value) || 0;

            let balance = amount - (cd + productReturn + onlinePayment + amountReceived);
            const balanceInput = document.getElementById(`balance-${saleId}`);
            if (balance < 0) {
                balanceInput.style.border = "2px solid green";
                balanceInput.style.color = "green";
            } else {
                balanceInput.style.border = "";
                balanceInput.style.color = "black";
            }
            balanceInput.value = balance;
            updateTotals();
        }

        function updateTotals() {
            let totalProductReturn = 0;
            let totalOnlinePayment = 0;
            let totalAmountReceived = 0;
            let totalBalance = 0;

            document.querySelectorAll("input[name$='[product_return]']").forEach(input => {
                totalProductReturn += parseFloat(input.value) || 0;
            });
            document.querySelectorAll("input[name$='[online_payment]']").forEach(input => {
                totalOnlinePayment += parseFloat(input.value) || 0;
            });
            document.querySelectorAll("input[name$='[amount_received]']").forEach(input => {
                totalAmountReceived += parseFloat(input.value) || 0;
            });
            document.querySelectorAll("input.balance").forEach(input => {
                totalBalance += parseFloat(input.value) || 0;
            });

            document.getElementById('totalProductReturn').textContent = totalProductReturn;
            document.getElementById('totalOnlinePayment').textContent = totalOnlinePayment;
            document.getElementById('totalAmountReceived').textContent = totalAmountReceived;
            const totalBalanceCell = document.getElementById('totalBalance');
            if(totalBalanceCell) totalBalanceCell.textContent = totalBalance;
        }

        function printPage() {
            window.print();
        }

        document.addEventListener('DOMContentLoaded', function() {
            const form = document.querySelector('form[action="{{ route('sales-report.preview.store') }}"]');
            const PrevTotalAmount = {{ $totalAmountReceived}};

            form.addEventListener('submit', function(e) {
                e.preventDefault(); 
                var denominationModal = new bootstrap.Modal(document.getElementById('denominationModal'));
                denominationModal.show();
            });

            
            document.getElementById('submitWithDenomination').addEventListener('click', function() {
                const totalAmountReceived = parseInt(document.getElementById('totalAmountReceived').textContent) || 0;
                const totalDen = parseInt(document.getElementById('denominationTotal').value) || 0;
                if ((PrevTotalAmount + totalDen) !== totalAmountReceived) {
                    document.getElementById('denominationError').classList.remove('d-none');
                } else {
                    document.getElementById('denominationError').classList.add('d-none');
                    const denomIds = ['den10','den20','den50','den100','den200','den500','den2000','den_coins','den_others'];
                    const container = form.querySelector('#denominationHiddenFields');
                    container.innerHTML = '';
                    denomIds.forEach(function(id) {
                        const source = document.getElementById(id);
                        const hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = 'denomination[' + id + ']';
                        hidden.value = source && source.value !== '' ? source.value : 0;
                        container.appendChild(hidden);
                    });
                    form.submit();
                }
            });

            document.querySelectorAll('input.balance').forEach(function(input) {
                const saleId = input.id.replace('balance-', '');
                const amount = parseFloat(input.dataset.amount) || 0;
                if (saleId) {
                    updateBalance(saleId, amount);
                }
            });
        });


        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('customerSearch');
            const billNoSearch = document.getElementById('billNoSearch');
            
            const rows = document.querySelectorAll('tbody tr');
             function filterRows() {
                
                const customerValue = customerSearch.value.toLowerCase();
                const billValue = billNoSearch.value.toLowerCase();

                rows.forEach(row => {
                    const customerCell = row.querySelector('.customer-name');
                    const billCell = row.querySelector('.bill-no');

                    if (!customerCell || !billCell) return;

                    const customerName = customerCell.textContent.toLowerCase();
                    const billNo = billCell.textContent.toLowerCase();

                    const customerMatch = customerName.includes(customerValue);
                    const billMatch = billNo.includes(billValue);

                    row.style.display = (customerMatch && billMatch) ? '' : 'none';
                });
            }
            customerSearch.addEventListener('keyup', filterRows);
            billNoSearch.addEventListener('keyup', filterRows);
            document.querySelectorAll('table input[type="number"]').forEach(input => {
                input.addEventListener('input', () => {
                    const length = input.value.length;
                    input.style.width = `${Math.max(length, 2) + 1}ch`; // min 2 chars width
                });
            });
            document.querySelectorAll('table td').forEach(td => {
                td.addEventListener('click', e => {
                    const input = td.querySelector('input, select');
                    if (input) input.focus();
                });
            });
        });
        document.addEventListener('DOMContentLoaded', function () {
            const collapseElement = document.getElementById('filterPanel');
            const icon = document.getElementById('filterIcon');

            collapseElement.addEventListener('show.bs.collapse', function () {
                icon.classList.remove('bi-chevron-down');
                icon.classList.add('bi-chevron-up');
            });
            collapseElement.addEventListener('hide.bs.collapse', function () {
                icon.classList.remove('bi-chevron-up');
                icon.classList.add('bi-chevron-down');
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
            row.className = 'd-flex align-items-center gap-2 mb-2 beat-row';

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

        // Change event → refresh options
        beatContainer.addEventListener('change', function (e) {
            if (e.target.classList.contains('beat-select')) {
                refreshOptions();
            }
        });

        // Remove row
        beatContainer.addEventListener('click', function (e) {
            if (e.target.classList.contains('remove-beat')) {
                e.target.closest('.beat-row').remove();
                refreshOptions();
            }
        });
    </script>
@endpush