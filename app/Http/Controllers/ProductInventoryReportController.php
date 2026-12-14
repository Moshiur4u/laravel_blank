<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductSubcategory;
use App\Models\SaleItem;
use App\Models\Supplierledger;
use App\Support\ExcelCsvExport;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductInventoryReportController extends Controller
{
    /**
     * নির্বাচিত category ও stock status অনুযায়ী inventory report দেখায়।
     */
    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request); // URL-এর category ও stock filter যাচাই করে।
        $rows = $this->filteredRows($filters); // নির্বাচিত filter অনুযায়ী report row বেছে নেয়।
        $categories = ProductCategory::query() // dropdown-এর category তালিকা তৈরি করে।
            ->orderBy('category_name') // category-গুলো নাম অনুযায়ী সাজায়।
            ->get(['id', 'category_name']); // শুধু dropdown-এর দরকারি field নেয়।
        $subcategories = ProductSubcategory::query()
            ->with('category:id,category_name')
            ->orderBy('name')
            ->get(['id', 'category_id', 'name']);

        return view('backend.reports.productinventory', [
            'rows' => $rows,
            'categories' => $categories, // Blade form-এ category option পাঠায়।
            'subcategories' => $subcategories,
            'filters' => $filters, // নির্বাচিত filter Blade-এ ফেরত পাঠায়।
            'total_products' => $rows->count(),
            'total_purchased_quantity' => $rows->sum('purchased_quantity'),
            // যেসব product-এর মোট ক্রয়কৃত quantity শূন্যের বেশি, সেগুলো একবার করে গণনা করা হয়।
            'unique_products_purchased' => $rows
                ->filter(static fn (array $row): bool => $row['purchased_quantity'] > 0)
                ->count(),
            'total_purchase_amount' => $rows->sum('purchase_amount'),
            'total_stock' => $rows->sum('stock'),
            'total_expired_products' => $rows->where('expiry_status', 'expired')->count(),
        ]);
    }

    /**
     * নির্বাচিত category ও stock status অনুযায়ী inventory export করে।
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request); // export request-এর filter একইভাবে যাচাই করে।
        $rows = $this->filteredRows($filters); // export-এও report-এর নির্বাচিত filter প্রয়োগ করে।
        $totalProducts = $rows->count();
        $totalPurchasedQuantity = $rows->sum('purchased_quantity');
        $totalPurchaseAmount = $rows->sum('purchase_amount');
        $totalStock = $rows->sum('stock');
        $totalExpiredProducts = $rows->where('expiry_status', 'expired')->count();

        return ExcelCsvExport::download('product-inventory-report-'.now()->format('Ymd-His').'.csv', function (callable $writeRow) use (
            $rows,
            $totalProducts,
            $totalPurchasedQuantity,
            $totalPurchaseAmount,
            $totalStock,
            $totalExpiredProducts
        ): void {
            $writeRow(['Product Inventory Report']);
            $writeRow(['Total Products', $totalProducts]);
            $writeRow(['Total Purchased Quantity', number_format((float) $totalPurchasedQuantity, 2, '.', '')]);
            $writeRow(['Total Purchase Amount', number_format((float) $totalPurchaseAmount, 2, '.', '')]);
            $writeRow(['Current Stock', number_format((float) $totalStock, 2, '.', '')]);
            $writeRow(['Expired Products', $totalExpiredProducts]);
            $writeRow([]);
            $writeRow([
                'Product ID',
                'Product',
                'Purchase Price',
                'Avg Selling Price',
                'Quantity Sold / Unit',
                'Total Sales',
                'Total Cost',
                'Profit',
                'Purchased Quantity / Unit',
                'Purchase Amount',
                'Current Stock / Unit',
                'Expiry Date',
                'Expiry Status',
                'Supplier',
                'Phone Number',
            ]);

            foreach ($rows as $row) {
                $writeRow([
                    'SKU: #PRD-'.str_pad((string) $row['id'], 5, '0', STR_PAD_LEFT),
                    $row['name'],
                    $row['unit_label'],
                    number_format((float) $row['purchase_price'], 2, '.', ''),
                    number_format((float) $row['avg_selling_price'], 2, '.', ''),
                    number_format((float) $row['quantity_sold'], 2, '.', '').' '.$row['unit_label'],
                    number_format((float) $row['revenue'], 2, '.', ''),
                    number_format((float) $row['total_cost'], 2, '.', ''),
                    number_format((float) $row['profit'], 2, '.', ''),
                    number_format((float) $row['purchased_quantity'], 2, '.', '').' '.$row['unit_label'],
                    number_format((float) $row['purchase_amount'], 2, '.', ''),
                    number_format((float) $row['stock'], 2, '.', '').' '.$row['unit_label'],
                    $row['expiry_date']?->format('Y-m-d'),
                    match ($row['expiry_status']) {
                        'expired' => 'Expired',
                        'expiring' => 'Expiring Soon',
                        default => $row['expiry_date'] ? 'Valid' : 'No expiry date',
                    },
                    $row['suppliers']->pluck('name')->implode(', '),
                    $row['suppliers']->pluck('phone')->filter()->implode(', '),
                ]);
            }
        });
    }

    /**
     * Inventory report-এর অনুমোদিত category ও stock filter যাচাই করে।
     */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:product_categories,id'], // থাকা category ID-ই গ্রহণ করে।
            'subcategory_id' => ['nullable', 'integer', 'exists:product_subcategories,id'],
            'stock_status' => ['nullable', 'in:in_stock,low_stock,out_of_stock'], // নির্দিষ্ট stock status-ই গ্রহণ করে।
        ]);
    }

    /**
     * Category ও stock status অনুযায়ী product row বেছে নেয়।
     */
    private function filteredRows(array $filters): Collection
    {
        return $this->reportRows()
            ->filter(static function (array $row) use ($filters): bool {
                if (
                    isset($filters['category_id'])
                    && (int) $row['category_id'] !== (int) $filters['category_id']
                ) {
                    return false; // অন্য category-র product বাদ দেয়।
                }

                if (
                    isset($filters['subcategory_id'])
                    && (int) $row['subcategory_id'] !== (int) $filters['subcategory_id']
                ) {
                    return false;
                }

                $stock = $row['stock']; // বর্তমান stock quantity নেয়।

                return match ($filters['stock_status'] ?? null) {
                    'in_stock' => $stock > 0, // একের বেশি stock থাকা product রাখে।
                    'low_stock' => $stock > 0 && $stock <= 10, // ১ থেকে ১০ stock থাকা product রাখে।
                    'out_of_stock' => $stock <= 0, // শূন্য বা ঋণাত্মক stock থাকা product রাখে।
                    default => true, // filter না থাকলে সব product রাখে।
                };
            })
            ->values(); // filter-এর পর table row numbering ধারাবাহিক রাখে।
    }

    /**
     * Builds the inventory rows shared by the report page and its export.
     */
    private function reportRows(): Collection
    {
        // Product ও ledger-এর supplier একবারে load করে প্রতিটি row-তে আলাদা query এড়ানো হয়।
        $products = Product::query()
            ->with(['supplier', 'purchaseLedgers.supplier'])
            ->orderBy('productName')
            ->get();
        $salesByProduct = collect();

        if ($products->isNotEmpty()) {
            $returnTotalsByItem = \Illuminate\Support\Facades\DB::table('product_returns')
                ->select('sale_item_id')
                ->selectRaw('SUM(quantity) as returned_quantity')
                ->groupBy('sale_item_id');
            $netQuantity = 'CASE WHEN sale_items.quantity > COALESCE(report_item_returns.returned_quantity, 0) THEN sale_items.quantity - COALESCE(report_item_returns.returned_quantity, 0) ELSE 0 END';
            $netRevenue = "CASE WHEN sale_items.quantity > 0 THEN sale_items.line_total * ({$netQuantity}) / sale_items.quantity ELSE 0 END";
            $unitCost = 'COALESCE(sale_items.purchase_price, products.purchase_price, 0)';

            // Return বাদ দিয়ে বিক্রির সময়কার ক্রয়মূল্যে net quantity ও profit হিসাব করা হয়।
            $salesByProduct = SaleItem::query()
                ->leftJoin('products', 'sale_items.product_id', '=', 'products.id')
                ->leftJoinSub($returnTotalsByItem, 'report_item_returns', 'report_item_returns.sale_item_id', '=', 'sale_items.id')
                ->whereIn('sale_items.product_id', $products->pluck('id'))
                ->select('sale_items.product_id')
                ->selectRaw("CASE WHEN SUM({$netQuantity}) > 0 THEN SUM(({$netQuantity}) * {$unitCost}) / SUM({$netQuantity}) ELSE 0 END as purchase_price")
                ->selectRaw("CASE WHEN SUM({$netQuantity}) > 0 THEN SUM({$netRevenue}) / SUM({$netQuantity}) ELSE 0 END as avg_selling_price")
                ->selectRaw("SUM({$netQuantity}) as quantity_sold")
                ->selectRaw("SUM({$netRevenue}) as revenue")
                ->selectRaw("SUM(({$netQuantity}) * {$unitCost}) as total_cost")
                ->selectRaw("SUM(({$netRevenue}) - (({$netQuantity}) * {$unitCost})) as profit")
                ->groupBy('sale_items.product_id')
                ->get()
                ->keyBy('product_id');
        }

        $rows = $products->map(static function (Product $product) use ($salesByProduct): array {
            $purchaseLedgers = $product->purchaseLedgers;
            $sales = $salesByProduct->get($product->id);
            $suppliers = $purchaseLedgers
                ->map(static fn (Supplierledger $ledger) => $ledger->supplier)
                ->filter()
                ->unique('id')
                ->values();

            // Ledger না থাকা পুরোনো product-এর supplier-ও রিপোর্টে দেখানো হয়।
            if ($suppliers->isEmpty() && $product->supplier) {
                $suppliers = collect([$product->supplier]);
            }

            $purchasedQuantity = (float) $purchaseLedgers->sum(
                static fn (Supplierledger $ledger): float => (float) $ledger->quantity
            );
            $quantitySold = (float) ($sales?->quantity_sold ?? 0);

            return [
                'id' => $product->id,
                'category_id' => $product->product_categorie_id, // category filter-এর জন্য category ID রাখে।
                'subcategory_id' => $product->subcategory_id,
                // Unit-কে আলাদা কলামে দেখানো হয়, তাই Product নামের সঙ্গে জোড়া হয় না।
                'name' => $product->productName,
                'unit_label' => $product->quantity_size ?: ($product->stock_unit ?: 'Unit'),
                'purchased_quantity' => $purchasedQuantity, // ক্রয় ledger-এর মোট quantity report-এ পাঠায়।
                'purchase_amount' => $purchaseLedgers->sum(
                    static fn (Supplierledger $ledger): float => (float) $ledger->total
                ),
                // ব্যবহারকারীর নির্ধারিত নিয়মে ক্রয় থেকে বিক্রির net quantity বাদ দিয়ে stock হিসাব করে।
                'stock' => $purchasedQuantity - $quantitySold,
                'purchase_price' => (float) ($sales?->purchase_price ?? 0),
                'avg_selling_price' => (float) ($sales?->avg_selling_price ?? 0),
                'quantity_sold' => $quantitySold, // ফেরত বাদ দেওয়া net sold quantity report-এ পাঠায়।
                'revenue' => (float) ($sales?->revenue ?? 0),
                'total_cost' => (float) ($sales?->total_cost ?? 0),
                'profit' => (float) ($sales?->profit ?? 0),
                'expiry_date' => $product->expiry_date,
                'expiry_status' => $product->isExpired()
                    ? 'expired'
                    : ($product->isExpiringSoon() ? 'expiring' : 'valid'),
                'suppliers' => $suppliers
                    ->map(static fn ($supplier): array => [
                        'name' => $supplier->name,
                        'phone' => $supplier->phone,
                    ])
                    ->values(),
            ];
        });

        return $rows;
    }
}