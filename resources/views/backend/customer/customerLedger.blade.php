@extends('dashboard.dashboard')
@section('title')
    Customer Ledger - {{ $customer->name }}
@endsection

@section('content')
    <div class="page-wrapper">
        <div class="page-content">
            @include('backend.partials.organizationHeader')
            <div class="mb-3 page-breadcrumb d-none d-sm-flex align-items-center">
                <div class="breadcrumb-title pe-3">Customer</div>
                <div class="ps-3">
                    <nav aria-label="breadcrumb">
                        <ol class="p-0 mb-0 breadcrumb">
                            <li class="breadcrumb-item"><a href="{{ route('dashboardbody') }}"><i
                                        class="bx bx-home-alt"></i></a></li>
                            <li class="breadcrumb-item"><a href="{{ route('customer.index') }}">Customer List</a></li>
                            <li class="breadcrumb-item active" aria-current="page">{{ $customer->name }} Ledger</li>
                        </ol>
                    </nav>
                </div>
                <div class="ms-auto">
                    <a href="{{ route('customer.index') }}" class="btn btn-primary"><i
                            class="bx bx-arrow-back me-1"></i>Back</a>
                </div>
            </div>
            {{-- @if ($organization?->logo || $organization?->name)
                <div class="mb-3 border-0 shadow-sm card">
                    <div class="py-3 card-body">
                        <div class="gap-3 d-flex align-items-center">
                            @if ($organization?->logo)
                                <img src="{{ asset('uploads/organizations/' . $organization->logo) }}"
                                    alt="{{ $organization->name ?: 'Organization logo' }}"
                                    style="max-width: 90px; max-height: 60px; object-fit: contain;">
                            @endif
                            <div>
                                <h5 class="mb-0 fw-bold text-dark">{{ $organization?->name }}</h5>
                                <div class="small text-muted">
                                    @if ($organization?->phone) Phone: {{ $organization->phone }} @endif
                                    @if ($organization?->email) | Email: {{ $organization->email }} @endif
                                    @if ($organization?->address) | {{ $organization->address }} @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif --}}

            <div class="row">
                <div class="col-lg-12">
                    <div class="border-0 shadow-sm card">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="text-center col-md-1">
                                    @php
                                        $customerColors = [
                                            '#0d6efd',
                                            '#6f42c1',
                                            '#d63384',
                                            '#dc3545',
                                            '#fd7e14',
                                            '#198754',
                                            '#0dcaf0',
                                            '#6610f2',
                                        ];
                                        $customerColorIndex = $customer->id % count($customerColors);
                                    @endphp
                                    <div
                                        style="width: 80px; height: 80px; border-radius: 50%; background: {{ $customerColors[$customerColorIndex] }}; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 28px; text-transform: uppercase; margin: 0 auto;">
                                        {{ strtoupper(substr($customer->name, 0, 2)) }}
                                    </div>
                                </div>
                                <div class="col-md-5">
                                    <h4 class="mb-1 text-primary fw-bold">{{ $customer->name }}</h4>
                                    @if ($customer->customer_type === 'permanent' && $customer->employee)
                                        <p class="mb-1"><i class="bx bx-user me-1 text-muted"></i>Employee:
                                            {{ $customer->employee->name }}</p>
                                    @endif
                                    <p class="mb-1"><i
                                            class="bx bx-phone me-1 text-muted"></i>{{ $customer->phone ?? 'N/A' }}</p>
                                    <p class="mb-1"><i
                                            class="bx bx-envelope me-1 text-muted"></i>{{ $customer->email ?? 'N/A' }}</p>
                                    <p class="mb-0"><i
                                            class="bx bx-map me-1 text-muted"></i>{{ $customer->address ?? 'N/A' }}</p>
                                </div>
                                <div class="col-md-6">
                                    <div class="text-center row">
                                        <div class="col-md-4">
                                            <div class="mb-0 border-0 card bg-light-primary">
                                                <div class="py-3 card-body">
                                                    <h6 class="mb-1 text-primary">Total Sale</h6>
                                                    <h4 class="mb-0 fw-bold text-primary">
                                                        ৳{{ number_format($totalSales, 2) }}</h4>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="mb-0 border-0 card bg-light-success">
                                                <div class="py-3 card-body">
                                                    <h6 class="mb-1 text-success">Payment</h6>
                                                    <h4 class="mb-0 fw-bold text-success">
                                                        ৳{{ number_format($totalPayment, 2) }}</h4>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="mb-0 border-0 card bg-light-danger">
                                                <div class="py-3 card-body">
                                                    <h6 class="mb-1 text-danger">Due</h6>
                                                    <h4 class="mb-0 fw-bold text-danger">৳{{ number_format($totalDue, 2) }}
                                                    </h4>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- পুরোনো edit URL সরাসরি খোলা হলে আগের form দেখিয়ে route-এর backward compatibility রাখা হয়। --}}
            @if (isset($ledger))
                <div class="mt-4 row">
                    <div class="col-12">
                        <div class="border-0 shadow-sm card">
                            <div class="text-white card-header bg-primary">
                                <h5 class="mb-0"><i class="bx bx-edit-alt me-1"></i>Edit Ledger Entry</h5>
                            </div>
                            <div class="card-body">
                                <form action="{{ route('customer.ledger.update', $ledger->id) }}" method="POST">
                                    @csrf
                                    @method('PUT')
                                    <div class="row g-3">
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Date</label>
                                            <input type="date" name="sale_date" class="form-control"
                                                value="{{ old('sale_date', $ledger->sale_date->format('Y-m-d')) }}"
                                                required>
                                            @error('sale_date')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Invoice No.</label>
                                            <input type="text" name="invoice_no" class="form-control"
                                                value="{{ old('invoice_no', $ledger->invoice_no) }}">
                                            @error('invoice_no')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        @if ($ledger->entry_type === 'sale')
                                            <div class="col-md-3">
                                                <label class="form-label fw-semibold">Product Name</label>
                                                <input type="text" name="product_name" class="form-control"
                                                    value="{{ old('product_name', $ledger->product_name) }}" required>
                                                @error('product_name')
                                                    <span class="text-danger">{{ $message }}</span>
                                                @enderror
                                            </div>
                                            <div class="col-md-1">
                                                <label class="form-label fw-semibold">Qty</label>
                                                <input type="number" name="quantity" class="form-control" min="1"
                                                    value="{{ old('quantity', $ledger->quantity) }}" required>
                                                @error('quantity')
                                                    <span class="text-danger">{{ $message }}</span>
                                                @enderror
                                            </div>
                                            <div class="col-md-2">
                                                <label class="form-label fw-semibold">Unit Price</label>
                                                <input type="number" name="unit_price" class="form-control" min="0"
                                                    step="0.01" value="{{ old('unit_price', $ledger->unit_price) }}"
                                                    required>
                                                @error('unit_price')
                                                    <span class="text-danger">{{ $message }}</span>
                                                @enderror
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label fw-semibold">Payment Type</label>
                                                <input type="text" class="form-control"
                                                    value="{{ ucfirst(str_replace('_', ' ', $ledger->payment_type)) }}"
                                                    readonly>
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label fw-semibold">Employee</label>
                                                <select name="employee_id" class="form-select">
                                                    <option value="">Select employee</option>
                                                    @foreach ($employees as $employee)
                                                        <option value="{{ $employee->id }}" @selected((string) old('employee_id', $ledger->employee_id) === (string) $employee->id)>
                                                            {{ $employee->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @else
                                            <div class="col-md-3">
                                                <label class="form-label fw-semibold">Payment Amount</label>
                                                <input type="number" name="payment_amount" class="form-control"
                                                    min="0.01" step="0.01"
                                                    value="{{ old('payment_amount', $ledger->payment_amount) }}" required>
                                                @error('payment_amount')
                                                    <span class="text-danger">{{ $message }}</span>
                                                @enderror
                                            </div>
                                            <div class="col-md-3">
                                                <label class="form-label fw-semibold">Paid By</label>
                                                <input type="text" name="paid_by" class="form-control"
                                                    value="{{ old('paid_by', $ledger->paid_by) }}">
                                                @error('paid_by')
                                                    <span class="text-danger">{{ $message }}</span>
                                                @enderror
                                            </div>
                                        @endif
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold">Received By</label>
                                            <select name="received_by" class="form-select">
                                                <option value="">Select receiver</option>
                                                @foreach ($employees as $employee)
                                                    <option value="{{ $employee->id }}" @selected((string) old('received_by', $ledger->received_by) === (string) $employee->id)>
                                                        {{ $employee->name }}</option>
                                                @endforeach
                                            </select>
                                            @error('received_by')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label fw-semibold">Notes</label>
                                            <textarea name="notes" class="form-control" rows="2">{{ old('notes', $ledger->notes) }}</textarea>
                                            @error('notes')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="gap-2 col-12 d-flex">
                                            <button type="submit" class="btn btn-primary"><i
                                                    class="bx bx-check me-1"></i>Update Entry</button>
                                            <a href="{{ route('customer.ledger', $customer->id) }}"
                                                class="btn btn-secondary"><i class="bx bx-x me-1"></i>Cancel</a>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Controller redirect-এর session message দেখানো হয়। --}}
            @if (session('success'))
                <div class="mt-3 alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if ($errors->any())
                <div class="mt-3 alert alert-danger" role="alert">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="mt-4 row">
                @can('Customer.ledger.payment')
                    {{-- seeder-এর নতুন casing অনুযায়ী ledger payment permission। --}}
                    {{-- <div class="col-lg-12">
                        <div class="border-0 shadow-sm card">
                            <div class="text-white card-header bg-primary">
                                <h5 class="mb-0"><i class="bx bx-plus-medical me-1"></i>Add Ledger Entry</h5>
                            </div>
                            <div class="card-body">
                                <form action="{{ route('customer.ledger.store') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="customer_id" value="{{ $customer->id }}">

                                    @if ($errors->any())
                                        <div class="alert alert-danger">
                                            <ul class="mb-0">
                                                @foreach ($errors->all() as $error)
                                                    <li>{{ $error }}</li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Sale Date</label>
                                        <input type="date" name="sale_date" class="form-control"
                                            value="{{ date('Y-m-d') }}" required>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Entry Type</label>
                                        <select name="entry_type" id="entry_type" class="form-select" required>
                                            <option value="sale">Product Sale</option>
                                            <option value="payment">Receive Payment</option>
                                        </select>
                                    </div>

                                    <div class="mb-3 sale-entry-field">
                                        <label class="form-label fw-semibold">Product Name</label>
                                        <input type="text" name="product_name" class="form-control"
                                            placeholder="Product Name">
                                    </div>

                                    <div class="row sale-entry-field">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label fw-semibold">Quantity</label>
                                                <input type="number" name="quantity" class="form-control" value="1"
                                                    min="1">
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label fw-semibold">Unit Price</label>
                                                <input type="number" step="0.01" name="unit_price" class="form-control"
                                                    value="0">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3 sale-entry-field">
                                        <label class="form-label fw-semibold">Payment Type</label>
                                        <select name="payment_type" id="payment_type" class="form-select" required>
                                            <option value="cash">Cash</option>
                                            <option value="due">Due</option>
                                            <option value="full_payment">Full Payment</option>
                                        </select>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label fw-semibold">Payment Amount <span
                                                        class="payment-required d-none text-danger">*</span></label>
                                                <input type="number" step="0.01" min="0" name="payment_amount"
                                                    class="form-control" value="0">
                                            </div>
                                        </div>
                                        <div class="col-md-6 sale-entry-field">
                                            <div class="mb-3">
                                                <label class="form-label fw-semibold">Due Amount</label>
                                                <input type="number" step="0.01" name="due_amount" class="form-control"
                                                    value="0">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3 sale-entry-field">
                                        <label class="form-label fw-semibold">Employee / Receiver</label>
                                        <select name="employee_id" class="form-select">
                                            <option value="">Select employee</option>
                                            @foreach ($employees as $employee)
                                                <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Received By</label>
                                        <select name="received_by" id="received_by" class="form-select">
                                            <option value="">Select receiver</option>
                                            @foreach ($employees as $employee)
                                                <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="mb-3 payment-entry-field d-none">
                                        <label class="form-label fw-semibold">Paid By</label>
                                        <input type="text" name="paid_by" class="form-control"
                                            placeholder="Person who paid">
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Invoice No.</label>
                                        <input type="text" name="invoice_no" class="form-control" placeholder="INV-001">
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Payment Entry Note</label>
                                        <small class="form-text text-muted">Standalone payment can be used for opening due or
                                            unallocated customer balance.</small>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold">Notes</label>
                                        <textarea name="notes" class="form-control" rows="3" placeholder="Sale note..."></textarea>
                                    </div>

                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="bx bx-save me-1"></i>Save Ledger Entry
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div> --}}
                @endcan
                <div class="col-lg-12">
                    <div class="border-0 shadow-sm card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bx bx-list-ul me-1"></i>Ledger History -
                                <span class="text-primary">{{ $customer->name }}</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="myTable" class="table align-middle table-striped table-bordered display">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>No</th>
                                            <th>Date</th>
                                            <th>Invoice</th>
                                            <th>Entry / Product</th>
                                            <th>Qty</th>
                                            <th>Amount</th>
                                            <th>Payment</th>
                                            <th>Due</th>
                                            <th>Payment Type</th>
                                            <th>Method</th>
                                            <th>Employee</th>
                                            <th>Received By</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($customer->ledgers as $ledgerIndex => $ledger)
                                            @php
                                                $receivePaymentProducts = $ledger->saleItems->isNotEmpty()
                                                    ? $ledger->saleItems
                                                        ->map(fn ($item) => ($item->product?->display_name ?? $item->product_name) . ' × ' . $item->quantity)
                                                        ->implode(', ')
                                                    : ($ledger->product_name ?? 'N/A');
                                                $receivePaymentHistory = $ledger->payments
                                                    ->map(function ($payment) {
                                                        $details = [
                                                            $payment->payment_date->format('d M Y'),
                                                            '৳' . number_format((float) $payment->amount, 2),
                                                            $payment->payment_method === 'mfs' ? 'MFS' : ucfirst($payment->payment_method ?? 'N/A'),
                                                            $payment->receiver->name ?? 'N/A',
                                                        ];

                                                        if ($payment->notes) {
                                                            $details[] = $payment->notes;
                                                        }

                                                        return implode(' — ', $details);
                                                    })
                                                    ->implode(' | ');
                                            @endphp
                                            <tr>
                                                <td>{{ $ledgerIndex + 1 }}</td>
                                                <td>{{ $ledger->sale_date }}</td>
                                                <td>{{ $ledger->invoice_no }}</td>
                                                <td class="customer-ledger-product">
                                                    @if ($ledger->entry_type === 'payment')
                                                        Payment
                                                        Received{{ $ledger->paid_by ? ' from ' . $ledger->paid_by : '' }}
                                                    @else
                                                        @if ($ledger->saleItems->isNotEmpty())
                                                            <div class="gap-1 d-flex flex-column text-break">
                                                                @foreach ($ledger->saleItems as $item)
                                                                    @php($returnedQuantity = (int) $item->returns->sum('quantity'))
                                                                    <div>
                                                                        {{ $item->product?->display_name ?? $item->product_name }}
                                                                        × {{ $item->quantity }}
                                                                        @if ($returnedQuantity > 0)
                                                                            <span
                                                                                class="text-danger">(Remark-{{ $returnedQuantity }}
                                                                                Return)</span>
                                                                        @endif
                                                                    </div>
                                                                @endforeach
                                                            </div>
                                                        @else
                                                            <div class="text-break">{{ $ledger->product_name }}</div>
                                                        @endif
                                                    @endif
                                                </td>
                                                <td>{{ $ledger->entry_type === 'payment' ? '—' : $ledger->quantity }}</td>
                                                <td>৳{{ number_format($ledger->total_amount, 2) }}</td>
                                                <td>৳{{ number_format($ledger->payment_amount, 2) }}</td>
                                                <td>৳{{ number_format($ledger->due_amount, 2) }}</td>
                                                <td>
                                                    @if ($ledger->payment_type === 'full_payment')
                                                        <span class="badge bg-success-subtle text-success">Full
                                                            Payment</span>
                                                    @elseif ($ledger->payment_type === 'cash')
                                                        <span class="badge bg-primary-subtle text-primary">Cash</span>
                                                    @else
                                                        <span class="badge bg-warning-subtle text-warning">Due</span>
                                                    @endif
                                                </td>
                                                <td>{{ $ledger->payment_method ? ucfirst($ledger->payment_method) : 'N/A' }}
                                                </td>
                                                <td>{{ $ledger->employee ? $ledger->employee->name : 'N/A' }}</td>
                                                <td>{{ $ledger->receiver ? $ledger->receiver->name : 'N/A' }}</td>
                                                <td>
                                                    <div class="flex-wrap gap-1 d-flex">
                                                        @if ($ledger->payments->isNotEmpty())
                                                            <details class="w-100">
                                                                <summary class="btn btn-sm btn-outline-secondary">Payment
                                                                    History</summary>
                                                                <div class="mt-2">
                                                                    @foreach ($ledger->payments as $payment)
                                                                        <div class="py-1 small border-bottom">
                                                                            {{ $payment->payment_date->format('d M Y') }}:
                                                                            ৳{{ number_format((float) $payment->amount, 2) }}
                                                                            ({{ $payment->payment_method === 'mfs' ? 'MFS' : ucfirst($payment->payment_method ?? 'N/A') }},
                                                                            {{ $payment->receiver->name ?? 'N/A' }})
                                                                            @if ($payment->notes)
                                                                                <span class="text-muted">—
                                                                                    {{ $payment->notes }}</span>
                                                                            @endif
                                                                        </div>
                                                                        @can('Customer.ledger.payment.edit')
                                                                            <details class="mb-2">
                                                                                <summary class="text-primary small">Edit
                                                                                    receipt</summary>
                                                                                <form
                                                                                    action="{{ route('customer.ledger.payments.update', $payment->id) }}"
                                                                                    method="POST"
                                                                                    class="p-2 mt-1 border rounded bg-light">
                                                                                    @csrf
                                                                                    @method('PUT')
                                                                                    <label class="form-label small"
                                                                                        for="customer_payment_date_{{ $payment->id }}">Payment
                                                                                        Date</label>
                                                                                    <input type="date" name="payment_date"
                                                                                        id="customer_payment_date_{{ $payment->id }}"
                                                                                        class="mb-2 form-control form-control-sm"
                                                                                        value="{{ $payment->payment_date->toDateString() }}"
                                                                                        max="{{ now()->toDateString() }}"
                                                                                        required>
                                                                                    <label class="form-label small"
                                                                                        for="customer_payment_amount_{{ $payment->id }}">Amount
                                                                                        (৳)</label>
                                                                                    <input type="number" name="amount"
                                                                                        id="customer_payment_amount_{{ $payment->id }}"
                                                                                        class="mb-2 form-control form-control-sm"
                                                                                        min="0.01"
                                                                                        max="{{ number_format((float) $ledger->due_amount + (float) $payment->amount, 2, '.', '') }}"
                                                                                        step="0.01"
                                                                                        value="{{ number_format((float) $payment->amount, 2, '.', '') }}"
                                                                                        required>
                                                                                    <label class="form-label small"
                                                                                        for="customer_payment_receiver_{{ $payment->id }}">Received
                                                                                        By</label>
                                                                                    <select name="received_by"
                                                                                        id="customer_payment_receiver_{{ $payment->id }}"
                                                                                        class="mb-2 form-select form-select-sm">
                                                                                        <option value="">Select receiver
                                                                                        </option>
                                                                                        @foreach ($employees as $employee)
                                                                                            <option
                                                                                                value="{{ $employee->id }}"
                                                                                                @selected((int) $payment->received_by === (int) $employee->id)>
                                                                                                {{ $employee->name }}
                                                                                            </option>
                                                                                        @endforeach
                                                                                    </select>
                                                                                    <label class="form-label small"
                                                                                        for="customer_payment_notes_{{ $payment->id }}">{{ $payment->payment_method === 'bank' ? 'Bank Check Number' : 'Notes' }}</label>
                                                                                    <textarea name="notes" id="customer_payment_notes_{{ $payment->id }}" class="mb-2 form-control form-control-sm"
                                                                                        rows="2" {{ $payment->payment_method === 'bank' ? 'required' : '' }}>{{ $payment->notes }}</textarea>
                                                                                    <button type="submit"
                                                                                        class="btn btn-sm btn-primary w-100">Update
                                                                                        Receipt</button>
                                                                                </form>
                                                                            </details>
                                                                        @endcan
                                                                    @endforeach
                                                                </div>
                                                            </details>
                                                        @endif
                                                        @if ($ledger->entry_type === 'sale' && (float) $ledger->due_amount > 0)
                                                            @can('Customer.ledger.payment')
                                                                {{-- নির্বাচিত invoice-এর তথ্য data attribute-এ দিয়ে একই modal-এ payment form খোলা হয়। --}}
                                                                <button type="button" class="btn btn-sm btn-outline-success"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#receivePaymentModal"
                                                                    data-payment-url="{{ route('customer.ledger.payments.store', $ledger->id) }}"
                                                                    data-customer-name="{{ $customer->name }}"
                                                                    data-customer-code="{{ $customer->customer_code ?? 'N/A' }}"
                                                                    data-customer-phone="{{ $customer->phone ?? 'N/A' }}"
                                                                    data-customer-email="{{ $customer->email ?? 'N/A' }}"
                                                                    data-customer-address="{{ $customer->address ?? 'N/A' }}"
                                                                    data-invoice-number="{{ $ledger->invoice_no ?: 'CUS-' . str_pad((string) $ledger->id, 6, '0', STR_PAD_LEFT) }}"
                                                                    data-invoice-date="{{ $ledger->sale_date->format('d M Y') }}"
                                                                    data-products="{{ $receivePaymentProducts }}"
                                                                    data-total="{{ number_format((float) $ledger->total_amount, 2) }}"
                                                                    data-received="{{ number_format((float) $ledger->payment_amount, 2) }}"
                                                                    data-due="{{ number_format((float) $ledger->due_amount, 2, '.', '') }}"
                                                                    data-payment-history="{{ $receivePaymentHistory ?: 'কোনো আগের payment নেই' }}">
                                                                    <i class="bx bx-money me-1" aria-hidden="true"></i>Receive
                                                                    Payment
                                                                </button>
                                                            @endcan
                                                        @endif
                                                        <a href="{{ route('customer.ledger.invoice', $ledger->id) }}"
                                                            class="btn btn-sm btn-outline-success"
                                                            title="Print invoice or receipt">
                                                            <i class="bx bx-printer"></i>
                                                        </a>
                                                        @can('Customer.ledger.edit')
                                                            {{-- নির্বাচিত ledger-এর তথ্য দিয়ে একই পৃষ্ঠায় edit modal খোলে। --}}
                                                            <button type="button" class="btn btn-sm btn-primary"
                                                                data-bs-toggle="modal"
                                                                data-bs-target="#customerLedgerEditModal"
                                                                data-ledger-edit-id="{{ $ledger->id }}"
                                                                data-update-url="{{ route('customer.ledger.update', $ledger->id) }}"
                                                                data-entry-type="{{ $ledger->entry_type }}"
                                                                data-sale-date="{{ $ledger->sale_date->toDateString() }}"
                                                                data-invoice-no="{{ $ledger->invoice_no }}"
                                                                data-product-name="{{ $ledger->product_name }}"
                                                                data-quantity="{{ $ledger->quantity }}"
                                                                data-unit-price="{{ $ledger->unit_price }}"
                                                                data-payment-type="{{ $ledger->payment_type }}"
                                                                data-employee-id="{{ $ledger->employee_id }}"
                                                                data-payment-amount="{{ $ledger->payment_amount }}"
                                                                data-paid-by="{{ $ledger->paid_by }}"
                                                                data-received-by="{{ $ledger->received_by }}"
                                                                data-notes="{{ $ledger->notes }}"
                                                                title="Edit ledger entry">
                                                                <i class="bx bx-edit"></i>
                                                            </button>
                                                        @endcan
                                                        @can('Customer.ledger.delete')
                                                            <form action="{{ route('customer.ledger.destroy', $ledger->id) }}"
                                                                method="POST"
                                                                onsubmit="return confirm('Delete this customer ledger entry and its payment history?');">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="btn btn-sm btn-danger"
                                                                    title="Delete ledger entry">
                                                                    <i class="bx bx-trash"></i>
                                                                </button>
                                                            </form>
                                                        @endcan
                                                    </div>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="13" class="py-4 text-center text-muted">No ledger records
                                                    yet.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
                {{-- Sale ও standalone payment—দুই ধরনের entry-ই একই update route-এ সম্পাদনা হয়। --}}
                <div class="modal fade" id="customerLedgerEditModal" tabindex="-1"
                    aria-labelledby="customerLedgerEditModalLabel" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                        <div class="modal-content">
                            <div class="modal-header text-white bg-primary">
                                <h5 class="mb-0 modal-title" id="customerLedgerEditModalLabel">
                                    <i class="bx bx-edit-alt me-1"></i>Edit Ledger Entry
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                                    aria-label="Close"></button>
                            </div>
                            <form id="customerLedgerEditForm" method="POST" action="">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="ledger_id" id="customerLedgerEditId">
                                <div class="modal-body">
                                    @if ($errors->any() && old('ledger_id'))
                                        <div class="alert alert-danger" role="alert">
                                            @foreach ($errors->all() as $error)
                                                <div>{{ $error }}</div>
                                            @endforeach
                                        </div>
                                    @endif
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label for="customerLedgerEditDate" class="form-label fw-semibold">Date</label>
                                            <input type="date" name="sale_date" id="customerLedgerEditDate"
                                                class="form-control" required>
                                            @error('sale_date')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-md-6">
                                            <label for="customerLedgerEditInvoice" class="form-label fw-semibold">Invoice No.</label>
                                            <input type="text" name="invoice_no" id="customerLedgerEditInvoice"
                                                class="form-control">
                                            @error('invoice_no')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-md-6" data-ledger-sale-fields>
                                            <label for="customerLedgerEditProduct" class="form-label fw-semibold">Product Name</label>
                                            <input type="text" name="product_name" id="customerLedgerEditProduct"
                                                class="form-control">
                                            @error('product_name')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-md-3" data-ledger-sale-fields>
                                            <label for="customerLedgerEditQuantity" class="form-label fw-semibold">Quantity</label>
                                            <input type="number" name="quantity" id="customerLedgerEditQuantity"
                                                class="form-control" min="1" step="1">
                                            @error('quantity')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-md-3" data-ledger-sale-fields>
                                            <label for="customerLedgerEditUnitPrice" class="form-label fw-semibold">Unit Price</label>
                                            <input type="number" name="unit_price" id="customerLedgerEditUnitPrice"
                                                class="form-control" min="0" step="0.01">
                                            @error('unit_price')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-md-6" data-ledger-sale-fields>
                                            <label for="customerLedgerEditPaymentType" class="form-label fw-semibold">Payment Type</label>
                                            <input type="text" id="customerLedgerEditPaymentType" class="form-control" readonly>
                                        </div>
                                        <div class="col-md-6" data-ledger-payment-fields>
                                            <label for="customerLedgerEditPaymentAmount" class="form-label fw-semibold">Payment Amount</label>
                                            <input type="number" name="payment_amount" id="customerLedgerEditPaymentAmount"
                                                class="form-control" min="0.01" step="0.01">
                                            @error('payment_amount')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-md-6" data-ledger-payment-fields>
                                            <label for="customerLedgerEditPaidBy" class="form-label fw-semibold">Paid By</label>
                                            <input type="text" name="paid_by" id="customerLedgerEditPaidBy"
                                                class="form-control">
                                            @error('paid_by')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-md-6" data-ledger-sale-fields>
                                            <label for="customerLedgerEditEmployee" class="form-label fw-semibold">Employee</label>
                                            <select name="employee_id" id="customerLedgerEditEmployee" class="form-select">
                                                <option value="">Select employee</option>
                                                @foreach ($employees as $employee)
                                                    <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                                @endforeach
                                            </select>
                                            @error('employee_id')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-md-6">
                                            <label for="customerLedgerEditReceiver" class="form-label fw-semibold">Received By</label>
                                            <select name="received_by" id="customerLedgerEditReceiver" class="form-select">
                                                <option value="">Select receiver</option>
                                                @foreach ($employees as $employee)
                                                    <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                                @endforeach
                                            </select>
                                            @error('received_by')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div class="col-12">
                                            <label for="customerLedgerEditNotes" class="form-label fw-semibold">Notes</label>
                                            <textarea name="notes" id="customerLedgerEditNotes" class="form-control" rows="2"></textarea>
                                            @error('notes')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bx bx-check me-1"></i>Update Entry
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- Receive Payment চাপলে নির্বাচিত customer, invoice, due ও payment history এই modal-এ দেখানো হয়। --}}
                <div class="modal fade receive-payment-modal" id="receivePaymentModal" tabindex="-1"
                    aria-labelledby="receivePaymentModalLabel" aria-describedby="receivePaymentModalDescription"
                    aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
                        <div class="modal-content">
                            <div class="modal-header">
                                <div class="d-flex align-items-center gap-3">
                                    <span class="receive-payment-header-icon">
                                        <i class="bx bx-wallet-alt" aria-hidden="true"></i>
                                    </span>
                                    <div>
                                        <h5 class="mb-1 modal-title" id="receivePaymentModalLabel">Receive Payment</h5>
                                        <p class="mb-0 small" id="receivePaymentModalDescription">
                                            Review invoice details and record a customer payment.
                                        </p>
                                    </div>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"
                                    aria-label="Close"></button>
                            </div>
                            <form id="receivePaymentForm" method="POST" action="">
                                @csrf
                                <div class="p-3 p-md-4 modal-body">
                                    <div class="mb-3 row g-3">
                                        <div class="col-lg-5">
                                            <section class="h-100 p-3 receive-payment-panel">
                                                <div class="mb-3 d-flex align-items-center gap-2">
                                                    <i class="bx bx-user-circle text-primary fs-4" aria-hidden="true"></i>
                                                    <h6 class="mb-0 fw-bold">Customer Information</h6>
                                                </div>
                                                <div class="mb-3">
                                                    <div class="receive-payment-label">Customer</div>
                                                    <div class="receive-payment-value" id="receivePaymentCustomerName"></div>
                                                </div>
                                                <div class="row g-3">
                                                    <div class="col-sm-6">
                                                        <div class="receive-payment-label">Customer Code</div>
                                                        <div class="receive-payment-value" id="receivePaymentCustomerCode"></div>
                                                    </div>
                                                    <div class="col-sm-6">
                                                        <div class="receive-payment-label">Phone</div>
                                                        <div class="receive-payment-value" id="receivePaymentCustomerPhone"></div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="receive-payment-label">Email</div>
                                                        <div class="receive-payment-value text-break" id="receivePaymentCustomerEmail"></div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="receive-payment-label">Address</div>
                                                        <div class="receive-payment-value" id="receivePaymentCustomerAddress"></div>
                                                    </div>
                                                </div>
                                            </section>
                                        </div>
                                        <div class="col-lg-7">
                                            <section class="h-100 p-3 receive-payment-panel">
                                                <div class="mb-3 d-flex align-items-center gap-2">
                                                    <i class="bx bx-receipt text-primary fs-4" aria-hidden="true"></i>
                                                    <h6 class="mb-0 fw-bold">Invoice Information</h6>
                                                </div>
                                                <div class="mb-3 row g-3">
                                                    <div class="col-sm-6">
                                                        <div class="receive-payment-label">Invoice</div>
                                                        <div class="receive-payment-value" id="receivePaymentInvoiceNumber"></div>
                                                    </div>
                                                    <div class="col-sm-6">
                                                        <div class="receive-payment-label">Invoice Date</div>
                                                        <div class="receive-payment-value" id="receivePaymentInvoiceDate"></div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="receive-payment-label">Product(s)</div>
                                                        <div class="receive-payment-value" id="receivePaymentProducts"></div>
                                                    </div>
                                                </div>
                                                <div class="row g-2">
                                                    <div class="col-md-4">
                                                        <div class="receive-payment-summary">
                                                            <div class="receive-payment-label">Invoice Total</div>
                                                            <div class="receive-payment-amount" id="receivePaymentTotal"></div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <div class="receive-payment-summary">
                                                            <div class="receive-payment-label">Already Received</div>
                                                            <div class="receive-payment-amount text-success" id="receivePaymentReceived"></div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-4">
                                                        <div class="receive-payment-summary receive-payment-summary-due">
                                                            <div class="receive-payment-label">Current Due</div>
                                                            <div class="receive-payment-amount text-danger" id="receivePaymentDue"></div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </section>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-lg-5">
                                            <section class="h-100 p-3 receive-payment-panel">
                                                <div class="mb-2 d-flex align-items-center gap-2">
                                                    <i class="bx bx-history text-primary fs-4" aria-hidden="true"></i>
                                                    <h6 class="mb-0 fw-bold">Payment History</h6>
                                                </div>
                                                <div id="receivePaymentHistory" class="receive-payment-history"></div>
                                            </section>
                                        </div>
                                        <div class="col-lg-7">
                                            <section class="p-3 receive-payment-panel">
                                                <div class="mb-3 d-flex align-items-center gap-2">
                                                    <i class="bx bx-credit-card text-primary fs-4" aria-hidden="true"></i>
                                                    <h6 class="mb-0 fw-bold">Payment Details</h6>
                                                </div>
                                                <div class="row g-3">
                                                    <div class="col-sm-6">
                                                        <label for="receivePaymentDate" class="form-label">Payment Date</label>
                                                        <input type="date" name="payment_date" id="receivePaymentDate"
                                                            class="form-control" value="{{ today()->toDateString() }}"
                                                            max="{{ today()->toDateString() }}" required>
                                                    </div>
                                                    <div class="col-sm-6">
                                                        <label for="receivePaymentAmount" class="form-label">Amount (৳)</label>
                                                        <input type="number" name="amount" id="receivePaymentAmount"
                                                            class="form-control" min="0.01" step="0.01" required>
                                                        <div class="form-text">Cannot exceed the current due.</div>
                                                    </div>
                                                    <div class="col-sm-6">
                                                        {{-- Bank method নিলে Notes field-এ bank check number বাধ্যতামূলক হয়। --}}
                                                        <label for="receivePaymentMethod" class="form-label">Amount Receive Method</label>
                                                        <select name="payment_method" id="receivePaymentMethod" class="form-select" required>
                                                            <option value="cash">Cash</option>
                                                            <option value="bank">Bank</option>
                                                            <option value="mfs">MFS</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-sm-6">
                                                        <label for="receivePaymentReceiver" class="form-label">Received By</label>
                                                        <select name="received_by" id="receivePaymentReceiver" class="form-select">
                                                            <option value="">Select receiver</option>
                                                            @foreach ($employees as $employee)
                                                                <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="col-12">
                                                        <label for="receivePaymentNotes" id="receivePaymentNotesLabel" class="form-label">Notes</label>
                                                        <textarea name="notes" id="receivePaymentNotes" class="form-control" rows="2"
                                                            placeholder="Payment note"></textarea>
                                                    </div>
                                                </div>
                                            </section>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="px-4 btn btn-success">
                                        <i class="bx bx-check-circle me-1" aria-hidden="true"></i>Save Payment
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <style>
        .customer-ledger-product {
            width: 240px !important;
            max-width: 240px !important;
            white-space: normal !important;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        #receivePaymentModal .modal-content {
            overflow: hidden;
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 1.25rem 3rem rgba(15, 23, 42, .2);
        }

        #receivePaymentModal #receivePaymentForm {
            display: flex;
            flex: 1 1 auto;
            flex-direction: column;
            min-height: 0;
        }

        #receivePaymentModal .modal-body {
            min-height: 0;
            overflow-y: auto;
        }

        #receivePaymentModal .modal-footer {
            flex-shrink: 0;
        }

        #receivePaymentModal .modal-header {
            padding: 1.25rem 1.5rem;
            color: #fff;
            background: linear-gradient(120deg, #0d6efd, #174ea6);
            border: 0;
        }

        #receivePaymentModal .modal-header .btn-close {
            filter: brightness(0) invert(1);
            opacity: .85;
        }

        #receivePaymentModal .modal-header .btn-close:hover {
            opacity: 1;
        }

        #receivePaymentModal .receive-payment-header-icon {
            display: grid;
            width: 2.75rem;
            height: 2.75rem;
            color: #fff;
            font-size: 1.5rem;
            background: rgba(255, 255, 255, .18);
            border-radius: .85rem;
            place-items: center;
        }

        #receivePaymentModal .receive-payment-panel {
            background: #fff;
            border: 1px solid #e8edf4;
            border-radius: .85rem;
        }

        #receivePaymentModal .receive-payment-label {
            margin-bottom: .2rem;
            color: #718096;
            font-size: .75rem;
            font-weight: 600;
            letter-spacing: .025em;
            text-transform: uppercase;
        }

        #receivePaymentModal .receive-payment-value {
            color: #243247;
            font-size: .9rem;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        #receivePaymentModal .receive-payment-summary {
            height: 100%;
            padding: .7rem;
            background: #f5f8fc;
            border: 1px solid #e9eef5;
            border-radius: .7rem;
        }

        #receivePaymentModal .receive-payment-summary-due {
            background: #fff7ed;
            border-color: #ffedd5;
        }

        #receivePaymentModal .receive-payment-amount {
            color: #243247;
            font-size: 1.05rem;
            font-weight: 700;
        }

        #receivePaymentModal .receive-payment-history {
            max-height: 12rem;
            overflow-y: auto;
            color: #58677c;
            font-size: .875rem;
            line-height: 1.6;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        #receivePaymentModal .modal-footer {
            padding: 1rem 1.5rem;
            background: #f8fafc;
            border-top: 1px solid #edf1f6;
        }

        @media (max-width: 575.98px) {
            #receivePaymentModal .modal-header {
                padding: 1rem;
            }

            #receivePaymentModal .modal-footer {
                padding: .85rem 1rem;
            }
        }
    </style>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // নির্বাচিত sale বা standalone payment-এর field ও route modal-এ বসিয়ে update submit করে।
            const ledgerEditModal = document.getElementById('customerLedgerEditModal');
            const ledgerEditForm = document.getElementById('customerLedgerEditForm');
            if (ledgerEditModal && ledgerEditForm) {
                const ledgerIdInput = ledgerEditForm.querySelector('#customerLedgerEditId');
                const saleDateInput = ledgerEditForm.querySelector('#customerLedgerEditDate');
                const invoiceInput = ledgerEditForm.querySelector('#customerLedgerEditInvoice');
                const productInput = ledgerEditForm.querySelector('#customerLedgerEditProduct');
                const quantityInput = ledgerEditForm.querySelector('#customerLedgerEditQuantity');
                const unitPriceInput = ledgerEditForm.querySelector('#customerLedgerEditUnitPrice');
                const paymentTypeInput = ledgerEditForm.querySelector('#customerLedgerEditPaymentType');
                const paymentAmountInput = ledgerEditForm.querySelector('#customerLedgerEditPaymentAmount');
                const paidByInput = ledgerEditForm.querySelector('#customerLedgerEditPaidBy');
                const employeeInput = ledgerEditForm.querySelector('#customerLedgerEditEmployee');
                const receiverInput = ledgerEditForm.querySelector('#customerLedgerEditReceiver');
                const notesInput = ledgerEditForm.querySelector('#customerLedgerEditNotes');
                const saleFieldGroups = ledgerEditForm.querySelectorAll('[data-ledger-sale-fields]');
                const paymentFieldGroups = ledgerEditForm.querySelectorAll('[data-ledger-payment-fields]');

                const setLedgerEntryType = function(entryType) {
                    const isSale = entryType === 'sale';
                    saleFieldGroups.forEach(function(group) {
                        group.classList.toggle('d-none', !isSale);
                        group.querySelectorAll('input, select, textarea').forEach(function(input) {
                            input.disabled = !isSale;
                        });
                    });
                    paymentFieldGroups.forEach(function(group) {
                        group.classList.toggle('d-none', isSale);
                        group.querySelectorAll('input, select, textarea').forEach(function(input) {
                            input.disabled = isSale;
                        });
                    });
                    productInput.required = isSale;
                    quantityInput.required = isSale;
                    unitPriceInput.required = isSale;
                    paymentAmountInput.required = !isSale;
                };

                ledgerEditModal.addEventListener('show.bs.modal', function(event) {
                    const trigger = event.relatedTarget;
                    if (!(trigger instanceof HTMLElement)) {
                        console.error('Customer Ledger Edit modal was opened without a ledger row button.');
                        event.preventDefault();
                        return;
                    }

                    const updateUrl = trigger.dataset.updateUrl;
                    const entryType = trigger.dataset.entryType;
                    if (!updateUrl || !['sale', 'payment'].includes(entryType)) {
                        console.error('Customer Ledger Edit button is missing its update URL or entry type.');
                        event.preventDefault();
                        return;
                    }

                    ledgerEditForm.action = updateUrl;
                    ledgerIdInput.value = trigger.dataset.ledgerEditId || '';
                    setLedgerEntryType(entryType);
                    saleDateInput.value = trigger.dataset.saleDate || '';
                    invoiceInput.value = trigger.dataset.invoiceNo || '';
                    productInput.value = trigger.dataset.productName || '';
                    quantityInput.value = trigger.dataset.quantity || '';
                    unitPriceInput.value = trigger.dataset.unitPrice || '';
                    paymentTypeInput.value = (trigger.dataset.paymentType || '').replace(/_/g, ' ');
                    paymentAmountInput.value = trigger.dataset.paymentAmount || '';
                    paidByInput.value = trigger.dataset.paidBy || '';
                    employeeInput.value = trigger.dataset.employeeId || '';
                    receiverInput.value = trigger.dataset.receivedBy || '';
                    notesInput.value = trigger.dataset.notes || '';
                });

                const failedLedgerId = @json(old('ledger_id'));
                if (failedLedgerId) {
                    const failedTrigger = Array.from(document.querySelectorAll(
                        '#myTable [data-ledger-edit-id]')).find(function(button) {
                        return button.dataset.ledgerEditId === String(failedLedgerId);
                    });
                    if (failedTrigger) {
                        failedTrigger.click();
                        setLedgerEntryType(failedTrigger.dataset.entryType);
                        saleDateInput.value = @json(old('sale_date', ''));
                        invoiceInput.value = @json(old('invoice_no', ''));
                        productInput.value = @json(old('product_name', ''));
                        quantityInput.value = @json(old('quantity', ''));
                        unitPriceInput.value = @json(old('unit_price', ''));
                        paymentAmountInput.value = @json(old('payment_amount', ''));
                        paidByInput.value = @json(old('paid_by', ''));
                        employeeInput.value = @json(old('employee_id', ''));
                        receiverInput.value = @json(old('received_by', ''));
                        notesInput.value = @json(old('notes', ''));
                    }
                }
            }

            // একই modal-এ click করা ledger row-এর তথ্য বসিয়ে ওই row-এর payment route-এ submit করে।
            const receivePaymentModal = document.getElementById('receivePaymentModal');
            const receivePaymentForm = document.getElementById('receivePaymentForm');
            if (receivePaymentModal && receivePaymentForm) {
                const paymentMethodInput = receivePaymentModal.querySelector('#receivePaymentMethod');
                const paymentNotesInput = receivePaymentModal.querySelector('#receivePaymentNotes');
                const paymentNotesLabel = receivePaymentModal.querySelector('#receivePaymentNotesLabel');
                const updatePaymentNotesLabel = function() {
                    // Bank বাছলে Notes-কে check number হিসেবে চিহ্নিত ও বাধ্যতামূলক করে।
                    const isBankPayment = paymentMethodInput.value === 'bank';
                    paymentNotesLabel.textContent = isBankPayment ? 'Bank Check Number' : 'Notes';
                    paymentNotesInput.placeholder = isBankPayment ? 'Enter bank check number' : 'Payment note';
                    paymentNotesInput.required = isBankPayment;
                };
                paymentMethodInput.addEventListener('change', updatePaymentNotesLabel);

                receivePaymentModal.addEventListener('show.bs.modal', function(event) {
                    const trigger = event.relatedTarget;
                    if (!(trigger instanceof HTMLElement)) {
                        console.error('Receive Payment modal was opened without a ledger row button.');
                        event.preventDefault();
                        return;
                    }

                    const paymentUrl = trigger.dataset.paymentUrl;
                    if (!paymentUrl) {
                        console.error('Receive Payment modal button is missing its payment URL.');
                        event.preventDefault();
                        return;
                    }

                    receivePaymentForm.action = paymentUrl;
                    receivePaymentModal.querySelector('#receivePaymentCustomerName').textContent =
                        trigger.dataset.customerName || 'N/A';
                    receivePaymentModal.querySelector('#receivePaymentCustomerCode').textContent =
                        trigger.dataset.customerCode || 'N/A';
                    receivePaymentModal.querySelector('#receivePaymentCustomerPhone').textContent =
                        trigger.dataset.customerPhone || 'N/A';
                    receivePaymentModal.querySelector('#receivePaymentCustomerEmail').textContent =
                        trigger.dataset.customerEmail || 'N/A';
                    receivePaymentModal.querySelector('#receivePaymentCustomerAddress').textContent =
                        trigger.dataset.customerAddress || 'N/A';
                    receivePaymentModal.querySelector('#receivePaymentInvoiceNumber').textContent =
                        trigger.dataset.invoiceNumber || 'N/A';
                    receivePaymentModal.querySelector('#receivePaymentInvoiceDate').textContent =
                        trigger.dataset.invoiceDate || 'N/A';
                    receivePaymentModal.querySelector('#receivePaymentProducts').textContent =
                        trigger.dataset.products || 'N/A';
                    receivePaymentModal.querySelector('#receivePaymentTotal').textContent =
                        '৳' + (trigger.dataset.total || '0.00');
                    receivePaymentModal.querySelector('#receivePaymentReceived').textContent =
                        '৳' + (trigger.dataset.received || '0.00');
                    receivePaymentModal.querySelector('#receivePaymentDue').textContent =
                        '৳' + (trigger.dataset.due || '0.00');
                    receivePaymentModal.querySelector('#receivePaymentHistory').textContent =
                        trigger.dataset.paymentHistory || 'কোনো আগের payment নেই';

                    const amountInput = receivePaymentModal.querySelector('#receivePaymentAmount');
                    amountInput.max = trigger.dataset.due || '0.00';
                    amountInput.value = '';
                    paymentMethodInput.value = 'cash';
                    updatePaymentNotesLabel();
                    receivePaymentModal.querySelector('#receivePaymentReceiver').value = '';
                    receivePaymentModal.querySelector('#receivePaymentNotes').value = '';
                });
            }

            const entryType = document.getElementById('entry_type');
            if (!entryType) {
                return;
            }
            const entryForm = entryType.closest('form');
            const paymentAmount = entryForm.querySelector('[name="payment_amount"]');
            const receivedBy = document.getElementById('received_by');
            const paymentType = document.getElementById('payment_type');
            const saleFields = document.querySelectorAll('.sale-entry-field');
            const paymentFields = document.querySelectorAll('.payment-entry-field');
            if (!paymentAmount || !receivedBy || !paymentType) {
                return;
            }

            function updateEntryFields() {
                const isPayment = entryType.value === 'payment';
                saleFields.forEach((field) => field.classList.toggle('d-none', isPayment));
                paymentFields.forEach((field) => field.classList.toggle('d-none', !isPayment));
                paymentAmount.required = isPayment;
                paymentAmount.min = isPayment ? '0.01' : '0';
                receivedBy.required = isPayment;
                paymentType.required = !isPayment;
            }

            entryType.addEventListener('change', updateEntryFields);
            updateEntryFields();
        });
    </script>
@endsection
