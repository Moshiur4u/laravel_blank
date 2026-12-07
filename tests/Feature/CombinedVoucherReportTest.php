<?php

use App\Models\EmployeePaymentVoucher;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\CustomerLedgerPayment;
use App\Models\Supplier;
use App\Models\SupplierLedgerPayment;
use App\Models\Supplierledger;
use App\Models\SaleInvoice;
use App\Models\User;
use App\Models\Product;
use App\Models\VoucherEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('combined voucher report shows employee debit and credit entries for a day', function () {
    $creator = User::factory()->create();
    $employee = User::factory()->create();

    EmployeePaymentVoucher::create([
        'voucher_no' => 'EPV-COMBINED-001',
        'employee_id' => $employee->id,
        'created_by' => $creator->id,
        'employee_name' => $employee->name,
        'expense_type' => 'salary',
        'payment_date' => '2026-10-13',
        'amount' => '100.00',
        'payment_method' => 'cash',
    ])->forceFill(['created_at' => '2026-10-13 09:00:00'])->saveQuietly();

    VoucherEntry::create([
        'voucher_code' => 'DBV-COMBINED-001',
        'voucher_type' => 'debit',
        'expense_income_type' => 'Office expense',
        'voucher_date' => '2026-10-13',
        'amount' => '30.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]);
    VoucherEntry::create([
        'voucher_code' => 'CRV-COMBINED-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Other income',
        'voucher_date' => '2026-10-13',
        'amount' => '10.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]);

    $this->actingAs($creator)
        ->get(route('voucher-report.combined', ['from_date' => '2026-10-13', 'to_date' => '2026-10-13']))
        ->assertOk()
        ->assertSee('EPV-COMBINED-001')
        ->assertSee('DBV-COMBINED-001')
        ->assertSee('CRV-COMBINED-001')
        ->assertSee($employee->name)
        ->assertSee('class="voucher-number-short"', false)
        ->assertSee('title="DBV-COMBINED-001"', false)
        ->assertSee('DBV-001')
        ->assertSee('EPV-001')
        ->assertSee('CRV-001')
        ->assertViewHas('employeeVoucherCount', 1)
        ->assertViewHas('debitVoucherCount', 1)
        ->assertViewHas('creditVoucherCount', 1)
        ->assertViewHas('employeeTotal', 100.0)
        ->assertViewHas('debitTotal', 30.0)
        ->assertViewHas('creditTotal', 10.0)
        ->assertViewHas('cashInHandTotal', -120.0)
        ->assertSee('৳-120.00');
});

test('combined voucher report can show a selected date range', function () {
    $creator = User::factory()->create();

    VoucherEntry::create([
        'voucher_code' => 'DBV-COMBINED-MONTH-001',
        'voucher_type' => 'debit',
        'expense_income_type' => 'Office expense',
        'voucher_date' => '2026-10-03',
        'amount' => '12.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]);

    $this->actingAs($creator)
        ->get(route('voucher-report.combined', ['from_date' => '2026-10-01', 'to_date' => '2026-10-31']))
        ->assertOk()
        ->assertSee('DBV-COMBINED-MONTH-001')
        ->assertViewHas('startDate', '2026-10-01')
        ->assertViewHas('endDate', '2026-10-31')
        ->assertViewHas('debitTotal', 12.0);
});

test('combined voucher report hides voucher summaries when count and amount are zero', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $date = today()->toDateString();

    // কোনো voucher তৈরি না করায় সব category-র count ও amount শূন্য থাকে।
    $this->actingAs($creator)
        ->get(route('voucher-report.combined', ['from_date' => $date, 'to_date' => $date]))
        ->assertOk()
        ->assertViewHas('employeeVoucherCount', 0)
        ->assertViewHas('employeeTotal', 0.0)
        ->assertViewHas('debitVoucherCount', 0)
        ->assertViewHas('debitTotal', 0.0)
        ->assertViewHas('creditVoucherCount', 0)
        ->assertViewHas('creditTotal', 0.0)
        ->assertViewHas('bankVoucherCount', 0)
        ->assertViewHas('cashAtBankTotal', 0.0)
        ->assertViewHas('mfsVoucherCount', 0)
        ->assertViewHas('mfsTotal', 0.0)
        ->assertDontSee('<div class="mb-2 text-center fw-bold text-warning">Employee Payment</div>', false)
        ->assertDontSee('<div class="mb-2 text-center fw-bold text-danger">Total Debit</div>', false)
        ->assertDontSee('<div class="mb-2 text-center fw-bold text-success">Total Credit</div>', false)
        ->assertDontSee('<div class="mb-2 text-center fw-bold text-secondary">Cash at Bank/MFS</div>', false)
        ->assertDontSee('<strong>Employee Vouchers:</strong>', false)
        ->assertDontSee('<strong>Debit Vouchers:</strong>', false)
        ->assertDontSee('<strong>Credit Vouchers:</strong>', false)
        ->assertDontSee('<strong>Bank:</strong>', false)
        ->assertDontSee('<strong>MFS:</strong>', false);
});

test('combined voucher report omits bank and mfs voucher counts', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $date = today()->toDateString();
    VoucherEntry::create([
        'voucher_code' => 'CRV-COMBINED-BANK-ONLY-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Bank Transaction',
        'voucher_date' => $date,
        'amount' => '25.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]); // Bank-এ activity রেখে MFS-এর শূন্য summary-র অবস্থা তৈরি করে।

    $response = $this->actingAs($creator)
        ->get(route('voucher-report.combined', ['from_date' => $date, 'to_date' => $date]));

    $response
        ->assertOk()
        ->assertViewHas('bankVoucherCount', 1)
        ->assertViewHas('mfsVoucherCount', 0)
        ->assertViewHas('mfsTotal', 0.0)
        ->assertSee('<strong>Bank:</strong>', false) // Bank-এ activity থাকায় Bank-এর amount দেখা যায়।
        ->assertSee('Amount ৳25.00')
        ->assertDontSee('Bank/MFS Summary:', false) // প্রিন্টে অতিরিক্ত section heading দেখায় না।
        ->assertDontSee('Voucher Count:', false) // screen summary-তে channel count দেখায় না।
        ->assertDontSee('<strong>MFS:</strong>', false) // MFS-এর count ও amount শূন্য হওয়ায় row-টি লুকানো থাকে।
        ->assertDontSee('<div class="text-muted">MFS</div>', false); // screen card-এ MFS-এর শূন্য অংশও লুকানো থাকে।

    $this->assertDoesNotMatchRegularExpression(
        '/<strong>Bank:<\/strong>\s*\d+\s+vouchers,/',
        $response->getContent()
    ); // প্রিন্টে Bank-এর amount-এর আগে voucher count দেখায় না।
});

test('combined voucher report subtracts bank debit and adds bank credit to cash at bank', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $date = today()->toDateString();

    VoucherEntry::create([
        'voucher_code' => 'DBV-BANK-DEBIT-001',
        'voucher_type' => 'debit',
        'expense_income_type' => 'Bank- Debit',
        'voucher_date' => $date,
        'amount' => '80.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]); // Bank- Debit-কে Cash at Bank থেকে বাদ দেওয়ার test data।
    VoucherEntry::create([
        'voucher_code' => 'CRV-BANK-CREDIT-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Bank- Credit',
        'voucher_date' => $date,
        'amount' => '45.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]); // Bank- Credit-কে Cash at Bank-এ যোগ করার test data।

    $this->actingAs($creator)
        ->get(route('voucher-report.combined', ['from_date' => $date, 'to_date' => $date]))
        ->assertOk()
        ->assertViewHas('bankVoucherCount', 2)
        ->assertViewHas('cashAtBankTotal', -35.0)
        ->assertSee('৳-35.00');
});

test('combined voucher report adds a bank head credit voucher to cash at bank', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $date = today()->toDateString();

    VoucherEntry::create([
        'voucher_code' => 'CRV-BANK-HEAD-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Bank',
        'voucher_date' => $date,
        'amount' => '25.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]); // Head Bank এবং Type Credit-এর voucher report-এ দেখানোর নমুনা data।

    $this->actingAs($creator)
        ->get(route('voucher-report.combined', ['from_date' => $date, 'to_date' => $date]))
        ->assertOk()
        ->assertViewHas('bankVoucherCount', 1)
        ->assertViewHas('cashAtBankTotal', 25.0)
        ->assertSee('<strong>Bank:</strong>', false)
        ->assertSee('Amount ৳25.00');
});

test('combined voucher report moves bank head debit from cash at bank to cash in hand', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $date = today()->toDateString();

    VoucherEntry::create([
        'voucher_code' => 'DBV-BANK-HEAD-001',
        'voucher_type' => 'debit',
        'expense_income_type' => 'Bank',
        'voucher_date' => $date,
        'amount' => '25.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]); // Head Bank-এর Debit-এ ব্যাংক কমে এবং হাতে থাকা টাকা বাড়ার test data।

    $this->actingAs($creator)
        ->get(route('voucher-report.combined', ['from_date' => $date, 'to_date' => $date]))
        ->assertOk()
        ->assertViewHas('bankVoucherCount', 1)
        ->assertViewHas('cashAtBankTotal', -25.0)
        ->assertViewHas('cashInHandTotal', 25.0)
        ->assertSee('৳-25.00')
        ->assertSee('৳25.00');
});

test('combined voucher report shows an active mfs amount without its voucher count', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $date = today()->toDateString();
    VoucherEntry::create([
        'voucher_code' => 'CRV-COMBINED-MFS-ONLY-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'MFS Transaction',
        'voucher_date' => $date,
        'amount' => '17.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]);

    $response = $this->actingAs($creator)
        ->get(route('voucher-report.combined', ['from_date' => $date, 'to_date' => $date]));

    $response
        ->assertOk()
        ->assertViewHas('mfsVoucherCount', 1)
        ->assertViewHas('mfsTotal', 17.0)
        ->assertSee('<strong>MFS:</strong>', false)
        ->assertSee('Amount ৳17.00')
        ->assertDontSee('Bank/MFS Summary:', false)
        ->assertDontSee('Voucher Count:', false);

    $this->assertDoesNotMatchRegularExpression(
        '/<strong>MFS:<\/strong>\s*\d+\s+vouchers,/',
        $response->getContent()
    ); // প্রিন্টে MFS-এর amount-এর আগে voucher count দেখায় না।
});

test('combined voucher report filters vouchers by voucher number and creator', function () {
    $creator = User::factory()->create(['name' => 'Voucher Creator']);
    $otherCreator = User::factory()->create(['name' => 'Other Creator']);

    VoucherEntry::create([
        'voucher_code' => 'DBV-FILTER-MATCH-001',
        'voucher_type' => 'debit',
        'expense_income_type' => 'Office expense',
        'voucher_date' => '2026-10-13',
        'amount' => '30.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]);
    VoucherEntry::create([
        'voucher_code' => 'DBV-FILTER-MATCH-002',
        'voucher_type' => 'debit',
        'expense_income_type' => 'Office expense',
        'voucher_date' => '2026-10-13',
        'amount' => '20.00',
        'created_by' => $otherCreator->id,
        'created_by_name' => $otherCreator->name,
    ]);
    VoucherEntry::create([
        'voucher_code' => 'CRV-FILTER-OTHER-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Other income',
        'voucher_date' => '2026-10-13',
        'amount' => '10.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]);

    $this->actingAs($creator)
        ->get(route('voucher-report.combined', [
            'from_date' => '2026-10-13',
            'to_date' => '2026-10-13',
            'voucher' => 'FILTER-MATCH',
            'created_by' => $creator->id,
        ]))
        ->assertOk()
        ->assertSee('DBV-FILTER-MATCH-001')
        ->assertDontSee('DBV-FILTER-MATCH-002')
        ->assertDontSee('CRV-FILTER-OTHER-001')
        ->assertViewHas('debitVoucherCount', 1)
        ->assertViewHas('debitTotal', 30.0)
        ->assertViewHas('creditVoucherCount', 0)
        ->assertViewHas('voucherSearch', 'FILTER-MATCH')
        ->assertViewHas('selectedCreator', $creator->id);
});

test('combined voucher creator options hide admins from non-admin users', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::findOrCreate('admin', 'web'));
    $viewer = User::factory()->create(['email_verified_at' => now()]);
    $reportPermission = Permission::findOrCreate('voucher.report.view', 'web');
    $admin->givePermissionTo($reportPermission);
    $viewer->givePermissionTo($reportPermission);

    $viewerResponse = $this->actingAs($viewer)
        ->get(route('voucher-report.combined'))
        ->assertOk();

    expect($viewerResponse->viewData('creators')->contains('id', $admin->id))->toBeFalse()
        ->and($viewerResponse->viewData('creators')->contains('id', $viewer->id))->toBeTrue();

    $adminResponse = $this->actingAs($admin)
        ->get(route('voucher-report.combined'))
        ->assertOk();

    expect($adminResponse->viewData('creators')->contains('id', $admin->id))->toBeTrue()
        ->and($adminResponse->viewData('creators')->contains('id', $viewer->id))->toBeTrue();
});

test('voucher viewers without delete permission see the confirmation and cannot delete vouchers', function () {
    $viewer = User::factory()->create(['email_verified_at' => now()]);
    $viewer->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $voucher = VoucherEntry::create([
        'voucher_code' => 'DBV-COMBINED-NO-DELETE-001',
        'voucher_type' => 'debit',
        'expense_income_type' => 'Office expense',
        'voucher_date' => today()->toDateString(),
        'amount' => '12.00',
        'created_by' => $viewer->id,
        'created_by_name' => $viewer->name,
    ]);

    $this->actingAs($viewer)
        ->get(route('voucher-report.combined', ['from_date' => today()->toDateString(), 'to_date' => today()->toDateString()]))
        ->assertOk()
        ->assertSee('data-voucher-delete-denied', false)
        ->assertSee('data-delete-message="Delete this voucher? If it is linked to a sale invoice', false)
        ->assertSee('window.location.assign(window.location.href)', false)
        ->assertSee('DBV-COMBINED-NO-DELETE-001');

    $this->delete(route('voucher-report.combined.destroy', [
        'category' => 'debit',
        'voucherId' => $voucher->id,
    ]))->assertForbidden();

    $this->assertDatabaseHas('voucher_entries', ['id' => $voucher->id]);
});

test('deleting an old invoice voucher without void permission returns to the report instead of 403', function () {
    $viewer = User::factory()->create(['email_verified_at' => now()]);
    $viewer->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $viewer->givePermissionTo(Permission::findOrCreate('voucher.delete', 'web'));
    $invoice = SaleInvoice::create([
        'invoice_no' => 'COMBINED-OLD-VOID-DENIED-001',
        'user_id' => $viewer->id,
        'invoice_date' => today()->subDay(),
        'subtotal' => '100.00',
        'discount_amount' => '0.00',
        'vat_amount' => '0.00',
        'previous_due' => '0.00',
        'total_amount' => '100.00',
        'amount_paid' => '0.00',
        'due_amount' => '100.00',
    ]);
    $voucher = VoucherEntry::create([
        'voucher_code' => 'CRV-OLD-VOID-DENIED-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Old invoice payment',
        'voucher_date' => today()->subDay(),
        'amount' => '100.00',
        'created_by' => $viewer->id,
        'created_by_name' => $viewer->name,
        'voucherable_type' => SaleInvoice::class,
        'voucherable_id' => $invoice->id,
    ]);
    $reportUrl = route('voucher-report.combined', [
        'from_date' => today()->toDateString(),
        'to_date' => today()->toDateString(),
    ]);

    $this->actingAs($viewer)
        ->delete(route('voucher-report.combined.destroy', [
            'category' => 'credit',
            'voucherId' => $voucher->id,
        ]), [
            'from_date' => today()->toDateString(),
            'to_date' => today()->toDateString(),
        ])
        ->assertRedirect($reportUrl)
        ->assertSessionHas(
            'warning',
            'You do not have permission to void this sale invoice, so the voucher was not deleted.'
        );

    $this->assertDatabaseHas('sale_invoices', ['id' => $invoice->id]);
    $this->assertDatabaseHas('voucher_entries', ['id' => $voucher->id]);
});

test('combined voucher report edits and deletes employee and standalone voucher entries', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('voucher.edit', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('voucher.delete', 'web'));
    $employee = User::factory()->create();
    $date = today()->toDateString();

    $employeeVoucher = EmployeePaymentVoucher::create([
        'voucher_no' => 'EPV-COMBINED-UPDATE-001',
        'employee_id' => $employee->id,
        'created_by' => $creator->id,
        'employee_name' => $employee->name,
        'expense_type' => 'other',
        'payment_date' => $date,
        'amount' => '20.00',
        'payment_method' => 'cash',
        'notes' => 'Initial note',
    ]);
    $debitVoucher = VoucherEntry::create([
        'voucher_code' => 'DBV-COMBINED-UPDATE-001',
        'voucher_type' => 'debit',
        'expense_income_type' => 'Office expense',
        'voucher_date' => $date,
        'amount' => '30.00',
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
    ]);

    $this->actingAs($creator)
        ->put(route('voucher-report.combined.update', ['category' => 'employee', 'voucherId' => $employeeVoucher->id]), [
            'from_date' => $date,
            'to_date' => $date,
            'expense_type' => 'bonus',
            'payment_date' => $date,
            'amount' => '25.00',
            'reference' => 'EMP-REF',
            'notes' => 'Updated note',
        ])
        ->assertRedirect(route('voucher-report.combined', ['from_date' => $date, 'to_date' => $date]));

    $this->assertDatabaseHas('employee_payment_vouchers', [
        'id' => $employeeVoucher->id,
        'expense_type' => 'bonus',
        'amount' => '25.00',
        'reference' => 'EMP-REF',
        'notes' => 'Updated note',
    ]);

    $this->actingAs($creator)
        ->put(route('voucher-report.combined.update', ['category' => 'debit', 'voucherId' => $debitVoucher->id]), [
            'from_date' => $date,
            'to_date' => $date,
            'voucher_date' => $date,
            'expense_income_type' => 'Updated office expense',
            'amount' => '35.00',
            'reference' => 'DB-REF',
            'description' => 'Updated description',
        ])
        ->assertRedirect(route('voucher-report.combined', ['from_date' => $date, 'to_date' => $date]));

    $this->assertDatabaseHas('voucher_entries', [
        'id' => $debitVoucher->id,
        'expense_income_type' => 'Updated office expense',
        'amount' => '35.00',
        'reference' => 'DB-REF',
        'description' => 'Updated description',
    ]);

    $this->actingAs($creator)
        ->delete(route('voucher-report.combined.destroy', ['category' => 'employee', 'voucherId' => $employeeVoucher->id]), [
            'from_date' => $date,
            'to_date' => $date,
        ])
        ->assertRedirect(route('voucher-report.combined', ['from_date' => $date, 'to_date' => $date]));
    $this->assertDatabaseMissing('employee_payment_vouchers', ['id' => $employeeVoucher->id]);
});

test('combined report updates and deletes supplier-linked vouchers and ledger balances', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('voucher.edit', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('voucher.delete', 'web'));
    $supplier = Supplier::create([
        'name' => 'Combined Report Supplier',
        'email' => 'combined-supplier@example.test',
        'phone' => '01700000004',
        'address' => 'Test address',
    ]);
    $ledger = Supplierledger::create([
        'supplier_id' => $supplier->id,
        'invoice_id' => 'SUP-COMBINED-001',
        'total' => '100.00',
        'payment' => '25.00',
        'due' => '75.00',
    ]);
    $date = today()->toDateString();
    $payment = SupplierLedgerPayment::create([
        'supplierledger_id' => $ledger->id,
        'payment_date' => $date,
        'amount' => '25.00',
        'payment_method' => 'bank',
        'notes' => 'CHK-COMBINED-001',
    ]);
    $voucher = VoucherEntry::create([
        'voucher_code' => 'DBV-COMBINED-SUPPLIER-001',
        'voucher_type' => 'debit',
        'expense_income_type' => 'Bank Transaction',
        'voucher_date' => $date,
        'amount' => '25.00',
        'reference' => $ledger->invoice_id,
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
        'voucherable_type' => Supplierledger::class,
        'voucherable_id' => $ledger->id,
    ]);

    $this->actingAs($creator)
        ->put(route('voucher-report.combined.update', ['category' => 'debit', 'voucherId' => $voucher->id]), [
            'voucher_date' => $date,
            'amount' => '30.00',
        ])
        ->assertRedirect(route('voucher-report.combined'));

    expect((float) $ledger->fresh()->payment)->toBe(30.0)
        ->and((float) $ledger->fresh()->due)->toBe(70.0)
        ->and((float) $payment->fresh()->amount)->toBe(30.0)
        ->and((float) $voucher->fresh()->amount)->toBe(30.0);

    $this->actingAs($creator)
        ->put(route('voucher-report.combined.update', ['category' => 'debit', 'voucherId' => $voucher->id]), [
            'voucher_date' => $date,
            'amount' => '30.00',
            'voucher_type' => 'credit',
        ])
        ->assertRedirect(route('voucher-report.combined'));

    expect($voucher->fresh()->voucher_type)->toBe('credit')
        ->and((float) $ledger->fresh()->payment)->toBe(0.0)
        ->and((float) $ledger->fresh()->due)->toBe(100.0)
        ->and(SupplierLedgerPayment::query()->where('supplierledger_id', $ledger->id)->exists())->toBeFalse();

    $this->actingAs($creator)
        ->put(route('voucher-report.combined.update', ['category' => 'credit', 'voucherId' => $voucher->id]), [
            'voucher_date' => $date,
            'amount' => '30.00',
            'voucher_type' => 'debit',
        ])
        ->assertRedirect(route('voucher-report.combined'));

    expect($voucher->fresh()->voucher_type)->toBe('debit')
        ->and((float) $ledger->fresh()->payment)->toBe(30.0)
        ->and((float) $ledger->fresh()->due)->toBe(70.0)
        ->and((float) SupplierLedgerPayment::query()->where('supplierledger_id', $ledger->id)->sole()->amount)->toBe(30.0)
        ->and(SupplierLedgerPayment::query()->where('supplierledger_id', $ledger->id)->sole()->payment_method)->toBe('bank')
        ->and(SupplierLedgerPayment::query()->where('supplierledger_id', $ledger->id)->sole()->notes)->toBe('CHK-COMBINED-001');

    $this->actingAs($creator)
        ->delete(route('voucher-report.combined.destroy', ['category' => 'debit', 'voucherId' => $voucher->id]))
        ->assertRedirect(route('voucher-report.combined'));

    expect((float) $ledger->fresh()->payment)->toBe(0.0)
        ->and((float) $ledger->fresh()->due)->toBe(100.0)
        ->and(SupplierLedgerPayment::query()->where('supplierledger_id', $ledger->id)->exists())->toBeFalse()
        ->and(VoucherEntry::query()->whereKey($voucher->id)->exists())->toBeFalse();
});

test('combined report updates and deletes customer-linked vouchers and ledger balances', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('voucher.edit', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('voucher.delete', 'web'));
    $customer = Customer::create([
        'name' => 'Combined Report Customer',
        'customer_type' => 'temporary',
        'opening_due' => '0.00',
        'status' => 1,
    ]);
    $ledger = CustomerLedger::create([
        'customer_id' => $customer->id,
        'entry_type' => 'sale',
        'sale_date' => today()->toDateString(),
        'product_name' => 'Test product',
        'quantity' => 1,
        'unit_price' => '100.00',
        'total_amount' => '100.00',
        'payment_type' => 'due',
        'payment_amount' => '25.00',
        'due_amount' => '75.00',
    ]);
    $date = today()->toDateString();
    $payment = CustomerLedgerPayment::create([
        'customer_ledger_id' => $ledger->id,
        'payment_date' => $date,
        'amount' => '25.00',
        'payment_method' => 'bank',
        'received_by' => $creator->id,
    ]);
    $voucher = VoucherEntry::create([
        'voucher_code' => 'CRV-COMBINED-CUSTOMER-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Bank Transaction',
        'voucher_date' => $date,
        'amount' => '25.00',
        'reference' => $ledger->invoice_no,
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
        'voucherable_type' => CustomerLedger::class,
        'voucherable_id' => $ledger->id,
    ]);

    $this->actingAs($creator)
        ->put(route('voucher-report.combined.update', ['category' => 'credit', 'voucherId' => $voucher->id]), [
            'voucher_date' => $date,
            'amount' => '30.00',
        ])
        ->assertRedirect(route('voucher-report.combined'));

    expect((float) $ledger->fresh()->payment_amount)->toBe(30.0)
        ->and((float) $ledger->fresh()->due_amount)->toBe(70.0)
        ->and((float) $payment->fresh()->amount)->toBe(30.0)
        ->and((float) $voucher->fresh()->amount)->toBe(30.0);

    $this->actingAs($creator)
        ->put(route('voucher-report.combined.update', ['category' => 'credit', 'voucherId' => $voucher->id]), [
            'voucher_date' => $date,
            'amount' => '30.00',
            'voucher_type' => 'debit',
        ])
        ->assertRedirect(route('voucher-report.combined'));

    expect($voucher->fresh()->voucher_type)->toBe('debit')
        ->and((float) $ledger->fresh()->payment_amount)->toBe(0.0)
        ->and((float) $ledger->fresh()->due_amount)->toBe(100.0)
        ->and(CustomerLedgerPayment::query()->where('customer_ledger_id', $ledger->id)->exists())->toBeFalse();

    $this->actingAs($creator)
        ->put(route('voucher-report.combined.update', ['category' => 'debit', 'voucherId' => $voucher->id]), [
            'voucher_date' => $date,
            'amount' => '30.00',
            'voucher_type' => 'credit',
        ])
        ->assertRedirect(route('voucher-report.combined'));

    $restoredPayment = CustomerLedgerPayment::query()->where('customer_ledger_id', $ledger->id)->sole();
    expect($voucher->fresh()->voucher_type)->toBe('credit')
        ->and((float) $ledger->fresh()->payment_amount)->toBe(30.0)
        ->and((float) $ledger->fresh()->due_amount)->toBe(70.0)
        ->and((float) $restoredPayment->amount)->toBe(30.0)
        ->and($restoredPayment->payment_method)->toBe('bank')
        ->and($restoredPayment->received_by)->toBe($creator->id);

    $this->actingAs($creator)
        ->delete(route('voucher-report.combined.destroy', ['category' => 'credit', 'voucherId' => $voucher->id]))
        ->assertRedirect(route('voucher-report.combined'));

    expect((float) $ledger->fresh()->payment_amount)->toBe(0.0)
        ->and((float) $ledger->fresh()->due_amount)->toBe(100.0)
        ->and(CustomerLedgerPayment::query()->where('customer_ledger_id', $ledger->id)->exists())->toBeFalse()
        ->and(VoucherEntry::query()->whereKey($voucher->id)->exists())->toBeFalse();
});

test('updating a customer voucher head refreshes its payment method on the ledger invoice', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('voucher.edit', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('customer.ledger', 'web'));
    $customer = Customer::create([
        'name' => 'Voucher Method Customer',
        'customer_type' => 'temporary',
        'status' => 1,
    ]);
    $date = today()->toDateString();
    $invoice = SaleInvoice::create([
        'invoice_no' => 'INV-VOUCHER-METHOD-001',
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'user_id' => $creator->id,
        'invoice_date' => now(),
        'subtotal' => 100,
        'discount_amount' => 0,
        'vat_amount' => 0,
        'ait_amount' => 0,
        'previous_due' => 0,
        'total_amount' => 100,
        'amount_paid' => 0,
        'due_amount' => 100,
    ]); // ledger invoice page-এ voucher-এর customer payment দেখানোর invoice তৈরি করে।
    $ledger = CustomerLedger::create([
        'customer_id' => $customer->id,
        'sale_invoice_id' => $invoice->id,
        'entry_type' => 'sale',
        'sale_date' => $date,
        'invoice_no' => $invoice->invoice_no,
        'product_name' => 'Voucher method test product',
        'quantity' => 1,
        'unit_price' => 100,
        'total_amount' => 100,
        'payment_type' => 'due',
        'payment_amount' => 20,
        'due_amount' => 80,
    ]); // customer ledger-এ কিস্তির paid ও due balance রাখে।
    $payment = CustomerLedgerPayment::create([
        'customer_ledger_id' => $ledger->id,
        'payment_date' => $date,
        'amount' => 20,
        'payment_method' => 'bank',
    ]); // invoice-এর Payment History-তে প্রাথমিকভাবে Bank method রাখে।
    $voucher = VoucherEntry::create([
        'voucher_code' => 'CRV-VOUCHER-METHOD-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Bank Transaction',
        'voucher_date' => $date,
        'amount' => 20,
        'reference' => $invoice->invoice_no,
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
        'voucherable_type' => CustomerLedger::class,
        'voucherable_id' => $ledger->id,
    ]); // Bank Transaction voucher-কে ledger payment-এর সঙ্গে যুক্ত করে।

    $this->actingAs($creator)
        ->put(route('voucher-report.combined.update', ['category' => 'credit', 'voucherId' => $voucher->id]), [
            'voucher_date' => $date,
            'amount' => 20,
            'expense_income_type' => 'MFS Transaction',
        ])
        ->assertRedirect(route('voucher-report.combined'));

    expect($voucher->fresh()->expense_income_type)->toBe('MFS Transaction')
        ->and($payment->fresh()->payment_method)->toBe('mfs'); // voucher head বদলালে payment history-র method-ও বদলায়।

    $this->actingAs($creator)
        ->get(route('customer.ledger.invoice', $ledger->id))
        ->assertOk()
        ->assertSee('Payment Method')
        ->assertSee('MFS'); // invoice-এ আপডেট করা payment method দেখায়।
});

test('deleting a customer installment voucher preserves its sale invoice and restores ledger due', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('voucher.delete', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('customer.ledger', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('Voide_anyday_Invoice', 'web')); // পুরোনো আচরণে এই permission invoice-টিও void করত।
    $customer = Customer::create([
        'name' => 'Installment Delete Customer',
        'customer_type' => 'temporary',
        'status' => 1,
    ]);
    $date = today()->toDateString();
    $invoice = SaleInvoice::create([
        'invoice_no' => 'INV-INSTALLMENT-DELETE-001',
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'user_id' => $creator->id,
        'invoice_date' => now(),
        'subtotal' => 100,
        'discount_amount' => 0,
        'vat_amount' => 0,
        'ait_amount' => 0,
        'previous_due' => 0,
        'total_amount' => 100,
        'amount_paid' => 40,
        'due_amount' => 60,
    ]); // কিস্তির সঙ্গে যুক্ত invoice তৈরি করে, যা কিস্তি মুছলেও থাকবে।
    $ledger = CustomerLedger::create([
        'customer_id' => $customer->id,
        'sale_invoice_id' => $invoice->id,
        'entry_type' => 'sale',
        'sale_date' => $date,
        'invoice_no' => $invoice->invoice_no,
        'product_name' => 'Installment test product',
        'quantity' => 1,
        'unit_price' => 100,
        'total_amount' => 100,
        'payment_type' => 'due',
        'payment_amount' => 80,
        'due_amount' => 20,
    ]); // sale ledger-এ initial payment ও কিস্তিসহ aggregate balance রাখে।
    $initialVoucher = VoucherEntry::create([
        'voucher_code' => 'CRV-INSTALLMENT-INITIAL-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Cash',
        'voucher_date' => $date,
        'amount' => 40,
        'reference' => $invoice->invoice_no,
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
        'voucherable_type' => CustomerLedger::class,
        'voucherable_id' => $ledger->id,
    ]); // একই তারিখ ও অঙ্কের initial voucher আগে তৈরি করে; সেটি মুছে যাওয়া চলবে না।
    $payment = CustomerLedgerPayment::create([
        'customer_ledger_id' => $ledger->id,
        'payment_date' => $date,
        'amount' => 40,
        'payment_method' => 'cash',
    ]); // voucher-এর সঙ্গে মেলানোর customer installment history তৈরি করে।
    $voucher = VoucherEntry::create([
        'voucher_code' => 'CRV-INSTALLMENT-DELETE-001',
        'voucher_type' => 'credit',
        'expense_income_type' => 'Cash',
        'voucher_date' => $date,
        'amount' => 40,
        'reference' => $invoice->invoice_no,
        'created_by' => $creator->id,
        'created_by_name' => $creator->name,
        'voucherable_type' => CustomerLedger::class,
        'voucherable_id' => $ledger->id,
    ]); // invoice-linked ledger-এর কিস্তি voucher তৈরি করে।

    $this->actingAs($creator)
        ->delete(route('voucher-report.combined.destroy', ['category' => 'credit', 'voucherId' => $voucher->id]))
        ->assertRedirect(route('voucher-report.combined'))
        ->assertSessionHas('success', 'Voucher deleted successfully.');

    expect((float) $ledger->fresh()->payment_amount)->toBe(40.0) // মুছে দেওয়া কিস্তি paid total থেকে বাদ যায়; initial payment থাকে।
        ->and((float) $ledger->fresh()->due_amount)->toBe(60.0) // কিস্তির অঙ্ক sale due-তে ফেরত যোগ হয়।
        ->and(CustomerLedgerPayment::query()->whereKey($payment->id)->exists())->toBeFalse() // সংশ্লিষ্ট history row মুছে যায়।
        ->and(VoucherEntry::query()->whereKey($voucher->id)->exists())->toBeFalse(); // সংশ্লিষ্ট voucher মুছে যায়।
    $this->assertDatabaseHas('voucher_entries', ['id' => $initialVoucher->id]); // একই অঙ্কের initial payment voucher অক্ষত থাকে।
    $this->assertDatabaseHas('sale_invoices', ['id' => $invoice->id]); // কিস্তি মুছলেও sale invoice অক্ষত থাকে।

    $this->actingAs($creator)
        ->get(route('customer.ledger.invoice', $ledger->id))
        ->assertOk(); // invoice route-এ আর 404 হয় না।
});

test('deleting a sale invoice voucher from the combined report voids the invoice and restores stock', function () {
    $creator = User::factory()->create(['email_verified_at' => now()]);
    $creator->givePermissionTo(Permission::findOrCreate('voucher.report.view', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('voucher.delete', 'web'));
    $creator->givePermissionTo(Permission::findOrCreate('Voide_anyday_Invoice', 'web'));
    $categoryId = DB::table('product_categories')->insertGetId(['category_name' => 'Combined Void Category']);
    $brandId = DB::table('brands')->insertGetId(['name' => 'Combined Void Brand']);
    $product = Product::create([
        'productName' => 'Combined Void Product',
        'product_categorie_id' => $categoryId,
        'brand_id' => $brandId,
        'price' => 100,
        'unit' => '10',
        'stock_unit' => '10',
    ]);

    $this->actingAs($creator)
        ->post(route('sales.store'), [
            'customer_phone' => '01700000005',
            'save_customer' => 'no',
            'customer_name' => 'Combined Void Customer',
            'discount_amount' => 0,
            'vat_amount' => 0,
            'amount_paid' => 30,
            'payment_method' => 'cash',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => 100],
            ],
        ])
        ->assertRedirect();

    $invoice = SaleInvoice::query()->latest('id')->firstOrFail();
    $voucher = VoucherEntry::query()
        ->where('voucherable_type', SaleInvoice::class)
        ->where('voucherable_id', $invoice->id)
        ->firstOrFail();

    $this->delete(route('voucher-report.combined.destroy', ['category' => 'credit', 'voucherId' => $voucher->id]))
        ->assertRedirect(route('voucher-report.combined'))
        ->assertSessionHas('success', "Invoice {$invoice->invoice_no} was voided; its stock and payment entries were reversed.");

    $this->assertDatabaseMissing('sale_invoices', ['id' => $invoice->id]);
    $this->assertDatabaseMissing('sale_items', ['sale_invoice_id' => $invoice->id]);
    $this->assertDatabaseMissing('voucher_entries', ['id' => $voucher->id]);
    expect((float) $product->fresh()->unit)->toBe(10.0);
});
