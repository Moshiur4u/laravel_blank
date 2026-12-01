# Customer Ledger Receive Payment — বাংলা ব্যাখ্যা

Customer Ledger-এর sale row-তে `Receive Payment` চাপলে modal-এ নির্বাচিত customer, invoice, product, মোট বিক্রি, আগের আদায়, বর্তমান due ও payment history দেখা যায়। Payment method হিসেবে Cash, Bank বা MFS বেছে নেওয়া যায়। Bank হলে Notes field-এ check number দিতে হয় এবং তৈরি voucher CashBook-এর Bank card-এ যোগ হয়।

## Controller (Code and Explanation)

`CustomerController::ledgerPaymentStore` এখন payment method যাচাই করে। Bank receipt-এর জন্য Notes-এ check number বাধ্যতামূলক; transaction-এর মধ্যে receipt এবং channel অনুযায়ী Credit voucher তৈরি হয়:

```php
$validated = $request->validate([
    'payment_date' => 'required|date|before_or_equal:today',
    'amount' => 'required|numeric|min:0.01',
    'payment_method' => 'required|in:cash,bank,mfs',
    'received_by' => 'nullable|exists:users,id',
    'notes' => 'nullable|required_if:payment_method,bank|string',
]);

CustomerLedgerPayment::create([
    'customer_ledger_id' => $ledger->id,
    'payment_date' => $validated['payment_date'],
    'amount' => $amountCents / 100,
    'payment_method' => $validated['payment_method'],
    'received_by' => $validated['received_by'] ?? null,
    'notes' => $validated['notes'] ?? null,
]);

VoucherEntry::createWithCode([
    'voucher_type' => 'credit',
    'expense_income_type' => VoucherEntry::salesPaymentHead($validated['payment_method']),
    'voucher_date' => $validated['payment_date'],
    'amount' => number_format($amountCents / 100, 2, '.', ''),
    'reference' => $ledger->invoice_no,
    'description' => 'Payment received from customer '.$customer->name,
    'created_by' => $creator?->id,
    'created_by_name' => $creator?->name ?? 'System',
    'voucherable_type' => CustomerLedger::class,
    'voucherable_id' => $ledger->id,
]);
```

`salesPaymentHead` Cash-কে `Cash`, Bank-কে `Bank Transaction`, এবং MFS-কে `MFS Transaction` voucher head-এ রূপান্তর করে। Existing overpayment guard ও balance update একই transaction-এ থাকে। Payment edit-এ আগের Bank check number ফাঁকা করে দেওয়া আটকানো হয়।

```php
if ($payment->payment_method === 'bank' && blank($validated['notes'] ?? null)) {
    throw ValidationException::withMessages([
        'notes' => 'A bank check number is required for this payment.',
    ]);
}
```

`CombinedVoucherReportController` voucher head ও পুরোনো receipt history-র method ব্যবহার করে summary card-এ Bank/MFS/Cash আলাদা করে। Bank voucher `bank`, MFS voucher `mfs`, এবং Cash voucher `cash` হিসেবে গণনা হয়; পুরোনো method-হীন receipt-এর জন্য আগের MFS fallback থাকে।

```php
->selectRaw(
    "CASE " .
    "WHEN voucher_entries.expense_income_type IN ('CashAtBank', 'Bank Transaction') THEN 'bank' " .
    "WHEN voucher_entries.expense_income_type IN ('MFS', 'MFS Transaction') THEN 'mfs' " .
    "WHEN voucher_entries.expense_income_type = 'Cash' THEN 'cash' " .
    "WHEN EXISTS (SELECT 1 FROM customer_ledger_payments AS child_payments " .
    "WHERE child_payments.customer_ledger_id = voucher_customer_ledgers.id " .
    "AND child_payments.payment_date = voucher_entries.voucher_date " .
    "AND child_payments.amount = voucher_entries.amount) THEN COALESCE((SELECT child_payments.payment_method " .
    "FROM customer_ledger_payments AS child_payments " .
    "WHERE child_payments.customer_ledger_id = voucher_customer_ledgers.id " .
    "AND child_payments.payment_date = voucher_entries.voucher_date " .
    "AND child_payments.amount = voucher_entries.amount " .
    "ORDER BY child_payments.id LIMIT 1), 'mfs') " .
    "ELSE COALESCE(voucher_customer_ledgers.payment_method, voucher_sale_invoices.payment_method) " .
    "END as payment_method"
);
```

## Migration (Code and Explanation)

`customer_ledger_payments`-এ প্রতিটি receipt-এর মাধ্যম সংরক্ষণে নতুন nullable column যোগ করা হয়েছে। Nullable রাখায় migration চালানোর সময় পুরোনো receipt history-র জন্য কোনো ভুয়া method বসাতে হয় না:

```php
Schema::table('customer_ledger_payments', function (Blueprint $table) {
    $table->string('payment_method', 20)->nullable()->after('amount');
});
```

Rollback-এ শুধু `payment_method` column বাদ যায়; existing history table অক্ষত থাকে।

```php
Schema::table('customer_ledger_payments', function (Blueprint $table) {
    $table->dropColumn('payment_method');
});
```

Local database-এ নতুন column যোগ করতে এই migration চালাতে হবে:

```shell
php artisan migrate --path=database/migrations/2026_12_01_000002_add_payment_method_to_customer_ledger_payments_table.php
```

## Route (Code and Explanation)

Route অপরিবর্তিত। নির্বাচিত sale ledger-এর ID দিয়ে আগের payment route-এ POST হয়.

```php
Route::post('/customer/ledger/{id}/payments', [CustomerController::class, 'ledgerPaymentStore'])
    ->middleware('permission:Customer.ledger.payment')
    ->name('customer.ledger.payments.store');
```

## Model (Code and Explanation)

`CustomerLedgerPayment` model-এ নতুন field mass assignment-এর জন্য অনুমোদিত হয়েছে। আগের date ও amount cast অপরিবর্তিত:

```php
protected $fillable = [
    'customer_ledger_id',
    'payment_date',
    'amount',
    'payment_method',
    'received_by',
    'notes',
];
```

Customer ledger controller আগের মতোই payment/receiver relation eager-load করে। Voucher reverse করে restore করার সময় payment method snapshot-ও ফিরিয়ে আনা হয়।

```php
// Voucher reversal snapshot-এ method রাখা হয় এবং restore-এ পুনরায় বসানো হয়।
$paymentSnapshot = $payment ? [
    'payment_method' => $payment->payment_method,
] : null;

CustomerLedgerPayment::create([
    'payment_method' => $payment['payment_method'] ?? null,
]);
```

## Blade Template (Code and Explanation)

ফাইল: `resources/views/backend/customer/customerLedger.blade.php`

প্রতিটি sale row-এর জন্য আগে product summary এবং payment history তৈরি করা হয়। Sale item না থাকলে ledger-এর product name দেখানো হয়:

```blade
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
```

এই অংশে পণ্যের নাম/পরিমাণ এবং পূর্বের প্রতিটি আদায়ের তারিখ, টাকা, receiver ও note একত্র করা হয়, যাতে popup-এ invoice-এর প্রাসঙ্গিক তথ্য দেখা যায়।

Button কেবল due থাকা sale row-তে দেখা যায়। এর `data-*` attribute-এ row-এর তথ্য রাখা হয়; `data-payment-url` নিশ্চিত করে payment সঠিক ledger entry-তে জমা হবে:

```blade
@if ($ledger->entry_type === 'sale' && (float) $ledger->due_amount > 0)
    @can('Customer.ledger.payment')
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
            <i class="bx bx-money me-1" aria-hidden="true"></i>Receive Payment
        </button>
    @endcan
@endif
```

নিচে একটিমাত্র reusable Bootstrap modal আছে। নির্বাচিত row-এর তথ্য দেখানোর পর একই modal-এ payment date, amount, Cash/Bank/MFS method, receiver ও notes নেওয়া হয়:

```blade
<div class="modal fade" id="receivePaymentModal" tabindex="-1"
    aria-labelledby="receivePaymentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="receivePaymentModalLabel">Receive Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <form id="receivePaymentForm" method="POST" action="">
                @csrf
                <div class="modal-body">
                    <div class="mb-3 row g-3">
                        <div class="col-md-6"><strong>Customer:</strong> <span id="receivePaymentCustomerName"></span></div>
                        <div class="col-md-6"><strong>Customer Code:</strong> <span id="receivePaymentCustomerCode"></span></div>
                        <div class="col-md-6"><strong>Phone:</strong> <span id="receivePaymentCustomerPhone"></span></div>
                        <div class="col-md-6"><strong>Email:</strong> <span id="receivePaymentCustomerEmail"></span></div>
                        <div class="col-12"><strong>Address:</strong> <span id="receivePaymentCustomerAddress"></span></div>
                        <div class="col-md-6"><strong>Invoice:</strong> <span id="receivePaymentInvoiceNumber"></span></div>
                        <div class="col-md-6"><strong>Invoice Date:</strong> <span id="receivePaymentInvoiceDate"></span></div>
                        <div class="col-12"><strong>Product(s):</strong> <span id="receivePaymentProducts"></span></div>
                    </div>

                    <div class="p-3 mb-3 border rounded bg-light">
                        <div class="row g-2">
                            <div class="col-md-4"><strong>Total:</strong> <span id="receivePaymentTotal"></span></div>
                            <div class="col-md-4"><strong>Already Received:</strong> <span id="receivePaymentReceived"></span></div>
                            <div class="col-md-4"><strong>Current Due:</strong> <span id="receivePaymentDue"></span></div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <strong>Payment History:</strong>
                        <div id="receivePaymentHistory" class="mt-1 text-muted"></div>
                    </div>

                    <hr>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="receivePaymentDate" class="form-label">Payment Date</label>
                            <input type="date" name="payment_date" id="receivePaymentDate"
                                class="form-control" value="{{ today()->toDateString() }}"
                                max="{{ today()->toDateString() }}" required>
                        </div>
                        <div class="col-md-6">
                            <label for="receivePaymentAmount" class="form-label">Amount (৳)</label>
                            <input type="number" name="amount" id="receivePaymentAmount"
                                class="form-control" min="0.01" step="0.01" required>
                            <div class="form-text">The amount cannot be greater than the current due.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="receivePaymentMethod" class="form-label">Amount Receive Method</label>
                            <select name="payment_method" id="receivePaymentMethod" class="form-select" required>
                                <option value="cash">Cash</option>
                                <option value="bank">Bank</option>
                                <option value="mfs">MFS</option>
                            </select>
                        </div>
                        <div class="col-md-6">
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
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bx bx-save me-1" aria-hidden="true"></i>Save Payment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
```

`show.bs.modal` event-এ button থেকে তথ্য পড়ে modal-এ বসানো হয়। Bank বাছলে Notes label ও placeholder Bank Check Number হয়, এবং field required হয়; modal প্রতিবার খোলার সময় method Cash-এ reset হয়। অনুপস্থিত trigger বা payment URL পেলে modal খোলা বন্ধ হয়; ফলে ভুল/পুরনো form action-এ payment জমা পড়ে না। `textContent` ব্যবহারে data-কে HTML হিসেবে render করা হয় না, আর amount-এর `max` নির্বাচিত row-এর due অনুযায়ী নির্ধারিত হয়:

```javascript
document.addEventListener('DOMContentLoaded', function() {
    const receivePaymentModal = document.getElementById('receivePaymentModal');
    const receivePaymentForm = document.getElementById('receivePaymentForm');
    if (receivePaymentModal && receivePaymentForm) {
        const paymentMethodInput = receivePaymentModal.querySelector('#receivePaymentMethod');
        const paymentNotesInput = receivePaymentModal.querySelector('#receivePaymentNotes');
        const paymentNotesLabel = receivePaymentModal.querySelector('#receivePaymentNotesLabel');
        const updatePaymentNotesLabel = function() {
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
            receivePaymentModal.querySelector('#receivePaymentCustomerName').textContent = trigger.dataset.customerName || 'N/A';
            receivePaymentModal.querySelector('#receivePaymentCustomerCode').textContent = trigger.dataset.customerCode || 'N/A';
            receivePaymentModal.querySelector('#receivePaymentCustomerPhone').textContent = trigger.dataset.customerPhone || 'N/A';
            receivePaymentModal.querySelector('#receivePaymentCustomerEmail').textContent = trigger.dataset.customerEmail || 'N/A';
            receivePaymentModal.querySelector('#receivePaymentCustomerAddress').textContent = trigger.dataset.customerAddress || 'N/A';
            receivePaymentModal.querySelector('#receivePaymentInvoiceNumber').textContent = trigger.dataset.invoiceNumber || 'N/A';
            receivePaymentModal.querySelector('#receivePaymentInvoiceDate').textContent = trigger.dataset.invoiceDate || 'N/A';
            receivePaymentModal.querySelector('#receivePaymentProducts').textContent = trigger.dataset.products || 'N/A';
            receivePaymentModal.querySelector('#receivePaymentTotal').textContent = '৳' + (trigger.dataset.total || '0.00');
            receivePaymentModal.querySelector('#receivePaymentReceived').textContent = '৳' + (trigger.dataset.received || '0.00');
            receivePaymentModal.querySelector('#receivePaymentDue').textContent = '৳' + (trigger.dataset.due || '0.00');
            receivePaymentModal.querySelector('#receivePaymentHistory').textContent =
                trigger.dataset.paymentHistory || 'কোনো আগের payment নেই';

            const amountInput = receivePaymentModal.querySelector('#receivePaymentAmount');
            amountInput.max = trigger.dataset.due || '0.00';
            amountInput.value = '';
            paymentMethodInput.value = 'cash';
            updatePaymentNotesLabel();
            receivePaymentModal.querySelector('#receivePaymentReceiver').value = '';
            paymentNotesInput.value = '';
        });
    }
});
```

Print view `resources/views/backend/customer/customerLedgerInvoice.blade.php`-এর payment history table-এ Payment Method এবং Notes / Bank Check Number-ও দেখানো হয়।

```blade
<th>Payment Method</th>
<th>Notes / Bank Check Number</th>
<td>{{ $payment->payment_method === 'mfs' ? 'MFS' : ucfirst($payment->payment_method ?? 'N/A') }}</td>
<td>{{ $payment->notes ?? '—' }}</td>
```

Feature test-এ modal method options, Bank check number validation, channel-specific voucher head, invoice print details এবং Bank/MFS card totals যাচাই করা হয়েছে:

```php
$this->actingAs($user)->post(route('customer.ledger.payments.store', $ledger->id), [
    'payment_date' => today()->toDateString(),
    'amount' => 20,
    'payment_method' => 'bank',
])->assertSessionHasErrors('notes');

$this->actingAs($user)->get(route('customer.ledger', $customer->id))
    ->assertOk()
    ->assertSee('data-bs-target="#receivePaymentModal"', false)
    ->assertSee('data-payment-url="'.route('customer.ledger.payments.store', $ledger->id).'"', false)
    ->assertSee('data-due="45.00"', false)
    ->assertSee('receivePaymentModalLabel')
    ->assertSee('Amount Receive Method')
    ->assertSee('value="cash"', false)
    ->assertSee('value="bank"', false)
    ->assertSee('value="mfs"', false)
    ->assertSee('Ledger Test Customer')
    ->assertSee('Test Product')
    ->assertSee('Payment History')
    ->assertSee('Current Due');

$this->actingAs($user)
    ->get(route('voucher-report.combined', [
        'from_date' => today()->toDateString(),
        'to_date' => today()->toDateString(),
    ]))
    ->assertOk()
    ->assertViewHas('bankVoucherCount', 1)
    ->assertViewHas('cashAtBankTotal', 20.0)
    ->assertViewHas('mfsVoucherCount', 1)
    ->assertViewHas('mfsTotal', 30.0);
```

## Supplier Ledger Payment Modal — বাংলা ব্যাখ্যা

Supplier Ledger-এর `Payment` action এখন Customer Ledger-এর মতো responsive modal খোলে। এতে নির্বাচিত supplier, purchase invoice, product, quantity, unit price, total, paid amount, due এবং payment history দেখা যায়। Payment Date ও Amount একই modal থেকে জমা হয়। Purchase Return থাকলে আগের নিয়ম অনুযায়ী payment action দেখা যায় না।
এখন Cash, Bank ও MFS payment method-ও নির্বাচন করা যায়; Bank হলে Check Number বাধ্যতামূলক এবং voucher CashBook-এর উপযুক্ত channel-এ তৈরি হয়।

### Controller (Code and Explanation)

`SupplierledgerController::index` এবং `edit`-এ payment creator-কে eager-load করা হয়েছে। ফলে modal-এর payment history-তে ব্যবহারকারীর নাম দেখানো যায়, এবং প্রতিটি receipt-এর জন্য আলাদা database query লাগে না:

```php
// Supplier Ledger index view-এর জন্য payment history-তে creator-ও আগে থেকেই load করা হয়।
$ledgers = Supplierledger::with(['product', 'payments.createdBy', 'purchaseReturns'])
    ->where('supplier_id', $supplier_id)
    ->latest()
    ->get();

// Edit view-তেও receipt history-র creator নাম দেখাতে eager loading করা হয়।
$ledgers = Supplierledger::with(['product', 'payments.createdBy', 'purchaseReturns'])
    ->where('supplier_id', $ledger->supplier_id)
    ->latest()
    ->get();
```

`storePayment` method payment method যাচাই করে, Bank-এর ক্ষেত্রে check number বাধ্যতামূলক করে, payment record-এ method ও notes রাখে এবং একই channel-এর debit voucher তৈরি করে। Voucher-এর `expense_income_type`-এ `Cash`, `Bank Transaction` বা `MFS Transaction` লেখা হয়, যাতে CashBook-এর channel summary সঠিক থাকে:

```php
$validated = $request->validate([
    'payment_date' => 'required|date|before_or_equal:today',
    'amount' => 'required|numeric|min:0.01',
    'payment_method' => 'required|in:cash,bank,mfs',
    'notes' => 'nullable|required_if:payment_method,bank|string',
]);

SupplierLedgerPayment::create([
    'supplierledger_id' => $ledger->id,
    'payment_date' => $validated['payment_date'],
    'amount' => number_format($amountInCents / 100, 2, '.', ''),
    'payment_method' => $validated['payment_method'],
    'notes' => $validated['notes'] ?? null,
    'created_by' => $creator?->id,
]);

VoucherEntry::createWithCode([
    'voucher_type' => 'debit',
    'expense_income_type' => VoucherEntry::salesPaymentHead($validated['payment_method']),
    'voucher_date' => $validated['payment_date'],
    'amount' => number_format($amountInCents / 100, 2, '.', ''),
    'reference' => $ledger->invoice_id,
    'description' => 'Payment to supplier '.$supplier->name,
    'created_by' => $creator?->id,
    'created_by_name' => $creator?->name ?? 'System',
    'voucherable_type' => Supplierledger::class,
    'voucherable_id' => $ledger->id,
]);
```

Receipt edit-এ payment method অপরিবর্তিত থাকে, কিন্তু notes সংরক্ষণ করা যায়। আগে থেকে Bank হিসেবে রাখা receipt edit করলেও check number ফাঁকা রাখা যাবে না।

Supplier invoice Controller থেকে organization record-ও view-তে পাঠানো হয়; shared partial-টি print-only হওয়ায় invoice Blade-এ সরাসরি দৃশ্যমান header render করা হয়েছে:

```php
$organization = Organization::query()->find(1); // প্রতিষ্ঠানের তথ্য invoice view-তে পাঠানোর জন্য আনে।

return view('backend.Supplier.supplierInvoice', compact(
    'ledger',
    'invoiceNumber',
    'organization'
));
```

`SupplierPaymentVoucherTest`-এ organization fixture তৈরি করে supplier invoice response-এ নাম, ঠিকানা, ফোন ও email দেখা যায় কিনা যাচাই করা হয়:

```php
Organization::create([
    'name' => 'Supplier Invoice Organization',
    'address' => 'Supplier invoice test address',
    'phone' => '01700000002',
    'email' => 'supplier-invoice@example.test',
]); // invoice header-এর organization তথ্যের test fixture।

$response
    ->assertSee('Supplier Invoice Organization')
    ->assertSee('Supplier invoice test address')
    ->assertSee('01700000002')
    ->assertSee('supplier-invoice@example.test');
```

Combined Voucher Report-এ supplier installment voucher সাময়িকভাবে reverse করে পরে restore করলেও method, check number ও note যেন না হারায়, তাই reversal snapshot-এ সেগুলো রাখা হয়:

```php
$paymentSnapshot = $payment ? [
    'payment_date' => $payment->payment_date->toDateString(),
    'amount' => (string) $payment->amount,
    'created_by' => $payment->created_by,
    'payment_method' => $payment->payment_method,
    'notes' => $payment->notes,
] : null;

SupplierLedgerPayment::create([
    'supplierledger_id' => $ledger->id,
    'payment_date' => $date,
    'amount' => number_format($amountCents / 100, 2, '.', ''),
    'payment_method' => $payment['payment_method'] ?? null,
    'notes' => $payment['notes'] ?? null,
    'created_by' => $creatorId,
]);
```

### Migration (Code and Explanation)

ফাইল: `database/migrations/2026_12_02_000001_add_payment_details_to_supplier_ledger_payments_table.php`

`supplier_ledger_payments`-এ `payment_method` ও `notes` nullable column যোগ হয়েছে, যাতে আগের payment history অক্ষত থাকে এবং নতুন receipt-এ channel/check number সংরক্ষণ করা যায়।

```php
public function up(): void
{
    Schema::table('supplier_ledger_payments', function (Blueprint $table) {
        $table->string('payment_method', 20)->nullable()->after('amount');
        $table->text('notes')->nullable()->after('payment_method');
    });
}

public function down(): void
{
    Schema::table('supplier_ledger_payments', function (Blueprint $table) {
        $table->dropColumn(['payment_method', 'notes']);
    });
}
```

### Route (Code and Explanation)

কোনো Route পরিবর্তন করা হয়নি। Modal নির্বাচিত ledger-এর ID-সহ আগের payment store route-এ POST করে:

```php
Route::post('/supplier/ledger/{id}/payments', [SupplierledgerController::class, 'storePayment'])
    ->middleware('permission:Supplier.ledger.payment')
    ->name('supplier.ledger.payments.store');
```

### Model (Code and Explanation)

ফাইল: `app/Models/SupplierLedgerPayment.php`

`SupplierLedgerPayment`-এর `$fillable` list-এ payment method ও notes যোগ হয়েছে, যাতে controller validated value-গুলো নিরাপদে model দিয়ে সংরক্ষণ করতে পারে:

```php
protected $fillable = [
    'supplierledger_id',
    'payment_date',
    'amount',
    'payment_method',
    'notes',
    'created_by',
];
```

### Blade Template (Code and Explanation)

ফাইল: `resources/views/backend/Supplier/supplierledger.blade.php`

Supplier Ledger-এর Product cell-এ নির্দিষ্ট সর্বোচ্চ width এবং `white-space: normal` দেওয়া হয়েছে, যাতে লম্বা product name পাশের column-এ ছড়িয়ে না পড়ে। `overflow-wrap: anywhere` দীর্ঘ, space-বিহীন নামও ভাঙতে দেয়:

```blade
<th class="supplier-ledger-product">Product</th>
<td class="supplier-ledger-product">
    {{-- দীর্ঘ product name-কে একই লাইনে আটকে না রেখে পরের লাইনে ভাঙে। --}}
    {{ $entry->product->display_name }}
</td>
```

```css
#myTable th.supplier-ledger-product,
#myTable td.supplier-ledger-product {
    width: 240px;
    max-width: 240px;
    white-space: normal !important;
    overflow-wrap: anywhere;
    word-break: break-word;
}
```

    `resources/views/backend/Supplier/supplierInvoice.blade.php`-এ organization-এর logo, নাম, ঠিকানা, ফোন ও email invoice content-এর ভেতরেই দেখানো হয়, তাই screen ও print—দুই জায়গাতেই পাওয়া যায়:

    ```blade
    @if ($organization?->logo || $organization?->name || $organization?->address || $organization?->phone || $organization?->email)
        {{-- invoice screen ও print—দুই জায়গাতেই প্রতিষ্ঠানের পরিচিতি দেখায়। --}}
        <div class="gap-3 pb-3 mb-4 d-flex align-items-center border-bottom invoice-organization">
            @if ($organization?->logo)
                <img src="{{ asset('uploads/organizations/' . $organization->logo) }}"
                    alt="{{ $organization->name ?: 'Organization logo' }}"
                    style="max-width: 90px; max-height: 65px; object-fit: contain;">
            @endif
            <div>
                @if ($organization?->name)<h4>{{ $organization->name }}</h4>@endif
                @if ($organization?->address)<div>{{ $organization->address }}</div>@endif
                @if ($organization?->phone)<div>Phone: {{ $organization->phone }}</div>@endif
                @if ($organization?->email)<div>Email: {{ $organization->email }}</div>@endif
            </div>
        </div>
    @endif
    ```

Supplier invoice `/supplier/ledger/{id}/invoice`-এর online এবং print table-এও একই নিয়মে product name wrap হয়:

```blade
<th class="supplier-invoice-product">Product</th>
<td class="supplier-invoice-product">
    {{-- লম্বা product name-কে invoice table-এর ভেতরে wrap করে। --}}
    {{ $ledger->product->display_name ?? 'N/A' }}
</td>
```

## Customer Ledger Invoice-এ Organization Information

Customer invoice-এ প্রতিষ্ঠানের তথ্য দেখানোর জন্য controller organization record-টি view-তে পাঠায়। Blade template-এ নাম, ঠিকানা, ফোন, email বা logo—যেকোনো একটি তথ্য থাকলে header দেখায়। এতে customer invoice screen এবং print—দুই জায়গাতেই প্রতিষ্ঠানের পরিচিতি পাওয়া যায়।

### Controller (Code and Explanation)

`CustomerController::ledgerInvoice()`-এ singleton organization record আনা হয় এবং `$organization` হিসেবে invoice view-তে পাঠানো হয়:

```php
$organization = Organization::query()->find(1);

return view('backend.customer.customerLedgerInvoice', compact(
    'ledger',
    'invoiceNumber',
    'organization'
));
```

আগে view-তে `$organization` পাঠানো হতো না, তাই Blade-এর organization header-এর কোনো তথ্য render করতে পারত না।

### Migration (Code and Explanation)

এই পরিবর্তনে database schema বদলায়নি; বিদ্যমান `organizations` table-এর তথ্যই ব্যবহার করা হয়েছে।

### Route (Code and Explanation)

Route অপরিবর্তিত। আগের `customer.ledger.invoice` route-ই controller-এর `ledgerInvoice()` method-এ যায়।

### Model (Code and Explanation)

নতুন model বা field যোগ হয়নি। বিদ্যমান `Organization` model-এর `name`, `logo`, `address`, `phone` ও `email` attributes পড়া হয়।

### Blade Template (Code and Explanation)

`resources/views/backend/customer/customerLedgerInvoice.blade.php`-এ প্রতিষ্ঠান-সংক্রান্ত যেকোনো তথ্য থাকলে header render হয়। Bengali Blade comment-টি এই conditional block-এর উদ্দেশ্য ব্যাখ্যা করে:

```blade
<div class="mb-4 pb-3 row align-items-center border-bottom">
    <div class="col-7">
        {{-- প্রতিষ্ঠানের তথ্য বাম পাশে দেখায়। --}}
        @if ($organization?->logo || $organization?->name || $organization?->address || $organization?->phone || $organization?->email)
            <div class="d-flex align-items-center gap-3 invoice-organization">
                @if ($organization?->logo)
                    <img src="{{ asset('uploads/organizations/' . $organization->logo) }}"
                        alt="{{ $organization->name ?: 'Organization logo' }}"
                        style="max-width: 90px; max-height: 65px; object-fit: contain;">
                @endif
                <div>
                    <h4 class="mb-0 fw-bold text-dark">{{ $organization?->name }}</h4>
                    @if ($organization?->address)<div class="small text-muted">{{ $organization->address }}</div>@endif
                    @if ($organization?->phone)<div class="small text-muted">Phone: {{ $organization->phone }}</div>@endif
                    @if ($organization?->email)<div class="small text-muted">Email: {{ $organization->email }}</div>@endif
                </div>
            </div>
        @endif
    </div>
    <div class="col-5 text-end customer-invoice-title">
        <h2 class="mb-1 text-primary fw-bold">{{ $ledger->entry_type === 'payment' ? 'Customer Payment Receipt' : 'Customer Invoice' }}</h2>
    </div>
</div>
```

এই header layout-এ organization name ও তথ্য বামে থাকে, আর `Customer Invoice` শিরোনাম `text-end` class-এর কারণে ডানে থাকে। Reference/date নিচের বাম পাশে এবং customer details নিচের ডান পাশে আগের মতো থাকে।

Customer invoice-এর Product header ও cell-এ একই class দেওয়া হয়েছে। নির্দিষ্ট width এবং `overflow-wrap: anywhere` থাকার কারণে লম্বা বা space-বিহীন product name-ও screen ও print-এ পরের লাইনে ভাঙে:

```blade
<th class="customer-invoice-product">Product</th>
<td class="customer-invoice-product">
    {{-- দীর্ঘ product name-কে invoice table-এর ভেতরে text-break করে। --}}
    {{ $ledger->product_name ?? 'N/A' }}
</td>
```

```css
/* অনলাইন ও প্রিন্ট—দুই invoice table-এই লম্বা product name ভাঙে। */
.invoice-print-area .customer-invoice-product {
    width: 240px;
    max-width: 240px;
    white-space: normal !important;
    overflow-wrap: anywhere;
    word-break: break-word;
}
```

Customer invoice table-এর `Unit Price`, `Quantity` এবং `Amount` কলামগুলো content-এর প্রয়োজনীয় জায়গাটুকু নেয়। `width: 1%` auto table layout-কে এই কলামগুলো সংকুচিত রাখতে বলে, আর `white-space: nowrap` cell-এর লেখা একাধিক লাইনে ভেঙে অপ্রয়োজনীয় উচ্চতা নেওয়া ঠেকায়:

```blade
<th class="text-end customer-invoice-fit-column">Unit Price</th>
<th class="text-center customer-invoice-fit-column">Quantity</th>
<th class="text-end customer-invoice-fit-column">Amount</th>
```

```css
/* Unit Price, Quantity ও Amount কলামকে কন্টেন্টের প্রয়োজনীয় প্রস্থে রাখে। */
.invoice-print-area .customer-invoice-fit-column {
    width: 1%;
    white-space: nowrap;
}
```

এই পরিবর্তন শুধু invoice-এর Blade presentation এবং regression test-এ সীমিত। Controller, Model, Migration বা Service-এর হিসাব/ডেটা flow পরিবর্তন করা হয়নি।

Sales Invoice-এর Price, QTY, Unit ও Amount কলাম fit-content থাকে, কিন্তু Product cell-এ `fit-content-column` class দেওয়া হয় না। এতে Product নাম ও warranty তথ্য প্রয়োজনমতো wrap হতে পারে:

```blade
<th class="text-end fit-content-column">Price</th>
<th class="text-center fit-content-column">QTY</th>
<th class="text-center fit-content-column">Unit</th>
<th class="text-end fit-content-column">Amount</th>

{{-- Product কলামকে fit-content না করে নাম ও warranty তথ্য wrap হতে দিই। --}}
<td class="invoice-product-name text-wrap">
    {{ $item->product_name }}
</td>
```

এই invoice-এর fit-content CSS শুধু `fit-content-column` থাকা cell-এ প্রযোজ্য। তাই Product cell-এ ওই class না থাকায় Price/QTY/Unit/Amount-এর মতো সংকুচিত হয় না।

```css
.invoice-print-area .supplier-invoice-product {
    width: 240px;
    max-width: 240px;
    white-space: normal !important;
    overflow-wrap: anywhere;
    word-break: break-word;
}
```

প্রতিটি row-এর আগের payment date, amount, Cash/Bank/MFS মাধ্যম, যিনি payment দিয়েছেন এবং note সাজিয়ে modal-এর history text তৈরি করা হয়:

```blade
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
```

Payment History-তে channel ও note দেখা যায়। Receipt edit form-এ আগের channel দেখানো হয়, Bank receipt-এর check number required থাকে এবং নতুন method নির্বাচন করার সুযোগ না থাকায় voucher head ও payment method একে অপরের সঙ্গে সামঞ্জস্যপূর্ণ থাকে:

```blade
<div>
    {{ $paymentRecord->payment_method === 'mfs' ? 'MFS' : ucfirst($paymentRecord->payment_method ?? 'N/A') }}
    @if ($paymentRecord->notes)
        — {{ $paymentRecord->payment_method === 'bank' ? 'Check' : 'Note' }}:
        {{ $paymentRecord->notes }}
    @endif
</div>

<label for="supplier_payment_notes_{{ $paymentRecord->id }}">
    {{ $paymentRecord->payment_method === 'bank' ? 'Bank Check Number' : 'Notes' }}
</label>
<textarea name="notes" id="supplier_payment_notes_{{ $paymentRecord->id }}"
    {{ $paymentRecord->payment_method === 'bank' ? 'required' : '' }}>{{ $paymentRecord->notes }}</textarea>
```

প্রতিটি ledger row-এর পুরোনো inline form-এর বদলে `Payment` button-এ সেই supplier ও purchase-এর তথ্য রাখা হয়। Due না থাকলে, purchase return থাকলে, অথবা payment permission না থাকলে button দেখানো হয় না:

```blade
@if ((float) $entry->due > 0 && $entry->purchaseReturns->isEmpty() && auth()->user()->can('Supplier.ledger.payment'))
    <button type="button" class="mb-1 btn btn-sm btn-success"
        data-bs-toggle="modal"
        data-bs-target="#supplierPaymentModal"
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
@endif
```

একটি reusable modal-এ Supplier Information, Purchase Information, টাকার summary, Payment History এবং Payment Details আলাদা panel-এ সাজানো হয়েছে। Modal-এর form ও field ID আলাদা রাখা হয়েছে, তাই Customer Ledger-এর form বা JavaScript-এর সঙ্গে সংঘর্ষ হয় না:

```blade
<div class="modal fade supplier-payment-modal" id="supplierPaymentModal" tabindex="-1"
    aria-labelledby="supplierPaymentModalLabel" aria-describedby="supplierPaymentModalDescription"
    aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-center gap-3">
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
                            <section class="h-100 p-3 supplier-payment-panel">
                                <div class="mb-3 d-flex align-items-center gap-2">
                                    <i class="bx bx-user-circle text-primary fs-4" aria-hidden="true"></i>
                                    <h6 class="mb-0 fw-bold">Supplier Information</h6>
                                </div>
                                <div class="mb-3">
                                    <div class="supplier-payment-label">Supplier</div>
                                    <div class="supplier-payment-value" id="supplierPaymentSupplierName"></div>
                                </div>
                                <div class="row g-3">
                                    <div class="col-sm-6">
                                        <div class="supplier-payment-label">Phone</div>
                                        <div class="supplier-payment-value" id="supplierPaymentSupplierPhone"></div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="supplier-payment-label">Email</div>
                                        <div class="supplier-payment-value text-break" id="supplierPaymentSupplierEmail"></div>
                                    </div>
                                    <div class="col-12">
                                        <div class="supplier-payment-label">Address</div>
                                        <div class="supplier-payment-value" id="supplierPaymentSupplierAddress"></div>
                                    </div>
                                </div>
                            </section>
                        </div>
                        <div class="col-lg-7">
                            <section class="h-100 p-3 supplier-payment-panel">
                                <div class="mb-3 d-flex align-items-center gap-2">
                                    <i class="bx bx-receipt text-primary fs-4" aria-hidden="true"></i>
                                    <h6 class="mb-0 fw-bold">Purchase Information</h6>
                                </div>
                                <div class="mb-3 row g-3">
                                    <div class="col-sm-6">
                                        <div class="supplier-payment-label">Invoice</div>
                                        <div class="supplier-payment-value" id="supplierPaymentInvoiceNumber"></div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="supplier-payment-label">Purchase Date</div>
                                        <div class="supplier-payment-value" id="supplierPaymentInvoiceDate"></div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="supplier-payment-label">Product</div>
                                        <div class="supplier-payment-value" id="supplierPaymentProduct"></div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="supplier-payment-label">Quantity</div>
                                        <div class="supplier-payment-value" id="supplierPaymentQuantity"></div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="supplier-payment-label">Unit Purchase Price</div>
                                        <div class="supplier-payment-value" id="supplierPaymentUnitPrice"></div>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <div class="supplier-payment-summary">
                                            <div class="supplier-payment-label">Purchase Total</div>
                                            <div class="supplier-payment-amount" id="supplierPaymentTotal"></div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="supplier-payment-summary">
                                            <div class="supplier-payment-label">Already Paid</div>
                                            <div class="supplier-payment-amount text-success" id="supplierPaymentPaid"></div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="supplier-payment-summary supplier-payment-summary-due">
                                            <div class="supplier-payment-label">Current Due</div>
                                            <div class="supplier-payment-amount text-danger" id="supplierPaymentDue"></div>
                                        </div>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-lg-5">
                            <section class="h-100 p-3 supplier-payment-panel">
                                <div class="mb-2 d-flex align-items-center gap-2">
                                    <i class="bx bx-history text-primary fs-4" aria-hidden="true"></i>
                                    <h6 class="mb-0 fw-bold">Payment History</h6>
                                </div>
                                <div id="supplierPaymentHistory" class="supplier-payment-history"></div>
                            </section>
                        </div>
                        <div class="col-lg-7">
                            <section class="p-3 supplier-payment-panel">
                                <div class="mb-3 d-flex align-items-center gap-2">
                                    <i class="bx bx-credit-card text-primary fs-4" aria-hidden="true"></i>
                                    <h6 class="mb-0 fw-bold">Payment Details</h6>
                                </div>
                                <div class="row g-3">
                                    <div class="col-sm-6">
                                        <label for="supplierPaymentDate" class="form-label">Payment Date</label>
                                        <input type="date" name="payment_date" id="supplierPaymentDate"
                                            class="form-control" value="{{ old('payment_date', now()->toDateString()) }}"
                                            max="{{ now()->toDateString() }}" required>
                                    </div>
                                    <div class="col-sm-6">
                                        <label for="supplierPaymentAmount" class="form-label">Amount (৳)</label>
                                        <input type="number" name="amount" id="supplierPaymentAmount"
                                            class="form-control" min="0.01" step="0.01"
                                            value="{{ old('amount') }}" required>
                                        <div class="form-text">Cannot exceed the current due.</div>
                                    </div>
                                    <div class="col-sm-6">
                                        <label for="supplierPaymentMethod" class="form-label">Payment Method</label>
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
                                        <textarea name="notes" id="supplierPaymentNotes" class="form-control"
                                            rows="2" placeholder="Payment note">{{ old('notes') }}</textarea>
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
```

Modal-এর body scrollable, form flex layout-এ রাখা হয়েছে; ছোট screen-এও সব তথ্য scroll করে দেখা যায় এবং footer-এর action button দৃশ্যমান থাকে। CSS selector-গুলো `#supplierPaymentModal`-এর ভিতরে সীমাবদ্ধ, তাই অন্য modal বা পেজের style বদলায় না:

```blade
<style>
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
```

Modal খোলার সময় JavaScript নিরাপদে `textContent` দিয়ে data বসায়। Bank select করলে Notes label/placeholder-কে Check Number হিসেবে দেখায় এবং required করে। `event.relatedTarget` বা payment URL না থাকলে modal বন্ধ রাখে এবং console-এ ত্রুটি জানায়; form action নির্দিষ্ট ledger-এর route হয় এবং amount-এর সর্বোচ্চ সীমা বর্তমান due-তে আটকে দেওয়া হয়:

```javascript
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
```

Feature test-এ modal trigger, নির্দিষ্ট payment route, invoice/due এবং payment history render হচ্ছে কি না যাচাই করা হয়েছে:

```php
$this->actingAs($user)
    ->get(route('supplier.ledger', $supplier->id))
    ->assertOk()
    ->assertSee('supplierPaymentModalLabel')
    ->assertSee('data-payment-url="'.route('supplier.ledger.payments.store', $ledger->id).'"', false)
    ->assertSee('data-supplier-name="'.$supplier->name.'"', false)
    ->assertSee('data-invoice-number="SUP-TEST-001"', false)
    ->assertSee('data-due="65.00"', false)
    ->assertSee('Purchase Information')
    ->assertSee('Payment History')
    ->assertSee('Bank Check Number')
    ->assertSee($user->name);
```

`resources/views/backend/Supplier/supplierInvoice.blade.php`-এর প্রিন্টযোগ্য Payment History-তেও payment method ও notes দেখানো হয়, যাতে Bank check number invoice-এ পাওয়া যায়:

```blade
<td>{{ $paymentRecord->payment_method === 'mfs' ? 'MFS' : ucfirst($paymentRecord->payment_method ?? 'N/A') }}</td>
<td class="text-wrap">{{ $paymentRecord->notes ?? '—' }}</td>
```

Feature test-এ Bank-এর check number বাধ্যতামূলক এবং তিনটি method-এর জন্য সঠিক debit voucher head ও CashBook count যাচাই করা হয়েছে:

```php
$channels = [
    ['method' => 'cash', 'head' => 'Cash'],
    ['method' => 'bank', 'head' => 'Bank Transaction'],
    ['method' => 'mfs', 'head' => 'MFS Transaction'],
];

foreach ($channels as $receipt) {
    $this->assertDatabaseHas('voucher_entries', [
        'voucher_type' => 'debit',
        'expense_income_type' => $receipt['head'],
    ]);
}

$response->assertViewHas('bankVoucherCount', 1)
    ->assertViewHas('mfsVoucherCount', 1);
```
