# Combined Voucher Report — বাংলা কোড গাইড

## উদ্দেশ্য

একটি report-এ Employee Payment Voucher এবং General Debit/Credit Voucher একসঙ্গে দেখা যায়। Date range, voucher number ও creator দিয়ে report filter করা যায়। Screen ও print summary-তে শূন্য count এবং শূন্য amount-এর voucher category লুকানো থাকে। নির্দিষ্ট ছয়টি table column content অনুযায়ী জায়গা নেয় এবং বেশি লম্বা text cell-এর ভেতর wrap হয়।

এই নথিতে সংশ্লিষ্ট route, controller, query, Blade, model, migration, service এবং feature test-এর কাজ উদাহরণসহ বোঝানো হয়েছে। Code snippet-গুলো শেখার সুবিধার জন্য সংক্ষিপ্ত; সম্পূর্ণ source সংশ্লিষ্ট project file-এ আছে।

## Route ও প্রবেশাধিকার

`routes/web.php`-এ report-এর সব route `auth` ও `verified` middleware group-এর মধ্যে:

| Method | Route | কাজ |
|---|---|---|
| GET | `voucher-report.combined` (`/voucher-report/combined`) | Report দেখানো |
| GET | `voucher-report.combined.export` (`/voucher-report/combined/export`) | Filter অনুযায়ী CSV export |
| PUT | `voucher-report.combined.update` | Employee বা General voucher update |
| DELETE | `voucher-report.combined.destroy` | Voucher delete ও linked amount/balance সমন্বয় |

GET route-এ `voucher.report.view` অথবা `reports.all_access`, PUT-এ `voucher.edit` অথবা `reports.all_access`, এবং DELETE-এ `voucher.delete` অথবা `reports.all_access` permission লাগে। Dashboard-এর Reports menu-তে **Combined Voucher Report** link report route-এ যায়।

```php
Route::get('/voucher-report/combined', [CombinedVoucherReportController::class, 'index'])
    ->middleware('permission:voucher.report.view|reports.all_access') // report দেখার অনুমতি যাচাই করে।
    ->name('voucher-report.combined');
```

## Filter ও তারিখের নিয়ম

- `from_date` ও `to_date` দিয়ে inclusive date range নির্বাচন করা হয়; না দিলে আজকের তারিখ report হয়।
- `voucher` দিয়ে voucher number আংশিক খোঁজা যায়; `created_by` দিয়ে creator filter হয়।
- Employee voucher report date হলো `payment_date`; General Debit/Credit voucher-এর report date হলো `voucher_date`।
- Invalid date/filter হলে validation error-সহ report route-এ ফেরত যায়।
- Controller-এ পুরোনো Daily/Monthly filter-এর commented reference আছে; বর্তমান form date range ব্যবহার করে।

```php
$startDate = $filters['from_date'] ?? today()->toDateString(); // শুরু তারিখ না দিলে আজকের তারিখ নেয়।
$endDate = $filters['to_date'] ?? $startDate; // শেষ তারিখ না দিলে শুরু তারিখকেই শেষ ধরে।
$voucherSearch = $filters['voucher'] ?? null; // voucher number filter সংরক্ষণ করে।
$createdBy = isset($filters['created_by']) ? (int) $filters['created_by'] : null; // creator ID integer-এ রূপান্তর করে।
```

## Controller logic

`app/Http/Controllers/CombinedVoucherReportController.php`:

- `index()` filter validate করে, Employee ও General voucher query একত্র করে, summary totals বের করে এবং ৩০টি row করে paginate করে।
- `combinedVoucherQuery()` দুই source-কে একই column shape-এ সাজিয়ে `UNION ALL` করে। Employee-এর তারিখ `payment_date`; General voucher-এর তারিখ `voucher_date`।
- Bank/MFS channel voucher head থেকে এবং পুরোনো customer receipt হলে ledger payment method থেকে নির্ধারিত হয়। `Bank`, `Bank- Debit` ও `Bank- Credit` account-ও Bank channel হিসেবে চেনা হয়।
- Cash-at-Bank/MFS total-এ Debit-কে negative এবং Credit-কে positive ধরা হয়। `Bank` head-এর Debit Cash at Bank থেকে কমে এবং একই amount Cash in Hand-এ যোগ হয়।
- `update()` Employee ও General voucher-এর validation/transaction আলাদা করে। Linked ledger amount/type বদলালে payment, due এবং reversal snapshot নিরাপদে সমন্বয় করে।
- `destroy()` Employee voucher মুছে; General voucher হলে customer/supplier payment rollback করে। Initial sale voucher হলে `SaleInvoiceVoidService` ব্যবহার করে invoice void করতে পারে।
- `export()` একই filters ব্যবহার করে CSV summary ও voucher rows লেখে।
- Zero-summary condition Blade screen/print-এর জন্য; CSV export-এর controller code summary rows আলাদাভাবে লেখে, তাই CSV-তে zero totals এখনো থাকতে পারে।

```php
$reportQuery = fn () => $this->combinedVoucherQuery(
    $startDate, $endDate, $voucherSearch, $createdBy
); // screen-এর summary ও detail-এ একই date/search/creator filter লাগায়।

$employeeVouchers = DB::table('employee_payment_vouchers')
    ->whereBetween(DB::raw('DATE(payment_date)'), [$startDate, $endDate]); // Employee voucher-এর business date ধরে।

$generalVouchers = DB::table('voucher_entries')
    ->whereBetween(DB::raw('DATE(voucher_date)'), [$startDate, $endDate]); // General voucher-এর business date ধরে।

$query = DB::query()->fromSub(
    $employeeVouchers->unionAll($generalVouchers),
    'combined_vouchers'
); // একই columns-এ সাজানো দুই source-কে একটি report query করে।
```

Voucher entry-তে account name `Bank- Debit` হলে `voucher_type = debit`-এর amount Cash at Bank থেকে বাদ যায়; `Bank- Credit` অথবা `Bank` head-এ `voucher_type = credit` হলে amount Cash at Bank-এ যোগ হয়। `Bank` head-এ `voucher_type = debit` হলে amount Cash at Bank থেকে বাদ যায় এবং একই amount Cash in Hand-এ যোগ হয়। Controller-এর CASE mapping এই account-গুলোকে `bank` payment method দেয়; shared report query screen ও CSV summary-তে ব্যবহৃত হওয়ায় দুই জায়গাতেই signed amount একই থাকে।

Blade-এ আলাদা হিসাব করা হয়নি; controller থেকে আসা signed `$cashAtBankTotal`-ই Bank summary-তে দেখানো হয়। তাই view কেবল প্রদর্শন করে, গণনার নিয়ম এক জায়গায় থাকে।
Cash in Hand summary-ও controller-এর `$cashInHandTotal` ব্যবহার করে; Blade-এ নতুন হিসাব নেই।

### Voucher update-এ payment method mapping

Voucher head `Bank Transaction`, `MFS Transaction`, অথবা `Cash` হলে customer ledger payment history ও invoice-এর method একই channel-এ রাখা হয়।

```php
return match ($voucherHead) {
    'CashAtBank', 'Bank Transaction' => 'bank', // Bank head-কে ledger-এর bank method-এ রূপান্তর করে।
    'MFS', 'MFS Transaction' => 'mfs', // MFS head-কে ledger-এর mfs method-এ রূপান্তর করে।
    'Cash' => 'cash', // Cash head-কে cash method-এ রূপান্তর করে।
    default => null, // অন্য head হলে payment method বদলায় না।
};
```

### Voucher delete ও ledger rollback

- Customer installment voucher মুছলে সংশ্লিষ্ট installment payment ও ledger balance update হয়; sale invoice অকারণে void হয় না।
- Initial sale voucher মুছলে এবং permission থাকলে invoice void হয়; অনুমতি না থাকলে voucher মোছা হয় না।
- Supplier/customer linked voucher delete বা type change-এর আগে payment record ও due/payment total transaction-এর মধ্যে মিলিয়ে নেওয়া হয়।
- Product Return ও Purchase Return-এর voucher সরাসরি edit/delete করা যায় না; সংশ্লিষ্ট return workflow দিয়ে পরিবর্তন করতে হয়।

## Blade ও print header

`resources/views/backend/Accounts Entries/combinedVoucherReport.blade.php`:

- Date range, voucher number ও creator filter form দেখায়।
- Employee, Debit, Credit, Bank ও MFS category-র count এবং amount—দুটিই শূন্য হলে সেই screen summary card ও print row লুকানো থাকে। যেকোনো একটি non-zero হলে summary দেখা যায়; voucher থাকলেও net amount শূন্য হলে `৳0.00` দেখায়।
- Bank/MFS summary-তে কেবল amount দেখায়; voucher count বা আলাদা `Bank/MFS Summary:` print heading দেখায় না। Cash in Hand balance সবসময় দেখায়।
- Combined detail table-এ date, code, voucher type, voucher head, employee, creator, reference/description ও amount দেখায়।
- Screen table-এ Voucher No. সংক্ষিপ্ত করে prefix ও শেষের sequence দেখায় (যেমন `DBV-20261207-000001` → `DBV-000001`); hover করলে পূর্ণ code tooltip-এ দেখা যায়। Print-এ সম্পূর্ণ code wrap হয়ে দেখায়। Voucher database value, search এবং export অপরিবর্তিত থাকে।
- অনুমোদিত user-এর Edit button চাপলে Bootstrap modal খোলে। JavaScript row-এর hidden source form থেকে তারিখ, ধরন, head, amount, reference ও description/notes modal-এ কপি করে; employee ও general voucher অনুযায়ী শুধু প্রযোজ্য field সক্রিয় রাখে। Scrollable modal-এ Save/Cancel footer form-এর বাইরে রাখা হয়, আর Save button `form` attribute দিয়ে submit form-এ যুক্ত থাকে—এতে Bootstrap layout button-কে clip করে না। Save Changes CSRF token ও report filter-সহ আগের combined report update route ব্যবহার করে, তাই controller-এর validation ও linked-ledger update একই থাকে।
- Employee head-কে `EmployeePaymentVoucher::EXPENSE_TYPES` থেকে label-এ রূপান্তর করে; Debit/Credit type-কে `VoucherEntry::TYPES` থেকে label-এ দেখায়।
- Sales Invoice-এর print-header layout অনুসরণ করে report title/period বামে, report-generated timestamp ডানে দেখায়।
- Print media style-এ navigation/filter/button/pagination লুকায়; report summary ও data table মুদ্রণের জন্য রাখে।
- Table-এর Voucher Type, Voucher Head, Debit, Credit, Employee ও Created By ছয়টি column-এ `fit-content-column` class আছে। Cell-এর width compact থাকে, কিন্তু text `white-space: normal` ও `overflow-wrap: anywhere` দিয়ে cell-এর মধ্যে wrap হয়—পাশের column-এর ওপর পড়ে না।

```blade
@php
    // count অথবা amount-এর যেকোনো একটি থাকলে summary দেখায়।
    $showEmployeeSummary = $employeeVoucherCount > 0 || abs((float) $employeeTotal) > 0.000001;
    $showDebitSummary = $debitVoucherCount > 0 || abs((float) $debitTotal) > 0.000001;
    $showCreditSummary = $creditVoucherCount > 0 || abs((float) $creditTotal) > 0.000001;
    $showBankSummary = $bankVoucherCount > 0 || abs((float) $cashAtBankTotal) > 0.000001;
    $showMfsSummary = $mfsVoucherCount > 0 || abs((float) $mfsTotal) > 0.000001;
@endphp

@if ($showDebitSummary)
    {{-- এই শর্ত সত্য হলেই Debit summary card ও print row render হয়। --}}
    ৳{{ number_format($debitTotal, 2) }} {{-- Debit-এর মোট amount দেখায়। --}}
@endif
```

```css
/* compact column-এ লেখা এক লাইনে আটকে না রেখে প্রয়োজনে ভাঙে। */
.fit-content-column {
    width: 1%;
    white-space: normal;
    overflow-wrap: anywhere;
}

@media print {
    /* auto layout content অনুযায়ী table column-এর জায়গা ঠিক করে। */
    .print-report table {
        table-layout: auto;
    }

    /* print-এর সাধারণ rule-এর পরেও fit-content cell-এর text wrap রাখে। */
    .print-report th.fit-content-column,
    .print-report td.fit-content-column {
        width: 1% !important;
        overflow-wrap: anywhere !important;
        white-space: normal !important;
    }
}
```

## Model, relation ও migration

- `EmployeePaymentVoucher`-এ expense type, payment date, amount এবং employee/creator snapshot থাকে। `employee()` ও `createdBy()` relation থাকলেও report query সরাসরি table query করে।
- `VoucherEntry`-এ `TYPES`, `voucherable()` polymorphic relation, `createdBy()` এবং array-cast `ledger_reversal_data` আছে।

```php
public function employee(): BelongsTo
{
    return $this->belongsTo(User::class, 'employee_id'); // voucher-এর employee-কে User model-এর সঙ্গে যুক্ত করে।
}

// নিচের relation-টি VoucherEntry model-এ থাকে।
public function voucherable(): MorphTo
{
    return $this->morphTo(); // voucher-কে customer, supplier, invoice বা অন্য source model-এর সঙ্গে যুক্ত করে।
}
```

```php
// VoucherEntry model-এর casts() method-এর সংক্ষিপ্ত উদাহরণ।
protected function casts(): array
{
    return [
        'voucher_date' => 'date', // voucher-এর তারিখ date object হিসেবে ব্যবহার করে।
        'amount' => 'decimal:2', // amount-কে দুই decimal-এ ধরে।
        'ledger_reversal_data' => 'array', // linked payment ফেরত আনার snapshot array হিসেবে পড়ে।
    ];
}
```

### সংশ্লিষ্ট migration

- `2026_10_12_181140_create_employee_payment_vouchers_table.php`: Employee payment voucher table তৈরি করে।
- `2026_10_13_000000_add_created_by_to_employee_payment_vouchers_table.php`: Employee voucher-এর creator ID যোগ করে।
- `2026_10_13_000001_create_voucher_entries_table.php`: General Debit/Credit voucher table তৈরি করে।
- `2026_10_26_000003_add_voucherable_to_voucher_entries_table.php`: voucher-এর source model-কে morph relation-এ যুক্ত করে।
- `2026_12_01_000001_add_ledger_reversal_data_to_voucher_entries_table.php`: linked payment সাময়িকভাবে reverse করে পরে ফেরত আনার তথ্য রাখে।

```php
$table->json('ledger_reversal_data')->nullable(); // type বদলালে আগের ledger payment-এর প্রয়োজনীয় তথ্য রাখে।
```

Zero-summary display এবং fit-content column কেবল Blade/CSS পরিবর্তন; এই display কাজের জন্য নতুন migration লাগে না। Controller-এর summary data আগে থেকেই আছে বলে zero-summary condition controller-এ বসানো হয়নি।

Bank account label mapping-এর জন্য model-এ নতুন field/method, migration, বা service logic দরকার হয়নি; voucher account-এর নাম আগের মতোই `expense_income_type`-এ থাকে। এই পরিবর্তনে controller, Blade-এর display comment, focused feature test এবং এই বাংলা guide-ই update হয়েছে।

Modal edit-টি presentation-layer পরিবর্তন: controller-এর বিদ্যমান update action ও validation পুনর্ব্যবহার করে, তাই নতুন model, migration বা service যোগ করার প্রয়োজন নেই।

## Service ও linked invoice

`app/Support/SaleInvoiceVoidService.php`-এ sale invoice void করার transaction থাকে। `canVoid()` ব্যবহারকারীর void permission এবং invoice date দেখে; `void()` invoice/item/product/ledger lock করে, returned quantity বাদ দিয়ে stock ফেরত দেয় এবং invoice-এর linked voucher, ledger, item ও invoice transaction-এর মধ্যে মুছে।

```php
if (! $voidService->canVoid($invoice)) {
    // অনুমতি না থাকলে linked invoice বা voucher মুছে না।
    return redirect()->route(
        'voucher-report.combined',
        $request->only(['from_date', 'to_date', 'voucher', 'created_by'])
    )->with('warning', 'You do not have permission to void this sale invoice, so the voucher was not deleted.');
}

$invoiceNo = $voidService->void($saleInvoiceId); // invoice ও linked data এক transaction-এ void করে।
```

Report-এর zero summary ও table layout কোনো service ব্যবহার করে না; service কেবল invoice-সহ linked data void করার flow-তে লাগে।

## Feature test গাইড

`tests/Feature/CombinedVoucherReportTest.php`-এর পরীক্ষাগুলো:

| Test | কী যাচাই করে |
|---|---|
| `combined voucher report shows employee debit and credit entries for a day` | এক report-এ Employee, Debit ও Credit row এবং summary totals |
| `combined voucher report can show a selected date range` | `from_date`/`to_date` অনুযায়ী row |
| `combined voucher report hides voucher summaries when count and amount are zero` | সব category শূন্য হলে summary card/print row গোপন |
| `combined voucher report omits bank and mfs voucher counts` | Bank amount থাকে, count/heading থাকে না; শূন্য MFS গোপন |
| `combined voucher report subtracts bank debit and adds bank credit to cash at bank` | `Bank- Debit` বাদ এবং `Bank- Credit` যোগ করে Cash at Bank net total যাচাই |
| `combined voucher report adds a bank head credit voucher to cash at bank` | `Bank` head ও Credit type-এর amount Bank summary-তে যোগ হয় যাচাই |
| `combined voucher report moves bank head debit from cash at bank to cash in hand` | `Bank` head ও Debit type-এ Bank কমা এবং একই amount Cash in Hand-এ যোগ হওয়া যাচাই |
| `combined voucher report shows an active mfs amount without its voucher count` | MFS amount থাকে, voucher count থাকে না |
| `combined voucher report filters vouchers by voucher number and creator` | Voucher ও creator filter |
| `combined voucher creator options hide admins from non-admin users` | Creator dropdown-এর visibility |
| `voucher viewers without delete permission see the confirmation and cannot delete vouchers` | Delete permission না থাকলে delete আটকানো |
| `deleting an old invoice voucher without void permission returns to the report instead of 403` | Invoice void permission না থাকলে নিরাপদ redirect |
| `combined voucher report edits and deletes employee and standalone voucher entries` | Employee ও standalone voucher update/delete |
| `bank checkout creates a Bank Transaction voucher and the cashbook groups bank and MFS receipts` | Combined report-এর Edit button ও modal form render হওয়া যাচাই |
| `combined report updates and deletes supplier-linked vouchers and ledger balances` | Supplier payment ও due rollback |
| `combined report updates and deletes customer-linked vouchers and ledger balances` | Customer payment ও due rollback |
| `updating a customer voucher head refreshes its payment method on the ledger invoice` | Voucher head বদলালে ledger/invoice method sync |
| `deleting a customer installment voucher preserves its sale invoice and restores ledger due` | Installment মুছে due ফেরত, sale invoice অক্ষত |
| `deleting a sale invoice voucher from the combined report voids the invoice and restores stock` | Initial sale voucher মুছে invoice void ও stock restore |

```php
->assertViewHas('mfsVoucherCount', 0) // MFS-এর count শূন্য—এই test data নিশ্চিত করে।
->assertDontSee('<strong>MFS:</strong>', false); // শূন্য MFS print row render না হওয়া যাচাই করে।
```

Feature test চালানোর command:

```powershell
php artisan test tests/Feature/CombinedVoucherReportTest.php
```

## Code file map

- Route ও permission: `routes/web.php`
- Controller (filter, query, update, delete, export): `app/Http/Controllers/CombinedVoucherReportController.php`
- Report display, print CSS ও inline table: `resources/views/backend/Accounts Entries/combinedVoucherReport.blade.php`
- Dashboard navigation: `resources/views/dashboard/dashboard.blade.php`
- Models: `app/Models/EmployeePaymentVoucher.php`, `app/Models/VoucherEntry.php`
- Invoice void service: `app/Support/SaleInvoiceVoidService.php`
- Feature tests: `tests/Feature/CombinedVoucherReportTest.php`
- CSV response helper: `app/Support/ExcelCsvExport.php`
