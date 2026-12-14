@extends('dashboard.dashboard')
@section('title')
    Supplier Ledger - {{ $supplier->name }}
@endsection

@section('content')
    <div class="page-wrapper">
        <div class="page-content">
            @include('backend.partials.organizationHeader')

            <!--breadcrumb-->
            <div class="mb-3 page-breadcrumb d-none d-sm-flex align-items-center">
                <div class="breadcrumb-title pe-3">Supplier</div>
                <div class="ps-3">
                    <nav aria-label="breadcrumb">
                        <ol class="p-0 mb-0 breadcrumb">
                            <li class="breadcrumb-item"><a href="javascript:;"><i class="bx bx-home-alt"></i></a></li>
                            <li class="breadcrumb-item"><a href="{{ route('supplier.index') }}">Supplier List</a></li>
                            <li class="breadcrumb-item active" aria-current="page">{{ $supplier->name }} - Ledger</li>
                        </ol>
                    </nav>
                </div>
                <div class="ms-auto">
                    <div class="btn-group">
                        <a href="{{ route('supplier.index') }}" class="btn btn-primary"><i class="bx bx-arrow-back"></i>
                            Back To Supplier List</a>
                    </div>
                </div>
            </div>
            <!--end breadcrumb-->

            {{-- ============== Supplier Details Card ============== --}}
            <div class="row">
                <div class="col-lg-12">
                    <div class="border-0 shadow-sm card">
                        <div class="card-body">
                            <div class="row align-items-center">
                                <div class="text-center col-md-1">
                                    @if ($supplier->logo)
                                        <img src="{{ asset('uploads/suppliers/' . $supplier->logo) }}"
                                            alt="{{ $supplier->name }}"
                                            style="width: 80px; height: 80px; border-radius: 50%; object-fit: cover; border: 3px solid #0d6efd;" />
                                    @else
                                        @php
                                            $colors = [
                                                '#0d6efd',
                                                '#6f42c1',
                                                '#d63384',
                                                '#dc3545',
                                                '#fd7e14',
                                                '#198754',
                                                '#0dcaf0',
                                                '#6610f2',
                                            ];
                                            $colorIndex = $supplier->id % count($colors);
                                        @endphp
                                        <div
                                            style="width: 80px; height: 80px; border-radius: 50%; background: {{ $colors[$colorIndex] }}; display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; font-size: 28px; text-transform: uppercase; margin: 0 auto;">
                                            {{ strtoupper(substr($supplier->name, 0, 2)) }}
                                        </div>
                                    @endif
                                </div>
                                <div class="col-md-5">
                                    <h4 class="mb-1 text-primary fw-bold">{{ $supplier->name }}</h4>
                                    <p class="mb-1"><i class="bx bx-envelope me-1 text-muted"></i>
                                        {{ $supplier->email }}</p>
                                    <p class="mb-1"><i class="bx bx-phone me-1 text-muted"></i>
                                        {{ $supplier->phone }}</p>
                                    <p class="mb-0"><i class="bx bx-map me-1 text-muted"></i>
                                        {{ $supplier->address }}</p>
                                </div>
                                <div class="col-md-6">
                                    <div class="text-center row">
                                        <div class="col-md-4">
                                            <div class="mb-0 border-0 card bg-light-primary">
                                                <div class="py-3 card-body">
                                                    <h6 class="mb-1 text-primary">Total Amount</h6>
                                                    <h4 class="mb-0 fw-bold text-primary">
                                                        ৳{{ number_format($totalAmount, 2) }}</h4>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="mb-0 border-0 card bg-light-success">
                                                <div class="py-3 card-body">
                                                    <h6 class="mb-1 text-success">Total Payment</h6>
                                                    <h4 class="mb-0 fw-bold text-success">
                                                        ৳{{ number_format($totalPayment, 2) }}</h4>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="mb-0 border-0 card bg-light-danger">
                                                <div class="py-3 card-body">
                                                    <h6 class="mb-1 text-danger">Total Due</h6>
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
            @if (isset($ledger) && $ledger !== null && auth()->user()->can('Supplier.ledger.edit'))
                <div class="row">
                    <div class="col-lg-12">
                        <div class="border-0 shadow-sm card">
                            <div class="text-white card-header bg-primary">
                                <h5 class="mb-0">
                                    <i class="bx bx-edit-alt me-1"></i>
                                    Edit Ledger Entry
                                </h5>
                            </div>
                            <div class="card-body">
                                <form action="{{ route('supplier.ledger.update', $ledger->id) }}" method="POST">
                                    @csrf
                                    @method('PUT')
                                    <div class="row g-3">
                                        <div class="col-12 col-sm-6 col-lg-2">
                                            <label for="invoice_id" class="form-label fw-semibold">Invoice No.</label>
                                            @error('invoice_id')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                            <input type="text" name="invoice_id" class="form-control"
                                                placeholder="INV-001" value="{{ $ledger->invoice_id }}">
                                        </div>
                                        <div class="col-12 col-sm-6 col-lg-2">
                                            <label for="product_id" class="form-label fw-semibold">Product</label>
                                            @error('product_id')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                            <select name="product_id" class="form-select">
                                                <option value="">-- Select Product --</option>
                                                @foreach ($products as $product)
                                                    <option value="{{ $product->id }}"
                                                        {{ $ledger->product_id == $product->id ? 'selected' : '' }}>
                                                        {{ $product->display_name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-6 col-sm-4 col-lg-1">
                                            <label for="quantity" class="form-label fw-semibold">Quantity</label>
                                            @error('quantity')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                            <input type="number" name="quantity" id="ledger_quantity" class="form-control"
                                                placeholder="0" min="0" value="{{ $ledger->quantity }}">
                                        </div>
                                        <div class="col-6 col-sm-4 col-lg-2">
                                            <label for="price" class="form-label fw-semibold">Unit Price</label>
                                            @error('price')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                            <input type="number" name="price" id="ledger_price" class="form-control"
                                                placeholder="0.00" min="0" step="0.01"
                                                value="{{ $ledger->price }}">
                                        </div>
                                        <div class="col-6 col-sm-4 col-lg-2">
                                            <label for="total" class="form-label fw-semibold">Total</label>
                                            @error('total')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                            <input type="number" name="total" id="ledger_total" class="form-control"
                                                placeholder="0.00" min="0" step="0.01"
                                                value="{{ $ledger->total }}" readonly>
                                        </div>
                                        <div class="col-6 col-sm-6 col-lg-1">
                                            <label for="payment" class="form-label fw-semibold">Payment</label>
                                            @error('payment')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                            <input type="number" id="ledger_payment" class="form-control"
                                                value="{{ $ledger->payment }}" readonly>
                                            <small class="text-muted">Use the payment action in Ledger History.</small>
                                        </div>
                                        <div class="col-6 col-sm-6 col-lg-1">
                                            <label for="due" class="form-label fw-semibold">Due</label>
                                            @error('due')
                                                <span class="text-danger">{{ $message }}</span>
                                            @enderror
                                            <input type="number" name="due" id="ledger_due" class="form-control"
                                                placeholder="0.00" min="0" step="0.01"
                                                value="{{ $ledger->due }}" readonly>
                                        </div>
                                        <div class="col-12 col-sm-6 col-lg-1 d-flex align-items-end">
                                            <button class="btn btn-primary w-100" type="submit">
                                                <i class="bx bx-check"></i>
                                                Update
                                            </button>
                                        </div>
                                    </div>
                                </form>
                                <div class="mt-2">
                                    <a href="{{ route('supplier.ledger', $supplier->id) }}"
                                        class="btn btn-sm btn-secondary">
                                        <i class="bx bx-x"></i> Cancel Edit
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- সাকসেস মেসেজ দেখানো হবে --}}
            @if (session('success'))
                <div class="py-2 border-0 alert alert-success bg-success alert-dismissible fade show">
                    <div class="d-flex align-items-center">
                        <div class="text-white font-35"><i class="bx bxs-check-circle"></i></div>
                        <div class="ms-3">
                            <h6 class="mb-0 text-white">{{ session('success') }}</h6>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            {{-- payment form-এর validation ত্রুটি edit form field থেকে আলাদা করে Ledger History-র কাছে দেখানো হয়। --}}
            @if ($errors->has('payment_date') || $errors->has('amount'))
                <div class="alert alert-danger">
                    @error('payment_date')
                        <div>{{ $message }}</div>
                    @enderror
                    @error('amount')
                        <div>{{ $message }}</div>
                    @enderror
                </div>
            @endif

            {{-- ============== Ledger Table ============== --}}
            <div class="row">
                <div class="col-lg-12">
                    <div class="border-0 shadow-sm card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="bx bx-list-ul me-1"></i> Ledger History -
                                <span class="text-primary">{{ $supplier->name }}</span>
                            </h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="myTable" class="table table-striped table-bordered display">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>No</th>
                                            <th>Date</th>
                                            <th>Invoice No.</th>
                                            <th class="supplier-ledger-product">Product</th>
                                            <th>QTY</th>
                                            <th>Unit Price</th>
                                            <th>Total</th>
                                            <th>Payment</th>
                                            <th>Due</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($ledgers as $key => $entry)
                                            @php
                                                $supplierPaymentHistory = $entry->payments
                                                    ->map(function ($paymentRecord) {
                                                        $method = match ($paymentRecord->payment_method) {
                                                            'cash' => 'Cash',
                                                            'bank' => 'Bank',
                                                            'mfs' => 'MFS',
                                                            default => 'N/A',
                                                        };
                                                        $details = [
                                                            $paymentRecord->payment_date->format('d M Y'),
                                                            '৳' . number_format((float) $paymentRecord->amount, 2),
                                                            $method,
                                                            $paymentRecord->createdBy->name ?? 'N/A',
                                                        ];

                                                        if ($paymentRecord->notes) {
                                                            $details[] = $paymentRecord->notes;
                                                        }

                                                        return implode(' — ', $details);
                                                    })
                                                    ->implode(' | ');
                                            @endphp
                                            <tr>
                                                <td>{{ $key + 1 }}</td>
                                                <td>{{ $entry->created_at->format('d M, Y') }}</td>
                                                <td>
                                                    <span
                                                        class="badge bg-primary">{{ $entry->invoice_id ?? 'N/A' }}</span>
                                                </td>
                                                <td class="supplier-ledger-product">
                                                    {{-- দীর্ঘ product name-কে একই লাইনে আটকে না রেখে পরের লাইনে ভাঙে। --}}
                                                    @if ($entry->product)
                                                        {{ $entry->product->display_name }}
                                                    @else
                                                        <span class="text-muted">N/A</span>
                                                    @endif
                                                </td>
                                                <td>{{ $entry->quantity ?? 0 }}</td>
                                                <td>৳{{ number_format($entry->price, 2) }}</td>
                                                <td><strong>৳{{ number_format($entry->total, 2) }}</strong></td>
                                                <td class="text-success fw-bold">
                                                    ৳{{ number_format($entry->payment, 2) }}
                                                    @if ($entry->purchaseReturns->isNotEmpty())
                                                        <details class="mt-1 small fw-normal">
                                                            <summary class="text-danger">
                                                                Purchase returns ({{ $entry->purchaseReturns->count() }})
                                                            </summary>
                                                            @foreach ($entry->purchaseReturns as $purchaseReturn)
                                                                <div class="text-nowrap">
                                                                    {{ $purchaseReturn->return_date->format('d M Y') }}:
                                                                    {{ number_format($purchaseReturn->quantity, 3) }}
                                                                    unit(s),
                                                                    −৳{{ number_format($purchaseReturn->return_amount, 2) }}
                                                                </div>
                                                            @endforeach
                                                        </details>
                                                    @endif
                                                    @if ($entry->payments->isNotEmpty())
                                                        {{-- প্রতিটি receipt-এর payment date, channel ও note history-তে দেখা যায়। --}}
                                                        <details class="mt-1 small fw-normal">
                                                            <summary>Payment history ({{ $entry->payments->count() }})
                                                            </summary>
                                                            @foreach ($entry->payments as $paymentRecord)
                                                                <div class="text-wrap">
                                                                    {{ $paymentRecord->payment_date->format('d M Y') }}:
                                                                    ৳{{ number_format((float) $paymentRecord->amount, 2) }}
                                                                    ({{ $paymentRecord->payment_method === 'mfs' ? 'MFS' : ucfirst($paymentRecord->payment_method ?? 'N/A') }})
                                                                    @if ($paymentRecord->notes)
                                                                        —
                                                                        {{ $paymentRecord->payment_method === 'bank' ? 'Check' : 'Note' }}:
                                                                        {{ $paymentRecord->notes }}
                                                                    @endif
                                                                </div>
                                                                @can('Supplier.ledger.payment.edit')
                                                                    @if ($entry->purchaseReturns->isEmpty())
                                                                        <details class="mb-2">
                                                                            <summary class="text-primary">Edit receipt
                                                                            </summary>
                                                                            <form
                                                                                action="{{ route('supplier.ledger.payments.update', $paymentRecord->id) }}"
                                                                                method="POST"
                                                                                class="p-2 mt-1 border rounded bg-light">
                                                                                @csrf
                                                                                @method('PUT')
                                                                                <label class="form-label small"
                                                                                    for="supplier_payment_date_{{ $paymentRecord->id }}">Payment
                                                                                    Date</label>
                                                                                <input type="date" name="payment_date"
                                                                                    id="supplier_payment_date_{{ $paymentRecord->id }}"
                                                                                    class="mb-2 form-control form-control-sm"
                                                                                    value="{{ $paymentRecord->payment_date->toDateString() }}"
                                                                                    max="{{ now()->toDateString() }}"
                                                                                    required>
                                                                                <label class="form-label small"
                                                                                    for="supplier_payment_amount_{{ $paymentRecord->id }}">Amount
                                                                                    (৳)</label>
                                                                                <input type="number" name="amount"
                                                                                    id="supplier_payment_amount_{{ $paymentRecord->id }}"
                                                                                    class="mb-2 form-control form-control-sm"
                                                                                    min="0.01"
                                                                                    max="{{ number_format((float) $entry->due + (float) $paymentRecord->amount, 2, '.', '') }}"
                                                                                    step="0.01"
                                                                                    value="{{ number_format((float) $paymentRecord->amount, 2, '.', '') }}"
                                                                                    required>
                                                                                {{-- আগের channel অপরিবর্তিত রেখে শুধু তার check number বা note edit করা হয়। --}}
                                                                                <div class="mb-2 small text-muted">
                                                                                    Payment Method:
                                                                                    <strong>{{ $paymentRecord->payment_method === 'mfs' ? 'MFS' : ucfirst($paymentRecord->payment_method ?? 'N/A') }}</strong>
                                                                                </div>
                                                                                <label class="form-label small"
                                                                                    for="supplier_payment_notes_{{ $paymentRecord->id }}">{{ $paymentRecord->payment_method === 'bank' ? 'Bank Check Number' : 'Notes' }}</label>
                                                                                <textarea name="notes" id="supplier_payment_notes_{{ $paymentRecord->id }}"
                                                                                    class="mb-2 form-control form-control-sm" rows="2"
                                                                                    {{ $paymentRecord->payment_method === 'bank' ? 'required' : '' }}>{{ $paymentRecord->notes }}</textarea>
                                                                                <button type="submit"
                                                                                    class="btn btn-sm btn-primary w-100">Update
                                                                                    Receipt</button>
                                                                            </form>
                                                                        </details>
                                                                    @else
                                                                        <div class="small text-muted">Payment edits disabled
                                                                            after return.</div>
                                                                    @endif
                                                                @endcan
                                                            @endforeach
                                                        </details>
                                                    @endif
                                                </td>
                                                <td class="text-danger fw-bold">৳{{ number_format($entry->due, 2) }}</td>
                                                <td>
                                                    {{-- নির্বাচিত supplier ledger-এর তথ্য দিয়ে একটি reusable payment modal খোলে। --}}
                                                    @if ((float) $entry->due > 0 && $entry->purchaseReturns->isEmpty() && auth()->user()->can('Supplier.ledger.payment'))
                                                        {{-- supplier payment-এর নতুন permission। --}}
                                                        <button type="button" class="mb-1 btn btn-sm btn-success"
                                                            data-bs-toggle="modal" data-bs-target="#supplierPaymentModal"
                                                            data-payment-url="{{ route('supplier.ledger.payments.store', $entry->id) }}"
                                                            data-supplier-name="{{ $supplier->name }}"
                                                            data-supplier-email="{{ $supplier->email ?? 'N/A' }}"
                                                            data-supplier-phone="{{ $supplier->phone ?? 'N/A' }}"
                                                            data-supplier-address="{{ $supplier->address ?? 'N/A' }}"
                                                            data-invoice-number="{{ $entry->invoice_id ?: 'SUP-' . str_pad((string) $entry->id, 6, '0', STR_PAD_LEFT) }}"
                                                            data-invoice-date="{{ $entry->created_at->format('d M Y') }}"
                                                            data-product="{{ $entry->product?->display_name ?? 'N/A' }}"
                                                            data-quantity="{{ $entry->quantity ?? 0 }}"
                                                            data-unit-price="{{ number_format((float) $entry->price, 2) }}"
                                                            data-total="{{ number_format((float) $entry->total, 2) }}"
                                                            data-paid="{{ number_format((float) $entry->payment, 2) }}"
                                                            data-due="{{ number_format((float) $entry->due, 2, '.', '') }}"
                                                            data-payment-history="{{ $supplierPaymentHistory ?: 'কোনো আগের payment নেই' }}">
                                                            <i class="bx bx-money me-1" aria-hidden="true"></i>Payment
                                                        </button>
                                                    @elseif ((float) $entry->due > 0 && $entry->purchaseReturns->isNotEmpty())
                                                        <div class="small text-muted">Payment disabled after return.</div>
                                                    @endif
                                                    {{-- নির্দিষ্ট এন্ট্রির সংরক্ষিত তথ্য দিয়ে ইনভয়েস দেখানোর লিংক। --}}
                                                    <a href="{{ route('supplier.ledger.invoice', $entry->id) }}"
                                                        class="btn btn-sm btn-outline-success" title="Print Invoice">
                                                        <i class="bx bx-printer"></i>
                                                    </a>
                                                    @can('Supplier.ledger.edit')
                                                        {{-- প্রতিটি row-এর তথ্য modal-এ পাঠিয়ে একই পৃষ্ঠা থেকে entry edit করা হয়। --}}
                                                        <button type="button" class="btn btn-sm btn-primary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#supplierLedgerEditModal"
                                                            data-ledger-edit-id="{{ $entry->id }}"
                                                            data-update-url="{{ route('supplier.ledger.update', $entry->id) }}"
                                                            data-invoice-id="{{ $entry->invoice_id }}"
                                                            data-product-id="{{ $entry->product_id }}"
                                                            data-quantity="{{ $entry->quantity }}"
                                                            data-price="{{ $entry->price }}"
                                                            data-total="{{ $entry->total }}"
                                                            data-payment="{{ $entry->payment }}"
                                                            data-due="{{ $entry->due }}"
                                                            aria-label="Edit supplier ledger entry">
                                                            <i class="bx bx-edit"></i>
                                                        </button>
                                                    @endcan
                                                    @can('Supplier.ledger.delete')
                                                        {{-- নতুন casing-এর ledger delete permission। --}}
                                                        <a href="{{ route('supplier.ledger.destroy', $entry->id) }}"
                                                            class="btn btn-sm btn-danger" data-swal-delete
                                                            data-delete-message="Supplier ledger entry: {{ $entry->invoice_id }}. Deleting it will remove {{ $entry->quantity }} from product inventory.">
                                                            <i class="bx bx-trash"></i>
                                                        </a>
                                                    @endcan
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot class="table-secondary">
                                        <tr>
                                            <td colspan="6" class="text-end fw-bold">Grand Total:</td>
                                            <td class="fw-bold">৳{{ number_format($totalAmount, 2) }}</td>
                                            <td class="fw-bold text-success">৳{{ number_format($totalPayment, 2) }}</td>
                                            <td class="fw-bold text-danger">৳{{ number_format($totalDue, 2) }}</td>
                                            <td></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Supplier Ledger-এর Payment চাপলে নির্বাচিত supplier ও purchase-এর পূর্ণ তথ্য এই modal-এ দেখায়। --}}
            <div class="modal fade supplier-payment-modal" id="supplierPaymentModal" tabindex="-1"
                aria-labelledby="supplierPaymentModalLabel" aria-describedby="supplierPaymentModalDescription"
                aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
                    <div class="modal-content">
                        <div class="modal-header">
                            <div class="gap-3 d-flex align-items-center">
                                <span class="supplier-payment-header-icon">
                                    <i class="bx bx-wallet-alt" aria-hidden="true"></i>
                                </span>
                                <div>
                                    <h5 class="mb-1 modal-title" id="supplierPaymentModalLabel">Supplier Payment</h5>
                                    <p class="mb-0 small" id="supplierPaymentModalDescription">
                                        Review supplier and purchase details before recording payment.
                                    </p>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                aria-label="Close"></button>
                        </div>
                        <form id="supplierPaymentForm" method="POST" action="">
                            @csrf
                            <div class="p-3 p-md-4 modal-body">
                                <div class="mb-3 row g-3">
                                    <div class="col-lg-5">
                                        <section class="p-3 h-100 supplier-payment-panel">
                                            <div class="gap-2 mb-3 d-flex align-items-center">
                                                <i class="bx bx-user-circle text-primary fs-4" aria-hidden="true"></i>
                                                <h6 class="mb-0 fw-bold">Supplier Information</h6>
                                            </div>
                                            <div class="mb-3">
                                                <div class="supplier-payment-label">Supplier</div>
                                                <div class="supplier-payment-value" id="supplierPaymentSupplierName">
                                                </div>
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-sm-6">
                                                    <div class="supplier-payment-label">Phone</div>
                                                    <div class="supplier-payment-value" id="supplierPaymentSupplierPhone">
                                                    </div>
                                                </div>
                                                <div class="col-sm-6">
                                                    <div class="supplier-payment-label">Email</div>
                                                    <div class="supplier-payment-value text-break"
                                                        id="supplierPaymentSupplierEmail"></div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="supplier-payment-label">Address</div>
                                                    <div class="supplier-payment-value"
                                                        id="supplierPaymentSupplierAddress"></div>
                                                </div>
                                            </div>
                                        </section>
                                    </div>
                                    <div class="col-lg-7">
                                        <section class="p-3 h-100 supplier-payment-panel">
                                            <div class="gap-2 mb-3 d-flex align-items-center">
                                                <i class="bx bx-receipt text-primary fs-4" aria-hidden="true"></i>
                                                <h6 class="mb-0 fw-bold">Purchase Information</h6>
                                            </div>
                                            <div class="mb-3 row g-3">
                                                <div class="col-sm-6">
                                                    <div class="supplier-payment-label">Invoice</div>
                                                    <div class="supplier-payment-value" id="supplierPaymentInvoiceNumber">
                                                    </div>
                                                </div>
                                                <div class="col-sm-6">
                                                    <div class="supplier-payment-label">Purchase Date</div>
                                                    <div class="supplier-payment-value" id="supplierPaymentInvoiceDate">
                                                    </div>
                                                </div>
                                                <div class="col-sm-6">
                                                    <div class="supplier-payment-label">Product</div>
                                                    <div class="supplier-payment-value" id="supplierPaymentProduct"></div>
                                                </div>
                                                <div class="col-sm-6">
                                                    <div class="supplier-payment-label">Quantity</div>
                                                    <div class="supplier-payment-value" id="supplierPaymentQuantity">
                                                    </div>
                                                </div>
                                                <div class="col-sm-6">
                                                    <div class="supplier-payment-label">Unit Purchase Price</div>
                                                    <div class="supplier-payment-value" id="supplierPaymentUnitPrice">
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="row g-2">
                                                <div class="col-md-4">
                                                    <div class="supplier-payment-summary">
                                                        <div class="supplier-payment-label">Purchase Total</div>
                                                        <div class="supplier-payment-amount" id="supplierPaymentTotal">
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <div class="supplier-payment-summary">
                                                        <div class="supplier-payment-label">Already Paid</div>
                                                        <div class="supplier-payment-amount text-success"
                                                            id="supplierPaymentPaid"></div>
                                                    </div>
                                                </div>
                                                <div class="col-md-4">
                                                    <div class="supplier-payment-summary supplier-payment-summary-due">
                                                        <div class="supplier-payment-label">Current Due</div>
                                                        <div class="supplier-payment-amount text-danger"
                                                            id="supplierPaymentDue"></div>
                                                    </div>
                                                </div>
                                            </div>
                                        </section>
                                    </div>
                                </div>

                                <div class="row g-3">
                                    <div class="col-lg-5">
                                        <section class="p-3 h-100 supplier-payment-panel">
                                            <div class="gap-2 mb-2 d-flex align-items-center">
                                                <i class="bx bx-history text-primary fs-4" aria-hidden="true"></i>
                                                <h6 class="mb-0 fw-bold">Payment History</h6>
                                            </div>
                                            <div id="supplierPaymentHistory" class="supplier-payment-history"></div>
                                        </section>
                                    </div>
                                    <div class="col-lg-7">
                                        <section class="p-3 supplier-payment-panel">
                                            <div class="gap-2 mb-3 d-flex align-items-center">
                                                <i class="bx bx-credit-card text-primary fs-4" aria-hidden="true"></i>
                                                <h6 class="mb-0 fw-bold">Payment Details</h6>
                                            </div>
                                            <div class="row g-3">
                                                <div class="col-sm-6">
                                                    <label for="supplierPaymentDate" class="form-label">Payment
                                                        Date</label>
                                                    <input type="date" name="payment_date" id="supplierPaymentDate"
                                                        class="form-control"
                                                        value="{{ old('payment_date', now()->toDateString()) }}"
                                                        max="{{ now()->toDateString() }}" required>
                                                </div>
                                                <div class="col-sm-6">
                                                    <label for="supplierPaymentAmount" class="form-label">Amount
                                                        (৳)</label>
                                                    <input type="number" name="amount" id="supplierPaymentAmount"
                                                        class="form-control" min="0.01" step="0.01"
                                                        value="{{ old('amount') }}" required>
                                                    <div class="form-text">Cannot exceed the current due.</div>
                                                </div>
                                                <div class="col-sm-6">
                                                    {{-- Cash, Bank বা MFS বাছাই করলে controller একই channel-এর debit voucher তৈরি করে। --}}
                                                    <label for="supplierPaymentMethod" class="form-label">Payment
                                                        Method</label>
                                                    <select name="payment_method" id="supplierPaymentMethod"
                                                        class="form-select" required>
                                                        <option value="cash" @selected(old('payment_method', 'cash') === 'cash')>Cash</option>
                                                        <option value="bank" @selected(old('payment_method') === 'bank')>Bank</option>
                                                        <option value="mfs" @selected(old('payment_method') === 'mfs')>MFS</option>
                                                    </select>
                                                </div>
                                                <div class="col-sm-6">
                                                    <label for="supplierPaymentNotes" id="supplierPaymentNotesLabel"
                                                        class="form-label">Notes</label>
                                                    <textarea name="notes" id="supplierPaymentNotes" class="form-control" rows="2" placeholder="Payment note">{{ old('notes') }}</textarea>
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

            {{-- Edit button চাপলে নির্বাচিত ledger-এর তথ্যসহ payment modal-এর মতো সম্পাদনা popup খোলে। --}}
            <div class="modal fade" id="supplierLedgerEditModal" tabindex="-1"
                aria-labelledby="supplierLedgerEditModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                    <div class="modal-content">
                        <div class="modal-header text-white bg-primary">
                            <h5 class="mb-0 modal-title" id="supplierLedgerEditModalLabel">
                                <i class="bx bx-edit-alt me-1"></i>Edit Ledger Entry
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                                aria-label="Close"></button>
                        </div>
                        <form id="supplierLedgerEditForm" method="POST" action="">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="ledger_id" id="supplierLedgerEditId">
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
                                        <label for="supplierLedgerEditInvoice" class="form-label fw-semibold">Invoice No.</label>
                                        <input type="text" name="invoice_id" id="supplierLedgerEditInvoice"
                                            class="form-control" placeholder="INV-001">
                                        @error('invoice_id')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label for="supplierLedgerEditProduct" class="form-label fw-semibold">Product</label>
                                        <select name="product_id" id="supplierLedgerEditProduct" class="form-select">
                                            <option value="">-- Select Product --</option>
                                            @foreach ($products as $product)
                                                <option value="{{ $product->id }}">{{ $product->display_name }}</option>
                                            @endforeach
                                        </select>
                                        @error('product_id')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-md-4">
                                        <label for="supplierLedgerEditQuantity" class="form-label fw-semibold">Quantity</label>
                                        <input type="number" name="quantity" id="supplierLedgerEditQuantity"
                                            class="form-control" min="0" step="any" placeholder="0">
                                        @error('quantity')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-md-4">
                                        <label for="supplierLedgerEditPrice" class="form-label fw-semibold">Unit Price</label>
                                        <input type="number" name="price" id="supplierLedgerEditPrice"
                                            class="form-control" min="0" step="0.01" placeholder="0.00">
                                        @error('price')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-md-4">
                                        <label for="supplierLedgerEditTotal" class="form-label fw-semibold">Total</label>
                                        <input type="number" name="total" id="supplierLedgerEditTotal"
                                            class="form-control" min="0" step="0.01" placeholder="0.00" readonly>
                                        @error('total')
                                            <span class="text-danger">{{ $message }}</span>
                                        @enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label for="supplierLedgerEditPayment" class="form-label fw-semibold">Payment</label>
                                        <input type="number" id="supplierLedgerEditPayment" class="form-control" readonly>
                                        <small class="text-muted">Payment history শুধুমাত্র Payment action দিয়ে পরিবর্তন করা যায়।</small>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="supplierLedgerEditDue" class="form-label fw-semibold">Due</label>
                                        <input type="number" id="supplierLedgerEditDue" class="form-control" readonly>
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
        </div>
    </div>

    <style>
        #myTable th.supplier-ledger-product,
        #myTable td.supplier-ledger-product {
            width: 240px;
            max-width: 300px;
            white-space: normal !important;
            /* overflow-wrap: anywhere; */
            /* word-break: break-word; */
        }

        #supplierPaymentModal .modal-content {
            overflow: hidden;
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 1.25rem 3rem rgba(15, 23, 42, .2);
        }

        #supplierPaymentModal #supplierPaymentForm {
            display: flex;
            flex: 1 1 auto;
            flex-direction: column;
            min-height: 0;
        }

        #supplierPaymentModal .modal-body {
            min-height: 0;
            overflow-y: auto;
        }

        #supplierPaymentModal .modal-footer {
            flex-shrink: 0;
            padding: 1rem 1.5rem;
            background: #f8fafc;
            border-top: 1px solid #edf1f6;
        }

        #supplierPaymentModal .modal-header {
            padding: 1.25rem 1.5rem;
            color: #fff;
            background: linear-gradient(120deg, #0d6efd, #174ea6);
            border: 0;
        }

        #supplierPaymentModal .modal-header .btn-close {
            filter: brightness(0) invert(1);
            opacity: .85;
        }

        #supplierPaymentModal .modal-header .btn-close:hover {
            opacity: 1;
        }

        #supplierPaymentModal .supplier-payment-header-icon {
            display: grid;
            width: 2.75rem;
            height: 2.75rem;
            color: #fff;
            font-size: 1.5rem;
            background: rgba(255, 255, 255, .18);
            border-radius: .85rem;
            place-items: center;
        }

        #supplierPaymentModal .supplier-payment-panel {
            background: #fff;
            border: 1px solid #e8edf4;
            border-radius: .85rem;
        }

        #supplierPaymentModal .supplier-payment-label {
            margin-bottom: .2rem;
            color: #718096;
            font-size: .75rem;
            font-weight: 600;
            letter-spacing: .025em;
            text-transform: uppercase;
        }

        #supplierPaymentModal .supplier-payment-value {
            color: #243247;
            font-size: .9rem;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        #supplierPaymentModal .supplier-payment-summary {
            height: 100%;
            padding: .7rem;
            background: #f5f8fc;
            border: 1px solid #e9eef5;
            border-radius: .7rem;
        }

        #supplierPaymentModal .supplier-payment-summary-due {
            background: #fff7ed;
            border-color: #ffedd5;
        }

        #supplierPaymentModal .supplier-payment-amount {
            color: #243247;
            font-size: 1.05rem;
            font-weight: 700;
        }

        #supplierPaymentModal .supplier-payment-history {
            max-height: 12rem;
            overflow-y: auto;
            color: #58677c;
            font-size: .875rem;
            line-height: 1.6;
            overflow-wrap: anywhere;
            white-space: pre-wrap;
        }

        @media (max-width: 575.98px) {
            #supplierPaymentModal .modal-header {
                padding: 1rem;
            }

            #supplierPaymentModal .modal-footer {
                padding: .85rem 1rem;
            }
        }
    </style>

    {{-- Modal-এ নির্বাচিত Supplier Ledger-এর তথ্য বসিয়ে তার payment route-এ পাঠানো হয়। --}}
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const supplierPaymentModal = document.getElementById('supplierPaymentModal');
            const supplierPaymentForm = document.getElementById('supplierPaymentForm');
            if (!supplierPaymentModal || !supplierPaymentForm) {
                return;
            }

            const paymentMethodInput = supplierPaymentModal.querySelector('#supplierPaymentMethod');
            const paymentNotesInput = supplierPaymentModal.querySelector('#supplierPaymentNotes');
            const paymentNotesLabel = supplierPaymentModal.querySelector('#supplierPaymentNotesLabel');
            const updatePaymentNotesLabel = function() {
                // Bank বাছলে Notes-কে check number হিসেবে চিহ্নিত ও বাধ্যতামূলক করে।
                const isBankPayment = paymentMethodInput.value === 'bank';
                paymentNotesLabel.textContent = isBankPayment ? 'Bank Check Number' : 'Notes';
                paymentNotesInput.placeholder = isBankPayment ? 'Enter bank check number' : 'Payment note';
                paymentNotesInput.required = isBankPayment;
            };
            paymentMethodInput.addEventListener('change', updatePaymentNotesLabel);
            updatePaymentNotesLabel();

            supplierPaymentModal.addEventListener('show.bs.modal', function(event) {
                const trigger = event.relatedTarget;
                if (!(trigger instanceof HTMLElement)) {
                    console.error('Supplier Payment modal was opened without a ledger row button.');
                    event.preventDefault();
                    return;
                }

                const paymentUrl = trigger.dataset.paymentUrl;
                if (!paymentUrl) {
                    console.error('Supplier Payment modal button is missing its payment URL.');
                    event.preventDefault();
                    return;
                }

                supplierPaymentForm.action = paymentUrl;
                supplierPaymentModal.querySelector('#supplierPaymentSupplierName').textContent =
                    trigger.dataset.supplierName || 'N/A';
                supplierPaymentModal.querySelector('#supplierPaymentSupplierEmail').textContent =
                    trigger.dataset.supplierEmail || 'N/A';
                supplierPaymentModal.querySelector('#supplierPaymentSupplierPhone').textContent =
                    trigger.dataset.supplierPhone || 'N/A';
                supplierPaymentModal.querySelector('#supplierPaymentSupplierAddress').textContent =
                    trigger.dataset.supplierAddress || 'N/A';
                supplierPaymentModal.querySelector('#supplierPaymentInvoiceNumber').textContent =
                    trigger.dataset.invoiceNumber || 'N/A';
                supplierPaymentModal.querySelector('#supplierPaymentInvoiceDate').textContent =
                    trigger.dataset.invoiceDate || 'N/A';
                supplierPaymentModal.querySelector('#supplierPaymentProduct').textContent =
                    trigger.dataset.product || 'N/A';
                supplierPaymentModal.querySelector('#supplierPaymentQuantity').textContent =
                    trigger.dataset.quantity || '0';
                supplierPaymentModal.querySelector('#supplierPaymentUnitPrice').textContent =
                    '৳' + (trigger.dataset.unitPrice || '0.00');
                supplierPaymentModal.querySelector('#supplierPaymentTotal').textContent =
                    '৳' + (trigger.dataset.total || '0.00');
                supplierPaymentModal.querySelector('#supplierPaymentPaid').textContent =
                    '৳' + (trigger.dataset.paid || '0.00');
                supplierPaymentModal.querySelector('#supplierPaymentDue').textContent =
                    '৳' + (trigger.dataset.due || '0.00');
                supplierPaymentModal.querySelector('#supplierPaymentHistory').textContent =
                    trigger.dataset.paymentHistory || 'কোনো আগের payment নেই';

                const amountInput = supplierPaymentModal.querySelector('#supplierPaymentAmount');
                amountInput.max = trigger.dataset.due || '0.00';
                amountInput.value = '';
            });
        });
    </script>

    {{-- Modal-এ row-এর তথ্য বসায়; validation error হলে আগের ইনপুটসহ modal আবার খোলে। --}}
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const editModal = document.getElementById('supplierLedgerEditModal');
            const editForm = document.getElementById('supplierLedgerEditForm');
            if (!editModal || !editForm) {
                return;
            }

            const invoiceInput = editForm.querySelector('#supplierLedgerEditInvoice');
            const productInput = editForm.querySelector('#supplierLedgerEditProduct');
            const quantityInput = editForm.querySelector('#supplierLedgerEditQuantity');
            const priceInput = editForm.querySelector('#supplierLedgerEditPrice');
            const totalInput = editForm.querySelector('#supplierLedgerEditTotal');
            const paymentInput = editForm.querySelector('#supplierLedgerEditPayment');
            const dueInput = editForm.querySelector('#supplierLedgerEditDue');
            const ledgerIdInput = editForm.querySelector('#supplierLedgerEditId');

            editModal.addEventListener('show.bs.modal', function(event) {
                const trigger = event.relatedTarget;
                if (!(trigger instanceof HTMLElement)) {
                    console.error('Supplier Ledger Edit modal was opened without a ledger row button.');
                    event.preventDefault();
                    return;
                }

                const updateUrl = trigger.dataset.updateUrl;
                if (!updateUrl) {
                    console.error('Supplier Ledger Edit button is missing its update URL.');
                    event.preventDefault();
                    return;
                }

                editForm.action = updateUrl;
                ledgerIdInput.value = trigger.dataset.ledgerEditId || '';
                invoiceInput.value = trigger.dataset.invoiceId || '';
                productInput.value = trigger.dataset.productId || '';
                quantityInput.value = trigger.dataset.quantity || '';
                priceInput.value = trigger.dataset.price || '';
                totalInput.value = trigger.dataset.total || '0.00';
                paymentInput.value = trigger.dataset.payment || '0.00';
                dueInput.value = trigger.dataset.due || '0.00';
            });

            const updateLedgerTotal = function() {
                const quantity = parseFloat(quantityInput.value) || 0;
                const price = parseFloat(priceInput.value) || 0;
                const total = quantity * price;
                totalInput.value = total.toFixed(2);
                dueInput.value = (total - (parseFloat(paymentInput.value) || 0)).toFixed(2);
            };
            quantityInput.addEventListener('input', updateLedgerTotal);
            priceInput.addEventListener('input', updateLedgerTotal);

            const failedLedgerId = @json(old('ledger_id'));
            if (failedLedgerId) {
                const failedTrigger = Array.from(document.querySelectorAll(
                    '#myTable [data-ledger-edit-id]')).find(function(button) {
                    return button.dataset.ledgerEditId === String(failedLedgerId);
                });
                if (failedTrigger) {
                    failedTrigger.click();
                    invoiceInput.value = @json(old('invoice_id', ''));
                    productInput.value = @json(old('product_id', ''));
                    quantityInput.value = @json(old('quantity', ''));
                    priceInput.value = @json(old('price', ''));
                    totalInput.value = @json(old('total', ''));
                }
            }
        });
    </script>

    {{-- ============== JavaScript for auto-calculation ============== --}}
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const quantityInput = document.getElementById('ledger_quantity');
            const priceInput = document.getElementById('ledger_price');
            const totalInput = document.getElementById('ledger_total');
            const paymentInput = document.getElementById('ledger_payment');
            const dueInput = document.getElementById('ledger_due');

            if (!quantityInput || !priceInput || !totalInput || !paymentInput || !dueInput) {
                return;
            }

            // quantity × price = total হিসাব করবে
            function calculateTotal() {
                const qty = parseFloat(quantityInput.value) || 0;
                const price = parseFloat(priceInput.value) || 0;
                const total = qty * price;
                totalInput.value = total.toFixed(2);
                calculateDue();
            }

            // total - payment = due হিসাব করবে
            function calculateDue() {
                const total = parseFloat(totalInput.value) || 0;
                const payment = parseFloat(paymentInput.value) || 0;
                const due = total - payment;
                dueInput.value = due.toFixed(2);
            }

            quantityInput.addEventListener('input', calculateTotal);
            priceInput.addEventListener('input', calculateTotal);
            paymentInput.addEventListener('input', calculateDue);
        });
    </script>
@endsection
