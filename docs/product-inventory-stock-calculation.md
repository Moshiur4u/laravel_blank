# পণ্য মজুত গণনা: সম্পূর্ণ পরিবর্তিত কোড ও ব্যাখ্যা

## সমস্যাটি

- ইনভেন্টরি রিপোর্ট আগে `products.unit` থেকে `Stock QTY` দেখাত।
- ব্যবহারকারীর নির্ধারিত নিয়ম অনুযায়ী মজুত হবে মোট ক্রয় থেকে বিক্রিত মোট quantity বাদ দিয়ে।
- উদাহরণে ক্রয় ৫ এবং ফেরত-সমন্বিত বিক্রি ৪ হলে মজুত হবে ১।

## ১. কন্ট্রোলারের পরিবর্তিত কোড

ফাইল: `app/Http/Controllers/ProductInventoryReportController.php`

### ক্রয় ও বিক্রির পরিমাণ তৈরি

```php
$purchasedQuantity = (float) $purchaseLedgers->sum( // ক্রয় ledger-এর quantity যোগ করে।
    static fn (Supplierledger $ledger): float => (float) $ledger->quantity // প্রতিটি ক্রয় quantity সংখ্যায় রূপান্তর করে।
); // মোট ক্রয় quantity নির্ধারণ সম্পন্ন করে।
$quantitySold = (float) ($sales?->quantity_sold ?? 0); // বিক্রির net quantity নেয়; বিক্রি না থাকলে শূন্য নেয়।
```

### রিপোর্টের row-তে quantity ব্যবহার

```php
'purchased_quantity' => $purchasedQuantity, // ক্রয়কৃত মোট quantity রিপোর্টে পাঠায়।
'purchase_amount' => $purchaseLedgers->sum(
    static fn (Supplierledger $ledger): float => (float) $ledger->total
), // ক্রয় ledger-এর মোট আর্থিক পরিমাণ যোগ করে।
'stock' => $purchasedQuantity - $quantitySold, // ক্রয় থেকে net বিক্রি বাদ দিয়ে stock নির্ধারণ করে।
'purchase_price' => (float) ($sales?->purchase_price ?? 0), // বিক্রির হিসাব থেকে ক্রয়মূল্য নেয়।
'avg_selling_price' => (float) ($sales?->avg_selling_price ?? 0), // বিক্রির গড় মূল্য নেয়।
'quantity_sold' => $quantitySold, // ফেরত-সমন্বিত বিক্রির quantity রিপোর্টে পাঠায়।
```

- একই `stock` মান রিপোর্টের তালিকা, মোট মজুত, stock filter এবং CSV রপ্তানিতে ব্যবহৃত হয়।
- বিক্রির quantity হিসাব করার বিদ্যমান নিয়মে বিক্রির ফেরত আগে থেকেই বাদ দেওয়া হয়।
- ক্রয় ফেরত supplier ledger-এর quantity কমিয়ে থাকলে কমানো quantity-ই সূত্রে ব্যবহৃত হয়।
- এই নির্ধারিত সূত্রে প্রারম্ভিক মজুত আলাদাভাবে যোগ করা হয় না।

## ২. Blade-এ পরিবর্তিত অংশ

ফাইল: `resources/views/backend/reports/productinventory.blade.php`

```blade
{{-- Controller-এ ক্রয়কৃত quantity থেকে net বিক্রিত quantity বাদ দিয়ে এই মান তৈরি হয়। --}}
<td class="text-end">{{ number_format($row['stock']) }} {{ $row['unit_label'] }}</td>
```

- Blade নতুন করে stock গণনা করে না; controller থেকে আসা মান প্রদর্শন করে।
- বাংলা Blade comment-টি পরের cell-এর মান কীভাবে আসে তা ব্যাখ্যা করে।

## ৩. রিপোর্ট পরীক্ষার পরিবর্তিত কোড

ফাইল: `tests/Feature/ProductInventoryReportTest.php`

### পরীক্ষার ক্রয় তথ্য

```php
Supplierledger::create([
    'supplier_id' => $supplierOne->id, // প্রথম সরবরাহকারীকে ক্রয়ের সঙ্গে যুক্ত করে।
    'product_id' => (string) $product->id, // ledger-কে সংশ্লিষ্ট পণ্যের সঙ্গে যুক্ত করে।
    'quantity' => '3', // প্রথম ledger-এ তিনটি ক্রয় দেখায়।
    'total' => '60.00', // প্রথম ledger-এর মোট মূল্য রাখে।
]);
Supplierledger::create([
    'supplier_id' => $supplierTwo->id, // দ্বিতীয় সরবরাহকারীকে ক্রয়ের সঙ্গে যুক্ত করে।
    'product_id' => (string) $product->id, // একই পণ্যের জন্য দ্বিতীয় ledger তৈরি করে।
    'quantity' => '2', // দ্বিতীয় ledger-এ দুটি ক্রয় দেখায়।
    'total' => '40.00', // দ্বিতীয় ledger-এর মোট মূল্য রাখে।
]);
```

- দুটি ledger মিলিয়ে মোট ক্রয় quantity ৫ হয়।
- পরীক্ষায় বিক্রির মোট quantity ৫ হলেও তার মধ্যে ১টি ফেরত হওয়ায় net বিক্রি ৪ হয়।

### প্রত্যাশিত ফল

```php
$this->assertEquals(5, $row['purchased_quantity']); // মোট ক্রয় quantity পাঁচ কি না যাচাই করে।
$this->assertEquals(1, $row['stock']); // পাঁচ থেকে net বিক্রি চার বাদে মজুত এক কি না যাচাই করে।
$this->assertEquals(4, $row['quantity_sold']); // ফেরত বাদ দেওয়ার পর বিক্রি চার কি না যাচাই করে।
$this->assertEquals(5, $data['total_purchased_quantity']); // সারাংশে মোট ক্রয় পাঁচ কি না যাচাই করে।
$this->assertEquals(1, $data['total_stock']); // সারাংশে মোট মজুত এক কি না যাচাই করে।
```

### stock filter পরীক্ষার জন্য ক্রয় তথ্য

```php
foreach ([
    [$lowStockProduct, '5'], // কম মজুতের পণ্যের জন্য পাঁচটি ক্রয় নির্ধারণ করে।
    [$regularStockProduct, '15'], // স্বাভাবিক মজুতের পণ্যের জন্য পনেরোটি ক্রয় নির্ধারণ করে।
    [$drinkProduct, '3'], // অন্য category-র পণ্যের জন্য তিনটি ক্রয় নির্ধারণ করে।
] as [$product, $quantity]) {
    Supplierledger::create([
        'supplier_id' => $supplier->id, // পরীক্ষার সরবরাহকারী ব্যবহার করে।
        'product_id' => (string) $product->id, // ক্রয় ledger-কে পণ্যের সঙ্গে যুক্ত করে।
        'quantity' => $quantity, // নির্ধারিত ক্রয় quantity সংরক্ষণ করে।
        'total' => '0', // এই filter পরীক্ষায় ক্রয়মূল্য অপ্রাসঙ্গিক রাখে।
    ]);
}
```

- stock filter এখন গণনা করা stock মান দেখে; তাই পরীক্ষার পণ্যগুলোর জন্য ক্রয় ledger তৈরি করা হয়েছে।

## ৪. ক্রয় ফেরত পরীক্ষার পরিবর্তিত প্রত্যাশা

ফাইল: `tests/Feature/PurchaseReturnTest.php`

```php
// ক্রয় ledger শূন্য হলে সূত্র অনুযায়ী রিপোর্টের stock-ও শূন্য হয়, যদিও পণ্যের সংরক্ষিত unit এক।
$this->actingAs($user)
    ->get(route('product.inventory.report'))
    ->assertOk()
    ->assertViewHas('rows', fn ($rows) => $rows->firstWhere('id', $product->id)['purchased_quantity'] === 0.0
        && $rows->firstWhere('id', $product->id)['purchase_amount'] === 0.0
        && $rows->firstWhere('id', $product->id)['stock'] === 0.0);
```

- ledger-এ net purchase quantity শূন্য হলে সূত্রের stock-ও শূন্য হবে।
- এটি আগের সংরক্ষিত `unit` মানের পরিবর্তে ব্যবহারকারীর চাওয়া সূত্র অনুসরণ করে।

## ৫. মডেল

- কোনো মডেল কোড পরিবর্তন করা হয়নি।
- কারণ এই হিসাবটি শুধু ইনভেন্টরি রিপোর্টের জন্য; পণ্যের অন্যত্র ব্যবহৃত মজুত আচরণ অপরিবর্তিত রাখা হয়েছে।

## ৬. যাচাইয়ের ফল

- controller ও test ফাইলের PHP syntax যাচাই সফল হয়েছে।
- database ছাড়াই চালানো report route পরীক্ষাটি সফল হয়েছে।
- ডেটাবেস-নির্ভর পরীক্ষাগুলো চালাতে বর্তমান PHP পরিবেশে `pdo_sqlite` অনুপস্থিত।
- formatter পরীক্ষায় controller এবং report test ফাইলে formatting পরিবর্তনের পরামর্শ এসেছে।
