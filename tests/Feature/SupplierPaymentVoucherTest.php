<?php

use App\Models\Supplier;
use App\Models\Product;
use App\Models\Organization;
use App\Models\SupplierLedgerPayment;
use App\Models\Supplierledger;
use App\Models\User;
use App\Models\VoucherEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

test('supplier ledger edit button opens a populated modal and updates its entry', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(Permission::findOrCreate('supplier.ledger', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('Supplier.ledger.edit', 'web'));
    $supplier = Supplier::create([
        'name' => 'Ledger Edit Modal Supplier',
        'email' => 'ledger-edit-modal@example.test',
        'phone' => '01700000020',
        'address' => 'Modal test address',
    ]);
    $ledger = Supplierledger::create([
        'supplier_id' => $supplier->id,
        'invoice_id' => 'SUP-EDIT-MODAL-001',
        'quantity' => '2',
        'price' => '50.00',
        'total' => '100.00',
        'payment' => '20.00',
        'due' => '80.00',
    ]);

    // পেজে edit button-এর row data, update URL এবং modal form render হয়েছে কি না যাচাই করে।
    $this->actingAs($user)
        ->get(route('supplier.ledger', $supplier->id))
        ->assertOk()
        ->assertSee('id="supplierLedgerEditModal"', false)
        ->assertSee('data-ledger-edit-id="'.$ledger->id.'"', false)
        ->assertSee('data-update-url="'.route('supplier.ledger.update', $ledger->id).'"', false)
        ->assertSee('data-invoice-id="SUP-EDIT-MODAL-001"', false)
        ->assertSee('id="supplierLedgerEditForm"', false);

    // একই modal-এর PUT form existing controller দিয়ে total ও বকেয়া ঠিকমতো update করে।
    $this->actingAs($user)
        ->put(route('supplier.ledger.update', $ledger->id), [
            'ledger_id' => (string) $ledger->id,
            'invoice_id' => 'SUP-EDIT-MODAL-002',
            'product_id' => null,
            'quantity' => '3',
            'price' => '40.00',
            'total' => '120.00',
        ])
        ->assertRedirect(route('supplier.ledger', $supplier->id))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('supplierledgers', [
        'id' => $ledger->id,
        'invoice_id' => 'SUP-EDIT-MODAL-002',
        'quantity' => '3',
        'price' => '40.00',
        'total' => '120.00',
        'payment' => '20.00',
        'due' => '100.00',
    ]);
});

test('supplier payments create debit vouchers and print the paying user name', function () {
    $user = User::factory()->create([
        'name' => 'Supplier Payment Operator',
        'email_verified_at' => now(),
    ]);
    $user->givePermissionTo(Permission::findOrCreate('supplier.ledger', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('Supplier.ledger.payment', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('Supplier.ledger.delete', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('voucher.report.miscellaneous', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    Organization::create([
        'name' => 'Supplier Invoice Organization',
        'address' => 'Supplier invoice test address',
        'phone' => '01700000002',
        'email' => 'supplier-invoice@example.test',
    ]); // supplier invoice header-এ organization তথ্য দেখানোর fixture তৈরি করে।

    $supplier = Supplier::create([
        'name' => 'Voucher Test Supplier',
        'email' => 'supplier@example.test',
        'phone' => '01700000003',
        'address' => 'Test address',
    ]);
    $ledger = Supplierledger::create([
        'supplier_id' => $supplier->id,
        'invoice_id' => 'SUP-TEST-001',
        'total' => '100.00',
        'payment' => '0.00',
        'due' => '100.00',
    ]);

    $this->actingAs($user)
        ->post(route('supplier.ledger.payments.store', $ledger->id), [
            'payment_date' => now()->toDateString(),
            'amount' => '25.00',
            'payment_method' => 'cash',
        ])
        ->assertRedirect(route('supplier.ledger', $supplier->id))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('supplier_ledger_payments', [
        'supplierledger_id' => $ledger->id,
        'amount' => '25.00',
        'payment_method' => 'cash',
        'notes' => null,
        'created_by' => $user->id,
    ]);
    $this->assertDatabaseHas('voucher_entries', [
        'voucher_type' => 'debit',
        'expense_income_type' => 'Cash',
        'voucher_date' => now()->toDateString(),
        'amount' => '25.00',
        'reference' => $ledger->invoice_id,
        'created_by' => $user->id,
        'voucherable_type' => Supplierledger::class,
        'voucherable_id' => $ledger->id,
    ]);

    $payment = SupplierLedgerPayment::query()->where('supplierledger_id', $ledger->id)->sole();
    $this->actingAs($user)
        ->put(route('supplier.ledger.payments.update', $payment->id), [
            'payment_date' => now()->toDateString(),
            'amount' => '30.00',
            'notes' => null,
        ])
        ->assertForbidden();

    $user->givePermissionTo(Permission::findOrCreate('Supplier.ledger.payment.edit', 'web'));
    $this->actingAs($user)
        ->put(route('supplier.ledger.payments.update', $payment->id), [
            'payment_date' => now()->toDateString(),
            'amount' => '35.00',
            'notes' => null,
        ])
        ->assertRedirect(route('supplier.ledger', $supplier->id))
        ->assertSessionHasNoErrors();

    expect((float) $ledger->fresh()->payment)->toBe(35.0)
        ->and((float) $ledger->fresh()->due)->toBe(65.0)
        ->and((float) $payment->fresh()->amount)->toBe(35.0);
    $this->assertDatabaseHas('voucher_entries', [
        'voucherable_type' => Supplierledger::class,
        'voucherable_id' => $ledger->id,
        'voucher_type' => 'debit',
        'amount' => '35.00',
    ]);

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
        ->assertSee('name="payment_method"', false)
        ->assertSee($user->name);

    $this->actingAs($user)
        ->get(route('supplier.ledger.invoice', $ledger->id))
        ->assertOk()
        ->assertSee('supplier-invoice-product')
        ->assertSee('Payment History')
        ->assertSee('Cash')
        ->assertSee($user->name)
        ->assertSee('Supplier Invoice Organization') // প্রতিষ্ঠানের নাম invoice-এ দেখা যায়।
        ->assertSee('Supplier invoice test address') // প্রতিষ্ঠানের ঠিকানা invoice-এ দেখা যায়।
        ->assertSee('01700000002') // প্রতিষ্ঠানের ফোন invoice-এ দেখা যায়।
        ->assertSee('supplier-invoice@example.test'); // প্রতিষ্ঠানের email invoice-এ দেখা যায়।

    $this->actingAs($user)
        ->get(route('voucher-entries.report', [
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
        ]))
        ->assertOk()
        ->assertSee('Cash')
        ->assertSee('Debit')
        ->assertSee($payment->amount);

    $voucher = VoucherEntry::query()->where('reference', $ledger->invoice_id)->sole();
    $this->actingAs($user)
        ->get(route('supplier.ledger.destroy', $ledger->id))
        ->assertRedirect(route('supplier.ledger', $supplier->id));

    $this->assertDatabaseMissing('voucher_entries', ['id' => $voucher->id]);
    $this->assertDatabaseMissing('supplierledgers', ['id' => $ledger->id]);
    $this->actingAs($user)
        ->get(route('voucher-report.combined', ['period' => 'daily', 'date' => now()->toDateString()]))
        ->assertOk()
        ->assertDontSee($voucher->voucher_code);
});

test('supplier payment methods create channel-specific debit vouchers and require a bank check number', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(Permission::findOrCreate('supplier.ledger', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('Supplier.ledger.payment', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $supplier = Supplier::create([
        'name' => 'Supplier Payment Method Test',
        'email' => 'supplier-method@example.test',
        'phone' => '01700000005',
        'address' => 'Test address',
    ]);
    $ledger = Supplierledger::create([
        'supplier_id' => $supplier->id,
        'invoice_id' => 'SUP-METHOD-001',
        'total' => '100.00',
        'payment' => '0.00',
        'due' => '100.00',
    ]);

    $this->actingAs($user)
        ->post(route('supplier.ledger.payments.store', $ledger->id), [
            'payment_date' => today()->toDateString(),
            'amount' => '20.00',
            'payment_method' => 'bank',
        ])
        ->assertSessionHasErrors('notes');
    expect(SupplierLedgerPayment::query()->where('supplierledger_id', $ledger->id)->count())->toBe(0);

    foreach ([
        ['method' => 'cash', 'amount' => '10.00', 'notes' => null, 'head' => 'Cash'],
        ['method' => 'bank', 'amount' => '20.00', 'notes' => 'CHK-SUP-001', 'head' => 'Bank Transaction'],
        ['method' => 'mfs', 'amount' => '30.00', 'notes' => null, 'head' => 'MFS Transaction'],
    ] as $receipt) {
        $this->actingAs($user)
            ->post(route('supplier.ledger.payments.store', $ledger->id), [
                'payment_date' => today()->toDateString(),
                'amount' => $receipt['amount'],
                'payment_method' => $receipt['method'],
                'notes' => $receipt['notes'],
            ])
            ->assertRedirect(route('supplier.ledger', $supplier->id))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('supplier_ledger_payments', [
            'supplierledger_id' => $ledger->id,
            'amount' => $receipt['amount'],
            'payment_method' => $receipt['method'],
            'notes' => $receipt['notes'],
        ]);
        $this->assertDatabaseHas('voucher_entries', [
            'voucher_type' => 'debit',
            'expense_income_type' => $receipt['head'],
            'amount' => $receipt['amount'],
            'voucherable_type' => Supplierledger::class,
            'voucherable_id' => $ledger->id,
        ]);
    }

    $user->givePermissionTo(Permission::findOrCreate('Supplier.ledger.payment.edit', 'web'));
    $bankPayment = SupplierLedgerPayment::query()
        ->where('supplierledger_id', $ledger->id)
        ->where('payment_method', 'bank')
        ->sole();
    $this->actingAs($user)
        ->put(route('supplier.ledger.payments.update', $bankPayment->id), [
            'payment_date' => today()->toDateString(),
            'amount' => '20.00',
        ])
        ->assertSessionHasErrors('notes');

    $this->actingAs($user)
        ->get(route('voucher-report.combined', [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
        ]))
        ->assertOk()
        ->assertViewHas('bankMfsVoucherCount', 2)
        ->assertViewHas('bankMfsTotal', -50.0)
        ->assertViewHas('bankVoucherCount', 1)
        ->assertViewHas('mfsVoucherCount', 1)
        ->assertViewHas('cashAtBankTotal', -20.0)
        ->assertViewHas('mfsTotal', -30.0)
        ->assertViewHas('cashInHandTotal', -10.0);

    $exportResponse = $this->actingAs($user)
        ->get(route('voucher-report.combined.export', [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
        ]))
        ->assertOk();
    $exportContent = $exportResponse->streamedContent();
    $this->assertStringContainsString('-20.00', $exportContent);
    $this->assertStringContainsString('-30.00', $exportContent);
});

test('deleting a supplier ledger restores product stock and removes zero-stock products from the product index', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(Permission::findOrCreate('Supplier.ledger.delete', 'web'));
    $user->givePermissionTo(Permission::findOrCreate('product.index', 'web'));
    $categoryId = DB::table('product_categories')->insertGetId(['category_name' => 'Ledger Delete Category']);
    $brandId = DB::table('brands')->insertGetId(['name' => 'Ledger Delete Brand']);
    $supplier = Supplier::create([
        'name' => 'Ledger Delete Supplier',
        'email' => 'ledger-delete@example.test',
        'phone' => '01700000009',
        'address' => 'Test address',
    ]);
    $product = Product::create([
        'productName' => 'Ledger Delete Product',
        'product_categorie_id' => $categoryId,
        'brand_id' => $brandId,
        'price' => '20.00',
        'unit' => '3',
    ]);
    $ledger = Supplierledger::create([
        'supplier_id' => $supplier->id,
        'invoice_id' => 'SUP-DELETE-STOCK-001',
        'product_id' => (string) $product->id,
        'quantity' => '3',
        'price' => '10.00',
        'total' => '30.00',
        'payment' => '0.00',
        'due' => '30.00',
    ]);

    $this->actingAs($user)
        ->get(route('supplier.ledger.destroy', $ledger->id))
        ->assertRedirect(route('supplier.ledger', $supplier->id));

    expect((float) $product->fresh()->unit)->toBe(0.0);
    $this->assertDatabaseMissing('supplierledgers', ['id' => $ledger->id]);
    $this->actingAs($user)
        ->get(route('product.index'))
        ->assertOk()
        ->assertDontSee('Ledger Delete Product')
        ->assertViewHas('Products', fn ($products) => ! $products->contains('id', $product->id));
});

test('supplier ledger deletion is blocked when its quantity exceeds available product stock', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(Permission::findOrCreate('Supplier.ledger.delete', 'web'));
    $supplier = Supplier::create([
        'name' => 'Insufficient Stock Supplier',
        'email' => 'insufficient-stock@example.test',
        'phone' => '01700000010',
        'address' => 'Test address',
    ]);
    $product = Product::create([
        'productName' => 'Partially Sold Product',
        'unit' => '1',
    ]);
    $ledger = Supplierledger::create([
        'supplier_id' => $supplier->id,
        'product_id' => (string) $product->id,
        'quantity' => '2',
        'total' => '20.00',
        'payment' => '0.00',
        'due' => '20.00',
    ]);

    $this->actingAs($user)
        ->from(route('supplier.ledger', $supplier->id))
        ->get(route('supplier.ledger.destroy', $ledger->id))
        ->assertRedirect(route('supplier.ledger', $supplier->id))
        ->assertSessionHasErrors('supplierledger_id');

    $this->assertDatabaseHas('supplierledgers', ['id' => $ledger->id]);
    expect((float) $product->fresh()->unit)->toBe(1.0);
});