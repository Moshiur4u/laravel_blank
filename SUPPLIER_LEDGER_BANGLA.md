# সাপ্লায়ার লেজার: ফাইল ও লজিক নির্দেশিকা

এই নথিতে supplier ledger feature-এর Blade, controller, model, migration এবং route-এর কাজ বাংলায় ব্যাখ্যা করা হয়েছে। এটি কোড পরিবর্তন করে না; কোন ফাইলে কোন কাজ হয় তা বোঝার জন্য তৈরি।

## ১. Blade view

ফাইল: `resources/views/backend/Supplier/supplierledger.blade.php`

- `@extends('dashboard.dashboard')` মূল dashboard layout ব্যবহার করে।
- `@section('title')` পেজের title-এ supplier-এর নাম দেখায়।
- Breadcrumb ও Back button supplier list-এ ফেরার navigation দেয়।
- Supplier details card-এ logo থাকলে সেটি দেখায়; না থাকলে supplier ID দিয়ে রঙ বেছে নামের প্রথম দুই অক্ষরের avatar বানায়।
- Summary card-গুলো controller থেকে পাওয়া মোট ledger amount, মোট payment ও মোট due দেখায়।
- Ledger History-র Edit button একই পৃষ্ঠায় `supplierLedgerEditModal` খোলে এবং ওই row-এর invoice, product, quantity, price, total, payment ও due modal-এ বসায়।
- Modal-এর form `supplier.ledger.update` route-এ `PUT` request পাঠায়। Invoice, product, quantity ও unit price পরিবর্তন করা যায়; total quantity × price থেকে হিসাব হয়। Payment ও due শুধু দেখানো হয়—payment আলাদা payment action দিয়েই পরিবর্তন করা যায়।
- Update validation ব্যর্থ হলে আগের ledger ID ও input মনে রেখে একই modal আবার খোলে এবং error দেখায়। পুরোনো `supplier.ledger.edit` URL সরাসরি ব্যবহার করলে compatibility-র জন্য আগের inline form-ও দেখানো হয়।
- Success message controller-এর session message দেখায়।
- Payment validation error-গুলো edit form থেকে আলাদা করে Ledger History-র উপরে দেখায়।
- Ledger History table প্রতিটি entry-র date, invoice, product, quantity, price, total, payment ও due দেখায়। Product বা invoice না থাকলে `N/A` দেখায়।
- Entry-তে payment history থাকলে `<details>` খুলে payment date ও amount দেখা যায়।
- Due শূন্যের বেশি হলে ওই entry-র জন্য payment date ও amount-সহ payment form দেখায়। Print, Edit ও Delete action-ও একই row-তে থাকে।
- Edit modal-এর JavaScript quantity × unit price থেকে total এবং total − payment থেকে due হিসাব করে। পুরোনো direct-edit form-এর calculator-ও আগের মতো আছে।

## ২. Controller

ফাইল: `app/Http/Controllers/SupplierledgerController.php`

### `index($supplier_id)`

নির্দিষ্ট supplier খুঁজে তার ledger entry-গুলো product ও payment history-সহ আনে। Product তালিকাও view-তে পাঠায়। সব entry থেকে total amount, payment ও due যোগ করে এবং supplier ledger Blade render করে। এই method `$ledger` পাঠায় না, তাই এখানে Edit form দেখা যায় না।

### `invoice($id)`

নির্দিষ্ট ledger entry-কে supplier, product ও payment history-সহ আনে। Invoice ID ফাঁকা থাকলে database পরিবর্তন না করে `SUP-` prefix ও padded ledger ID দিয়ে display number বানায়। এরপর printable invoice view দেখায়।

### `store(Request $request)`

নতুন ledger entry-র request validate করে, `Supplierledger` model দিয়ে record তৈরি করে এবং সংশ্লিষ্ট supplier ledger page-এ success message-সহ ফেরত পাঠায়। Store route/controller রাখা আছে, তবে supplier ledger Blade-এ নতুন entry form আর render হয় না।

### `edit($id)`

নির্দিষ্ট ledger entry খুঁজে তার supplier, product list এবং ওই supplier-এর ledger history আনে। Summary total হিসাব করে `$ledger`-সহ একই Blade-এ পাঠায়। এই route legacy direct-edit URL-এর জন্য রাখা হয়েছে; সাধারণ ledger page-এ Edit button এখন সরাসরি modal খোলে।

### `update(Request $request, $id)`

Modal এবং পুরোনো inline form—দুটিই এই একই action ব্যবহার করে। Editable field validate করে। Database transaction ও row lock-এর মধ্যে ledger আনে। আগের payment-এর চেয়ে total কমিয়ে due ঋণাত্মক হতে পারে—এমন update validation error দিয়ে আটকে দেয়। বৈধ হলে invoice, product, quantity, price ও total আপডেট করে, payment অপরিবর্তিত রেখে due পুনরায় হিসাব করে। শেষে supplier ledger page-এ success message-সহ redirect করে।

### `storePayment(Request $request, $id)`

Payment date-কে আজ বা তার আগের তারিখ এবং amount-কে শূন্যের বেশি হতে validate করে। Transaction ও row lock-এর মধ্যে বর্তমান ledger due পরীক্ষা করে; due-এর চেয়ে বেশি payment প্রত্যাখ্যান করে। বৈধ payment-এর date ও amount আলাদা `SupplierLedgerPayment` record-এ রাখে এবং ledger-এর মোট payment ও due আপডেট করে।

### `destroy($id)`

Ledger entry খুঁজে তার supplier ID মনে রাখে, entry delete করে এবং ওই supplier-এর ledger page-এ success message-সহ ফেরত পাঠায়। Payment migration-এর foreign key cascade delete-র কারণে সংশ্লিষ্ট payment history-ও মুছে যায়।

## ৩. Model

### Supplier ledger model

ফাইল: `app/Models/Supplierledger.php`

- `$fillable`-এ supplier, invoice, product এবং পরিমাণ/অর্থের field-গুলো আছে; এগুলো mass assignment দিয়ে তৈরি বা আপডেট করা যায়।
- `supplier()` একটি ledger entry-কে তার supplier-এর সঙ্গে `belongsTo` সম্পর্কিত করে।
- `product()` `product_id` দিয়ে সংশ্লিষ্ট product-কে `belongsTo` সম্পর্কিত করে।
- `payments()` entry-র payment record-গুলোকে `HasMany` হিসেবে ফেরায়; তারিখ ও ID অনুসারে নতুন payment আগে রাখে।

### Supplier payment model

ফাইল: `app/Models/SupplierLedgerPayment.php`

- `$fillable` payment-এর ledger ID, date ও amount নির্ধারণ করে।
- `$casts` payment date-কে date object এবং amount-কে দুই decimal-এর decimal value হিসেবে ব্যবহার করে।
- `supplierledger()` payment record-কে সংশ্লিষ্ট ledger entry-র সঙ্গে `BelongsTo` সম্পর্কিত করে।

### Supplier model-এর ledger সম্পর্ক

ফাইল: `app/Models/Supplier.php`

- `$fillable` supplier-এর name, email, phone, address ও logo mass assignment-এর জন্য অনুমোদন করে।
- `supplierledgers()` supplier-এর সব ledger entry-কে `HasMany` সম্পর্ক হিসেবে দেয়।

## ৪. Migration

### Supplier ledger table

ফাইল: `database/migrations/2026_10_06_111603_create_supplierledgers_table.php`

- `up()` `supplierledgers` table তৈরি করে। এতে supplier foreign key, nullable invoice/product/quantity/price/total/payment/due এবং timestamps থাকে। Supplier মুছে গেলে তার ledger entry cascade delete হয়।
- `down()` rollback-এর সময় `supplierledgers` table সরায়।

### Supplier ledger payment table

ফাইল: `database/migrations/2026_10_12_163000_create_supplier_ledger_payments_table.php`

- `up()` payment date ও decimal amount-সহ `supplier_ledger_payments` table তৈরি করে। `supplierledger_id` ledger table-এ foreign key; ledger মুছে গেলে payment history cascade delete হয়।
- `down()` rollback-এর সময় payment history table সরায়।

## ৫. Routes

ফাইল: `routes/web.php`

Supplier ledger route-গুলো `auth` ও `verified` middleware group-এর মধ্যে আছে:

| Route name | Method ও path | কাজ |
|---|---|---|
| `supplier.ledger` | `GET /supplier/{id}/ledger` | supplier-এর ledger history দেখায় |
| `supplier.ledger.invoice` | `GET /supplier/ledger/{id}/invoice` | নির্দিষ্ট entry-র printable invoice দেখায় |
| `supplier.ledger.payments.store` | `POST /supplier/ledger/{id}/payments` | entry-তে payment যোগ করে |
| `supplier.ledger.store` | `POST /supplier/ledger/store` | request থেকে নতুন ledger entry তৈরি করে |
| `supplier.ledger.edit` | `GET /supplier/ledger/{id}/edit` | edit mode-এ ledger page দেখায় |
| `supplier.ledger.update` | `PUT /supplier/ledger/{id}/update` | ledger entry পরিবর্তন করে |
| `supplier.ledger.destroy` | `GET /supplier/ledger/{id}/destroy` | ledger entry মুছে দেয় |

`supplier.ledger.store` route backend-এ রাখা হয়েছে, তবে এই view-তে নতুন entry তৈরির form নেই। Edit, payment, invoice ও delete action-গুলো আগের মতো কাজ করে।

## ৬. Ledger Edit modal: কোড ও ধাপ

এই পরিবর্তনে payment-এর মতো একই পৃষ্ঠায় Edit popup দেখানো হয়। নতুন backend endpoint বা database column যোগ করা হয়নি; বর্তমান `supplier.ledger.update` route, `SupplierledgerController::update` এবং `Supplierledger` model-ই ব্যবহৃত হয়। নিচের অংশগুলো সংশ্লিষ্ট Blade, controller, model ও test-এর কার্যকর কোডের সঙ্গে মিল রেখে রাখা হয়েছে।

### ৬.১ Edit button এবং row-এর তথ্য

প্রতিটি Edit button-এ row-এর তথ্য `data-*` attribute হিসেবে থাকে। এতে ক্লিক করার পর আরেকটি page load না করেই JavaScript modal-এ সঠিক ledger-এর তথ্য বসাতে পারে।

```blade
@can('Supplier.ledger.edit')
    {{-- প্রতিটি row-এর তথ্য modal-এ পাঠিয়ে একই পৃষ্ঠা থেকে entry edit করা হয়। --}}
    <button type="button" class="btn btn-sm btn-primary"
        data-bs-toggle="modal"
        data-bs-target="#supplierLedgerEditModal"
        data-ledger-edit-id="{{ $entry->id }}"
        data-update-url="{{ route('supplier.ledger.update', $entry->id) }}"
        data-invoice-id="{{ $entry->invoice_id }}"
        data-product-id="{{ $entry->product_id }}"
        data-quantity="{{ $entry->quantity }}"
        data-price="{{ $entry->price }}"
        data-total="{{ $entry->total }}"
        data-payment="{{ $entry->payment }}"
        data-due="{{ $entry->due }}"
        aria-label="Edit supplier ledger entry">
        <i class="bx bx-edit"></i>
    </button>
@endcan
```

### ৬.২ Modal form

Modal-এর editable field-গুলো পুরোনো form-এর মতোই; `payment` ও `due` read-only, আর HTTP method spoofing দিয়ে `PUT` পাঠানো হয়। Product dropdown-এ controller থেকে পাওয়া `$products` ব্যবহার করা হয়।

```blade
<div class="modal fade" id="supplierLedgerEditModal" tabindex="-1"
    aria-labelledby="supplierLedgerEditModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header text-white bg-primary">
                <h5 class="mb-0 modal-title" id="supplierLedgerEditModalLabel">
                    <i class="bx bx-edit-alt me-1"></i>Edit Ledger Entry
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <form id="supplierLedgerEditForm" method="POST" action="">
                @csrf
                @method('PUT')
                <input type="hidden" name="ledger_id" id="supplierLedgerEditId">
                <div class="modal-body">
                    @if ($errors->any() && old('ledger_id'))
                        <div class="alert alert-danger" role="alert">
                            @foreach ($errors->all() as $error)
                                <div>{{ $error }}</div>
                            @endforeach
                        </div>
                    @endif
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="supplierLedgerEditInvoice" class="form-label fw-semibold">Invoice No.</label>
                            <input type="text" name="invoice_id" id="supplierLedgerEditInvoice"
                                class="form-control" placeholder="INV-001">
                            @error('invoice_id')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="col-md-6">
                            <label for="supplierLedgerEditProduct" class="form-label fw-semibold">Product</label>
                            <select name="product_id" id="supplierLedgerEditProduct" class="form-select">
                                <option value="">-- Select Product --</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}">{{ $product->display_name }}</option>
                                @endforeach
                            </select>
                            @error('product_id')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="supplierLedgerEditQuantity" class="form-label fw-semibold">Quantity</label>
                            <input type="number" name="quantity" id="supplierLedgerEditQuantity"
                                class="form-control" min="0" step="any" placeholder="0">
                            @error('quantity')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="supplierLedgerEditPrice" class="form-label fw-semibold">Unit Price</label>
                            <input type="number" name="price" id="supplierLedgerEditPrice"
                                class="form-control" min="0" step="0.01" placeholder="0.00">
                            @error('price')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="col-md-4">
                            <label for="supplierLedgerEditTotal" class="form-label fw-semibold">Total</label>
                            <input type="number" name="total" id="supplierLedgerEditTotal"
                                class="form-control" min="0" step="0.01" placeholder="0.00" readonly>
                            @error('total')
                                <span class="text-danger">{{ $message }}</span>
                            @enderror
                        </div>
                        <div class="col-md-6">
                            <label for="supplierLedgerEditPayment" class="form-label fw-semibold">Payment</label>
                            <input type="number" id="supplierLedgerEditPayment" class="form-control" readonly>
                            <small class="text-muted">Payment history শুধুমাত্র Payment action দিয়ে পরিবর্তন করা যায়।</small>
                        </div>
                        <div class="col-md-6">
                            <label for="supplierLedgerEditDue" class="form-label fw-semibold">Due</label>
                            <input type="number" id="supplierLedgerEditDue" class="form-control" readonly>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bx bx-check me-1"></i>Update Entry
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
```

### ৬.৩ Modal JavaScript

`show.bs.modal` event-এর `relatedTarget` হলো যে Edit button চাপা হয়েছে। সেখান থেকে form action ও field value নেওয়া হয়। Quantity বা price পাল্টালে total/due পুনরায় হিসাব হয়. Validation error-সহ redirect হলে `ledger_id` দিয়ে modal trigger-টি খুঁজে আগের ইনপুট ফেরত বসানো হয়।

```javascript
document.addEventListener('DOMContentLoaded', function() {
    const editModal = document.getElementById('supplierLedgerEditModal');
    const editForm = document.getElementById('supplierLedgerEditForm');
    if (!editModal || !editForm) {
        return;
    }

    const invoiceInput = editForm.querySelector('#supplierLedgerEditInvoice');
    const productInput = editForm.querySelector('#supplierLedgerEditProduct');
    const quantityInput = editForm.querySelector('#supplierLedgerEditQuantity');
    const priceInput = editForm.querySelector('#supplierLedgerEditPrice');
    const totalInput = editForm.querySelector('#supplierLedgerEditTotal');
    const paymentInput = editForm.querySelector('#supplierLedgerEditPayment');
    const dueInput = editForm.querySelector('#supplierLedgerEditDue');
    const ledgerIdInput = editForm.querySelector('#supplierLedgerEditId');

    editModal.addEventListener('show.bs.modal', function(event) {
        const trigger = event.relatedTarget;
        if (!(trigger instanceof HTMLElement)) {
            console.error('Supplier Ledger Edit modal was opened without a ledger row button.');
            event.preventDefault();
            return;
        }

        const updateUrl = trigger.dataset.updateUrl;
        if (!updateUrl) {
            console.error('Supplier Ledger Edit button is missing its update URL.');
            event.preventDefault();
            return;
        }

        editForm.action = updateUrl;
        ledgerIdInput.value = trigger.dataset.ledgerEditId || '';
        invoiceInput.value = trigger.dataset.invoiceId || '';
        productInput.value = trigger.dataset.productId || '';
        quantityInput.value = trigger.dataset.quantity || '';
        priceInput.value = trigger.dataset.price || '';
        totalInput.value = trigger.dataset.total || '0.00';
        paymentInput.value = trigger.dataset.payment || '0.00';
        dueInput.value = trigger.dataset.due || '0.00';
    });

    const updateLedgerTotal = function() {
        const quantity = parseFloat(quantityInput.value) || 0;
        const price = parseFloat(priceInput.value) || 0;
        const total = quantity * price;
        totalInput.value = total.toFixed(2);
        dueInput.value = (total - (parseFloat(paymentInput.value) || 0)).toFixed(2);
    };
    quantityInput.addEventListener('input', updateLedgerTotal);
    priceInput.addEventListener('input', updateLedgerTotal);

    const failedLedgerId = @json(old('ledger_id'));
    if (failedLedgerId) {
        const failedTrigger = Array.from(document.querySelectorAll(
            '#myTable [data-ledger-edit-id]')).find(function(button) {
            return button.dataset.ledgerEditId === String(failedLedgerId);
        });
        if (failedTrigger) {
            failedTrigger.click();
            invoiceInput.value = @json(old('invoice_id', ''));
            productInput.value = @json(old('product_id', ''));
            quantityInput.value = @json(old('quantity', ''));
            priceInput.value = @json(old('price', ''));
            totalInput.value = @json(old('total', ''));
        }
    }
});
```

### ৬.৪ Controller ও model-এ ব্যবহৃত existing code

Controller/model-এ modal-এর জন্য নতুন data rule বা persistence যোগ করার প্রয়োজন হয়নি। Controller-এর update action আগের validation, row lock, payment-preservation ও due হিসাব বজায় রাখে। নিচের Bangla comment-গুলো modal ও পুরোনো route-এর সম্পর্ক শেখার সুবিধায় যোগ হয়েছে।

```php
// পুরোনো edit URL সরাসরি এলে supplier-এর সম্পূর্ণ ledger page-সহ নির্দিষ্ট entry view-তে পাঠানো হয়।
$ledger = Supplierledger::findOrFail($id);

// Modal এবং পুরোনো edit form একই endpoint ব্যবহার করে; payment field ইচ্ছাকৃতভাবে request থেকে নেওয়া হয় না।
$validated = $request->validate([
    'invoice_id' => 'nullable|string',
    'product_id' => 'nullable|string',
    'quantity' => 'nullable|numeric|min:0',
    'price' => 'nullable|numeric|min:0',
    'total' => 'nullable|numeric|min:0',
]);
```

```php
// Ledger edit modal-এর input-গুলো নিরাপদে update করার জন্য অনুমোদিত column-এর তালিকা।
protected $fillable = [
    'supplier_id',
    'invoice_id',
    'product_id',
    'quantity',
    'price',
    'total',
    'payment',
    'due',
];
```

### ৬.৫ Feature test

Feature test নিশ্চিত করে যে edit permission থাকলে modal ও সঠিক row/update URL render হয় এবং modal form দিয়ে update করলে payment অক্ষত থেকে due পুনরায় হিসাব হয়।

```php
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
```
