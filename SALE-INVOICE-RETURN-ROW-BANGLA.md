# Sale Return-এর পর Sales Invoice-এ শূন্য মান দেখানো

## কী সমস্যা ছিল

কোনো ইনভয়েসের পণ্যের সম্পূর্ণ quantity ফেরত দিলে `remaining_quantity` শূন্য হয়। শূন্য QTY row লুকালে পণ্যের নামও দেখা যেত না। তাই সম্পূর্ণ ফেরত পণ্যের row রাখা হয়, যাতে পণ্য শনাক্ত করা যায়।

## কীভাবে সমাধান হয়েছে

`SaleController::invoice()` পণ্য ফেরতের মোট quantity eager-load করে এবং সব item invoice view-তে পাঠায়। `SaleItem::remaining_quantity` দিয়ে row-এর মান নির্ধারিত হয়।

- **আংশিক ফেরত:** যত quantity অবশিষ্ট আছে, পণ্যটি invoice-এ সেই quantity ও অবশিষ্ট line amount-সহ দেখা যায়। Subtotal-ও অবশিষ্ট line total-এর যোগফল হয়।
- **সম্পূর্ণ ফেরত:** পণ্যের নাম row-তে থাকে; Price `৳0.00`, QTY `0`, Unit `0` এবং Amount `৳0.00` দেখায়। Subtotal-ও `৳0.00` দেখায়; এটি শুধু invoice view-তে প্রদর্শিত মান, database-এর মূল invoice হিসাব পরিবর্তন করে না।
- **সম্পূর্ণ ফেরতের Watermark:** অন্তত একটি item থাকলে এবং সব item-এর অবশিষ্ট quantity শূন্য হলে `isFullyReturned` true হয়। Invoice ও print page জুড়ে হালকা লাল `FULLY RETURNED` watermark দেখা যায়। কোনো পণ্য অবশিষ্ট থাকলে watermark দেখায় না।
- **অন্যান্য ইনভয়েস হিসাব:** subtotal, discount, tax, invoice total ও return-এর আর্থিক হিসাব এই পরিবর্তনে বদলায় না।

## কোড কোথায় আছে

- **Controller — `app/Http/Controllers/SaleController.php`:** `withSum('returns as returned_quantity', 'quantity')` ফেরতের aggregate quantity আনে। সব item ফেরত হয়েছে কি না নির্ণয় করে এবং সব item `isFullyReturned` Blade-এ পাঠায়।
- **Subtotal:** Controller return থাকা invoice-এর `displaySubtotal` অবশিষ্ট line total থেকে হিসাব করে। মূল `sale_invoices.subtotal` বদলায় না, ফলে মূল invoice snapshot ও return calculation অক্ষত থাকে।
- **Model — `app/Models/SaleItem.php`:** `remaining_quantity` accessor হলো `quantity - returned_quantity`; ফলাফল শূন্যের নিচে না নামতে `max(..., 0)` ব্যবহার করে।
- **Blade — `resources/views/backend/Sales/salesInvoice.blade.php`:** সম্পূর্ণ ফেরত item-এর নাম রেখে Price, QTY, Unit, Amount ও Subtotal শূন্য দেখায়। `fully-returned-watermark` overlay ইনভয়েসের পুরো জায়গাজুড়ে থাকে, আর print mode-এ প্রতিটি কাগজের পাতায় watermark বসে।
- **Test — `tests/Feature/ProductReturnTest.php`:** আংশিক ফেরতের পর item row ও watermark-এর অবস্থা, এবং সম্পূর্ণ ফেরতের পর নামসহ row-এর শূন্য মান, Subtotal ও watermark পরীক্ষা করে।

## Migration ও Service কেন বদলানো হয়নি

`product_returns` টেবিলে `sale_item_id` ও `quantity` আগে থেকেই সংরক্ষিত হয়; `SaleItem::returns()` সম্পর্ক সেগুলো ব্যবহার করে। তাই নতুন database column বা migration প্রয়োজন নেই। একইভাবে ফেরতের অর্থ, stock, ledger ও voucher হিসাবের service/controller flow বদলানোর দরকার নেই—এটি শুধু invoice row-তে কী দেখাবে এবং ফেরতের অবস্থা কীভাবে চিহ্নিত হবে সেই নিয়ম। এই পরিবর্তনে আলাদা service-ও যোগ করা হয়নি।

## Return Refund-এর Debit Voucher ও Dashboard Revenue

- Refund amount বকেয়া থেকে সমন্বয়ের পর যা অবশিষ্ট থাকে, তা মূল invoice-এর payment channel অনুযায়ী `ProductReturn`-এর সঙ্গে linked Debit voucher হিসেবে লেখা হয়। Credit receipt voucher gross-ই থাকে।
- Combined Cash Book-এ Cash refund Cash in Hand থেকে, Bank refund Cash at Bank থেকে, MFS refund MFS balance থেকে কমে; একই Debit অন্য channel থেকে দ্বিতীয়বার বাদ পড়ে না।
- Cash Book-এর search filter Voucher No.-এর পাশাপাশি invoice number, reference ও description-ও খোঁজে। তাই invoice number দিয়ে খুঁজলে সংশ্লিষ্ট Return Debit voucher-ও পাওয়া যায়।
- Total Credit gross credit voucher-এর যোগফল; Bank/MFS-এর credit ও debit আলাদা channel summary-তে net হয়।
- Dashboard-এর revenue query invoice-এর subtotal, discount, VAT ও AIT থেকে ঐ invoice-এর মোট product-return amount বাদ দেয়। একই হিসাব revenue chart-এও ব্যবহৃত হয়।
- Net Profit-এ return amount net revenue থেকে একবারই বাদ যায়; ProductReturn Debit cash movement হিসেবে Cash Book-এ থাকে, কিন্তু profit cost-এ আরেকবার বাদ পড়ে না।
- **Test — `tests/Feature/ProductReturnTest.php`:** Cash, Bank ও MFS—প্রতিটি return-এ gross Credit অক্ষত থাকে, সংশ্লিষ্ট Debit Cash Book-এ দেখা যায় এবং Dashboard revenue/profit যাচাই হয়।
- **Cash Book search test:** invoice number দিয়ে filter করলে সংশ্লিষ্ট Product Return Debit row পাওয়া যায়।
- **Controller — `app/Http/Controllers/CombinedVoucherReportController.php`:** `combinedVoucherQuery()` এখন voucher code, reference ও description—তিনটিই search করে। Return Debit-এর description-এ invoice number থাকে বলে invoice number দিয়েও row পাওয়া যায়।
- **Blade — `resources/views/backend/Accounts Entries/combinedVoucherReport.blade.php`:** search field-এর label/placeholder-এ Voucher No. ও Invoice No. দুটোই উল্লেখ আছে।
- **Migration/Model/Service:** এই search পরিবর্তন শুধু report query ও filter UI-তে; নতুন database column বা আলাদা business service প্রয়োজন হয়নি।
- **Success SweetAlert:** Product Return সফলভাবে save হলে controller session flash message পাঠায় এবং `resources/views/backend/ProductReturns/create.blade.php` সেটি SweetAlert popup-এ দেখায়। বার্তায় Cash/Bank/MFS থেকে refund সমন্বয় ও ফেরত পণ্য Inventory-তে যোগ হওয়ার কথা জানানো হয়। Validation বা অন্য error হলে success popup দেখানো হয়।

## পরীক্ষা চালানো

```powershell
php artisan test tests/Feature/ProductReturnTest.php
```
