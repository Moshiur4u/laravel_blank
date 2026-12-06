@extends('dashboard.dashboard')

@section('title', 'CashBook Report') {{-- browser tab-এ নতুন report name দেখায়। --}}

@section('content')
    @php
        // কোনো voucher category-র count ও amount দুটোই শূন্য হলে তার summary আড়াল করে।
        $showEmployeeSummary = $employeeVoucherCount > 0 || abs((float) $employeeTotal) > 0.000001;
        $showDebitSummary = $debitVoucherCount > 0 || abs((float) $debitTotal) > 0.000001;
        $showCreditSummary = $creditVoucherCount > 0 || abs((float) $creditTotal) > 0.000001;
        $showBankSummary = $bankVoucherCount > 0 || abs((float) $cashAtBankTotal) > 0.000001;
        $showMfsSummary = $mfsVoucherCount > 0 || abs((float) $mfsTotal) > 0.000001;
    @endphp
    <div class="page-wrapper">
        <div class="page-content">
            <div class="flex-wrap gap-2 mb-3 d-flex align-items-center justify-content-between no-print">
                <div>
                    <div class="breadcrumb-title pe-3">Reports</div>
                    <h4 class="mt-2 mb-0">CashBook</h4> {{-- page breadcrumb-এ CashBook name দেখায়। --}}
                </div>
                <div class="gap-2 d-flex">
                    <a href="{{ route('dashboardbody') }}" class="btn btn-outline-secondary">
                        <i class="bx bx-arrow-back me-1"></i>Dashboard
                    </a>
                    <a href="{{ route('voucher-report.combined.export', request()->except('page')) }}"
                        class="btn btn-success">
                        <i class="bx bx-spreadsheet me-1"></i>Export Excel
                    </a>
                    <button type="button" class="btn btn-primary" onclick="window.print()">
                        <i class="bx bx-printer me-1"></i>Print Report
                    </button>
                </div>
            </div>

            <div class="mb-4 border-0 shadow-sm card no-print">
                <div class="card-header">
                    <h5 class="mb-0"><i class="bx bx-filter-alt me-1"></i>Filter Report</h5>
                </div>
                <div class="card-body">
                    <form action="{{ route('voucher-report.combined') }}" method="GET" class="row g-3 align-items-end">
                        {{--
                        পুরোনো Daily/Monthly filter code reference হিসেবে রাখা হলো:
                        <div class="col-md-3">
                            <label for="period" class="form-label">Report period</label>
                            <select name="period" id="period" class="form-select">
                                <option value="daily" {{ $period === 'daily' ? 'selected' : '' }}>Daily</option>
                                <option value="monthly" {{ $period === 'monthly' ? 'selected' : '' }}>Monthly</option>
                            </select>
                        </div>
                        <div class="col-md-3" id="daily-date-field">
                            <label for="date" class="form-label">Voucher date</label>
                            <input type="date" name="date" id="date" class="form-control"
                                value="{{ $period === 'daily' ? $startDate : today()->toDateString() }}">
                        </div>
                        <div class="col-md-3" id="monthly-date-field">
                            <label for="month" class="form-label">Voucher month</label>
                            <input type="month" name="month" id="month" class="form-control"
                                value="{{ $selectedMonth }}">
                        </div>
                        --}}
                        <div class="col-md-3">
                            <label for="from_date" class="form-label">From date</label>
                            <input type="date" name="from_date" id="from_date" class="form-control"
                                value="{{ $startDate }}">
                        </div>
                        <div class="col-md-3">
                            <label for="to_date" class="form-label">To date</label>
                            <input type="date" name="to_date" id="to_date" class="form-control"
                                value="{{ $endDate }}">
                        </div>
                        <div class="col-md-3">
                            <label for="voucher" class="form-label">Voucher No. / Invoice No.</label>
                            {{-- Voucher code ছাড়াও invoice number বা reference দিয়ে entry খুঁজে পাওয়া যায়। --}}
                            <input type="text" name="voucher" id="voucher" class="form-control" maxlength="100"
                                value="{{ $voucherSearch }}" placeholder="Search voucher, invoice, or reference">
                        </div>
                        <div class="col-md-3">
                            <label for="created_by" class="form-label">Created by</label>
                            <select name="created_by" id="created_by" class="form-select">
                                <option value="">All users</option>
                                @foreach ($creators as $creator)
                                    <option value="{{ $creator->id }}" @selected((string) $selectedCreator === (string) $creator->id)>
                                        {{ $creator->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="gap-2 col-12 d-flex">
                            <button type="submit" class="btn btn-primary">
                                <i class="bx bx-search me-1"></i>Apply
                            </button>
                            <a href="{{ route('voucher-report.combined') }}" class="btn btn-outline-secondary">Today</a>
                        </div>
                    </form>
                    @if ($errors->any())
                        <div class="mt-3 mb-0 alert alert-danger" role="alert">
                            @foreach ($errors->all() as $message)
                                <div>{{ $message }}</div>
                            @endforeach
                        </div>
                    @endif
                    @if (session('success'))
                        <div class="mt-3 mb-0 alert alert-success" role="status">{{ session('success') }}</div>
                    @endif
                </div>
            </div>

            <div class="border-0 shadow-sm card print-report">
                <div class="p-4 card-body p-md-5">
                    @include('backend.partials.organizationHeader', [
                        'reportTitle' => 'CashBook Report', // print header-এ CashBook name দেখায়।
                        'reportSubtitle' =>
                            'Period: ' .
                            \Illuminate\Support\Carbon::parse($startDate)->format('d M Y') .
                            ' - ' .
                            \Illuminate\Support\Carbon::parse($endDate)->format('d M Y'),
                        'reportGeneratedAt' => now()->format('d M Y, h:i A'),
                    ])
                    <div class="mb-4 row align-items-start d-print-none">
                        <div class="col-7">
                            <h2 class="mb-1 text-secondary fw-bold d-print-none">Daily CashBook</h2> {{-- report content-এ CashBook name দেখায়। --}}
                            <div class="text-muted">
                                Period:
                                <strong>
                                    {{ \Illuminate\Support\Carbon::parse($startDate)->format('d M Y') }}
                                    -
                                    {{ \Illuminate\Support\Carbon::parse($endDate)->format('d M Y') }}
                                </strong>
                            </div>
                        </div>
                        <div class="col-5 text-end d-print-none">
                            <h5 class="mb-1 fw-bold">Report Generated</h5>
                            <div>{{ now()->format('d M Y, h:i A') }}</div>
                            <div class="text-muted">Voucher entries</div>
                        </div>
                    </div>
                    <div class="mb-4 row g-3 print-summary print-summary-cards d-print-none"> {{-- summary card শুধু screen-এ দেখায়। --}}
                        <div class="col-12 col-sm-6 col-xl">
                            <div class="border-0 card bg-light h-100">
                                <div class="card-body">
                                    <div class="mb-2 text-center fw-bold text-secondary">Cash in Hand</div>

                                    <div class="d-flex align-items-center justify-content-between">
                                        <div class="text-center flex-fill">
                                            <div
                                                class="mb-2 fs-5 fw-bold {{ $cashInHandTotal >= 0 ? 'text-success' : 'text-danger' }}">
                                                ৳{{ number_format($cashInHandTotal, 2) }}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        {{-- Bank/MFS-এর voucher count নয়, শুধু credit ও debit সমন্বয়ের পরিমাণ দেখায়। --}}
                        @if ($showBankSummary || $showMfsSummary)
                            <div class="col-12 col-sm-6 col-xl">
                                <div class="border-0 card bg-light h-100">
                                    <div class="card-body">
                                        <div class="mb-2 text-center fw-bold text-secondary">Cash at Bank/MFS</div>
                                        <div class="d-flex align-items-center justify-content-between">
                                            @if ($showBankSummary)
                                                <div class="text-center flex-fill">
                                                    <div class="text-muted">Bank</div>
                                                    <div class="fs-5 fw-bold text-primary">
                                                        ৳{{ number_format($cashAtBankTotal, 2) }}
                                                    </div>
                                                </div>
                                            @endif
                                            @if ($showBankSummary && $showMfsSummary)
                                                <div style="width:4px;height:60px;background:#0d6efd;"></div>
                                            @endif
                                            @if ($showMfsSummary)
                                                <div class="text-center flex-fill">
                                                    <div class="text-muted">MFS</div>
                                                    <div class="fs-5 fw-bold text-success">
                                                        ৳{{ number_format($mfsTotal, 2) }}
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                        @if ($showEmployeeSummary)
                            <div class="col-12 col-sm-6 col-xl">
                                <div class="border-0 card bg-light h-100">
                                    <div class="card-body">
                                        <div class="mb-2 text-center fw-bold text-warning">Employee Payment</div>

                                        <div class="d-flex align-items-center justify-content-between">
                                            {{-- ডান পাশে Employee voucher-এর সংখ্যা দেখায়। --}}
                                            <div class="text-center flex-fill">
                                                <div class="small text-muted">Vouchers</div>
                                                <div class="fs-5 fw-bold">{{ number_format($employeeVoucherCount) }}
                                                </div>
                                            </div>
                                            {{-- সংখ্যা ও payment-এর মাঝে divider দেখায়। --}}
                                            <div style="width:4px;height:60px;background:red;"></div>
                                            {{-- বাম পাশে Employee payment-এর মোট অঙ্ক দেখায়। --}}
                                            <div class="text-center flex-fill">
                                                <div class="text-muted">Payment</div>
                                                <div class="fs-5 fw-bold">৳{{ number_format($employeeTotal, 2) }}</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                        @if ($showDebitSummary)
                            <div class="col-12 col-sm-6 col-xl">
                                <div class="border-0 card bg-light h-100">
                                    <div class="card-body">
                                        <div class="mb-2 text-center fw-bold text-danger">Total Debit</div>

                                        <div class="d-flex align-items-center justify-content-between">
                                            {{-- ডান পাশে Debit voucher-এর সংখ্যা দেখায়। --}}
                                            <div class="text-center flex-fill">
                                                <div class="small text-muted">Vouchers</div>
                                                <div class="fs-5 fw-bold text-danger">
                                                    {{ number_format($debitVoucherCount) }}
                                                </div>
                                            </div>
                                            {{-- সংখ্যা ও debit amount-এর মাঝে divider দেখায়। --}}
                                            <div style="width:4px;height:60px;background:red;"></div>
                                            {{-- বাম পাশে Debit-এর মোট অঙ্ক দেখায়। --}}
                                            <div class="text-center flex-fill">
                                                <div class="text-muted">Amount</div>
                                                <div class="fs-5 fw-bold text-danger">৳{{ number_format($debitTotal, 2) }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                        @if ($showCreditSummary)
                            <div class="col-12 col-sm-6 col-xl">
                                <div class="border-0 card bg-light h-100">
                                    <div class="card-body">
                                        <div class="mb-2 text-center fw-bold text-success">Total Credit</div>

                                        <div class="d-flex align-items-center justify-content-between">
                                            {{-- ডান পাশে Credit voucher-এর সংখ্যা দেখায়। --}}
                                            <div class="text-center flex-fill">
                                                <div class="small text-muted">Vouchers</div>
                                                <div class="fs-5 fw-bold text-success">
                                                    {{ number_format($creditVoucherCount) }}
                                                </div>
                                            </div>
                                            {{-- সংখ্যা ও credit amount-এর মাঝে divider দেখায়। --}}
                                            <div style="width:4px;height:60px;background:green;"></div>
                                            {{-- বাম পাশে Credit-এর মোট অঙ্ক দেখায়। --}}
                                            <div class="text-center flex-fill">
                                                <div class="text-muted">Amount</div>
                                                <div class="fs-5 fw-bold text-success">
                                                    ৳{{ number_format($creditTotal, 2) }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="d-none d-print-block print-summary-text"> {{-- প্রিন্টে combined voucher summary text দেখায়। --}}
                        <p class="mb-1"> {{-- cash in hand আলাদা লাইনে দেখায়। --}}
                            <strong>Cash in Hand:</strong> {{-- cash in hand-এর label দেখায়। --}}
                            ৳{{ number_format($cashInHandTotal, 2) }} {{-- cash balance format করে দেখায়। --}}
                        </p> {{-- cash in hand-এর লাইন শেষ করে। --}}
                        @if ($showBankSummary || $showMfsSummary)
                            @if ($showBankSummary)
                                <p class="mb-1"> {{-- Bank-এ voucher বা অঙ্ক থাকলেই শুধু amount দেখায়। --}}
                                    <strong>Bank:</strong>
                                    Amount ৳{{ number_format($cashAtBankTotal, 2) }}
                                </p>
                            @endif
                            @if ($showMfsSummary)
                                <p class="mb-3"> {{-- MFS-এ voucher বা অঙ্ক থাকলেই শুধু amount দেখায়। --}}
                                    <strong>MFS:</strong>
                                    Amount ৳{{ number_format($mfsTotal, 2) }}
                                </p>
                            @endif
                        @endif
                        @if ($showEmployeeSummary)
                            <p class="mb-1"> {{-- Employee voucher থাকলে count ও payment দেখায়। --}}
                                <strong>Employee Vouchers:</strong>
                                {{ number_format($employeeVoucherCount) }} vouchers,
                                Payment ৳{{ number_format($employeeTotal, 2) }}
                            </p>
                        @endif
                        @if ($showDebitSummary)
                            <p class="mb-1"> {{-- Debit voucher থাকলে count ও amount দেখায়। --}}
                                <strong>Debit Vouchers:</strong>
                                {{ number_format($debitVoucherCount) }} vouchers,
                                Amount ৳{{ number_format($debitTotal, 2) }}
                            </p>
                        @endif
                        @if ($showCreditSummary)
                            <p class="mb-3"> {{-- Credit voucher থাকলে count ও amount দেখায়। --}}
                                <strong>Credit Vouchers:</strong>
                                {{ number_format($creditVoucherCount) }} vouchers,
                                Amount ৳{{ number_format($creditTotal, 2) }}
                            </p>
                        @endif
                    </div> {{-- print summary block শেষ করে। --}}

                    <div class="table-responsive">
                        <table class="table align-middle table-bordered table-striped">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Voucher No.</th>
                                    <th>Type</th>
                                    <th>Head</th>
                                    <th class="text-end">Debit</th>
                                    <th class="text-end">Credit</th>
                                    <th>Employee</th>
                                    <th>Created By</th>
                                    <th>Reference / Description</th>
                                    <th class="no-print">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($vouchers as $voucher)
                                    @php
                                        $isEmployeeVoucher = $voucher->voucher_category === 'employee';
                                        $isReturnVoucher = in_array(
                                            $voucher->voucherable_type,
                                            [\App\Models\ProductReturn::class, \App\Models\PurchaseReturn::class],
                                            true,
                                        );
                                        $editFormId =
                                            'voucher-edit-' . $voucher->voucher_category . '-' . $voucher->voucher_id;
                                    @endphp
                                    <tr data-voucher-row data-voucher-form-id="{{ $editFormId }}">
                                        <td>
                                            @if (!$isReturnVoucher)
                                                @canany(['voucher.edit', 'reports.all_access'])
                                                    <form id="{{ $editFormId }}" method="POST"
                                                        action="{{ route('voucher-report.combined.update', [$voucher->voucher_category, $voucher->voucher_id]) }}"
                                                        class="d-none">
                                                        @csrf
                                                        @method('PUT')
                                                        <input type="hidden" name="from_date" value="{{ $startDate }}">
                                                        <input type="hidden" name="to_date" value="{{ $endDate }}">
                                                        <input type="hidden" name="voucher" value="{{ $voucherSearch }}">
                                                        <input type="hidden" name="created_by"
                                                            value="{{ $selectedCreator }}">
                                                    </form>
                                                @endcanany
                                            @endif
                                            <span data-voucher-display>
                                                {{ \Illuminate\Support\Carbon::parse($voucher->report_date)->format('d M Y') }}
                                            </span>
                                            @if (!$isReturnVoucher)
                                                @canany(['voucher.edit', 'reports.all_access'])
                                                    <input form="{{ $editFormId }}" type="date"
                                                        name="{{ $isEmployeeVoucher ? 'payment_date' : 'voucher_date' }}"
                                                        value="{{ \Illuminate\Support\Carbon::parse($voucher->report_date)->toDateString() }}"
                                                        class="form-control form-control-sm d-none voucher-inline-control"
                                                        data-voucher-control aria-label="Date"
                                                        @if ($isEmployeeVoucher) max="{{ today()->toDateString() }}" @endif
                                                        required>
                                                @endcanany
                                            @endif
                                        </td>
                                        <td class="fw-semibold">
                                            <span data-voucher-display>{{ $voucher->voucher_code ?: '—' }}</span>
                                        </td>
                                        <td>
                                            <span data-voucher-display>
                                                @if ($isEmployeeVoucher)
                                                    Employee
                                                @else
                                                    {{ $voucherTypes[$voucher->voucher_category] ?? $voucher->voucher_category }}
                                                @endif
                                            </span>
                                            @if (!$isEmployeeVoucher && !$isReturnVoucher)
                                                @canany(['voucher.edit', 'reports.all_access'])
                                                    {{-- Type বদলালে amount input সংশ্লিষ্ট Debit/Credit ঘরে সরানো হয়। --}}
                                                    <select form="{{ $editFormId }}" name="voucher_type"
                                                        class="form-select form-select-sm d-none voucher-inline-control"
                                                        data-voucher-control data-voucher-type aria-label="Voucher Type"
                                                        required>
                                                        @foreach ($voucherTypes as $type => $label)
                                                            <option value="{{ $type }}" @selected($voucher->voucher_category === $type)>
                                                                {{ $label }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                @endcanany
                                            @endif
                                        </td>
                                        <td>
                                            <span data-voucher-display>
                                                @if ($isEmployeeVoucher)
                                                    {{ $expenseTypes[$voucher->voucher_head] ?? $voucher->voucher_head }}
                                                @else
                                                    {{ $voucher->voucher_head === 'CashAtBank' ? 'Bank Transaction' : ($voucher->voucher_head === 'MFS' ? 'MFS Transaction' : $voucher->voucher_head) }}
                                                @endif
                                            </span>
                                            @if (!$isReturnVoucher)
                                                @canany(['voucher.edit', 'reports.all_access'])
                                                    @if ($isEmployeeVoucher)
                                                        <select form="{{ $editFormId }}" name="expense_type"
                                                            class="form-select form-select-sm d-none voucher-inline-control"
                                                            data-voucher-control data-voucher-expense-type
                                                            aria-label="Expense Type" required>
                                                            @foreach ($expenseTypes as $type => $label)
                                                                <option value="{{ $type }}"
                                                                    @selected($voucher->voucher_head === $type)>
                                                                    {{ $label }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    @else
                                                        {{-- বর্তমান head-সহ সব voucher head একই ঘরে বাছাই করা যায়। --}}
                                                        <select form="{{ $editFormId }}" name="expense_income_type"
                                                            class="form-select form-select-sm d-none voucher-inline-control"
                                                            data-voucher-control aria-label="Voucher Head" required>
                                                            @foreach ($voucherHeads as $voucherHead)
                                                                <option value="{{ $voucherHead }}"
                                                                    @selected($voucher->voucher_head === $voucherHead)>
                                                                    {{ $voucherHead }}
                                                                </option>
                                                            @endforeach
                                                            @if (!$voucherHeads->contains($voucher->voucher_head))
                                                                <option value="{{ $voucher->voucher_head }}" selected>
                                                                    {{ $voucher->voucher_head }}
                                                                </option>
                                                            @endif
                                                        </select>
                                                    @endif
                                                @endcanany
                                            @endif
                                        </td>
                                        <td class="text-end fw-semibold" data-voucher-amount-cell="debit">
                                            <span data-voucher-display>
                                                @if ($voucher->voucher_category !== 'credit')
                                                    ৳{{ number_format((float) $voucher->amount, 2) }}
                                                @else
                                                    —
                                                @endif
                                            </span>
                                            <div data-voucher-amount-slot="debit">
                                                @if ($voucher->voucher_category !== 'credit' && !$isReturnVoucher)
                                                    @canany(['voucher.edit', 'reports.all_access'])
                                                        <input form="{{ $editFormId }}" type="number" name="amount"
                                                            value="{{ number_format((float) $voucher->amount, 2, '.', '') }}"
                                                            min="0.01" max="9999999999.99" step="0.01"
                                                            class="form-control form-control-sm d-none voucher-inline-control"
                                                            data-voucher-control data-voucher-amount aria-label="Debit amount"
                                                            required>
                                                    @endcanany
                                                @endif
                                            </div>
                                        </td>
                                        <td class="text-end fw-semibold" data-voucher-amount-cell="credit">
                                            <span data-voucher-display>
                                                @if ($voucher->voucher_category === 'credit')
                                                    ৳{{ number_format((float) $voucher->amount, 2) }}
                                                @else
                                                    —
                                                @endif
                                            </span>
                                            <div data-voucher-amount-slot="credit">
                                                @if ($voucher->voucher_category === 'credit' && !$isReturnVoucher)
                                                    @canany(['voucher.edit', 'reports.all_access'])
                                                        <input form="{{ $editFormId }}" type="number" name="amount"
                                                            value="{{ number_format((float) $voucher->amount, 2, '.', '') }}"
                                                            min="0.01" max="9999999999.99" step="0.01"
                                                            class="form-control form-control-sm d-none voucher-inline-control"
                                                            data-voucher-control data-voucher-amount aria-label="Credit amount"
                                                            required>
                                                    @endcanany
                                                @endif
                                            </div>
                                        </td>
                                        <td><span data-voucher-display>{{ $voucher->employee_name ?: '—' }}</span></td>
                                        <td><span data-voucher-display>{{ $voucher->created_by_name }}</span></td>
                                        <td>
                                            <span data-voucher-display>
                                                {{ $voucher->reference ?: $voucher->description ?: '—' }}
                                            </span>
                                            @if (!$isReturnVoucher)
                                                @canany(['voucher.edit', 'reports.all_access'])
                                                    <input form="{{ $editFormId }}" type="text" name="reference"
                                                        maxlength="100" value="{{ $voucher->reference }}"
                                                        class="mb-1 form-control form-control-sm d-none voucher-inline-control"
                                                        data-voucher-control aria-label="Reference">
                                                    @if ($isEmployeeVoucher)
                                                        <textarea form="{{ $editFormId }}" name="notes" maxlength="2000" rows="2"
                                                            class="form-control form-control-sm d-none voucher-inline-control" data-voucher-control data-voucher-notes
                                                            aria-label="Notes">{{ $voucher->description }}</textarea>
                                                    @else
                                                        <textarea form="{{ $editFormId }}" name="description" maxlength="2000" rows="2"
                                                            class="form-control form-control-sm d-none voucher-inline-control" data-voucher-control aria-label="Description">{{ $voucher->description }}</textarea>
                                                    @endif
                                                @endcanany
                                            @endif
                                        </td>
                                        <td class="no-print">
                                            @if ($isReturnVoucher)
                                                <span class="text-muted small">Managed by return</span>
                                            @else
                                                <div class="flex-wrap gap-1 d-flex align-items-start">
                                                    @canany(['voucher.edit', 'reports.all_access'])
                                                        {{-- Edit চালু করলে একই row-এর data cell-এ input দেখা যায়। --}}
                                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                            data-voucher-edit>Edit</button>
                                                        <div class="gap-1 d-none d-flex voucher-inline-actions"
                                                            data-voucher-actions>
                                                            <button type="submit" form="{{ $editFormId }}"
                                                                class="btn btn-sm btn-primary">Save</button>
                                                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                                                data-voucher-cancel>Cancel</button>
                                                        </div>
                                                    @endcanany
                                                    @canany(['voucher.delete', 'reports.all_access'])
                                                        {{-- কিস্তির voucher মুছলে শুধু সেই কিস্তির due ফেরে; initial sale voucher মুছলে invoice void হয়। --}}
                                                        <form method="POST"
                                                            action="{{ route('voucher-report.combined.destroy', [$voucher->voucher_category, $voucher->voucher_id]) }}"
                                                            class="m-0" data-swal-delete
                                                            data-delete-message="Delete this voucher? A customer installment will be reversed and its amount returned to due. An initial sale voucher linked to an invoice will void that invoice and restore its stock and payments.">
                                                            @csrf
                                                            @method('DELETE')
                                                            <input type="hidden" name="from_date"
                                                                value="{{ $startDate }}">
                                                            <input type="hidden" name="to_date"
                                                                value="{{ $endDate }}">
                                                            <input type="hidden" name="voucher"
                                                                value="{{ $voucherSearch }}">
                                                            <input type="hidden" name="created_by"
                                                                value="{{ $selectedCreator }}">
                                                            <button type="submit"
                                                                class="btn btn-sm btn-outline-danger">Delete</button>
                                                        </form>
                                                    @else
                                                        <button type="button" class="btn btn-sm btn-outline-danger"
                                                            data-voucher-delete-denied
                                                            data-delete-message="Delete this voucher? A customer installment will be reversed and its amount returned to due. An initial sale voucher linked to an invoice will void that invoice and restore its stock and payments.">
                                                            Delete
                                                        </button>
                                                    @endcanany
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="py-4 text-center text-muted">No vouchers found for this
                                            period.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    {{ $vouchers->links('pagination::bootstrap-5') }}
                    <div class="d-none d-print-block print-pagination-info"> {{-- প্রিন্টে voucher pagination-এর entry count দেখায়। --}}
                        Showing {{ $vouchers->firstItem() ?? 0 }} to {{ $vouchers->lastItem() ?? 0 }} of
                        {{ number_format($vouchers->total()) }} entries {{-- voucher-এর বর্তমান range ও মোট সংখ্যা দেখায়। --}}
                    </div> {{-- voucher entry count block শেষ করে। --}}
                </div>
            </div>
        </div>
    </div>

    <style>
        @media print {

            header,
            .topbar,
            .sidebar-wrapper,
            .page-footer,
            .footer,
            .no-print,
            .pagination {
                display: none !important;
            }

            .page-wrapper,
            .page-content {
                margin: 0 !important;
                padding: 0 !important;
            }

            .card,
            .print-report {
                border: 0 !important;
                box-shadow: none !important;
            }

            .print-report .card-body {
                padding: 0 !important;
            }

            .print-report,
            .print-report .card-body,
            .print-report .table-responsive {
                overflow: visible !important;
            }

            .print-report table {
                width: 100% !important;
                table-layout: fixed;
            }

            .print-report th,
            .print-report td {
                padding: 0.3rem !important;
                font-size: 9pt;
                overflow-wrap: anywhere;
                white-space: normal !important;
            }

            .print-report thead {
                display: table-header-group;
            }

            .print-report tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            .voucher-inline-control,
            .voucher-inline-actions {
                display: none !important;
            }

            [data-voucher-display] {
                display: inline !important;
            }

            .print-summary {
                display: flex !important;
                flex-wrap: nowrap !important;
                margin-bottom: 1rem !important;
                break-inside: avoid;
            }

            .print-summary .summary-card {
                display: block !important;
                flex: 0 0 25% !important;
                max-width: 25% !important;
                visibility: visible !important;
            }

            .print-summary .card {
                display: block !important;
                min-height: 0 !important;
                border: 1px solid #dee2e6 !important;
                background-color: #f8f9fa !important;
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }

            .print-summary .card-body {
                display: block !important;
                padding: 0.75rem !important;
            }
        }
    </style>

    @include('backend.partials.reportPrintStyles') {{-- সব report-এর একই portrait print layout প্রয়োগ করে। --}}
@endsection

@section('scripts')
    <script>
        function moveVoucherAmountInput(row) {
            const amountInput = row.querySelector('[data-voucher-amount]');
            const voucherType = row.querySelector('[data-voucher-type]');
            if (!amountInput) {
                return;
            }

            const amountColumn = voucherType ? voucherType.value : 'debit';
            const target = row.querySelector('[data-voucher-amount-slot="' + amountColumn + '"]');
            if (target) {
                target.appendChild(amountInput);
            }
        }

        function setVoucherRowEditing(row, editing) {
            const form = document.getElementById(row.dataset.voucherFormId);
            if (!form) {
                console.error('The inline voucher edit form is unavailable.');
                return;
            }

            if (!editing) {
                form.reset();
            }

            row.querySelectorAll('[data-voucher-display]').forEach(function(element) {
                element.classList.toggle('d-none', editing);
            });
            row.querySelectorAll('[data-voucher-control]').forEach(function(element) {
                element.classList.toggle('d-none', !editing);
            });

            const editButton = row.querySelector('[data-voucher-edit]');
            const editActions = row.querySelector('[data-voucher-actions]');
            if (editButton) {
                editButton.classList.toggle('d-none', editing);
            }
            if (editActions) {
                editActions.classList.toggle('d-none', !editing);
            }

            const expenseType = row.querySelector('[data-voucher-expense-type]');
            const notes = row.querySelector('[data-voucher-notes]');
            if (expenseType && notes) {
                notes.required = expenseType.value === 'other';
            }

            moveVoucherAmountInput(row);
        }

        document.addEventListener('change', function(event) {
            if (!(event.target instanceof Element)) {
                return;
            }

            const row = event.target.closest('[data-voucher-row]');
            if (!row) {
                return;
            }

            if (event.target.matches('[data-voucher-type]')) {
                moveVoucherAmountInput(row);
            }

            if (event.target.matches('[data-voucher-expense-type]')) {
                const notes = row.querySelector('[data-voucher-notes]');
                if (notes) {
                    notes.required = event.target.value === 'other';
                }
            }
        });

        document.addEventListener('click', function(event) {
            if (!(event.target instanceof Element)) {
                return;
            }

            const editButton = event.target.closest('[data-voucher-edit]');
            if (editButton) {
                const row = editButton.closest('[data-voucher-row]');
                if (row) {
                    setVoucherRowEditing(row, true);
                }
                return;
            }

            const cancelButton = event.target.closest('[data-voucher-cancel]');
            if (cancelButton) {
                const row = cancelButton.closest('[data-voucher-row]');
                if (row) {
                    setVoucherRowEditing(row, false);
                }
                return;
            }

            const deleteControl = event.target.closest('[data-voucher-delete-denied]');
            if (!deleteControl) {
                return;
            }

            if (typeof window.Swal?.fire !== 'function') {
                console.error('SweetAlert2 is unavailable; voucher deletion remains blocked.');
                window.alert('You do not have permission to delete this voucher.');
                return;
            }

            window.Swal.fire({
                title: 'Do you want to delete?',
                text: deleteControl.dataset.deleteMessage,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes',
                cancelButtonText: 'No',
                reverseButtons: true,
                focusCancel: true,
            }).catch(function(error) {
                console.error('Unable to display the delete confirmation.', error);
                window.alert('Delete confirmation failed. Please reload the page and try again.');
            });
        });

        @if (session('warning'))
            if (typeof window.Swal?.fire === 'function') {
                window.Swal.fire({
                    title: 'Voucher not deleted',
                    text: @json(session('warning')),
                    icon: 'warning',
                });
            } else {
                console.error('SweetAlert2 is unavailable; voucher deletion was blocked.');
                window.alert(@json(session('warning')));
            }
        @endif
    </script>
@endsection
