<?php

namespace Tests\Feature;

use App\Http\Controllers\ProductInventoryReportController;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductSubcategory;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\Supplierledger;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProductInventoryReportTest extends TestCase
{
    public function test_report_route_is_registered(): void
    {
        $route = Route::getRoutes()->getByName('product.inventory.report');

        $this->assertNotNull($route);
        $this->assertSame('reports/product-inventory', $route->uri());
        $this->assertSame(
            ProductInventoryReportController::class.'@index',
            $route->getActionName()
        );
    }

    public function test_report_calculates_purchase_totals_stock_expiry_and_suppliers(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required for the report data test.');
        }

        $this->createReportSchema();

        $supplierOne = Supplier::create([
            'name' => 'Supplier One',
            'phone' => '01700000001',
        ]);
        $supplierTwo = Supplier::create([
            'name' => 'Supplier Two',
            'phone' => '01700000002',
        ]);
        $product = Product::create([
            'productName' => 'Rice',
            'unit' => '7',
            'expiry_date' => today()->addDays(5)->toDateString(),
            'supplier_id' => $supplierOne->id,
            'purchase_price' => '15.00',
        ]);
        Product::create([
            'productName' => 'Expired Product',
            'unit' => '2',
            'expiry_date' => today()->subDay()->toDateString(),
        ]);

        Supplierledger::create([
            'supplier_id' => $supplierOne->id,
            'product_id' => (string) $product->id,
            'quantity' => '3',
            'total' => '60.00',
        ]);
        Supplierledger::create([
            'supplier_id' => $supplierTwo->id,
            'product_id' => (string) $product->id,
            'quantity' => '2',
            'total' => '40.00',
        ]);
        $returnedSaleItem = SaleItem::create([
            'product_id' => $product->id,
            'product_name' => 'Rice',
            'quantity' => 3,
            'purchase_price' => '10.00',
            'unit_price' => '20.00',
            'line_total' => '60.00',
        ]);
        \Illuminate\Support\Facades\DB::table('product_returns')->insert([
            'sale_invoice_id' => 1,
            'sale_item_id' => $returnedSaleItem->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'return_date' => today()->toDateString(),
            'return_amount' => '33.00',
            'refund_amount' => '0.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        SaleItem::create([
            'product_id' => $product->id,
            'product_name' => 'Rice',
            'quantity' => 2,
            'purchase_price' => null,
            'unit_price' => '25.00',
            'line_total' => '50.00',
        ]);

        $view = app(ProductInventoryReportController::class)->index(Request::create('/reports/product-inventory', 'GET'));
        $data = $view->getData();
        $row = $data['rows']->firstWhere('name', 'Rice');

        $this->assertSame('backend.reports.productinventory', $view->name());
        $this->assertSame($product->id, $row['id']);
        $this->assertEquals(5, $row['purchased_quantity']);
        $this->assertEquals(100, $row['purchase_amount']);
        // ক্রয়কৃত ৫ থেকে ফেরত বাদে বিক্রিত ৪ বাদ দিলে মজুত ১ হয়।
        $this->assertEquals(1, $row['stock']);
        $this->assertEquals(12.5, $row['purchase_price']);
        $this->assertEquals(22.5, $row['avg_selling_price']);
        $this->assertEquals(4, $row['quantity_sold']);
        $this->assertEquals(90, $row['revenue']);
        $this->assertEquals(50, $row['total_cost']);
        $this->assertEquals(40, $row['profit']);
        $this->assertSame('expiring', $row['expiry_status']);
        $this->assertCount(2, $row['suppliers']);
        $this->assertSame('01700000001', $row['suppliers'][0]['phone']);
        $this->assertEquals(2, $data['total_products']);
        $this->assertEquals(5, $data['total_purchased_quantity']);
        $this->assertSame(1, $data['unique_products_purchased']);
        $this->assertEquals(100, $data['total_purchase_amount']);
        $this->assertEquals(1, $data['total_stock']);
        $this->assertSame(1, $data['total_expired_products']);
    }

    public function test_report_filters_products_by_category_and_stock_status(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required for the report filter test.');
        }

        $this->createReportSchema();

        $category = ProductCategory::create(['category_name' => 'Food']);
        $otherCategory = ProductCategory::create(['category_name' => 'Drinks']);
        $supplier = Supplier::create(['name' => 'Inventory Supplier']);
        $lowStockProduct = Product::create([
            'productName' => 'Low stock food',
            'product_categorie_id' => $category->id,
            'unit' => '5',
        ]);
        $regularStockProduct = Product::create([
            'productName' => 'Regular stock food',
            'product_categorie_id' => $category->id,
            'unit' => '15',
        ]);
        $outOfStockProduct = Product::create([
            'productName' => 'Out of stock food',
            'product_categorie_id' => $category->id,
            'unit' => '0',
        ]);
        $drinkProduct = Product::create([
            'productName' => 'Low stock drink',
            'product_categorie_id' => $otherCategory->id,
            'unit' => '3',
        ]);

        // Stock filter-এর fixture-এ ক্রয় ledger যোগ করে গণনার সূত্রের ইনপুট নির্দিষ্ট করা হয়।
        foreach ([
            [$lowStockProduct, '5'],
            [$regularStockProduct, '15'],
            [$drinkProduct, '3'],
        ] as [$product, $quantity]) {
            Supplierledger::create([
                'supplier_id' => $supplier->id,
                'product_id' => (string) $product->id,
                'quantity' => $quantity,
                'total' => '0',
            ]);
        }

        $view = app(ProductInventoryReportController::class)->index(Request::create(
            '/reports/product-inventory',
            'GET',
            ['category_id' => $category->id, 'stock_status' => 'low_stock']
        ));
        $data = $view->getData();

        $this->assertSame([$lowStockProduct->id], $data['rows']->pluck('id')->all());
        $this->assertSame(1, $data['total_products']);
        $this->assertEquals(5, $data['total_stock']);
        $this->assertSame((string) $category->id, (string) $data['filters']['category_id']);
        $this->assertCount(2, $data['categories']);

        $inStockView = app(ProductInventoryReportController::class)->index(Request::create(
            '/reports/product-inventory',
            'GET',
            ['stock_status' => 'in_stock']
        ));
        $this->assertCount(3, $inStockView->getData()['rows']);

        $outOfStockView = app(ProductInventoryReportController::class)->index(Request::create(
            '/reports/product-inventory',
            'GET',
            ['stock_status' => 'out_of_stock']
        ));
        $this->assertSame([$outOfStockProduct->id], $outOfStockView->getData()['rows']->pluck('id')->all());
    }

    public function test_report_filters_products_by_subcategory(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The pdo_sqlite extension is required for the subcategory report filter test.');
        }

        $this->createReportSchema();

        $category = ProductCategory::create(['category_name' => 'Food']);
        $rice = ProductSubcategory::create(['category_id' => $category->id, 'name' => 'Rice']);
        $flour = ProductSubcategory::create(['category_id' => $category->id, 'name' => 'Flour']);
        $riceProduct = Product::create([
            'productName' => 'Basmati Rice',
            'product_categorie_id' => $category->id,
            'subcategory_id' => $rice->id,
            'unit' => '4',
        ]);
        Product::create([
            'productName' => 'Wheat Flour',
            'product_categorie_id' => $category->id,
            'subcategory_id' => $flour->id,
            'unit' => '6',
        ]);

        $view = app(ProductInventoryReportController::class)->index(Request::create(
            '/reports/product-inventory',
            'GET',
            ['subcategory_id' => $rice->id]
        ));

        $this->assertSame([$riceProduct->id], $view->getData()['rows']->pluck('id')->all());
        $this->assertSame((string) $rice->id, (string) $view->getData()['filters']['subcategory_id']);
        $this->assertCount(2, $view->getData()['subcategories']);
    }

    private function createReportSchema(): void
    {
        Schema::create('product_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('category_name');
            $table->timestamps();
        });

        Schema::create('product_subcategories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('category_id');
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->string('productName');
            $table->unsignedBigInteger('product_categorie_id')->nullable();
            $table->unsignedBigInteger('subcategory_id')->nullable();
            $table->string('unit');
            $table->date('expiry_date')->nullable();
            $table->foreignId('supplier_id')->nullable();
            $table->decimal('purchase_price', 10, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('supplierledgers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id');
            $table->string('product_id')->nullable();
            $table->string('quantity')->nullable();
            $table->string('total')->nullable();
            $table->timestamps();
        });

        Schema::create('sale_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_invoice_id')->nullable();
            $table->foreignId('product_id')->nullable();
            $table->string('product_name');
            $table->decimal('quantity', 15, 2);
            $table->decimal('purchase_price', 15, 2)->nullable();
            $table->decimal('unit_price', 15, 2);
            $table->decimal('line_total', 15, 2);
            $table->timestamps();
        });

        Schema::create('product_returns', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sale_invoice_id');
            $table->unsignedBigInteger('sale_item_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedInteger('quantity');
            $table->date('return_date');
            $table->decimal('return_amount', 15, 2)->default(0);
            $table->decimal('refund_amount', 15, 2)->default(0);
            $table->timestamps();
        });
    }
}