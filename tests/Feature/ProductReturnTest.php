<?php

use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\Product;
use App\Models\ProductReturn;
use App\Models\SaleInvoice;
use App\Models\SaleItem;
use App\Models\User;
use App\Models\VoucherEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Database\Seeders\PermissionSeederTable;
use Database\Seeders\ProductReturnPermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('product returns restore stock and proportionally adjust due and refund voucher', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo([
        Permission::findOrCreate('product.return', 'web'),
        Permission::findOrCreate('product.return.report', 'web'),
        Permission::findOrCreate('sales.create', 'web'),
        Permission::findOrCreate('Voide_today_Invoice', 'web'),
        Permission::findOrCreate('sales.report', 'web'),
        Permission::findOrCreate('customer.ledger', 'web'),
        Permission::findOrCreate('voucher.edit', 'web'),
        Permission::findOrCreate('voucher.delete', 'web'),
        Permission::findOrCreate('voucher.report.view', 'web'),
        Permission::findOrCreate('Dashboard', 'web'),
    ]);
    $customer = Customer::create([
        'name' => 'Return Test Customer',
        'phone' => '01700000009',
        'customer_type' => 'temporary',
        'status' => 1,
    ]);
    $categoryId = DB::table('product_categories')->insertGetId(['category_name' => 'Return Test Category']);
    $brandId = DB::table('brands')->insertGetId(['name' => 'Return Test Brand']);
    $product = Product::create([
        'productName' => 'Return Test Product',
        'product_categorie_id' => $categoryId,
        'brand_id' => $brandId,
        'price' => 100,
        'unit' => '8',
        'stock_unit' => '10',
    ]);
    $invoice = SaleInvoice::create([
        'invoice_no' => 'INV-RETURN-TEST',
        'customer_id' => $customer->id,
        'customer_phone' => $customer->phone,
        'customer_name' => $customer->name,
        'user_id' => $user->id,
        'invoice_date' => now(),
        'subtotal' => 200,
        'discount_amount' => 20,
        'vat_amount' => 18,
        'ait_amount' => 0,
        'previous_due' => 0,
        'total_amount' => 198,
        'amount_paid' => 50,
        'due_amount' => 148,
        'payment_method' => 'mfs',
    ]);
    $walkInInvoice = SaleInvoice::create([
        'invoice_no' => 'INV-WALK-IN-TEST',
        'customer_id' => null,
        'customer_phone' => null,
        'customer_name' => null,
        'user_id' => $user->id,
        'invoice_date' => now(),
        'subtotal' => 0,
        'discount_amount' => 0,
        'vat_amount' => 0,
        'ait_amount' => 0,
        'previous_due' => 0,
        'total_amount' => 0,
        'amount_paid' => 0,
        'due_amount' => 0,
    ]);
    $saleItem = SaleItem::create([
        'sale_invoice_id' => $invoice->id,
        'product_id' => $product->id,
        'product_name' => $product->productName,
        'quantity' => 2,
        'unit_price' => 100,
        'line_total' => 200,
    ]);
    $ledger = CustomerLedger::create([
        'customer_id' => $customer->id,
        'sale_invoice_id' => $invoice->id,
        'employee_id' => $user->id,
        'received_by' => $user->id,
        'entry_type' => 'sale',
        'payment_method' => 'mfs',
        'sale_date' => today(),
        'invoice_no' => $invoice->invoice_no,
        'product_name' => $product->productName.' × 2',
        'quantity' => 2,
        'unit_price' => 100,
        'total_amount' => 198,
        'payment_type' => 'due',
        'payment_amount' => 50,
        'due_amount' => 148,
    ]);
    VoucherEntry::createWithCode([
        'voucher_type' => 'credit',
        'expense_income_type' => 'MFS Transaction',
        'voucher_date' => today(),
        'amount' => '50.00',
        'reference' => $invoice->invoice_no,
        'description' => 'Payment received from customer '.$customer->name,
        'created_by' => $user->id,
        'created_by_name' => $user->name,
        'voucherable_type' => CustomerLedger::class,
        'voucherable_id' => $ledger->id,
    ]);

    $this->actingAs($user)
        ->get(route('product-returns.search', ['q' => 'Return Test']))
        ->assertOk()
        ->assertJsonPath('customers.0.name', $customer->name);

    $this->actingAs($user)
        ->get(route('product-returns.customer-history', ['customer_id' => $customer->id]))
        ->assertOk()
        ->assertJsonPath('invoices.0.invoice_no', $invoice->invoice_no)
        ->assertJsonPath('invoices.0.items.0.remaining_quantity', 2);
    $this->actingAs($user)
        ->get(route('product-returns.customer-history', ['name' => 'Walk-in Customer']))
        ->assertOk()
        ->assertJsonPath('invoices.0.invoice_no', $walkInInvoice->invoice_no);
    $this->actingAs($user)
        ->get(route('product-returns.search', ['q' => 'Walk-in']))
        ->assertOk()
        ->assertJsonPath('customers.0.name', 'Walk-in Customer');

    $this->actingAs($user)
        ->post(route('product-returns.store'), [
            'sale_item_id' => $saleItem->id,
            'quantity' => 1,
            'return_date' => today()->toDateString(),
            'reason' => 'First partial return',
        ])
        ->assertRedirect(route('product-returns.index', ['invoice_id' => $invoice->id]))
        ->assertSessionHas('success', 'আপনার এই প্রোডাক্টের ফেরতযোগ্য টাকা Cash in Hand থেকে কমবে। যদি প্রোডাক্টের মূল্য Bank বা MFS-এ পরিশোধ করে থাকেন, তবে Cash Book-এর সংশ্লিষ্ট Bank বা MFS balance থেকে কমবে। ফেরত প্রোডাক্ট Inventory-তে যোগ হয়েছে।');
    $this->actingAs($user)
        ->get(route('product-returns.index', ['invoice_id' => $invoice->id]))
        ->assertOk()
        ->assertSee('window.Swal.fire', false)
        ->assertSee('প্রোডাক্ট রিটার্ন সফলভাবে সম্পন্ন হয়েছে');

    $firstReturn = ProductReturn::query()->latest('id')->firstOrFail();
    expect((float) $firstReturn->return_amount)->toBe(99.0)
        ->and((float) $firstReturn->refund_amount)->toBe(0.0)
        ->and((float) $product->fresh()->unit)->toBe(9.0)
        ->and((float) $ledger->fresh()->due_amount)->toBe(49.0);
    $this->actingAs($user)
        ->get(route('customer.ledger', $customer->id))
        ->assertOk()
        ->assertSee('Return Test Product × 2')
        ->assertSee('Remark-1 Return');
    $this->actingAs($user)
        ->get(route('sales.customer.lookup', ['phone' => $customer->phone]))
        ->assertOk()
        ->assertJsonPath('customer.ledger.0.items.0.name', 'Return Test Product')
        ->assertJsonPath('customer.ledger.0.items.0.quantity', 2)
        ->assertJsonPath('customer.ledger.0.items.0.returned_quantity', 1);
    // আংশিক ফেরতের পর অবশিষ্ট এককটি ইনভয়েসে থাকা উচিত।
    $this->actingAs($user)
        ->get(route('sales.invoice', $invoice->id))
        ->assertOk()
        ->assertViewHas('isFullyReturned', false)
        ->assertViewHas('invoice', fn (SaleInvoice $viewInvoice) => $viewInvoice->items->count() === 1
            && $viewInvoice->items->first()->remaining_quantity === 1)
        ->assertViewHas('displaySubtotal', 100.0)
        ->assertSee('Return Test Product')
        ->assertSeeInOrder(['Subtotal', '৳100.00'])
        ->assertDontSee('FULLY RETURNED');
    $this->actingAs($user)
        ->get(route('sales.report', [
            'start_date' => today()->toDateString(),
            'end_date' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertViewHas('totalSalesAmount', 99.0)
        ->assertViewHas('totalDue', 49.0)
        ->assertViewHas('topProducts', fn ($topProducts) => (int) $topProducts->sum('quantity_sold') === 1
            && (float) $topProducts->sum('revenue') === 100.0);

    $this->actingAs($user)
        ->post(route('product-returns.store'), [
            'sale_item_id' => $saleItem->id,
            'quantity' => 1,
            'return_date' => today()->toDateString(),
            'reason' => 'Final return',
        ])
        ->assertRedirect();

    $lastReturn = ProductReturn::query()->latest('id')->firstOrFail();
    expect((float) $lastReturn->return_amount)->toBe(99.0)
        ->and((float) $lastReturn->refund_amount)->toBe(50.0)
        ->and((float) $product->fresh()->unit)->toBe(10.0)
        ->and((float) $ledger->fresh()->total_amount)->toBe(0.0)
        ->and((float) $ledger->fresh()->payment_amount)->toBe(0.0)
        ->and((float) $ledger->fresh()->due_amount)->toBe(0.0);
    $this->actingAs($user)
        ->get(route('customer.ledger', $customer->id))
        ->assertOk()
        ->assertSee('Return Test Product × 2')
        ->assertSee('Remark-2 Return');
    $this->actingAs($user)
        ->get(route('sales.customer.lookup', ['phone' => $customer->phone]))
        ->assertOk()
        ->assertJsonPath('customer.ledger.0.items.0.quantity', 2)
        ->assertJsonPath('customer.ledger.0.items.0.returned_quantity', 2);
    // পুরো quantity ফেরত হলেও পণ্যের row থাকে; পরিচিতির জন্য নাম থাকে এবং চারটি মান শূন্য হয়।
    $this->actingAs($user)
        ->get(route('sales.invoice', $invoice->id))
        ->assertOk()
        ->assertViewHas('isFullyReturned', true)
        ->assertViewHas('invoice', fn (SaleInvoice $viewInvoice) => $viewInvoice->items->count() === 1
            && $viewInvoice->items->first()->remaining_quantity === 0)
        ->assertViewHas('displaySubtotal', 0.0)
        ->assertSeeInOrder(['Return Test Product', '৳0.00', '0', '0', '৳0.00', 'Subtotal', '৳0.00'])
        ->assertSee('FULLY RETURNED')
        ->assertSee('fully-returned-watermark');
    $this->actingAs($user)
        ->get(route('sales.report', [
            'start_date' => today()->toDateString(),
            'end_date' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertViewHas('totalSalesAmount', 0.0)
        ->assertViewHas('totalDue', 0.0)
        ->assertViewHas('topProducts', fn ($topProducts) => $topProducts->sum('quantity_sold') === 0);

    $this->assertDatabaseHas('voucher_entries', [
        'voucher_type' => 'credit',
        'amount' => '50.00',
        'voucherable_type' => CustomerLedger::class,
        'voucherable_id' => $ledger->id,
    ]);
    $this->assertDatabaseHas('voucher_entries', [
        'voucher_type' => 'debit',
        'amount' => '50.00',
        'reference' => $lastReturn->return_no,
        'voucherable_type' => ProductReturn::class,
        'voucherable_id' => $lastReturn->id,
    ]);
    $refundVoucher = VoucherEntry::query()->where('reference', $lastReturn->return_no)->firstOrFail();
    $this->actingAs($user)
        ->get(route('voucher-report.combined', [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertViewHas('mfsVoucherCount', 2)
        ->assertViewHas('debitVoucherCount', 1)
        ->assertViewHas('mfsTotal', 0.0)
        ->assertViewHas('cashAtBankTotal', 0.0)
        ->assertViewHas('bankMfsTotal', 0.0)
        ->assertViewHas('debitTotal', 50.0)
        ->assertViewHas('cashInHandTotal', 0.0);
    // Cash Book-এর invoice নম্বর filter-এ ফেরত Debit row-টিও খুঁজে পাওয়া যায়।
    $this->actingAs($user)
        ->get(route('voucher-report.combined', [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
            'voucher' => $invoice->invoice_no,
        ]))
        ->assertOk()
        ->assertViewHas('vouchers', fn ($vouchers) => $vouchers->getCollection()
            ->contains(fn ($voucher) => (int) $voucher->voucher_id === $refundVoucher->id));
    // মূল Credit gross থাকে; Refund Debit MFS-এ যায় এবং Cash in Hand-এ দ্বিতীয়বার বাদ পড়ে না।
    // সম্পূর্ণ ফেরতের return_amount dashboard-এর বর্তমান invoice-period revenue থেকেও বাদ যায়।
    $this->actingAs($user)
        ->get(route('dashboardbody'))
        ->assertOk()
        ->assertViewHas('metrics', fn (array $metrics) => $metrics['daily']['revenue'] === 0.0
            && $metrics['monthly']['revenue'] === 0.0
            && $metrics['daily']['profit'] === 0.0
            && $metrics['monthly']['profit'] === 0.0)
        ->assertViewHas('profitChart', fn (array $chart) => $chart['daily']['revenue'] === [0.0]
            && $chart['daily']['profit'] === [0.0]);

    $this->actingAs($user)
        ->put(route('voucher-report.combined.update', ['debit', $refundVoucher->id]), [
            'voucher_date' => today()->toDateString(),
            'amount' => 60,
        ])
        ->assertSessionHasErrors('voucher');

    $this->delete(route('voucher-report.combined.destroy', ['debit', $refundVoucher->id]))
        ->assertSessionHasErrors('voucher');
    $this->assertDatabaseHas('voucher_entries', ['id' => $refundVoucher->id, 'amount' => '50.00']);

    $this->actingAs($user)
        ->get(route('product-returns.report', [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertViewHas('totalQuantity', 2)
        ->assertViewHas('totalReturnAmount', 198.0)
        ->assertViewHas('totalRefundAmount', 50.0);

    $this->actingAs($user)
        ->delete(route('sales.destroy', $invoice->id))
        ->assertRedirect(route('sales.index'));

    expect((float) $product->fresh()->unit)->toBe(10.0);
    $this->assertDatabaseMissing('product_returns', ['sale_invoice_id' => $invoice->id]);
    $this->assertDatabaseMissing('voucher_entries', ['reference' => $lastReturn->return_no]);
});

// Cash, Bank ও MFS refund-এ সংশ্লিষ্ট channel-এর Debit voucher Cash Book-এ দেখায়।
test('product returns add a debit voucher to the original cash bank or mfs channel', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo([
        Permission::findOrCreate('product.return', 'web'),
        Permission::findOrCreate('voucher.report.view', 'web'),
        Permission::findOrCreate('Dashboard', 'web'),
    ]);
    $categoryId = DB::table('product_categories')->insertGetId(['category_name' => 'Return Channel Category']);
    $brandId = DB::table('brands')->insertGetId(['name' => 'Return Channel Brand']);
    $product = Product::create([
        'productName' => 'Return Channel Product',
        'product_categorie_id' => $categoryId,
        'brand_id' => $brandId,
        'price' => 50,
        'unit' => '3',
        'stock_unit' => 'Unit',
    ]);

    foreach (['cash', 'bank', 'mfs'] as $paymentMethod) {
        $invoice = SaleInvoice::create([
            'invoice_no' => 'RETURN-CHANNEL-'.strtoupper($paymentMethod),
            'user_id' => $user->id,
            'invoice_date' => now(),
            'subtotal' => 50,
            'discount_amount' => 0,
            'vat_amount' => 0,
            'ait_amount' => 0,
            'previous_due' => 0,
            'total_amount' => 50,
            'amount_paid' => 50,
            'due_amount' => 0,
            'payment_method' => $paymentMethod,
        ]);
        VoucherEntry::createWithCode([
            'voucher_type' => 'credit',
            'expense_income_type' => VoucherEntry::salesPaymentHead($paymentMethod),
            'voucher_date' => today(),
            'amount' => '50.00',
            'reference' => $invoice->invoice_no,
            'description' => 'Payment received from customer Return Channel Customer',
            'created_by' => $user->id,
            'created_by_name' => $user->name,
            'voucherable_type' => SaleInvoice::class,
            'voucherable_id' => $invoice->id,
        ]);
        $saleItem = SaleItem::create([
            'sale_invoice_id' => $invoice->id,
            'product_id' => $product->id,
            'product_name' => $product->productName,
            'quantity' => 1,
            'unit_price' => 50,
            'line_total' => 50,
        ]);
        $this->actingAs($user)
            ->post(route('product-returns.store'), [
                'sale_item_id' => $saleItem->id,
                'quantity' => 1,
                'return_date' => today()->toDateString(),
            ])
            ->assertRedirect(route('product-returns.index', ['invoice_id' => $invoice->id]));

        $this->assertDatabaseHas('voucher_entries', [
            'voucher_type' => 'credit',
            'amount' => '50.00',
            'voucherable_type' => SaleInvoice::class,
            'voucherable_id' => $invoice->id,
        ]);
        $productReturn = ProductReturn::query()
            ->where('sale_invoice_id', $invoice->id)
            ->firstOrFail();
        $this->assertDatabaseHas('voucher_entries', [
            'voucher_type' => 'debit',
            'amount' => '50.00',
            'voucherable_type' => ProductReturn::class,
            'voucherable_id' => $productReturn->id,
        ]);
    }

    $this->actingAs($user)
        ->get(route('voucher-report.combined', [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertViewHas('creditVoucherCount', 1)
        ->assertViewHas('creditTotal', 50.0)
        ->assertViewHas('debitVoucherCount', 3)
        ->assertViewHas('debitTotal', 150.0)
        ->assertViewHas('cashInHandTotal', 0.0)
        ->assertViewHas('cashAtBankTotal', 0.0)
        ->assertViewHas('mfsTotal', 0.0);
    // Credit gross থাকে, Debit ফেরতটিকে channel-এর Cash Book balance-এ একবার বাদ দেয়।
    $this->actingAs($user)
        ->get(route('dashboardbody'))
        ->assertOk()
        ->assertViewHas('metrics', fn (array $metrics) => $metrics['daily']['revenue'] === 0.0
            && $metrics['daily']['profit'] === 0.0
            && $metrics['monthly']['profit'] === 0.0);
});

test('sales invoice customer ledger lookup shows only invoices with outstanding due', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(Permission::findOrCreate('sales.create', 'web'));
    $customer = Customer::create([
        'name' => 'Ledger History Customer',
        'phone' => '01700000011',
        'customer_type' => 'temporary',
        'status' => 1,
    ]);

    $createLedgerEntry = function (string $invoiceNo, string $date, string $item, float $paid, float $due) use ($customer, $user): CustomerLedger {
        $invoice = SaleInvoice::create([
            'invoice_no' => $invoiceNo,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'user_id' => $user->id,
            'invoice_date' => $date,
            'total_amount' => $paid + $due,
            'amount_paid' => $paid,
            'due_amount' => $due,
        ]);

        return CustomerLedger::create([
            'customer_id' => $customer->id,
            'sale_invoice_id' => $invoice->id,
            'employee_id' => $user->id,
            'entry_type' => 'sale',
            'sale_date' => $date,
            'invoice_no' => $invoiceNo,
            'product_name' => $item,
            'quantity' => 1,
            'unit_price' => $paid + $due,
            'total_amount' => $paid + $due,
            'payment_type' => $due > 0 ? 'due' : 'full_payment',
            'payment_amount' => $paid,
            'due_amount' => $due,
        ]);
    };

    $createLedgerEntry('OLD-DUE-INVOICE', today()->subMonths(3)->toDateString(), 'Old unpaid item', 40, 60);
    $createLedgerEntry('OLD-PAID-INVOICE', today()->subMonths(2)->toDateString(), 'Old paid item', 100, 0);
    $createLedgerEntry('RECENT-DUE-INVOICE', today()->subDays(2)->toDateString(), 'Recent unpaid item', 25, 35);
    $createLedgerEntry('RECENT-PAID-INVOICE', today()->subDays(10)->toDateString(), 'Recent paid item', 100, 0);

    $this->actingAs($user)
        ->get(route('sales.customer.lookup', ['phone' => $customer->phone]))
        ->assertOk()
        ->assertJsonPath('customer.ledger.0.item', 'Recent unpaid item')
        ->assertJsonPath('customer.ledger.1.item', 'Old unpaid item')
        ->assertJsonCount(2, 'customer.ledger')
        ->assertJsonPath('customer.ledger.0.due', 35)
        ->assertJsonPath('customer.ledger.1.due', 60);
});

test('a user without product return permission cannot open the return menu or submit a return', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)
        ->get(route('product-returns.index'))
        ->assertForbidden();

    $this->post(route('product-returns.store'))
        ->assertForbidden();
});

test('only the admin role receives product return permissions by default', function () {
    $this->seed([
        PermissionSeederTable::class,
        RolePermissionSeeder::class,
        ProductReturnPermissionSeeder::class,
    ]);

    expect(Role::findByName('admin')->hasPermissionTo('product.return'))->toBeTrue()
        ->and(Role::findByName('admin')->hasPermissionTo('product.return.report'))->toBeTrue()
        ->and(Role::findByName('manager')->hasPermissionTo('product.return'))->toBeFalse()
        ->and(Role::findByName('sales')->hasPermissionTo('product.return'))->toBeFalse();
});
