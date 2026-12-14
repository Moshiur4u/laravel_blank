# কাস্টমার লেজার: ফিচার ও কোড নির্দেশিকা

এই নথিতে customer ledger-এর route, controller logic, model relationship, database migration এবং Blade view-এর কাজ ব্যাখ্যা করা হয়েছে। Supplier ledger-এর মতো sale edit, due collection, payment history, invoice/receipt print এবং permission-ভিত্তিক delete যোগ হয়েছে; customer-এর বিদ্যমান sale ও standalone payment entry-র ধরন অক্ষুণ্ণ আছে।

## Customer Ledger-এ numbered product list ও unit

### Controller (Code and Explanation)

ফাইল: [`app/Http/Controllers/CustomerController.php`](./app/Http/Controllers/CustomerController.php), `ledger($id)` method।

```php
$query->with([
    'receiver',
    'employee',
    'payments.receiver',
    'saleItems.product',
    'saleItems.returns',
])->latest();
```

Ledger page খোলার সময় sale invoice-এর পৃথক item, product display name এবং প্রতিটি item-এর return records একসঙ্গে eager-load হয়। এতে প্রতিটি ledger row-এর জন্য আলাদা database query না করে পণ্যের নাম ও ফেরত quantity দেখানো যায়।

Printable invoice-ও একই item ও product relation একবারে আনে:

```php
$ledger = CustomerLedger::with([
    'customer',
    'employee',
    'receiver',
    'payments.receiver',
    'saleItems.product',
])->findOrFail($id);
```

`saleItems.product` eager-load করার কারণে invoice template-এ প্রতিটি item-এর unit দেখাতে আলাদা query লাগে না।

### Migration (Code and Explanation)

কোনো migration যোগ বা পরিবর্তন করা হয়নি। বিদ্যমান `sale_items` invoice-item সম্পর্ক এবং `products.quantity_size` unit ব্যবহার করা হয়। Unit-কে sale item-এ আলাদা snapshot হিসেবে সংরক্ষণ করার schema change এই feature-এর অংশ নয়।

### Route (Code and Explanation)

কোনো route যোগ বা পরিবর্তন করা হয়নি। আগের `customer.ledger` route-ই ledger page দেখায়।

### Model (Code and Explanation)

ফাইল: [`app/Models/CustomerLedger.php`](./app/Models/CustomerLedger.php)।

```php
public function saleItems(): HasMany
{
    return $this->hasMany(SaleItem::class, 'sale_invoice_id', 'sale_invoice_id')->orderBy('id');
}
```

এই relation customer ledger-এর invoice ID দিয়ে সেই invoice-এর আলাদা sale item-গুলো আনে এবং database ID অনুযায়ী মূল বিক্রির ক্রম বজায় রাখে। প্রতিটি `SaleItem`-এর `product()` ও `returns()` relation আগে থেকেই আছে; তাই পণ্যের বর্তমান display name এবং ওই item-এর মোট ফেরত quantity পাওয়া যায়।

`SaleItem::display_product_name` accessor পণ্যের সংরক্ষিত নামের সঙ্গে তার `Product.quantity_size` যুক্ত করে, যেমন `RJ45 CONNECTOR BOX - Box`। Product record না থাকলে accessor sale item-এ snapshot হিসেবে থাকা `product_name` ফেরায়:

```php
$name = trim((string) $this->product_name);
$quantitySize = trim((string) ($this->product?->quantity_size ?? ''));
$suffix = ' - '.$quantitySize;

if ($quantitySize === '' || str_ends_with(mb_strtolower($name), mb_strtolower($suffix))) {
    return $name;
}

return $name.$suffix;
```

### Blade Template (Code and Explanation)

ফাইল: [`resources/views/backend/customer/customerLedger.blade.php`](./resources/views/backend/customer/customerLedger.blade.php), ledger table-এর Entry / Product cell।

```blade
<th>Entry / Product</th>
<td class="customer-ledger-product">
    @if ($ledger->saleItems->isNotEmpty())
        <div class="d-flex flex-column gap-1 text-break">
            @foreach ($ledger->saleItems as $itemIndex => $item)
                @php($returnedQuantity = (int) $item->returns->sum('quantity'))
                <div>
                    {{ $itemIndex + 1 }}. {{ $item->display_product_name }}
                    × {{ $item->quantity }}
                    @if ($returnedQuantity > 0)
                        <span class="text-danger">(Remark-{{ $returnedQuantity }} Return)</span>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="text-break">{{ $ledger->product_name }}</div>
    @endif
</td>
```

```css
.customer-ledger-product {
    width: 240px !important;
    max-width: 240px !important;
    white-space: normal !important;
    overflow-wrap: anywhere;
    word-break: break-word;
}
```

আগে invoice-এর সব পণ্যের নাম একসঙ্গে একটি cell-এ দেখানো হতো। এখন প্রতিটি sale item আলাদা numbered লাইনে unit ও মূল বিক্রিত quantity-সহ দেখা যায়; যেমন `1. RJ45 CONNECTOR BOX - Box × 1`। কোনো item ফেরত হলে তার পাশে `(Remark-N Return)` যোগ হয়; যেমন `1. A4 Paper 70 GSM - Rim × 5 (Remark-2 Return)`। Product কলামের সর্বোচ্চ প্রস্থ ২৪০ পিক্সেল এবং `overflow-wrap`/`word-break` থাকায় লম্বা product name-ও cell-এর মধ্যে ভেঙে যায়; ফলে একটি দীর্ঘ নাম পুরো টেবিল চওড়া করে না। পুরোনো/manual ledger entry-তে linked sale item না থাকলে আগের সংরক্ষিত product description-ই দেখায়।

Printable invoice-এর Product, Unit Price, Quantity ও Amount কলামেও প্রতিটি linked sale item-এর জন্য আলাদা numbered row তৈরি হয়। Linked item না থাকলে পুরোনো ledger-এর একক product/quantity/price দিয়ে আগের fallback row-টি দেখানো হয়। Receive Payment preview-তেও একই numbered product label পাঠানো হয়।

### Sale workflow/service (Code and Explanation)

নতুন service বা migration দরকার হয়নি। `SaleController` বিক্রির সময় `SaleItem` তৈরি করে এবং `CustomerLedger.sale_invoice_id` দিয়ে item-গুলোকে ledger-এর invoice-এর সঙ্গে যুক্ত রাখে। `SaleInvoiceUpdateService` invoice edit-এর সময় পুরোনো item সরিয়ে নতুন item তৈরি করে; উভয় ক্ষেত্রেই `product_id`, `product_name` ও `quantity` আগে থেকেই থাকে। View-তে unit-টি linked `Product.quantity_size`-এর `SaleItem::display_product_name` accessor দিয়ে দেখানো হয়।

এই feature unit-কে বিক্রির সময় snapshot করে না: product-এর `quantity_size` পরে বদলালে ledger-এ unit-ও বর্তমান product value অনুযায়ী দেখাবে। ঐতিহাসিক unit অপরিবর্তিত রাখা দরকার হলে সেটি আলাদা schema ও data-backfill সিদ্ধান্ত।

### Test (Code and Explanation)

ফাইল: [`tests/Feature/CustomerLedgerTest.php`](./tests/Feature/CustomerLedgerTest.php)।

`customer ledger and invoice show numbered products with their units and quantities` test-এ একটি invoice-এর সঙ্গে তিনটি product যুক্ত করে। Test ledger page এবং printable invoice—দুই response-এই ধারাবাহিক নম্বর, product name, unit এবং quantity যাচাই করে। Unit-সহ item text `1. RJ45 CONNECTOR BOX - Box × 1` আকারে render হওয়া নিশ্চিত হয়।

## Sale Invoice-এ Customer Ledger lookup-এর return breakdown

### Controller (Code and Explanation)

ফাইল: [`app/Http/Controllers/SaleController.php`](./app/Http/Controllers/SaleController.php), `customerByPhone()` method।

```php
$customer = Customer::with(['ledgers' => function ($query) {
    $query->where('entry_type', 'sale')
        ->where('due_amount', '>', 0)
        ->with(['saleItems.product', 'saleItems.returns'])
        ->latest('sale_date')
        ->orderByDesc('id');
}])->where('phone', trim($validated['phone']))->first();
```

Sale Invoice-এর Customer Ledger preview-তে এখন শুধু বকেয়া থাকা sale invoice দেখানো হয়—invoice-এর তারিখ পুরোনো বা সাম্প্রতিক যাই হোক। সম্পূর্ণ পরিশোধিত sale এবং payment entry দেখানো হয় না। কোনো বকেয়া invoice না থাকলে preview-তে “No outstanding due invoices.” দেখায়। প্রতিটি নির্বাচিত invoice-এর sale item, product এবং return eager-load হয়। JSON response-এ প্রতিটি item-এর display name, বিক্রির মূল quantity ও ফেরত quantity পাঠানো হয়:

```php
'items' => $ledger->saleItems->map(fn (SaleItem $item) => [
    'name' => $item->display_product_name,
    'quantity' => (int) $item->quantity,
    'returned_quantity' => (int) $item->returns->sum('quantity'),
])->values(),
```

এতে Sale Invoice form-এ Customer বাছার পর Customer Ledger preview-তে কেবল outstanding due invoice-এর তথ্য ও return-এর পরিমাণ দেখা যায়। পুরোনো/manual ledger entry-তে linked sale item না থাকলে response-এ আগের `product_name` থাকে।

### Migration (Code and Explanation)

কোনো migration প্রয়োজন হয়নি। বিদ্যমান `sale_items` ও `product_returns` থেকে item এবং return quantity পড়া হয়।

### Route (Code and Explanation)

কোনো route যোগ বা পরিবর্তন হয়নি। Sale form বিদ্যমান `sales.customer.lookup` route-এ phone পাঠায়:

```php
Route::get('/sales/customer-lookup', [SaleController::class, 'customerByPhone'])
    ->middleware('permission:sales.create|blank-invoice')
    ->name('sales.customer.lookup');
```

### Model (Code and Explanation)

নতুন model relation যোগের প্রয়োজন হয়নি। বিদ্যমান `CustomerLedger::saleItems()`, `SaleItem::product()` ও `SaleItem::returns()` relation-গুলো ব্যবহার করা হয়। `SaleItem::display_product_name` product-এর নাম ও size-সহ display label দেয়।

### Blade Template (Code and Explanation)

ফাইল: [`resources/views/backend/Sales/salesIndex.blade.php`](./resources/views/backend/Sales/salesIndex.blade.php), customer lookup-এর ledger table তৈরির JavaScript।

```javascript
if (entry.type === 'sale' && entry.items && entry.items.length > 0) {
    const itemList = document.createElement('div');
    itemList.className = 'd-flex flex-column gap-1 text-break';
    entry.items.forEach((item) => {
        const itemLine = document.createElement('div');
        itemLine.append(document.createTextNode(`${item.name} × ${item.quantity}`));
        if (item.returned_quantity > 0) {
            const returnNote = document.createElement('span');
            returnNote.className = 'text-danger';
            returnNote.textContent = ` (Remark-${item.returned_quantity} Return)`;
            itemLine.appendChild(returnNote);
        }
        itemList.appendChild(itemLine);
    });
    itemCell.appendChild(itemList);
} else {
    itemCell.textContent = entry.type === 'payment' ?
        'Payment received' : (entry.item || 'Sale');
}
```

প্রতিটি বকেয়া invoice-এর পণ্য আলাদা লাইনে দেখায়। Return থাকলে মূল বিক্রির quantity-এর পরে `(Remark-N Return)` যোগ হয়—যেমন `A4 Paper 70 GSM (Ream) - Rim × 5 (Remark-2 Return)`। DOM node ও `textContent` ব্যবহার করায় product/customer text নিরাপদে প্রদর্শিত হয়; পুরোনো item data না থাকলে আগের description দেখানো হয়।

## ১. কাস্টমার তালিকা থেকে Ledger খোলা

ফাইল: [`resources/views/backend/customer/customerIndex.blade.php`](./resources/views/backend/customer/customerIndex.blade.php)

- প্রতিটি customer row-তে `customer.ledger` permission থাকলে Ledger button দেখা যায়।
- button `customer.ledger` route-এ customer ID পাঠায়।
- customer-এর row-তে due দেখাতে opening due + ledger total − ledger payment হিসাব করা হয়।
- এই তালিকার Ledger button আগে থেকেই ছিল; এই কাজের অংশ হিসেবে customer তালিকার অন্য কোনো আচরণ বদলানো হয়নি।

## ২. Route ও Permission

ফাইল: [`routes/web.php`](./routes/web.php)

| Route name | Method | Controller function | Permission | কাজ |
|---|---|---|---|---|
| `customer.ledger` | GET | `ledger` | `customer.ledger` | customer ledger ও summary দেখায় |
| `customer.ledger.store` | POST | `ledgerStore` | `Customer.ledger.payment` | sale অথবা standalone payment entry তৈরি করে |
| `customer.ledger.invoice` | GET | `ledgerInvoice` | `customer.ledger` | sale invoice বা payment receipt দেখায় |
| `customer.ledger.payments.store` | POST | `ledgerPaymentStore` | `Customer.ledger.payment` | একটি sale-এর due-তে তারিখসহ payment যোগ করে |
| `customer.ledger.edit` | GET | `ledgerEdit` | `Customer.ledger.edit` | সরাসরি edit URL-এ legacy form দেখায়; table button modal খোলে |
| `customer.ledger.update` | PUT | `ledgerUpdate` | `Customer.ledger.edit` | যাচাই করা sale/payment entry update করে |
| `customer.ledger.destroy` | DELETE | `ledgerDestroy` | `Customer.ledger.delete` | entry মুছে; payment history থাকলে তা cascade-এ মুছে যায় |

Permission-গুলো [`database/seeders/PermissionSeederTable.php`](./database/seeders/PermissionSeederTable.php)-এ সংজ্ঞায়িত। ব্যবহারকারীর role-এ প্রাসঙ্গিক permission না থাকলে route middleware অনুরোধ প্রত্যাখ্যান করে। Ledger page-ও `@can` দিয়ে add, payment, edit ও delete control আড়াল করে।

## ৩. Controller-এর কাজ

ফাইল: [`app/Http/Controllers/CustomerController.php`](./app/Http/Controllers/CustomerController.php)

### Ledger-সংশ্লিষ্ট function

- `ledger($id)` customer, দায়িত্বপ্রাপ্ত employee, ledger entries, entry-র employee/receiver এবং date-ordered payment history eager-load করে। Employee তালিকা এবং মোট sale, মোট received payment ও opening due-সহ customer due হিসাব করে `customerLedger` view-তে পাঠায়।
- `ledgerStore(Request $request)` entry type, date, sale field, payment amount ও employee ID validate করে। Customer row lock করে transaction-এর মধ্যে নতুন entry বানায়। Sale total server-এ quantity × unit price থেকে হিসাব হয়; cash/full payment হলে total-টাই received amount, due sale-এ দেওয়া payment amount ধরা হয়। Sale total-এর বেশি payment বা current customer due-এর বেশি standalone payment reject হয়। Standalone payment opening due বা নির্দিষ্ট sale-এ বরাদ্দ না করা পুরোনো due কমাতে ব্যবহার করা যায়।
- `ledgerEdit($id)` entry ও payment history আনে, সংশ্লিষ্ট customer এবং সব ledger row-সহ একই page legacy direct-edit mode-এ render করে। Ledger table-এর Edit button এখন reload ছাড়া modal খোলে।
- `ledgerUpdate(Request $request, $id)` transaction এবং customer/ledger row lock ব্যবহার করে edit করে। Sale-এ product, quantity, unit price, date, invoice ও employee পরিবর্তন করা যায়; আগে আদায় করা অর্থ অপরিবর্তিত থাকে। নতুন sale total paid amount-এর নিচে নামানো যায় না এবং due পুনর্গণনা হয়। Standalone payment entry-তে date/amount/payer পরিবর্তন করা যায়, তবে amount customer-এর বাকি due অতিক্রম করতে পারে না।
- `ledgerPaymentStore(Request $request, $id)` ভবিষ্যৎ নয় এমন payment date ও শূন্যের বেশি amount validate করে। শুধু sale entry-তে payment নেয়। Transaction ও row lock-এর মধ্যে sale due পরীক্ষা করে; due-এর বেশি amount বাতিল করে। সফল হলে `customer_ledger_payments`-এ date/amount/receiver/note রাখে এবং parent sale-এর aggregate `payment_amount` ও `due_amount` আপডেট করে।
- `ledgerDestroy($id)` entry মুছে customer ledger page-এ ফেরায়। Sale entry-র payment history foreign-key cascade দিয়ে মুছে যায়।
- `ledgerInvoice($id)` customer, employee, receiver ও payment history eager-load করে। invoice number না থাকলে `CUS-` prefix ও padded ledger ID দিয়ে reference বানিয়ে print view-তে পাঠায়।
- `moneyToCents($amount)` amount-কে integer পয়সায় রূপান্তর করে, যাতে due/payment comparison-এ floating-point হিসাবের ভুল না হয়।

### Combined voucher report থেকে installment voucher মুছলে

ফাইল: [`app/Http/Controllers/CombinedVoucherReportController.php`](./app/Http/Controllers/CombinedVoucherReportController.php), `destroy()` ও `deleteCustomerPayment()`।

Customer sale invoice-এর পরবর্তী কিস্তির voucher-ও parent `CustomerLedger`-এর সঙ্গে যুক্ত থাকে। তাই শুধু `voucherable_type` দেখে sale invoice খুঁজলে installment voucher মুছতে গিয়ে ভুল করে সম্পূর্ণ invoice void হয়ে যেতে পারে; invoice ও ledger মুছে গেলে `/customer/ledger/{id}/invoice`-এ 404 দেখা যায়।

এখন invoice void করার আগে voucher-এর customer ledger ID, payment date ও amount দিয়ে `customer_ledger_payments`-এ কিস্তি খোঁজা হয়। একই date ও amount-এর initial voucher-ও থাকলে voucher ID-র সৃষ্টির ক্রম ও matching row-এর সংখ্যা দিয়ে initial voucher-কে আলাদা চেনা হয়। কিস্তি voucher হলে invoice-void branch বাদ পড়ে; transaction-এর মধ্যে `deleteCustomerPayment()` কেবল সেই payment history ও voucher মুছে, ledger-এর `payment_amount` থেকে অঙ্কটি বাদ দেয় এবং `due_amount`-এ যোগ করে। অন্যদিকে, initial sale voucher মুছলে আগের invoice-void আচরণ বজায় থাকে।

```php
$matchingPayments = CustomerLedgerPayment::query()
    ->where('customer_ledger_id', $voucher->voucherable_id)
    ->whereDate('payment_date', $voucher->voucher_date)
    ->where('amount', $voucher->amount)
    ->count();

$matchingVouchers = VoucherEntry::query()
    ->where('voucherable_type', CustomerLedger::class)
    ->where('voucherable_id', $voucher->voucherable_id)
    ->where('voucher_type', $voucher->voucher_type)
    ->whereDate('voucher_date', $voucher->voucher_date)
    ->where('amount', $voucher->amount)
    ->orderBy('id')
    ->pluck('id');

$initialVoucherCount = max($matchingVouchers->count() - $matchingPayments, 0);
$voucherIndex = $matchingVouchers->search($voucher->id);
$isCustomerInstallment = $voucherIndex !== false
    && $voucherIndex >= $initialVoucherCount;
```

এই নির্ণয়ের জন্য Blade-এ confirmation message-ও বদলানো হয়েছে: কিস্তির voucher মুছলে due ফেরত আসে, আর initial sale voucher মুছলে invoice void হয়। নতুন route, model relation, service বা migration প্রয়োজন হয়নি—বর্তমান payment history, voucher link এবং transaction-ভিত্তিক rollback logic ব্যবহার করা হয়েছে।

Regression test: [`tests/Feature/CombinedVoucherReportTest.php`](./tests/Feature/CombinedVoucherReportTest.php)-এর `deleting a customer installment voucher preserves its sale invoice and restores ledger due` test invoice-এ linked installment voucher মুছে, paid/due balance, payment history, voucher row এবং invoice page-এ 404 না হওয়া যাচাই করে। Test user-এর invoice-void permission-ও সক্রিয় রাখা হয়, যাতে আগের branch-এ invoice void হওয়ার bug-টি ধরা পড়ে।

### Voucher head বদলালে invoice-এর Payment Method

Combined voucher report-এ `Bank Transaction`-কে `MFS Transaction` করে save করলে আগে শুধু voucher head বদলাত; `customer_ledger_payments.payment_method` পুরোনো `bank`-ই থাকত। তাই customer ledger invoice-এর Payment History-তেও পুরোনো method দেখা যেত।

এখন `CombinedVoucherReportController`-এর `paymentMethodForVoucherHead()` voucher head-কে `bank`, `mfs` বা `cash` value-তে রূপান্তর করে `updateCustomerPayment()`-এ পাঠায়। Child installment থাকলে তার payment date/amount-এর সঙ্গে payment method-ও একই transaction-এ update হয়। Initial payment হলে child history না থাকায় parent ledger এবং linked sale invoice-এর payment method update হয়। Voucher amount না বদলালে paid ও due total অপরিবর্তিত থাকে।

```php
return match ($voucherHead) {
    'CashAtBank', 'Bank Transaction' => 'bank',
    'MFS', 'MFS Transaction' => 'mfs',
    'Cash' => 'cash',
    default => null,
};
```

`customerLedgerInvoice.blade.php` আগে থেকেই payment history-র `payment_method` দেখায়; তাই model, migration বা service বদলানোর প্রয়োজন হয়নি। Regression test [`tests/Feature/CombinedVoucherReportTest.php`](./tests/Feature/CombinedVoucherReportTest.php)-এ voucher head MFS-এ বদলে child payment method এবং invoice page-এর `MFS` প্রদর্শন যাচাই করে।

### Customer management-এর অন্য function

- `index()` customer তালিকা, employee এবং ledger summary নিয়ে customer index render করে।
- `create()` employee তালিকাসহ নতুন customer form দেখায়।
- `store()` customer input validate করে customer তৈরি করে; customer code না থাকলে ID থেকে code বানায়।
- `edit()` employee তালিকাসহ customer edit form দেখায়।
- `update()` customer-এর profile field validate ও সংরক্ষণ করে।
- `destroy()` customer record মুছে customer list-এ ফেরায়।

এই কাজ customer profile-এর CRUD logic পরিবর্তন করে না।

## ৪. Model ও Relationship

### Customer

ফাইল: [`app/Models/Customer.php`](./app/Models/Customer.php)

- `employee()` — `employee_id` দিয়ে `users` table-এর দায়িত্বপ্রাপ্ত কর্মীর সঙ্গে `belongsTo` relation।
- `ledgers()` — customer-এর সব `CustomerLedger` row-এর `hasMany` relation।

### CustomerLedger

ফাইল: [`app/Models/CustomerLedger.php`](./app/Models/CustomerLedger.php)

- `$fillable` sale/payment row তৈরিতে অনুমোদিত customer, entry, amount, employee, receiver ও note field নির্ধারণ করে।
- `$casts` `sale_date`-কে date এবং money field-গুলোকে দুই decimal-এর decimal হিসেবে দেয়।
- `customer()` — ledger row-এর customer-কে `belongsTo` হিসেবে ফেরায়।
- `employee()` — `employee_id` দিয়ে sale-সংশ্লিষ্ট employee-কে `belongsTo` হিসেবে ফেরায়।
- `receiver()` — `received_by` দিয়ে payment গ্রহণকারী user-কে `belongsTo` হিসেবে ফেরায়।
- `payments()` — পরবর্তী কিস্তির `CustomerLedgerPayment` row-গুলো `hasMany` হিসেবে ফেরায়; নতুন payment date ও ID অনুযায়ী আগে আসে।

### CustomerLedgerPayment

ফাইল: [`app/Models/CustomerLedgerPayment.php`](./app/Models/CustomerLedgerPayment.php)

- `$fillable` parent ledger ID, payment date, amount, receiver ও note mass assignment-এর জন্য অনুমোদন করে।
- `$casts` payment date-কে date এবং amount-কে decimal value করে।
- `ledger()` — payment history-কে তার sale ledger row-র সঙ্গে `belongsTo` করে।
- `receiver()` — payment গ্রহণকারী user-কে `belongsTo` করে।

এই payment history শুধু sale তৈরি হওয়ার পরের অতিরিক্ত কিস্তির রেকর্ড। Sale তৈরির সময়ের প্রথম payment parent `customer_ledgers.payment_amount`-এ থাকে; parent-এর aggregate payment amount-এ প্রথম payment ও পরবর্তী কিস্তি—দুটিই অন্তর্ভুক্ত।

## ৫. Database Migration

### Customer table

ফাইল: [`database/migrations/2026_07_06_073506_create_customers_table.php`](./database/migrations/2026_07_06_073506_create_customers_table.php)

- customer-এর name, phone, email, address, type, employee, shop name, customer code, opening due, status ও notes রাখে।
- `employee_id` `users` table-কে reference করে; user মুছলে employee foreign key null হয়।
- `customer_code` unique এবং nullable।
- `opening_due` শুরুতে customer-এর পূর্ববর্তী বকেয়া রাখে।
- এই migration এই feature-এর জন্য পরিবর্তন করা হয়নি।

### Customer ledger table

ফাইল: [`database/migrations/2026_10_11_000001_create_customer_ledgers_table.php`](./database/migrations/2026_10_11_000001_create_customer_ledgers_table.php)

- `customer_id` customer-কে reference করে; customer মুছলে তার ledger cascade-এ মুছে যায়।
- `employee_id` ও `received_by` user reference; user মুছলে সংশ্লিষ্ট reference null হয়।
- `entry_type` sale বা payment আলাদা করে।
- `sale_date`, `invoice_no`, `product_name`, `paid_by`, `quantity`, `unit_price`, `total_amount`, `payment_type`, `payment_amount`, `due_amount`, `notes` transaction-এর তথ্য রাখে।
- এই বিদ্যমান migration-এ নতুন edit/payment-history feature-এর জন্য পরিবর্তন করা হয়নি।

### নতুন Customer payment history table

ফাইল: [`database/migrations/2026_10_17_000002_create_customer_ledger_payments_table.php`](./database/migrations/2026_10_17_000002_create_customer_ledger_payments_table.php)

- `customer_ledger_id` sale ledger-কে reference করে; sale মুছলে সংশ্লিষ্ট কিস্তির history cascade-এ মুছে যায়।
- `payment_date` ও `amount` প্রতিটি অতিরিক্ত কিস্তির প্রকৃত তারিখ ও পরিমাণ রাখে।
- `received_by` user-কে reference করে; user মুছলে history রেখে receiver null হয়।
- `notes` payment-এর ঐচ্ছিক মন্তব্য; timestamps record তৈরির/পরিবর্তনের সময় রাখে।
- `down()` rollback-এ কেবল `customer_ledger_payments` table সরায়; পুরোনো customer বা ledger data মুছে না।

## ৬. Ledger Blade

### Ledger page

ফাইল: [`resources/views/backend/customer/customerLedger.blade.php`](./resources/views/backend/customer/customerLedger.blade.php)

- Customer-এর contact/employee তথ্য এবং total sale, payment ও due summary দেখায়।
- Permission থাকলে sale বা standalone payment entry form দেখায়। JavaScript entry type অনুযায়ী sale field ও payer field দেখায়, payment amount/receiver-এর `required` ও minimum amount সামঞ্জস্য করে।
- Sale entry-তে `quantity × unit_price` server-side-এ total হয়; browser পাঠানো due amount-কে হিসাবের উৎস ধরা হয় না।
- Standalone payment opening due বা unallocated balance কমায়। Sale row-র `Receive Payment` form নির্দিষ্ট sale-এর due-তে কিস্তি যোগ করে।
- Entry table date, invoice, product/payment description, quantity, total, received amount, due, payment type, employee ও receiver দেখায়।
- Sale row-এর অতিরিক্ত payment থাকলে expandable Payment History-তে date, amount, receiver ও note দেখা যায়।
- Invoice/receipt link print view খোলে। Edit ও Delete action কেবল সংশ্লিষ্ট permission থাকলে দেখা যায়; Delete `DELETE` request পাঠায় এবং confirmation চায়।
- Table-এর Edit button একই পৃষ্ঠায় modal খোলে। Sale entry-তে sale field এবং standalone payment entry-তে payment field দেখা যায়; aggregate received amount sale edit-এ পরিবর্তন হয় না। পুরোনো `customer.ledger.edit` URL সরাসরি খুললে legacy inline form-ও সচল থাকে।
- Controller-এর session success message এবং validation error view-তে দেখানো হয়।

### Printable invoice/receipt

ফাইল: [`resources/views/backend/customer/customerLedgerInvoice.blade.php`](./resources/views/backend/customer/customerLedgerInvoice.blade.php)

- `entry_type=sale` হলে product, quantity, unit price, total, aggregate received amount, due এবং অতিরিক্ত payment history-সহ invoice দেখায়।
- `entry_type=payment` হলে received amount, payer, receiver ও note-সহ payment receipt দেখায়।
- Customer contact/code, invoice reference, transaction date, print/back control ও print CSS ব্যবহার করে।
- Print stylesheet dashboard navigation/control লুকিয়ে শুধু invoice বা receipt কাগজে রাখে।

## ৭. Balance ও নিরাপত্তার নিয়ম

- Customer-এর মোট due = opening due + সব ledger sale total − সব ledger payment amount।
- Sale row-এর due = sale total − সেই sale-এ aggregate received amount।
- Linked installment parent row-র `payment_amount` বাড়ায়; তাই summary-তে payment history আবার যোগ করা হয় না।
- Standalone payment row-র total ও due শূন্য থাকে; তার payment amount customer-level due কমায়।
- Sale-এর total আগে পাওয়া payment-এর নিচে নামানো যায় না।
- Linked installment sale-এর due ছাড়াতে পারে না; standalone payment customer-এর মোট due ছাড়াতে পারে না।
- Money validation integer পয়সায় হয়; database-এ decimal currency field-এ সংরক্ষিত হয়।
- নতুন payment history migration চালাতে হবে: `php artisan migrate`।

## ৮. পরিবর্তিত ফাইলে inline comment

নতুন controller calculation, route permission, migration column, model relationship এবং feature test-এ বাংলা inline comment যোগ করা হয়েছে। Blade-এ comment মূলত শর্ত, payment history ও print behavior-এর মতো logic block-এ রাখা হয়েছে; প্রতিটি static HTML tag-এ comment যোগ করা হয়নি, যাতে template পাঠযোগ্য থাকে।

## ৯. Customer Ledger Edit modal

Ledger History-তে Edit চাপলে এখন page reload ছাড়াই modal খোলে। Sale এবং standalone payment entry-র editable field আলাদা: sale-এ date, invoice, product, quantity, unit price, employee, receiver ও notes; standalone payment-এ date, invoice, amount, paid by, receiver ও notes। উভয় ক্ষেত্রেই `customer.ledger.update` route-এর বর্তমান `ledgerUpdate` logic চলে। Validation error হলে `ledger_id` দিয়ে modal ও আগের input পুনরুদ্ধার হয়।

### ৯.১ Row button

Row-এর values escaped `data-*` attribute-এ রাখা হয়। JavaScript এগুলো modal-এ বসায় এবং update URL-কে form action বানায়।

```blade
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
```

### ৯.২ Form ও entry-ভেদে field

Form `PUT` request পাঠায়। `data-ledger-sale-fields` ও `data-ledger-payment-fields` চিহ্নিত অংশ JavaScript entry type অনুযায়ী দেখায়; অদৃশ্য অংশের input disable থাকে, তাই ভুল entry-type-এর field update request-এ যায় না।

```blade
<form id="customerLedgerEditForm" method="POST" action="">
    @csrf
    @method('PUT')
    <input type="hidden" name="ledger_id" id="customerLedgerEditId">
    <input type="date" name="sale_date" id="customerLedgerEditDate" required>
    <input type="text" name="invoice_no" id="customerLedgerEditInvoice">

    <div data-ledger-sale-fields>
        <input type="text" name="product_name" id="customerLedgerEditProduct">
        <input type="number" name="quantity" id="customerLedgerEditQuantity" min="1" step="1">
        <input type="number" name="unit_price" id="customerLedgerEditUnitPrice" min="0" step="0.01">
        <input type="text" id="customerLedgerEditPaymentType" readonly>
        <select name="employee_id" id="customerLedgerEditEmployee">
            <option value="">Select employee</option>
            @foreach ($employees as $employee)
                <option value="{{ $employee->id }}">{{ $employee->name }}</option>
            @endforeach
        </select>
    </div>

    <div data-ledger-payment-fields>
        <input type="number" name="payment_amount" id="customerLedgerEditPaymentAmount"
            min="0.01" step="0.01">
        <input type="text" name="paid_by" id="customerLedgerEditPaidBy">
    </div>

    <select name="received_by" id="customerLedgerEditReceiver">
        <option value="">Select receiver</option>
        @foreach ($employees as $employee)
            <option value="{{ $employee->id }}">{{ $employee->name }}</option>
        @endforeach
    </select>
    <textarea name="notes" id="customerLedgerEditNotes"></textarea>
</form>
```

প্রতিটি input-এর label, Bootstrap layout, field-specific `@error` message, validation summary, Cancel এবং Update button modal template-এ আছে। Payment type কেবল sale-এ দেখানো হয় এবং `readonly`; Controller নতুন total ও due server-এ হিসাব করে।

### ৯.৩ Modal JavaScript

`show.bs.modal` event-এর `relatedTarget` থেকে নির্বাচিত button পাওয়া যায়। Entry type অনুযায়ী sale/payment input দেখা ও enable হয়। Validation redirect-এর পর modal পুনরায় খুলে Laravel-এর `old()` value বসানো হয়।

```javascript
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
```

### ৯.৪ Controller, model ও test-এর বাংলা ব্যাখ্যা

```php
// তালিকার Edit modal সরাসরি update route ব্যবহার করে; পুরোনো edit URL-ও inline form-এর জন্য সচল রাখা হয়েছে।
$ledger = CustomerLedger::with(['payments.receiver'])->findOrFail($id);

// Modal এবং পুরোনো inline form একই validation ও transaction logic ব্যবহার করে।
$ledger = CustomerLedger::findOrFail($id);
```

`CustomerLedger::$fillable`-এর অনুমোদিত field-এর তালিকা অপরিবর্তিত; model-এ শুধু এই modal ও edit flow বোঝানোর বাংলা comment যোগ হয়েছে। Controller-এর ledger arithmetic বা update rules বদলায়নি।

Feature test sale এবং standalone payment—দুই entry-র edit button-এ আলাদা type/data ও যথাযথ update route render হওয়া যাচাই করে। অন্য test existing update endpoint দিয়ে sale edit করার পর received amount অপরিবর্তিত থাকা এবং due পুনর্গণনা হওয়া নিশ্চিত করে।

```php
test('customer ledger edit buttons provide modal data for sale and standalone payment entries', function () {
    $user = customerLedgerUserWithPermissions(['customer.ledger', 'Customer.ledger.edit']); // ledger page ও Edit action-এর অনুমতি দেয়।
    $customer = Customer::create(['name' => 'Edit Modal Customer', 'customer_type' => 'temporary', 'status' => 1]); // modal test-এর customer তৈরি করে।
    $sale = CustomerLedger::create([
        'customer_id' => $customer->id,
        'entry_type' => 'sale',
        'sale_date' => today()->toDateString(),
        'invoice_no' => 'INV-EDIT-MODAL-001',
        'product_name' => 'Modal Sale Product',
        'quantity' => 2,
        'unit_price' => 25,
        'total_amount' => 50,
        'payment_type' => 'due',
        'payment_amount' => 10,
        'due_amount' => 40,
    ]); // editable sale entry তৈরি করে।
    $payment = CustomerLedger::create([
        'customer_id' => $customer->id,
        'entry_type' => 'payment',
        'sale_date' => today()->toDateString(),
        'invoice_no' => 'REC-EDIT-MODAL-001',
        'payment_amount' => 15,
        'paid_by' => 'Modal Test Payer',
        'received_by' => $user->id,
    ]); // editable standalone payment entry তৈরি করে।

    // একই modal-এর trigger-এ দুই ধরনের entry-র সঠিক update URL ও input value যাচাই করে।
    $this->actingAs($user)
        ->get(route('customer.ledger', $customer->id))
        ->assertOk()
        ->assertSee('id="customerLedgerEditModal"', false)
        ->assertSee('data-ledger-edit-id="'.$sale->id.'"', false)
        ->assertSee('data-update-url="'.route('customer.ledger.update', $sale->id).'"', false)
        ->assertSee('data-entry-type="sale"', false)
        ->assertSee('data-product-name="Modal Sale Product"', false)
        ->assertSee('data-ledger-edit-id="'.$payment->id.'"', false)
        ->assertSee('data-update-url="'.route('customer.ledger.update', $payment->id).'"', false)
        ->assertSee('data-entry-type="payment"', false)
        ->assertSee('data-paid-by="Modal Test Payer"', false)
        ->assertSee('name="payment_amount"', false)
        ->assertSee('name="product_name"', false);
});
```
