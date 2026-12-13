# Dashboard Metrics - শেখার নোট

ড্যাশবোর্ডে দৈনিক, সাপ্তাহিক ও মাসিক **Purchase, Revenue, Due, Total Expense** এই ক্রমে চারটি আর্থিক card, Net Profit card এবং icon, **Currently Product Stock in Store** label ও সব পণ্যের বর্তমান মজুদের যোগফল-সহ একটি stock card থাকে। Stock card-এর সংখ্যা `products.unit`-এর যোগফল; currency নয়। Revenue column/Profit line-সহ Profit Trend chart Daily, Weekly, Monthly ও Yearly দিয়ে filter হয়; দুটি Top-5 table আগের মতো থাকে। এই হিসাব read-only query দিয়ে হয়; business data লেখা বা পরিবর্তন করা হয় না।

### Product Stock কার্ড

- ধাপ ১ — `DashboardConrtoller`-এ `Product` model import করে `products.unit` column-এর সব মান একবার যোগ করা হয়। `(int)` cast দিয়ে যোগফল পূর্ণসংখ্যা করা হয়। `totalProductStock`-কে view-র `compact()` data-তে পাঠানো হয়, যাতে Blade-এ variable-টি পাওয়া যায়।

```php
use App\Models\Product;

// products.unit-এ থাকা সব পণ্যের বর্তমান মজুদ একবার যোগ করে dashboard card-এ পাঠানো হয়।
$totalProductStock = (int) Product::query()->sum('unit');

// হিসাব করা stock-সহ dashboard-এর প্রয়োজনীয় data Blade view-তে পাঠানো হয়।
return view('dashboard.dashboard-body', compact(
    'metrics',
    'profitChart',
    'topProducts',
    'topEmployees',
    'totalProductStock'
));
```

- ধাপ ২ — Blade-এ পাঁচটি আর্থিক card-এর পাশে ষষ্ঠ card যোগ হয়। `bx-package` icon পণ্যের চিহ্ন; label-টি stock card-কে চিনতে সাহায্য করে; `number_format()` হাজারের ঘরে separator বসায়। Stock সংখ্যা মুদ্রা চিহ্ন ছাড়া থাকে। `aria-label` screen reader-কে সংখ্যাটির অর্থ জানায়, আর icon-টি `aria-hidden` হওয়ায় screen reader-এ অপ্রয়োজনীয় নাম পড়ে না।

```blade
<div class="col d-flex">
    <div class="glass-card border-primary dashboard-metric-card w-100">
        <div class="text-center card-body d-flex flex-column justify-content-between">
            {{-- পণ্যের মজুদের পরিচিত icon হিসেবে package চিহ্ন দেখানো হয়। --}}
            <div class="text-white widgets-icons-2 rounded-circle bg-gradient-blues mx-auto mb-2">
                <i class="bx bx-package" aria-hidden="true"></i>
            </div>
            <div>
                {{-- Stock card-এর পরিচিতি এবং বর্তমান মজুদের যোগফল আলাদা করে দেখানো হয়। --}}
                <p class="mb-1 text-secondary fw-semibold">Currently Product Stock in Store</p>
                <h4 class="my-1 text-primary fw-bold" aria-label="Product stock in store">
                    {{ number_format($totalProductStock) }}
                </h4>
            </div>
        </div>
    </div>
</div>
```

- ধাপ ৩ — Test-এ stock `7` ও `8`-সহ দুটি Product তৈরি হয়। Dashboard request-এর response দিয়ে পরীক্ষা করা হয় controller মোট `15` পাঠিয়েছে, view stock label ও icon render করেছে, এবং সংখ্যাটি text হিসেবে আছে।

```php
test('dashboard shows the summed product stock with its icon and title', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(Permission::findOrCreate('Dashboard', 'web'));
    $categoryId = DB::table('product_categories')->insertGetId(['category_name' => 'Dashboard Stock Category']);
    $brandId = DB::table('brands')->insertGetId(['name' => 'Dashboard Stock Brand']);

    foreach ([7, 8] as $stock) {
        Product::create([
            'productName' => 'Dashboard Stock Product '.$stock,
            'product_categorie_id' => $categoryId,
            'brand_id' => $brandId,
            'price' => 100,
            'unit' => (string) $stock,
            'stock_unit' => 'Unit',
        ]);
    }

    // Test-এ নিশ্চিত করা হয় দুই পণ্যের মজুদ যোগ হয়ে 15 হয় এবং stock card-এ icon ও পরিচিতি থাকে।
    $this->actingAs($user)
        ->get(route('dashboardbody'))
        ->assertOk()
        ->assertViewHas('totalProductStock', 15)
        ->assertSee('aria-label="Product stock in store">', false)
        ->assertSeeText('15')
        ->assertSeeText('Currently Product Stock in Store')
        ->assertSee('bx-package', false);
});
```

এই test চালাতে command:

```powershell
php artisan test tests/Feature/DashboardMetricsTest.php
```

Test database হিসেবে SQLite ব্যবহার করলে PHP-তে `pdo_sqlite` driver সক্রিয় থাকতে হবে।

### কোন কোন code layer পরিবর্তিত হয়েছে

- **Controller — পরিবর্তিত:** `app/Http/Controllers/DashboardConrtoller.php`-এ product stock sum এবং view data পাঠানোর code যোগ হয়েছে। নতুন query কেবল read করে; database update করে না।
- **Blade — পরিবর্তিত:** `resources/views/dashboard/dashboard-body.blade.php`-এ stock icon, label ও সংখ্যা দেখানোর card যোগ হয়েছে। Dashboard-এর ছয়টি card-কে এক সারিতে সাজানোর জন্য grid-এ `row-cols-xl-6` আছে।
- **Feature test — পরিবর্তিত:** `tests/Feature/DashboardMetricsTest.php`-এ stock sum এবং card-এর icon/label/number যাচাই করার test যোগ হয়েছে। বাংলার comment test-এর উদ্দেশ্য বলে।
- **Model — পরিবর্তন হয়নি:** বিদ্যমান `Product` model-এর `unit` field এবং `stockQuantity()`-এর আচরণই যথেষ্ট; নতুন relation বা accessor দরকার হয়নি।
- **Migration — পরিবর্তন হয়নি:** `products.unit` column আগে থেকেই আছে; schema পরিবর্তন বা migration চালানো লাগবে না।
- **Route — পরিবর্তন হয়নি:** আগের `dashboardbody` route-ই controller থেকে view-তে যায়।
- **Service — পরিবর্তন হয়নি:** এই একক aggregate-এর জন্য নতুন service যোগ করলে অপ্রয়োজনীয় abstraction হতো।

নতুন/পরিবর্তিত PHP ও Blade অংশে বাংলা comments রাখা হয়েছে। শেখার সুবিধার জন্য উপরের code snippets এই feature-এ পরিবর্তিত অংশগুলো দেখায়; controller-এর অন্য dashboard হিসাবগুলো অপরিবর্তিত।

## তারিখের সীমা ও KPI

- **Daily:** আজকের calendar day, server/application timezone অনুযায়ী।
- **Weekly:** চলতি সপ্তাহ সোমবার থেকে রবিবার; সপ্তাহের শুরু ধরা হয়, পরের সপ্তাহের শুরুর আগ পর্যন্ত।
- **Monthly:** চলতি calendar month; পরের মাসের প্রথম দিনের আগ পর্যন্ত।
- প্রতিটি range-এ start অন্তর্ভুক্ত এবং end বাদ, ফলে দিনের শেষ সময়ের record-ও সঠিকভাবে ধরা হয়।
- **Total Revenue:** `subtotal - discount_amount + vat_amount`; আগের customer due নতুন sale revenue হিসেবে পুনরায় গণনা হয় না।
- **Total Due:** সময়সীমার sale invoice-গুলোর `due_amount` যোগফল।
- **Purchase:** সময়সীমার মধ্যে তৈরি supplier ledger entry-র `total` যোগফল। Supplier ledger schema-তে আলাদা purchase date নেই, তাই entry-র `created_at` ব্যবহৃত হয়।
- **Employee Voucher Cost:** `employee_payment_vouchers.amount` যোগফল, `payment_date` অনুযায়ী।
- **Debit Voucher Cost:** `voucher_entries.amount`-এর debit type যোগফল, `voucher_date` অনুযায়ী।
- **Credit Voucher Income:** `voucher_entries.amount`-এর credit type যোগফল, `voucher_date` অনুযায়ী।
- **Total Expense:** `Employee Voucher Cost + Debit Voucher Cost - Credit Voucher Income`।
- **Profit:** `Revenue - Purchase - Total Expense`। এই একই সূত্র daily, weekly ও monthly period-এ আলাদাভাবে চলে।
- **Profit Trend chart:** Revenue-কে column এবং হিসাব করা Profit-কে line হিসেবে দেখায়। Daily-তে আজকের total-এ একটি point; Weekly-তে চলতি সপ্তাহের প্রতিদিন; Monthly-তে চলতি মাসের প্রতিদিন; Yearly-তে চলতি বছরের প্রতি মাসের total থাকে। তারিখ-ভিত্তিক group না থাকলেও শূন্য amount-এর bucket chart-এ থাকে।

Revenue query-তে `subtotal - discount_amount + vat_amount` ব্যবহৃত হয়; আগের customer due আবার revenue হিসেবে ধরা হয় না। হিসাবটি business amount/date অনুসারে; product-এর বর্তমান ক্রয়মূল্যের ওপর নির্ভর করে না।

## Top tables

1. **Top Selling Products:** `sale_items`-এর snapshot product name ও quantity দিয়ে all-time sold quantity অনুযায়ী প্রথম ৫টি। Sales amount হলো ঐ পণ্যের `line_total`-এর যোগফল।
2. **Top Sales Employees:** invoice-এ থাকা employee ID অনুযায়ী all-time sales amount-এর প্রথম ৫ জন। Sales amount থেকে `previous_due` বাদ; employee মুছে গেলে বা ID না থাকলে `Unknown` দেখায়।

## Code path

- `routes/web.php`-এর `GET /dashboard` (`dashboard`) dashboard shell দেখায়; `GET /dashboard-body` (`dashboardbody`) card ও table-এর data load করে। দুই route-ই `auth` এবং `verified` middleware-এ সুরক্ষিত; নতুন route যোগ হয়নি।
- `DashboardConrtoller::dashboard()` shell view `dashboard.dashboard` ফেরায়।
- `DashboardConrtoller::dashboardbody()` daily/week/month-এর inclusive-start, exclusive-end date range বানায়। প্রতিটি card period-এ invoice থেকে revenue/due, supplier ledger থেকে purchase, employee voucher থেকে employee cost, এবং general voucher থেকে debit/credit যোগ করে; এরপর expense ও profit সূত্র প্রয়োগ করে। Chart-এর জন্য চলতি বছরের প্রতিদিনের aggregate নিয়ে চার filter-এর bucket বানায়। Top product ও employee ranking-ও তৈরি করে।
- একই controller method বর্তমান product stock-এর যোগফলও view-তে পাঠায়; এটি তারিখসীমা-ভিত্তিক financial KPI নয়।
- `DashboardConrtoller::dailyTotals()` date range-এ একটি source-এর amount date ধরে aggregate করে chart data তৈরির map দেয়।
- `resources/views/dashboard/dashboard-body.blade.php` পাঁচটি আর্থিক card-এ বড় monthly amount এবং নিচে weekly/daily amount দেখায়; ষষ্ঠ card-এ package icon, stock-এর label ও বর্তমান product stock-এর সংখ্যা থাকে। Chart period selector-এ chart-টি update হয়; Revenue column ও Profit line dataset দেখায়। একই view-তে Top Selling Products ও Top Sales Employees table থাকে।
- হিসাবের জন্য ব্যবহৃত model/table: `SaleInvoice`/`sale_invoices`, `Supplierledger`/`supplierledgers`, `EmployeePaymentVoucher`/`employee_payment_vouchers`, `VoucherEntry`/`voucher_entries`।
- সংশ্লিষ্ট relation: `SaleInvoice::customer()`, `SaleInvoice::employee()`, `SaleInvoice::items()`; `EmployeePaymentVoucher::employee()` ও `EmployeePaymentVoucher::createdBy()`; `VoucherEntry::createdBy()`; `Supplierledger::supplier()` ও `Supplierledger::product()`। Dashboard-এর period aggregate সরাসরি table/date/amount column-এ চলে, তাই এই relation eager-load করা হয় না; Top Sales Employees query `sale_invoices.user_id` দিয়ে `users` join করে।
- `routes/web.php`-এ আগের `dashboardbody` route-ই chart ও metrics load করে; নতুন route নেই। Chart data একই controller থেকে Blade-এ যায়; আলাদা API/controller route নেই।
- Dashboard পরিবর্তনের জন্য model, relation বা migration schema-তে কোনো পরিবর্তন প্রয়োজন হয়নি। ব্যবহৃত schema আগের migration-গুলোতেই তৈরি। Dashboard request-এ শুধু read query চলে; নতুন migration চালাতে হয় না।

## সংশ্লিষ্ট ফাইল

- `app/Http/Controllers/DashboardConrtoller.php`
- `resources/views/dashboard/dashboard-body.blade.php`
