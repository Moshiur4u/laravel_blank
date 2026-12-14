<?php

use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\CustomerLedgerPayment;
use App\Models\Organization;
use App\Models\Product;
use App\Models\SaleInvoice;
use App\Models\SaleItem;
use App\Models\User;
use App\Models\VoucherEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function customerLedgerUserWithPermissions(array $permissions): User
{
    $user = User::factory()->create(['email_verified_at' => now()]); // verified user customer ledger route-এ প্রবেশ করতে পারে।

    foreach ($permissions as $permission) { // test user-কে প্রয়োজনীয় route permission দেয়।
        $user->givePermissionTo(Permission::findOrCreate($permission, 'web')); // Spatie permission registry-তে permission নিশ্চিত করে।
    }

    return $user; // test request-এ ব্যবহারের user ফেরায়।
}

test('customer ledger and invoice show numbered products with their units and quantities', function () {
    $user = customerLedgerUserWithPermissions(['customer.ledger']); // ledger ও print view খোলার অনুমতি দেয়।
    $customer = Customer::create(['name' => 'Product List Customer', 'customer_type' => 'temporary', 'status' => 1]); // পরীক্ষার customer তৈরি করে।
    $categoryId = DB::table('product_categories')->insertGetId(['category_name' => 'Ledger Product Category']); // পণ্যের প্রয়োজনীয় category তৈরি করে।
    $brandId = DB::table('brands')->insertGetId(['name' => 'Ledger Product Brand']); // পণ্যের প্রয়োজনীয় brand তৈরি করে।
    $invoice = SaleInvoice::create([
        'invoice_no' => 'INV-LEDGER-PRODUCT-LIST',
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'user_id' => $user->id,
        'invoice_date' => now(),
        'subtotal' => 330,
        'discount_amount' => 0,
        'vat_amount' => 0,
        'ait_amount' => 0,
        'previous_due' => 0,
        'total_amount' => 330,
        'amount_paid' => 0,
        'due_amount' => 330,
    ]); // তিনটি item-কে যুক্ত করার মূল sale invoice তৈরি করে।

    $products = [
        ['name' => 'RJ45 CONNECTOR BOX', 'unit' => 'Box', 'quantity' => 1, 'unit_price' => 100],
        ['name' => 'SATA Data Cable', 'unit' => 'Pcs', 'quantity' => 3, 'unit_price' => 10],
        ['name' => 'Laser Toner 76A with chip', 'unit' => 'Pcs', 'quantity' => 1, 'unit_price' => 200],
    ]; // বাস্তব ledger উদাহরণের মতো এক invoice-এ একাধিক পণ্য রাখে।

    foreach ($products as $item) {
        $product = Product::create([
            'productName' => $item['name'],
            'product_categorie_id' => $categoryId,
            'brand_id' => $brandId,
            'price' => $item['unit_price'],
            'unit' => '20',
            'quantity_size' => $item['unit'],
        ]); // প্রতিটি পণ্যের নাম ও প্রদর্শিত unit সংরক্ষণ করে।
        SaleItem::create([
            'sale_invoice_id' => $invoice->id,
            'product_id' => $product->id,
            'product_name' => $product->productName,
            'quantity' => $item['quantity'],
            'unit_price' => $item['unit_price'],
            'line_total' => $item['quantity'] * $item['unit_price'],
        ]); // invoice-এর প্রতিটি পণ্যকে আলাদা sale item হিসেবে যুক্ত করে।
    }

    $ledger = CustomerLedger::create([
        'customer_id' => $customer->id,
        'sale_invoice_id' => $invoice->id,
        'entry_type' => 'sale',
        'sale_date' => today(),
        'invoice_no' => $invoice->invoice_no,
        'product_name' => 'Invoice item summary',
        'quantity' => 5,
        'unit_price' => 66,
        'total_amount' => 330,
        'payment_type' => 'due',
        'payment_amount' => 0,
        'due_amount' => 330,
    ]); // ledger entry-কে invoice ও তার item-গুলোর সঙ্গে যুক্ত করে।

    $expectedProducts = '1. RJ45 CONNECTOR BOX - Box × 1 2. SATA Data Cable - Pcs × 3 3. Laser Toner 76A with chip - Pcs × 1';
    $normalizeText = static fn (string $html): string => preg_replace(
        '/\s+/',
        ' ',
        html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5),
    ) ?? ''; // HTML tag ও formatting whitespace সরিয়ে দৃশ্যমান পণ্য-তালিকা যাচাইয়ের উপযোগী করে।

    $ledgerResponse = $this->actingAs($user)->get(route('customer.ledger', $customer->id))->assertOk(); // ledger table-টি render করে।
    $this->assertStringContainsString($expectedProducts, $normalizeText($ledgerResponse->getContent())); // ledger-এ সঠিক ক্রম, unit ও quantity নিশ্চিত করে।

    $invoiceResponse = $this->actingAs($user)->get(route('customer.ledger.invoice', $ledger->id))->assertOk(); // printable invoice render করে।
    $invoiceText = $normalizeText($invoiceResponse->getContent()); // invoice-এর দৃশ্যমান text-কে assertion-এর জন্য স্বাভাবিক করে।
    foreach ([
        '1 RJ45 CONNECTOR BOX - Box',
        '2 SATA Data Cable - Pcs',
        '3 Laser Toner 76A with chip - Pcs',
    ] as $expectedInvoiceProduct) {
        $this->assertStringContainsString($expectedInvoiceProduct, $invoiceText); // invoice-এ item-এর ক্রম ও unit নিশ্চিত করে।
    }
});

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

    // একই modal-এর trigger-এ sale ও standalone payment-এর নিজস্ব update URL ও input value আছে কি না যাচাই করে।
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

test('customer ledger records and edits sale payments while preventing overpayments', function () {
    $user = customerLedgerUserWithPermissions([
        'customer.ledger',
        'Customer.ledger.payment',
        'Customer.ledger.edit',
        'voucher.report.view',
    ]); // ledger দেখা ও payment লেখার access দেয়; edit permission আলাদাভাবে যাচাই হয়।
    $customer = Customer::create(['name' => 'Ledger Test Customer', 'customer_type' => 'temporary', 'status' => 1]); // payment flow-এর customer তৈরি করে।
    Organization::create([
        'name' => 'Customer Invoice Organization',
        'address' => 'Customer invoice test address',
        'phone' => '01700000001',
        'email' => 'customer-invoice@example.test',
    ]); // invoice header-এ organization details দেখানোর fixture তৈরি করে।

    $this->actingAs($user)->post(route('customer.ledger.store'), [ // due sale entry তৈরি করে।
        'customer_id' => $customer->id, // entry-টিকে নির্দিষ্ট customer-এর সঙ্গে যুক্ত করে।
        'entry_type' => 'sale', // ledger entry-কে sale হিসেবে চিহ্নিত করে।
        'sale_date' => now()->toDateString(), // sale-এর তারিখ পাঠায়।
        'product_name' => 'Test Product', // invoice-এ দেখানোর পণ্য।
        'quantity' => 2, // দুই unit বিক্রি করে।
        'unit_price' => 50, // প্রতি unit ৫০ টাকা।
        'payment_type' => 'due', // আংশিক/বাকি sale হিসেবে রেকর্ড করে।
        'payment_amount' => 30, // sale-এর সময় ৩০ টাকা জমা।
    ])->assertRedirect(route('customer.ledger', $customer->id)); // সফল entry customer ledger-এ ফেরায়।

    $ledger = CustomerLedger::query()->where('customer_id', $customer->id)->firstOrFail(); // তৈরি sale row আনে।
    expect((float) $ledger->total_amount)->toBe(100.0) // sale total ১০০ টাকা যাচাই করে।
        ->and((float) $ledger->payment_amount)->toBe(30.0) // initial payment ৩০ টাকা যাচাই করে।
        ->and((float) $ledger->due_amount)->toBe(70.0); // বাকি due ৭০ টাকা যাচাই করে।
    $this->assertDatabaseHas('voucher_entries', [
        'voucher_type' => 'credit',
        'expense_income_type' => $customer->name,
        'voucher_date' => now()->toDateString(),
        'amount' => '30.00',
        'created_by' => $user->id,
        'voucherable_type' => CustomerLedger::class,
        'voucherable_id' => $ledger->id,
    ]);

    $this->actingAs($user)->post(route('customer.ledger.payments.store', $ledger->id), [ // sale due-তে অতিরিক্ত payment নেয়।
        'payment_date' => now()->toDateString(), // payment date দেয়।
        'amount' => 20, // ২০ টাকা কিস্তি নেয়।
        'payment_method' => 'bank', // receipt-টি Bank মাধ্যমে নেয়।
        'notes' => 'CHK-20261201-001', // Bank receipt-এর check number রাখে।
    ])->assertRedirect(route('customer.ledger', $customer->id)); // payment শেষে ledger page-এ ফেরায়।

    expect((float) $ledger->fresh()->payment_amount)->toBe(50.0) // aggregate received ৫০ টাকা হয়।
        ->and((float) $ledger->fresh()->due_amount)->toBe(50.0) // অবশিষ্ট sale due ৫০ টাকা হয়।
        ->and(CustomerLedgerPayment::where('customer_ledger_id', $ledger->id)->count())->toBe(1); // payment history row সংরক্ষিত হয়।

    $payment = CustomerLedgerPayment::query()->where('customer_ledger_id', $ledger->id)->firstOrFail();
    expect($payment->payment_method)->toBe('bank')
        ->and($payment->notes)->toBe('CHK-20261201-001');
    $this->assertDatabaseHas('voucher_entries', [
        'voucher_type' => 'credit',
        'expense_income_type' => 'Bank Transaction',
        'amount' => '20.00',
        'voucherable_type' => CustomerLedger::class,
        'voucherable_id' => $ledger->id,
    ]);

    $this->actingAs($user)->put(route('customer.ledger.payments.update', $payment->id), [
        'payment_date' => now()->toDateString(),
        'amount' => 25,
    ])->assertForbidden();

    $user->givePermissionTo(Permission::findOrCreate('Customer.ledger.payment.edit', 'web'));
    $this->actingAs($user)->put(route('customer.ledger.payments.update', $payment->id), [
        'payment_date' => now()->toDateString(),
        'amount' => 25,
        'received_by' => $user->id,
        'notes' => 'CHK-UPDATED-001',
    ])->assertRedirect(route('customer.ledger', $customer->id));
    expect((float) $ledger->fresh()->payment_amount)->toBe(55.0)
        ->and((float) $ledger->fresh()->due_amount)->toBe(45.0)
        ->and((float) $payment->fresh()->amount)->toBe(25.0)
        ->and($payment->fresh()->payment_method)->toBe('bank')
        ->and($payment->fresh()->notes)->toBe('CHK-UPDATED-001');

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

    $this->assertDatabaseHas('voucher_entries', [
        'voucher_type' => 'credit',
        'expense_income_type' => 'Bank Transaction',
        'amount' => '25.00',
        'created_by' => $user->id,
    ]);

    $this->actingAs($user)
        ->get(route('voucher-report.combined', [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertViewHas('bankVoucherCount', 1)
        ->assertViewHas('cashAtBankTotal', 25.0);

    $this->actingAs($user)->get(route('customer.ledger.edit', $ledger->id)) // edit permission-সহ edit form খোলে।
        ->assertOk() // edit page সফলভাবে render হয়।
        ->assertSee('Edit Ledger Entry'); // edit form-এর শিরোনাম যাচাই করে।

    $this->actingAs($user)->post(route('customer.ledger.store'), [ // due-এর বেশি standalone payment চেষ্টা করে।
        'customer_id' => $customer->id, // একই customer-এর balance লক্ষ্য করে।
        'entry_type' => 'payment', // standalone receipt entry চায়।
        'sale_date' => now()->toDateString(), // payment date দেয়।
        'payment_amount' => 46, // outstanding ৪৫ টাকার বেশি পাঠায়।
        'received_by' => $user->id, // receiver নির্ধারণ করে।
    ])->assertSessionHasErrors('payment_amount'); // overpayment validation error নিশ্চিত করে।

    $this->actingAs($user)->get(route('customer.ledger.invoice', $ledger->id)) // sale invoice print view আনে।
        ->assertOk() // route access সফল হয়।
        ->assertSee('Payment History') // invoice-এ saved payment history দেখা যায়।
        ->assertSee('Payment Method')
        ->assertSee('Bank Check Number')
        ->assertSee('CHK-UPDATED-001')
        ->assertSee('Test Product') // invoice-এ sale product দেখা যায়।
        ->assertSee('customer-invoice-product', false) // product column-এ text wrapping class আছে।
        ->assertSee('customer-invoice-title', false) // invoice title ডান পাশের header column-এ আছে।
        ->assertSee('customer-invoice-fit-column', false) // Unit Price, Quantity ও Amount কলাম কন্টেন্ট অনুযায়ী সঙ্কুচিত হয়।
        ->assertSee('Customer Invoice Organization') // invoice header-এ organization name দেখা যায়।
        ->assertSee('Customer invoice test address') // organization address দেখা যায়।
        ->assertSee('01700000001') // organization phone দেখা যায়।
        ->assertSee('customer-invoice@example.test'); // organization email দেখা যায়।
});

test('customer receipt methods create channel-specific vouchers and require a bank check number', function () {
    $user = customerLedgerUserWithPermissions([
        'customer.ledger',
        'Customer.ledger.payment',
        'voucher.report.view',
    ]);
    $customer = Customer::create([
        'name' => 'Payment Method Customer',
        'customer_type' => 'temporary',
        'status' => 1,
    ]);
    $ledger = CustomerLedger::create([
        'customer_id' => $customer->id,
        'entry_type' => 'sale',
        'sale_date' => today()->toDateString(),
        'product_name' => 'Payment Method Product',
        'quantity' => 1,
        'unit_price' => 60,
        'total_amount' => 60,
        'payment_type' => 'due',
        'payment_amount' => 0,
        'due_amount' => 60,
    ]);

    $this->actingAs($user)->post(route('customer.ledger.payments.store', $ledger->id), [
        'payment_date' => today()->toDateString(),
        'amount' => 20,
        'payment_method' => 'bank',
    ])->assertSessionHasErrors('notes');
    expect(CustomerLedgerPayment::query()->where('customer_ledger_id', $ledger->id)->count())->toBe(0);

    foreach ([
        ['method' => 'cash', 'amount' => 10, 'notes' => null, 'head' => 'Cash'],
        ['method' => 'bank', 'amount' => 20, 'notes' => 'CHK-20261201-002', 'head' => 'Bank Transaction'],
        ['method' => 'mfs', 'amount' => 30, 'notes' => null, 'head' => 'MFS Transaction'],
    ] as $receipt) {
        $this->actingAs($user)->post(route('customer.ledger.payments.store', $ledger->id), [
            'payment_date' => today()->toDateString(),
            'amount' => $receipt['amount'],
            'payment_method' => $receipt['method'],
            'notes' => $receipt['notes'],
        ])->assertRedirect(route('customer.ledger', $customer->id));

        $this->assertDatabaseHas('voucher_entries', [
            'voucher_type' => 'credit',
            'expense_income_type' => $receipt['head'],
            'amount' => number_format((float) $receipt['amount'], 2, '.', ''),
            'voucherable_type' => CustomerLedger::class,
            'voucherable_id' => $ledger->id,
        ]);
    }

    $this->actingAs($user)
        ->get(route('voucher-report.combined', [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertViewHas('creditTotal', 10.0)
        ->assertViewHas('bankVoucherCount', 1)
        ->assertViewHas('cashAtBankTotal', 20.0)
        ->assertViewHas('mfsVoucherCount', 1)
        ->assertViewHas('mfsTotal', 30.0);
});

test('customer ledger edits preserve payment totals and deleting a sale cascades its payment history', function () {
    $user = customerLedgerUserWithPermissions(['customer.ledger', 'Customer.ledger.edit', 'Customer.ledger.delete']); // view/edit/delete access দেয়।
    $customer = Customer::create(['name' => 'Ledger Edit Customer', 'customer_type' => 'temporary', 'status' => 1]); // edit scenario-র customer তৈরি করে।
    $ledger = CustomerLedger::create([ // বিদ্যমান sale row তৈরি করে।
        'customer_id' => $customer->id, // sale-কে customer-এর সঙ্গে যুক্ত করে।
        'entry_type' => 'sale', // entry-র ধরন sale।
        'sale_date' => now()->toDateString(), // sale date।
        'product_name' => 'Editable Product', // edit form-এর পণ্যের নাম।
        'quantity' => 2, // initial quantity।
        'unit_price' => 50, // initial unit price।
        'total_amount' => 100, // initial total।
        'payment_type' => 'due', // sale-এর payment classification।
        'payment_amount' => 60, // already received amount।
        'due_amount' => 40, // current due।
    ]);
    CustomerLedgerPayment::create([ // history row sale-এর received aggregate-এর অংশ।
        'customer_ledger_id' => $ledger->id, // history-কে sale row-তে যুক্ত করে।
        'payment_date' => now()->toDateString(), // received date।
        'amount' => 20, // saved installment।
    ]);

    $this->actingAs($user)->put(route('customer.ledger.update', $ledger->id), [ // ইতিমধ্যে আদায়ের নিচে sale total নামাতে চেষ্টা করে।
        'sale_date' => now()->toDateString(), // অপরিবর্তিত sale date।
        'product_name' => 'Editable Product', // অপরিবর্তিত product।
        'quantity' => 1, // quantity কমায়।
        'unit_price' => 40, // new total ৪০ টাকা, paid amount ৬০ টাকার নিচে।
    ])->assertSessionHasErrors('unit_price'); // negative due ঠেকানোর validation নিশ্চিত করে।

    $this->actingAs($user)->put(route('customer.ledger.update', $ledger->id), [ // valid sale total দিয়ে update করে।
        'sale_date' => now()->toDateString(), // sale date বজায় রাখে।
        'product_name' => 'Updated Product', // product label পরিবর্তন করে।
        'quantity' => 1, // quantity পরিবর্তন করে।
        'unit_price' => 120, // total paid-এর বেশি রাখে।
    ])->assertRedirect(route('customer.ledger', $customer->id)); // update শেষে customer ledger-এ ফেরায়।

    expect((float) $ledger->fresh()->total_amount)->toBe(120.0) // নতুন total সংরক্ষিত হয়।
        ->and((float) $ledger->fresh()->due_amount)->toBe(60.0); // aggregate payment অপরিবর্তিত রেখে due গণনা হয়।

    $this->actingAs($user)->delete(route('customer.ledger.destroy', $ledger->id)) // ledger row DELETE route দিয়ে মুছে।
        ->assertRedirect(route('customer.ledger', $customer->id)); // delete-এর পর সংশ্লিষ্ট ledger-এ ফেরায়।

    expect(CustomerLedger::find($ledger->id))->toBeNull() // sale row মুছে গেছে।
        ->and(CustomerLedgerPayment::where('customer_ledger_id', $ledger->id)->exists())->toBeFalse(); // cascade-এ payment history মুছে গেছে।
});

test('deleting a customer ledger entry removes its vouchers from the combined report', function () {
    $user = customerLedgerUserWithPermissions([
        'Customer.ledger.delete',
        'voucher.report.view',
    ]);
    $customer = Customer::create([
        'name' => 'Voucher Delete Customer',
        'customer_type' => 'temporary',
        'status' => 1,
    ]);
    $ledger = CustomerLedger::create([
        'customer_id' => $customer->id,
        'entry_type' => 'sale',
        'sale_date' => '2026-10-26',
        'invoice_no' => 'INV-VOUCHER-DELETE-001',
        'product_name' => 'Voucher Delete Product',
        'quantity' => 1,
        'unit_price' => 50,
        'total_amount' => 50,
        'payment_type' => 'cash',
        'payment_amount' => 50,
        'due_amount' => 0,
    ]);
    $voucher = VoucherEntry::create([
        'voucher_code' => 'CRV-20261026-000006',
        'voucher_type' => 'credit',
        'expense_income_type' => $customer->name,
        'voucher_date' => '2026-10-26',
        'amount' => '50.00',
        'reference' => $ledger->invoice_no,
        'description' => 'Payment received from customer '.$customer->name,
        'created_by' => $user->id,
        'created_by_name' => $user->name,
    ]);

    $this->actingAs($user)
        ->delete(route('customer.ledger.destroy', $ledger->id))
        ->assertRedirect(route('customer.ledger', $customer->id));

    $this->assertDatabaseMissing('voucher_entries', ['id' => $voucher->id]);
    $this->assertDatabaseMissing('customer_ledgers', ['id' => $ledger->id]);
    $this->actingAs($user)
        ->get(route('voucher-report.combined', ['period' => 'daily', 'date' => '2026-10-26']))
        ->assertOk()
        ->assertDontSee('CRV-20261026-000006');
});
