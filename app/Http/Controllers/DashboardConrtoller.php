<?php

namespace App\Http\Controllers;

use App\Models\EmployeePaymentVoucher;
use App\Models\CustomerLedger;
use App\Models\Product;
use App\Models\ProductReturn;
use App\Models\SaleInvoice;
use App\Models\Supplierledger;
use App\Models\VoucherEntry;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardConrtoller extends Controller
{
    public function dashboard()
    {
        return $this->dashboardbody();
    }

    /**
     * তারিখভিত্তিক ব্যবসার সারাংশ এবং সর্বোচ্চ বিক্রি হওয়া তালিকা dashboard view-তে পাঠায়।
     */
    public function dashboardbody()
    {
        // Dashboard KPI ও chart-এর জন্য আজ, চলতি সপ্তাহ, মাস এবং বছরের date range তৈরি হয়।
        $today = Carbon::today();
        $periods = [
            'daily' => [$today->copy(), $today->copy()->addDay()],
            'weekly' => [
                $today->copy()->startOfWeek(Carbon::MONDAY),
                $today->copy()->startOfWeek(Carbon::MONDAY)->addWeek(),
            ],
            'monthly' => [$today->copy()->startOfMonth(), $today->copy()->startOfMonth()->addMonth()],
            'yearly' => [$today->copy()->startOfYear(), $today->copy()->startOfYear()->addYear()],
        ];

        $metrics = [];
        // products.unit-এ থাকা সব পণ্যের বর্তমান মজুদ একবার যোগ করে dashboard card-এ পাঠানো হয়।
        $totalProductStock = (int) Product::query()->sum('unit');

        // ড্যাশবোর্ড কার্ডের জন্য daily, weekly, monthly ও yearly KPI এবং লাভ হিসাব করা হয়।
        foreach (['daily', 'weekly', 'monthly', 'yearly'] as $period) {
            [$start, $end] = $periods[$period];

            // Customer ledger-এর invoice-linked sale invoice totals-এ আছে; শুধু standalone ledger sale আলাদা যোগ হয়।
            $invoiceTotals = SaleInvoice::query()
                ->where('invoice_date', '>=', $start)
                ->where('invoice_date', '<', $end);

            $invoiceRevenue = array_sum($this->invoiceRevenueTotals($start, $end));
            $customerSales = DB::table('customer_ledgers')
                ->where('entry_type', 'sale')
                ->where('sale_date', '>=', $start->toDateString())
                ->where('sale_date', '<', $end->toDateString());
            $customerRevenue = (clone $customerSales)
                ->whereNull('sale_invoice_id')
                ->sum('total_amount');
            $customerDue = (clone $customerSales)->sum('due_amount');
            $invoiceDue = (clone $invoiceTotals)
                ->whereNotIn('id', DB::table('customer_ledgers')
                    ->select('sale_invoice_id')
                    ->where('entry_type', 'sale')
                    ->whereNotNull('sale_invoice_id'))
                ->sum('due_amount');

            $creditVoucherTotals = VoucherEntry::query()
                ->where('voucher_date', '>=', $start->toDateString())
                ->where('voucher_date', '<', $end->toDateString())
                ->where('voucher_type', 'credit');
            $nonCustomerCreditTotal = (clone $creditVoucherTotals)
                ->where(function ($query) {
                    $query->whereNull('voucherable_type')
                        ->orWhere('voucherable_type', '!=', CustomerLedger::class);
                })
                ->where(function ($query) {
                    $query->whereNull('description')
                        ->orWhere('description', 'not like', 'Payment received from customer %');
                })
                ->sum('amount');
            $revenue = (float) $invoiceRevenue + (float) $customerRevenue + (float) $nonCustomerCreditTotal;
            $due = $invoiceDue + $customerDue;

            // supplier ledger-এর total-কে entry creation date অনুযায়ী ঐ সময়ের purchase order ধরা হয়।
            $purchaseTotal = Supplierledger::query()
                ->where('created_at', '>=', $start)
                ->where('created_at', '<', $end)
                ->sum('total');

            // Employee voucher payment date এবং general voucher voucher date অনুযায়ী খরচ/আয় ধরা হয়।
            $employeeVoucherTotal = EmployeePaymentVoucher::query()
                ->where('payment_date', '>=', $start->toDateString())
                ->where('payment_date', '<', $end->toDateString())
                ->sum('amount');
            $debitVoucherTotal = VoucherEntry::query()
                ->where('voucher_date', '>=', $start->toDateString())
                ->where('voucher_date', '<', $end->toDateString())
                ->where('voucher_type', 'debit')
                ->sum('amount');
            $nonSupplierDebitTotal = VoucherEntry::query()
                ->where('voucher_date', '>=', $start->toDateString())
                ->where('voucher_date', '<', $end->toDateString())
                ->where('voucher_type', 'debit')
                ->where(function ($query) {
                    $query->whereNull('voucherable_type')
                        ->orWhereNotIn('voucherable_type', [Supplierledger::class, ProductReturn::class]);
                })
                ->where(function ($query) {
                    $query->whereNull('expense_income_type')
                        ->orWhere('expense_income_type', 'not like', 'Supplier Payment (%');
                })
                ->sum('amount');
            $expenses = (float) $employeeVoucherTotal + (float) $debitVoucherTotal;
            // পুরোনো return debit থাকলেও return_amount net revenue-তে বাদ গেছে, তাই profit-এ আবার বাদ নয়।
            $purchaseCosts = (float) $purchaseTotal + (float) $nonSupplierDebitTotal + (float) $employeeVoucherTotal;
            $profit = round(
                (float) $revenue - $purchaseCosts,
                2
            );

            $metrics[$period] = [
                'revenue' => (float) $revenue,
                'due' => (float) $due,
                'purchase' => (float) $purchaseTotal,
                'expenses' => round($expenses, 2),
                'profit' => $profit,
            ];
        }

        $yearStart = $periods['yearly'][0];
        $yearEnd = $periods['yearly'][1];
        $chartStart = $periods['weekly'][0]->lt($yearStart)
            ? $periods['weekly'][0]
            : $yearStart;
        $customerRevenueTotals = DB::table('customer_ledgers')
            ->where('entry_type', 'sale')
            ->whereNull('sale_invoice_id')
            ->where('sale_date', '>=', $chartStart->toDateString())
            ->where('sale_date', '<', $yearEnd->toDateString())
            ->selectRaw('DATE(sale_date) as date_key')
            ->selectRaw('SUM(total_amount) as total')
            ->groupByRaw('DATE(sale_date)')
            ->pluck('total', 'date_key')
            ->map(fn ($total) => (float) $total)
            ->all();
        $dailyTotals = [
            'invoice_revenue' => $this->invoiceRevenueTotals($chartStart, $yearEnd),
            'customer_revenue' => $customerRevenueTotals,
            'purchase' => $this->dailyTotals('supplierledgers', 'created_at', 'total', $chartStart, $yearEnd),
            'employee_vouchers' => $this->dailyTotals('employee_payment_vouchers', 'payment_date', 'amount', $chartStart, $yearEnd),
            'non_supplier_debit_vouchers' => $this->dailyTotals('voucher_entries', 'voucher_date', 'amount', $chartStart, $yearEnd, 'debit', null, null, [Supplierledger::class, ProductReturn::class], 'Supplier Payment (%'),
            'non_customer_credit_vouchers' => $this->dailyTotals('voucher_entries', 'voucher_date', 'amount', $chartStart, $yearEnd, 'credit', null, null, CustomerLedger::class, 'Payment received from customer %'),
        ];

        $profitChart = [];
        foreach ($periods as $period => [$start, $end]) {
            $isYearly = $period === 'yearly';
            $buckets = [];
            $bucketDate = $start->copy();
            $sumForBucket = static function (array $totals, string $bucketKey) use ($isYearly): float {
                if (! $isYearly) {
                    return (float) ($totals[$bucketKey] ?? 0);
                }

                $sum = 0.0;
                foreach ($totals as $date => $amount) {
                    if (str_starts_with($date, $bucketKey)) {
                        $sum += (float) $amount;
                    }
                }

                return $sum;
            };

            while ($bucketDate < $end) {
                $buckets[] = [
                    'date' => $bucketDate->copy(),
                    'key' => $isYearly ? $bucketDate->format('Y-m') : $bucketDate->toDateString(),
                ];
                $bucketDate = $isYearly ? $bucketDate->addMonth() : $bucketDate->addDay();
            }

            $labels = [];
            $revenueValues = [];
            $profitValues = [];
            foreach ($buckets as $bucket) {
                $bucketDate = $bucket['date'];
                $bucketKey = $bucket['key'];
                $labels[] = $isYearly ? $bucketDate->format('M Y') : $bucketDate->format('d M');

                $revenue = $sumForBucket($dailyTotals['invoice_revenue'], $bucketKey)
                    + $sumForBucket($dailyTotals['customer_revenue'], $bucketKey)
                    + $sumForBucket($dailyTotals['non_customer_credit_vouchers'], $bucketKey);
                $purchase = $sumForBucket($dailyTotals['purchase'], $bucketKey);
                $employeeVouchers = $sumForBucket($dailyTotals['employee_vouchers'], $bucketKey);
                $nonSupplierDebitVouchers = $sumForBucket($dailyTotals['non_supplier_debit_vouchers'], $bucketKey);
                $nonCustomerCreditVouchers = $sumForBucket($dailyTotals['non_customer_credit_vouchers'], $bucketKey);

                $revenueValues[] = round($revenue, 2);
                $profitValues[] = round($revenue - $purchase - $employeeVouchers - $nonSupplierDebitVouchers, 2);
            }

            $profitChart[$period] = [
                'labels' => $labels,
                'revenue' => $revenueValues,
                'profit' => $profitValues,
            ];
        }

        // ফেরত quantity বাদ দিয়ে net বিক্রি, আয় ও snapshot ক্রয়মূল্যের ভিত্তিতে profit নির্ণয় করা হয়।
        $returnedQuantities = DB::table('product_returns')
            ->select('sale_item_id')
            ->selectRaw('SUM(quantity) as returned_quantity')
            ->groupBy('sale_item_id');
        $netQuantity = 'CASE WHEN sale_items.quantity > COALESCE(dashboard_item_returns.returned_quantity, 0) THEN sale_items.quantity - COALESCE(dashboard_item_returns.returned_quantity, 0) ELSE 0 END';
        $netSalesAmount = "CASE WHEN sale_items.quantity > 0 THEN sale_items.line_total * ({$netQuantity}) / sale_items.quantity ELSE 0 END";
        $unitCost = 'COALESCE(sale_items.purchase_price, products.purchase_price, 0)';
        $topProducts = DB::table('sale_items')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoinSub($returnedQuantities, 'dashboard_item_returns', 'dashboard_item_returns.sale_item_id', '=', 'sale_items.id')
            ->select('sale_items.product_id', 'sale_items.product_name', 'products.quantity_size', 'products.img_url')
            ->selectRaw("SUM({$netQuantity}) as quantity_sold")
            ->selectRaw("SUM({$netSalesAmount}) as sales_amount")
            ->selectRaw("SUM(({$netSalesAmount}) - (({$netQuantity}) * {$unitCost})) as profit")
            ->groupBy('sale_items.product_id', 'sale_items.product_name', 'products.quantity_size', 'products.img_url')
            ->orderByDesc('quantity_sold')
            ->limit(5)
            ->get();

        // employee-কে মোট বিক্রি (আগের বকেয়া বাদে) দিয়ে rank করা হয়; নাম না থাকলে Unknown দেখানো হয়।
        $topEmployees = DB::table('sale_invoices')
            ->leftJoin('users', 'users.id', '=', 'sale_invoices.user_id')
            ->select('sale_invoices.user_id')
            ->selectRaw("COALESCE(users.name, 'Unknown') as employee_name")
            ->selectRaw('COUNT(sale_invoices.id) as invoice_count')
            ->selectRaw('SUM(sale_invoices.total_amount - sale_invoices.previous_due) as sales_amount')
            ->groupBy('sale_invoices.user_id', 'users.name')
            ->orderByDesc('sales_amount')
            ->limit(5)
            ->get();

        return view('dashboard.dashboard-body', compact(
            'metrics',
            'profitChart',
            'topProducts',
            'topEmployees',
            'totalProductStock'
        ));
    }

    /**
     * ইনভয়েসের তারিখ অনুযায়ী আয় থেকে পণ্য ফেরতের অঙ্ক বাদ দিয়ে daily total ফেরায়।
     */
    private function invoiceRevenueTotals(Carbon $start, Carbon $end): array
    {
        $returnTotalsByInvoice = DB::table('product_returns')
            ->select('sale_invoice_id')
            ->selectRaw('SUM(return_amount) as returned_amount')
            ->groupBy('sale_invoice_id');

        return DB::table('sale_invoices')
            ->leftJoinSub($returnTotalsByInvoice, 'dashboard_returns', 'dashboard_returns.sale_invoice_id', '=', 'sale_invoices.id')
            ->where('sale_invoices.invoice_date', '>=', $start)
            ->where('sale_invoices.invoice_date', '<', $end)
            ->selectRaw('DATE(sale_invoices.invoice_date) as date_key')
            ->selectRaw('COALESCE(SUM(sale_invoices.subtotal - sale_invoices.discount_amount + sale_invoices.vat_amount + sale_invoices.ait_amount - COALESCE(dashboard_returns.returned_amount, 0)), 0) as total')
            ->groupByRaw('DATE(sale_invoices.invoice_date)')
            ->pluck('total', 'date_key')
            ->map(fn ($total) => (float) $total)
            ->all();
    }

    /**
     * Date-key অনুযায়ী একটি metric aggregate করে chart-এ ব্যবহারের map তৈরি করে।
     */
    private function dailyTotals(
        string $table,
        string $dateColumn,
        string $amountExpression,
        Carbon $start,
        Carbon $end,
        ?string $voucherType = null,
        ?string $filterColumn = null,
        ?string $filterValue = null,
        string|array|null $excludedVoucherableType = null,
        ?string $excludedVoucherHeadPattern = null
    ): array {
        $query = DB::table($table)
            ->where($dateColumn, '>=', $start->toDateString())
            ->where($dateColumn, '<', $end->toDateString());

        if ($voucherType !== null) {
            $query->where('voucher_type', $voucherType);
        }

        if ($filterColumn !== null && $filterValue !== null) {
            $query->where($filterColumn, $filterValue);
        }

        if ($excludedVoucherableType !== null) {
            $excludedVoucherableTypes = (array) $excludedVoucherableType;
            $query->where(function ($query) use ($excludedVoucherableTypes) {
                $query->whereNull('voucherable_type')
                    ->orWhereNotIn('voucherable_type', $excludedVoucherableTypes);
            });
        }

        if ($excludedVoucherHeadPattern !== null) {
            $query->where(function ($query) use ($excludedVoucherHeadPattern) {
                $query->whereNull('expense_income_type')
                    ->orWhere('expense_income_type', 'not like', $excludedVoucherHeadPattern);
            });
        }

        return $query
            ->selectRaw("DATE({$dateColumn}) as date_key")
            ->selectRaw("SUM({$amountExpression}) as total")
            ->groupByRaw("DATE({$dateColumn})")
            ->pluck('total', 'date_key')
            ->map(fn($total) => (float) $total)
            ->all();
    }
}
