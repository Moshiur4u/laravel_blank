# CashBook-এ Bank ও MFS Voucher Count — বাংলা ব্যাখ্যা

CashBook-এর `Cash at Bank/MFS` কার্ডে Bank ও MFS-এর সব voucher-এর count দেখা যায় এবং net balance দেখানো হয়। Credit voucher ব্যালেন্সে যোগ হয়, আর debit voucher সংশ্লিষ্ট Bank/MFS balance থেকে বাদ যায়। Bank debit শুধু Bank থেকে এবং MFS debit শুধু MFS থেকে বাদ পড়ে।

## Controller (Code and Explanation)

ফাইল: `app/Http/Controllers/CombinedVoucherReportController.php`

```php
$bankMfsTotals = $bankMfsQuery()
    ->selectRaw('COUNT(*) as voucher_count')
    ->selectRaw("SUM(CASE WHEN payment_method = 'bank' THEN 1 ELSE 0 END) as bank_voucher_count")
    ->selectRaw("SUM(CASE WHEN payment_method != 'bank' THEN 1 ELSE 0 END) as mfs_voucher_count")
    ->selectRaw("SUM(CASE WHEN payment_method = 'bank' THEN CASE WHEN voucher_category = 'debit' THEN -amount ELSE amount END ELSE 0 END) as cash_at_bank_total")
    ->selectRaw("SUM(CASE WHEN payment_method != 'bank' THEN CASE WHEN voucher_category = 'debit' THEN -amount ELSE amount END ELSE 0 END) as mfs_total")
    ->first();

$bankMfsVoucherCount = (int) $bankMfsTotals->voucher_count;
$bankVoucherCount = (int) $bankMfsTotals->bank_voucher_count;
$mfsVoucherCount = (int) $bankMfsTotals->mfs_voucher_count;
$cashAtBankTotal = (float) $bankMfsTotals->cash_at_bank_total;
$mfsTotal = (float) $bankMfsTotals->mfs_total;
$bankMfsTotal = $cashAtBankTotal + $mfsTotal;
```

Query-টি Cash বাদ দিয়ে debit ও credit—দুই ধরনের Bank/MFS voucher বাছাই করে। `COUNT`-এ দুই ধরনের voucher-ই ধরা হয়; amount হিসাবের `CASE` debit হলে অঙ্ক negative করে, credit হলে positive রাখে। ফলে net Bank এবং MFS balance আলাদা থাকে।

Cash in Hand-কে Bank/MFS debit দিয়ে আবার কমানো হয় না। তাই total debit-এর পাশাপাশি শুধু cash বা channel-অজানা debit আলাদা করে বের করে:

```php
->selectRaw("SUM(CASE WHEN voucher_category = 'debit' AND (payment_method = 'cash' OR payment_method IS NULL) THEN amount ELSE 0 END) as cash_debit_total")

$cashDebitTotal = (float) $totals->cash_debit_total;
$cashInHandTotal = $creditTotal - ($employeeTotal + $cashDebitTotal);
```

`debitTotal` card-এ সব debit-এর gross total আগের মতোই থাকে; এই আলাদা হিসাব শুধু Cash in Hand net balance সঠিক রাখে।

Edited voucher-এর Bank/MFS head-কে linked invoice বা ledger-এর payment method-এর আগে বিবেচনা করা হয়:

```php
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
```

এতে Voucher Head-কে MFS থেকে Bank (বা উল্টোভাবে) বদলালে পরের report request-এ voucher count ও amount নতুন card-এ যায়; linked invoice-এর পুরোনো payment method আর edited head-কে ঢেকে রাখে না।

Controller view-তে আলাদা মানগুলো পাঠায়:

```php
'bankMfsVoucherCount' => $bankMfsVoucherCount,
'bankMfsTotal' => $bankMfsTotal,
'bankVoucherCount' => $bankVoucherCount,
'mfsVoucherCount' => $mfsVoucherCount,
'cashAtBankTotal' => $cashAtBankTotal,
'mfsTotal' => $mfsTotal,
```

Excel/CSV export-ও একই debit+credit channel filter এবং signed net total ব্যবহার করে। তালিকাভুক্ত bank/MFS debit row-র amount-ও negative চিহ্নসহ export হয়:

```php
$signedAmount = $voucher->voucher_category === 'debit'
    ? -(float) $voucher->amount
    : (float) $voucher->amount;

$writeRow([
    $category,
    $voucher->payment_method,
    number_format($signedAmount, 2, '.', ''),
]);
```

## Migration (Code and Explanation)

এই পরিবর্তনের জন্য কোনো Migration যোগ বা পরিবর্তন করা হয়নি। Voucher category এবং amount-ই aggregate করা হয়; database schema-তে নতুন column লাগে না.

```php
// কোনো Migration যোগ করা হয়নি।
```

## Route (Code and Explanation)

Route অপরিবর্তিত। CashBook report আগের `voucher-report.combined` route-এই Controller-কে ডাকে.

```php
Route::get('/voucher-report/combined', [CombinedVoucherReportController::class, 'index'])
    ->name('voucher-report.combined');
```

## Model (Code and Explanation)

Model অপরিবর্তিত। `VoucherEntry::salesPaymentHead()`-এর mapping-এ `bank` Bank Transaction হয়, আর `nagad`-এর মতো non-cash/non-bank payment MFS Transaction হিসেবে গণ্য হয়.

```php
public static function salesPaymentHead(?string $paymentMethod): string
{
    return match (strtolower((string) $paymentMethod)) {
        'cash' => 'Cash',
        'bank' => 'Bank Transaction',
        default => 'MFS Transaction',
    };
}
```

## Blade Template (Code and Explanation)

ফাইল: `resources/views/backend/Accounts Entries/combinedVoucherReport.blade.php`

```blade
{{-- Bank ও MFS-এর voucher count এবং credit-minus-debit net balance আলাদা করে দেখায়। --}}
<div class="text-center flex-fill">
    <div class="text-muted">Bank</div>
    <div class="small text-muted">
        Voucher Count: {{ number_format($bankVoucherCount) }}
    </div>
    <div class="fs-5 fw-bold text-primary">
        ৳{{ number_format($cashAtBankTotal, 2) }}
    </div>
</div>
<div class="text-center flex-fill">
    <div class="text-muted">MFS</div>
    <div class="small text-muted">
        Voucher Count: {{ number_format($mfsVoucherCount) }}
    </div>
    <div class="fs-5 fw-bold text-success">
        ৳{{ number_format($mfsTotal, 2) }}
    </div>
</div>
```

Bank অংশে সব Bank voucher-এর সংখ্যা ও `cashAtBankTotal`, আর MFS অংশে সব MFS voucher-এর সংখ্যা ও `mfsTotal` দেখানো হয়। Amount-এ debit বাদ ও credit যোগ হয়ে net balance হয়। একই পৃথক হিসাব print summary-তেও দেখানো হয়েছে.

## যাচাই

`tests/Feature/SalePaymentTest.php` এবং `tests/Feature/SupplierPaymentVoucherTest.php`-এর feature test Bank ও MFS count/amount আলাদা করে যাচাই করে। Supplier-এর debit Bank/MFS voucher তাদের channel-এর balance কমায়, আর Cash in Hand-কে কমায় না। Voucher edit-এ channel বদলালে count ও net amount-ও সংশ্লিষ্ট channel-এ স্থানান্তর হয়.

```php
$response->assertViewHas('bankVoucherCount', 1)
    ->assertViewHas('mfsVoucherCount', 1)
    ->assertViewHas('cashAtBankTotal', -20.0)
    ->assertViewHas('mfsTotal', -30.0)
    ->assertViewHas('cashInHandTotal', -10.0);
```

এই assertion-গুলোতে Cash debit ৳10 Cash in Hand থেকে বাদ পড়ে; Bank debit ৳20 শুধু Bank balance-এ এবং MFS debit ৳30 শুধু MFS balance-এ বাদ পড়ে.
