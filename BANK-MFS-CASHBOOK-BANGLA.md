# Sales Checkout Bank/MFS Voucher ও CashBook — বাংলা শেখার নথি

এই পরিবর্তনে বিক্রির checkout-এ দেওয়া payment method অনুযায়ী স্বয়ংক্রিয় credit voucher শ্রেণিবদ্ধ হয়। Bank payment-এর voucher head হয় `Bank Transaction`, Cash payment-এর head হয় `Cash`, আর অন্য payment method-গুলোর head হয় `MFS Transaction`। CashBook-এ Bank/MFS-এর আলাদা summary যোগ হয়েছে। বিদ্যমান voucher edit permission ব্যবহার করেই অনুমোদিত ব্যবহারকারী voucher head, তারিখ, amount, reference ও description বদলাতে পারবেন।

## Controller (Code and Explanation)

### `app/Http/Controllers/SaleController.php`

Checkout-এ invoice সংরক্ষণের পর আগের মতোই credit voucher তৈরি হয়; এখন voucher head payment method অনুযায়ী নির্ধারিত হয়। invoice response-এ আগের `auto_print` redirect থাকায় invoice print flow অপরিবর্তিত।

```php
if ($paymentAmount > 0) {
    $customerName = $customer?->name ?? $validated['customer_name'] ?? 'Walk-in Customer';
    VoucherEntry::createWithCode([
        'voucher_type' => 'credit',
        'expense_income_type' => VoucherEntry::salesPaymentHead($invoice->payment_method),
        'voucher_date' => today(),
        'amount' => number_format($paymentAmount, 2, '.', ''),
        'reference' => $invoice->invoice_no,
        'description' => 'Payment received from customer ' . $customerName,
        'created_by' => $creator?->id,
        'created_by_name' => $creator?->name ?? 'System',
        'voucherable_type' => $voucherableType,
        'voucherable_id' => $voucherableId,
    ]);
}
```

### `app/Support/SaleInvoiceUpdateService.php`

Invoice edit করে payment method বা amount বদলালে linked voucher-এর amount এবং category-ও invoice-এর সঙ্গে মেলে। পুরোনো customer-name head-সহ legacy voucher-ও update flow-এ খুঁজে পাওয়া যায়। তবে linked voucher Debit/Credit-এ বদলে ledger reverse অবস্থায় থাকলে invoice edit বন্ধ থাকে; আগে Voucher Type-কে তার original type-এ ফিরিয়ে আনতে হয়। এতে invoice edit-এর সময় ভুল করে দ্বিতীয় credit voucher তৈরি বা ledger double-count হওয়া রোধ হয়।

```php
if ($hasReversedVoucher) {
    throw ValidationException::withMessages([
        'amount_paid' => 'Restore the linked voucher to its original type before editing this invoice.',
    ]);
}

if ($voucher) {
    $voucher->update([
        'amount' => number_format($paymentAmount, 2, '.', ''),
        'expense_income_type' => VoucherEntry::salesPaymentHead($invoice->payment_method),
        'voucherable_type' => CustomerLedger::class,
        'voucherable_id' => $ledger->id,
    ]);
}
```

### `app/Http/Controllers/CombinedVoucherReportController.php`

রিপোর্টের query-তে voucher head ও linked CustomerLedger/SaleInvoice থেকে payment method আনা হয়। পরবর্তী customer-ledger payment history-এর সঙ্গে মিলে গেলে সেই receipt-ও MFS হিসেবে ধরা হয়, যেন মূল invoice-এর payment method-কে ভুল করে পরে পাওয়া টাকার method মনে না করা হয়। Bank/MFS voucher-এর count ও amount আলাদা summary-তে থাকে এবং Credit Voucher Summary-এর count বা amount-এ যোগ হয় না।

```php
$bankMfsQuery = fn () => $reportQuery()
    ->where('voucher_category', 'credit')
    ->whereNotNull('payment_method')
    ->where('payment_method', '!=', 'cash');

$bankMfsTotals = $bankMfsQuery()
    ->selectRaw('COUNT(*) as voucher_count')
    ->selectRaw("SUM(CASE WHEN payment_method = 'bank' THEN amount ELSE 0 END) as cash_at_bank_total")
    ->selectRaw("SUM(CASE WHEN payment_method != 'bank' THEN amount ELSE 0 END) as mfs_total")
    ->first();

$bankMfsVoucherCount = (int) $bankMfsTotals->voucher_count;
$cashAtBankTotal = (float) $bankMfsTotals->cash_at_bank_total;
$mfsTotal = (float) $bankMfsTotals->mfs_total;
$bankMfsTotal = $cashAtBankTotal + $mfsTotal;
$cashInHandTotal = $creditTotal - ($employeeTotal + $debitTotal);
```

Credit Voucher Summary-এর count এবং amount—দুটো থেকেই Bank/MFS voucher বাদ দেওয়া হয়:

```php
->selectRaw("SUM(CASE WHEN voucher_category = 'credit' AND (payment_method = 'cash' OR payment_method IS NULL) THEN 1 ELSE 0 END) as credit_voucher_count")
->selectRaw("SUM(CASE WHEN voucher_category = 'credit' AND (payment_method = 'cash' OR payment_method IS NULL) THEN amount ELSE 0 END) as credit_total")
```

অনুমোদিত ব্যবহারকারী Debit/Credit type নির্বাচন করতে পারেন। Linked customer, supplier বা sale invoice voucher-এর type বদলালে amount একই রাখা বাধ্যতামূলক। মূল ledger payment-কে reverse করে voucher-এ reversal তথ্য রাখা হয়; original type-এ ফিরিয়ে আনলে ledger এবং child payment history পুনরুদ্ধার হয়। Voucher ও ledger পরিবর্তন একই database transaction-এ হয়।

```php
$originalType = $voucher->voucher_type;
$newType = $validated['voucher_type'] ?? $originalType;
$typeChanged = $newType !== $originalType;

if (($typeChanged || $voucher->ledger_reversal_data !== null)
    && $linkedLedger
    && $newAmountCents !== $oldAmountCents) {
    throw ValidationException::withMessages([
        'amount' => 'The amount of a linked voucher must stay unchanged when changing its type.',
    ]);
}

if ($voucher->ledger_reversal_data !== null && $typeChanged) {
    $reversalData = $voucher->ledger_reversal_data;
    $this->restoreLinkedVoucher($voucher, $reversalData, $validated['voucher_date']);
    $voucher->ledger_reversal_data = null;
} elseif ($typeChanged) {
    $reversalData = $this->reverseLinkedVoucher($voucher);
    if ($reversalData !== null) {
        $voucher->ledger_reversal_data = [
            ...$reversalData,
            'original_type' => $originalType,
        ];
    }
}

$voucher->update([
    'voucher_date' => $validated['voucher_date'],
    'amount' => $amount,
    'voucher_type' => $newType,
    'ledger_reversal_data' => $voucher->ledger_reversal_data,
]);
```

CSV export-এও `CashAtBank` ও `MFS`-এর মোট এবং transaction তালিকা যোগ হয়েছে; voucher head হিসেবে `Bank Transaction` ও `MFS Transaction` দেখায়।

Edit form-এর Voucher Head dropdown-এ system head এবং `voucher_accounts` table-এ থাকা সব account name দেওয়া হয়:

```php
$voucherHeads = collect(['Cash', 'Bank Transaction', 'MFS Transaction'])
    ->merge(VoucherAccount::query()->orderBy('name')->pluck('name'))
    ->filter()
    ->unique()
    ->values();
```

## Migration (Code and Explanation)

payment method চেনার জন্য আগের মতোই `sale_invoices.payment_method`, `customer_ledgers.payment_method` এবং voucher-এর `voucherable_type` / `voucherable_id` ব্যবহার হয়। Type পরিবর্তনের সময় ledger-কে নিরাপদে reverse/restore করতে একটি nullable JSON column যোগ হয়েছে। এতে original voucher type এবং প্রযোজ্য ক্ষেত্রে child payment-এর তারিখ, amount ও metadata থাকে।

### `database/migrations/2026_12_01_000001_add_ledger_reversal_data_to_voucher_entries_table.php`

```php
Schema::table('voucher_entries', function (Blueprint $table) {
    $table->json('ledger_reversal_data')->nullable();
});
```

`ledger_reversal_data` null থাকলে voucher স্বাভাবিক অবস্থায় আছে। Type বদলে linked ledger reverse হলে এই field-এ reversal snapshot রাখা হয়; original type-এ ফিরলে snapshot প্রয়োগ করে column আবার null করা হয়। Migration rollback-এ শুধু এই column-টি বাদ যায়।

এই column যোগ করার migration নির্দিষ্টভাবে চালাতে:

```powershell
php artisan migrate --path=database/migrations/2026_12_01_000001_add_ledger_reversal_data_to_voucher_entries_table.php --force
```

এই path ব্যবহার করলে অন্য pending migration একসঙ্গে চালু হয় না।

Payment source-এর বিদ্যমান columns:

```php
$table->string('payment_method')->nullable();
$table->nullableMorphs('voucherable');
```

## Route (Code and Explanation)

নতুন route যোগ করা হয়নি। voucher edit-এর জন্য combined CashBook report-এর বিদ্যমান update route `voucher.edit` অথবা `reports.all_access` permission-এ সুরক্ষিত:

```php
Route::put('/voucher-report/combined/{category}/{voucherId}', [CombinedVoucherReportController::class, 'update'])
    ->whereIn('category', ['employee', 'debit', 'credit'])
    ->whereNumber('voucherId')
    ->middleware('permission:voucher.edit|reports.all_access')
    ->name('voucher-report.combined.update');
```

## Model (Code and Explanation)

### `app/Models/VoucherEntry.php`

একটি ছোট helper-এ sales payment method-কে voucher head-এ map করা হয়েছে। `cash` হলে `Cash`, `bank` হলে `Bank Transaction`, আর অন্য সব method হলে `MFS Transaction` ফেরত আসে। Voucher model-এ reversal JSON mass assignment-এ গ্রহণ করা হয় এবং array হিসেবে cast হয়, ফলে controller-এ associative array নিয়ে কাজ করা যায়।

```php
public static function salesPaymentHead(?string $paymentMethod): string
{
    return match (strtolower((string) $paymentMethod)) {
        'cash' => 'Cash',
        'bank' => 'Bank Transaction',
        default => 'MFS Transaction',
    };
}

protected $fillable = [
    // মডেলের অন্যান্য voucher field-ও এই তালিকায় থাকে।
    'ledger_reversal_data',
];

protected function casts(): array
{
    return [
        // মডেলের অন্যান্য cast-ও এই তালিকায় থাকে।
        'ledger_reversal_data' => 'array',
    ];
}
```

কোনো নতুন model বা relationship প্রয়োজন হয়নি; বিদ্যমান `voucherable()` সম্পর্কেই voucher-এর source invoice বা ledger পাওয়া যায়।

## Blade Template (Code and Explanation)

### `resources/views/backend/Accounts Entries/combinedVoucherReport.blade.php`

Employee Voucher Summary-এর মতো summary row-তে Bank/MFS card আছে। card-এ voucher-এর মোট সংখ্যা এবং combined payment amount দেখায়। transaction-এর পূর্ণ বিবরণ আগের মতোই নিচের মূল voucher table-এ থাকে।

```blade
{{-- Employee Voucher Summary-এর মতো Bank/MFS-এর count ও payment দেখায়। --}}
<div class="col-12 col-sm-6 col-xl">
    <div class="border-0 card bg-light h-100">
        <div class="card-body">
            <div class="mb-2 text-muted">Bank/MFS Summary</div>
            <div class="d-flex align-items-center justify-content-between">
                <div class="text-center flex-fill">
                    <div class="small text-muted">Vouchers</div>
                    <div class="fs-5 fw-bold text-primary">
                        {{ number_format($bankMfsVoucherCount) }}
                    </div>
                </div>
                <div style="width:4px;height:60px;background:#0d6efd;"></div>
                <div class="text-center flex-fill">
                    <div class="text-muted">Payment</div>
                    <div class="fs-5 fw-bold text-success">
                        ৳{{ number_format($bankMfsTotal, 2) }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
```

`Edit` চাপলে একই table row-এর Date, Voucher Type, Voucher Head, Amount, Reference এবং Description/Notes cell-এ input দেখা যায়। Actions column-এ Edit ও Delete পাশাপাশি থাকে; Edit করলে Save/Cancel-ও একই পাশে দেখা যায়। Voucher Type বদলালে Amount input-টি সঙ্গে সঙ্গে Debit বা Credit cell-এ সরে যায়। Voucher No., Employee এবং Created By system/audit তথ্য হওয়ায় read-only থাকে। Return-এর system-managed voucher edit করা যায় না। Form কেবল `voucher.edit` বা `reports.all_access` অনুমতিতে দেখা যায়।

```blade
<tr data-voucher-row data-voucher-form-id="{{ $editFormId }}">
    <td>
        <span data-voucher-display>{{ $voucher->report_date }}</span>
        <input form="{{ $editFormId }}" type="date" name="voucher_date"
            class="form-control form-control-sm d-none voucher-inline-control"
            data-voucher-control>
    </td>
    <td>
        {{-- Voucher Type বদলালে amount input সংশ্লিষ্ট debit/credit ঘরে যায়। --}}
        <select form="{{ $editFormId }}" name="voucher_type"
            class="form-select form-select-sm d-none voucher-inline-control"
            data-voucher-control data-voucher-type>
            @foreach ($voucherTypes as $type => $label)
                <option value="{{ $type }}" @selected($voucher->voucher_category === $type)>
                    {{ $label }}
                </option>
            @endforeach
        </select>
    </td>
    <td>
        {{-- একই cell-এ Voucher Head-এর সব option বাছাই করা যায়। --}}
        <select form="{{ $editFormId }}" name="expense_income_type"
            class="form-select form-select-sm d-none voucher-inline-control"
            data-voucher-control>
            @foreach ($voucherHeads as $voucherHead)
                <option value="{{ $voucherHead }}" @selected($voucher->voucher_head === $voucherHead)>
                    {{ $voucherHead }}
                </option>
            @endforeach
        </select>
    </td>
</tr>
```

## পরীক্ষা

`tests/Feature/SalePaymentTest.php` এবং `tests/Feature/CombinedVoucherReportTest.php`-এ পরীক্ষা যোগ হয়েছে: Bank checkout-এ `Bank Transaction` voucher তৈরি, MFS checkout-এ `MFS Transaction` voucher তৈরি, Bank/MFS voucher Credit Voucher Summary-এর count ও amount-এ অন্তর্ভুক্ত না হওয়া, সব voucher head-এর dropdown, linked voucher-এর type বদলালে amount অপরিবর্তিত রাখার validation, Debit/Credit total-এ শ্রেণিবিন্যাস এবং customer/supplier initial ও অতিরিক্ত payment history reverse/restore হওয়া যাচাই। Invoice edit-ও reversed voucher restore না করা পর্যন্ত আটকানো হয়।

```php
expect($bankVoucher->expense_income_type)->toBe('Bank Transaction')
    ->and((float) $bankVoucher->amount)->toBe(40.0);

expect($mfsVoucher->expense_income_type)->toBe('MFS Transaction');

$this->actingAs($employee)
    ->get($reportUrl)
    ->assertViewHas('bankMfsVoucherCount', 2)
    ->assertViewHas('bankMfsTotal', 140.0)
    ->assertViewHas('creditVoucherCount', 0)
    ->assertViewHas('creditTotal', 0.0)
    ->assertViewHas('cashInHandTotal', 0.0);

$this->actingAs($employee)
    ->put(route('voucher-report.combined.update', ['credit', $bankVoucher->id]), [
        'voucher_date' => today()->toDateString(),
        'amount' => '45.00',
        'expense_income_type' => 'Transfer Clearing',
        'reference' => 'UPDATED-BANK-REFERENCE',
        'description' => 'Updated bank receipt details',
    ]);

expect((float) $bankVoucher->fresh()->amount)->toBe(45.0)
    ->and($bankVoucher->fresh()->expense_income_type)->toBe('Transfer Clearing')
    ->and((float) $bankLedger->fresh()->payment_amount)->toBe(45.0);
```

এই test-এর user-কে `sales.create`, `voucher.report.view` ও `voucher.edit` permission দেওয়া হয়। এতে checkout, CashBook দেখার এবং voucher update করার access control-ও যাচাই হয়।
