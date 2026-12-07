<?php

namespace App\Http\Controllers;

use App\Models\EmployeePaymentVoucher;
use App\Models\CustomerLedger;
use App\Models\CustomerLedgerPayment;
use App\Models\ProductReturn;
use App\Models\PurchaseReturn;
use App\Models\SupplierLedgerPayment;
use App\Models\Supplierledger;
use App\Models\SaleInvoice;
use App\Models\User;
use App\Models\VoucherAccount;
use App\Models\VoucherEntry;
use App\Support\ExcelCsvExport;
use App\Support\SaleInvoiceVoidService;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CombinedVoucherReportController extends Controller
{
    /**
     * Employee Payment এবং Debit/Credit voucher এক report-এ দেখায়।
     */
    public function index(Request $request): View|RedirectResponse
    {
        $validator = Validator::make($request->query(), [
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'voucher' => ['nullable', 'string', 'max:100'],
            'created_by' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        /*
         * পুরোনো Daily/Monthly validation reference হিসেবে রাখা হলো:
         * 'period' => ['nullable', 'in:daily,monthly'],
         * 'date' => ['nullable', 'required_if:period,daily', 'date'],
         * 'month' => ['nullable', 'required_if:period,monthly', 'date_format:Y-m'],
         */
        if ($validator->fails()) {
            return redirect()->route('voucher-report.combined')
                ->withErrors($validator)
                ->withInput($request->query());
        }

        $filters = $validator->validated();
        $startDate = $filters['from_date'] ?? today()->toDateString();
        $endDate = $filters['to_date'] ?? $startDate;

        /*
         * পুরোনো Daily/Monthly date calculation reference হিসেবে রাখা হলো:
         * $period = $filters['period'] ?? 'daily';
         * if ($period === 'monthly') {
         *     $selectedMonth = Carbon::createFromFormat('Y-m', $filters['month'] ?? today()->format('Y-m'));
         *     $startDate = $selectedMonth->copy()->startOfMonth()->toDateString();
         *     $endDate = $selectedMonth->copy()->endOfMonth()->toDateString();
         *     $selectedMonth = $selectedMonth->format('Y-m');
         * } else {
         *     $startDate = $filters['date'] ?? today()->toDateString();
         *     $endDate = $startDate;
         *     $selectedMonth = today()->format('Y-m');
         * }
         */
        $voucherSearch = $filters['voucher'] ?? null;
        $createdBy = isset($filters['created_by']) ? (int) $filters['created_by'] : null;
        $reportQuery = fn () => $this->combinedVoucherQuery($startDate, $endDate, $voucherSearch, $createdBy);

        $totals = $reportQuery()
            ->selectRaw("SUM(CASE WHEN voucher_category = 'employee' THEN 1 ELSE 0 END) as employee_voucher_count")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'debit' THEN 1 ELSE 0 END) as debit_voucher_count")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'credit' AND (payment_method = 'cash' OR payment_method IS NULL) THEN 1 ELSE 0 END) as credit_voucher_count")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'employee' THEN amount ELSE 0 END) as employee_total")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'debit' THEN amount ELSE 0 END) as debit_total")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'debit' AND (payment_method = 'cash' OR payment_method IS NULL OR (payment_method = 'bank' AND voucher_head = 'Bank- Debit')) THEN amount ELSE 0 END) as cash_debit_total")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'debit' AND payment_method = 'bank' AND voucher_head = 'Bank' THEN amount ELSE 0 END) as bank_debit_total")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'credit' AND (payment_method = 'cash' OR payment_method IS NULL) THEN amount ELSE 0 END) as credit_total")
            ->first();

        $employeeTotal = (float) $totals->employee_total;
        $debitTotal = (float) $totals->debit_total;
        // Bank- Debit-কে Cash in Hand-এর automatic credit ধরে একই amount Cash in Hand থেকে বাদ পড়ে।
        $cashDebitTotal = (float) $totals->cash_debit_total;
        // Head Bank-এর Debit ব্যাংক থেকে হাতে আসা টাকা, তাই Cash in Hand-এ যোগ হবে।
        $bankDebitTotal = (float) $totals->bank_debit_total;
        $creditTotal = (float) $totals->credit_total;
        // credit যোগ হয়, debit বাদ যায়; count-এ উভয় ধরনের voucher থাকে।
        $bankMfsQuery = fn () => $reportQuery()
            ->whereIn('voucher_category', ['debit', 'credit'])
            ->whereNotNull('payment_method')
            ->where('payment_method', '!=', 'cash');
        $bankMfsTotals = $bankMfsQuery()
            ->selectRaw('COUNT(*) as voucher_count')
            ->selectRaw("SUM(CASE WHEN payment_method = 'bank' THEN 1 ELSE 0 END) as bank_voucher_count")
            ->selectRaw("SUM(CASE WHEN payment_method != 'bank' THEN 1 ELSE 0 END) as mfs_voucher_count")
            ->selectRaw("SUM(CASE WHEN payment_method = 'bank' THEN CASE WHEN voucher_category = 'debit' THEN -amount ELSE amount END ELSE 0 END) as cash_at_bank_total")
            ->selectRaw("SUM(CASE WHEN payment_method != 'bank' THEN CASE WHEN voucher_category = 'debit' THEN -amount ELSE amount END ELSE 0 END) as mfs_total")
            ->first();
        $bankMfsVoucherCount = (int) $bankMfsTotals->voucher_count;
        $bankVoucherCount = (int) $bankMfsTotals->bank_voucher_count;
        $mfsVoucherCount = (int) $bankMfsTotals->mfs_voucher_count;
        $cashAtBankTotal = (float) $bankMfsTotals->cash_at_bank_total;
        $mfsTotal = (float) $bankMfsTotals->mfs_total;
        $bankMfsTotal = $cashAtBankTotal + $mfsTotal;
        // Bank head-এর Debit Cash at Bank থেকে কমে এবং একই টাকা Cash in Hand-এ যোগ হয়।
        $cashInHandTotal = $creditTotal - ($employeeTotal + $cashDebitTotal) + $bankDebitTotal;

        $vouchers = $reportQuery()
            ->orderByDesc('report_date')
            ->orderByDesc('voucher_code')
            ->paginate(30)
            ->withQueryString();
        $voucherHeads = collect(['Cash', 'Bank Transaction', 'MFS Transaction'])
            ->merge(VoucherAccount::query()->orderBy('name')->pluck('name'))
            ->filter()
            ->unique()
            ->values();

        $creatorsQuery = User::query()->visibleToCurrentUser(); // combined report-এ বর্তমান user-এর জন্য দৃশ্যমান creator-দের query করে।

        return view('backend.Accounts Entries.combinedVoucherReport', [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'voucherSearch' => $voucherSearch,
            'selectedCreator' => $createdBy,
            'creators' => $creatorsQuery->orderBy('name')->get(['id', 'name']),
            'vouchers' => $vouchers,
            'voucherHeads' => $voucherHeads,
            'employeeVoucherCount' => (int) $totals->employee_voucher_count,
            'debitVoucherCount' => (int) $totals->debit_voucher_count,
            'creditVoucherCount' => (int) $totals->credit_voucher_count,
            'employeeTotal' => $employeeTotal,
            'debitTotal' => $debitTotal,
            'creditTotal' => $creditTotal,
            'bankMfsVoucherCount' => $bankMfsVoucherCount,
            'bankMfsTotal' => $bankMfsTotal,
            'bankVoucherCount' => $bankVoucherCount,
            'mfsVoucherCount' => $mfsVoucherCount,
            'cashAtBankTotal' => $cashAtBankTotal,
            'mfsTotal' => $mfsTotal,
            'cashInHandTotal' => $cashInHandTotal,
            'expenseTypes' => EmployeePaymentVoucher::EXPENSE_TYPES,
            'voucherTypes' => VoucherEntry::TYPES,
        ]);
    }

    /**
     * Combined report row-এর মূল voucher এবং linked ledger payment একই transaction-এ update করে।
     */
    public function update(Request $request, string $category, int $voucherId): RedirectResponse
    {
        if ($category === 'employee') {
            $validated = $request->validate([
                'expense_type' => ['required', 'in:'.implode(',', array_keys(EmployeePaymentVoucher::EXPENSE_TYPES))],
                'payment_date' => ['required', 'date', 'before_or_equal:today'],
                'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
                'reference' => ['nullable', 'string', 'max:100'],
                'notes' => ['required_if:expense_type,other', 'nullable', 'string', 'max:2000'],
            ]);

            DB::transaction(function () use ($validated, $voucherId) {
                $voucher = EmployeePaymentVoucher::query()->lockForUpdate()->findOrFail($voucherId);

                if ($validated['expense_type'] === 'salary') {
                    $employee = User::query()->lockForUpdate()->findOrFail($voucher->employee_id);
                    $salaryInCents = $this->moneyToCents($employee->salary ?? 0);

                    if ($this->moneyToCents($validated['amount']) > $salaryInCents) {
                        throw ValidationException::withMessages([
                            'amount' => $employee->salary
                                ? 'Salary voucher cannot exceed the employee salary of ৳'.number_format((float) $employee->salary, 2).'.'
                                : 'This employee has no salary set. Add the employee salary before saving a salary voucher.',
                        ]);
                    }
                }

                $voucher->update([
                    'expense_type' => $validated['expense_type'],
                    'payment_date' => $validated['payment_date'],
                    'amount' => number_format($this->moneyToCents($validated['amount']) / 100, 2, '.', ''),
                    'reference' => $validated['reference'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);
            });
        } else {
            $validated = $request->validate([
                'voucher_date' => ['required', 'date'],
                'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
                'voucher_type' => ['nullable', 'in:debit,credit'],
                'expense_income_type' => ['nullable', 'string', 'max:100'],
                'reference' => ['nullable', 'string', 'max:100'],
                'description' => ['nullable', 'string', 'max:2000'],
            ]);

            DB::transaction(function () use ($validated, $category, $voucherId, $request) {
                $voucher = VoucherEntry::query()
                    ->where('voucher_type', $category)
                    ->lockForUpdate()
                    ->findOrFail($voucherId);
                if ($voucher->voucherable_type === ProductReturn::class) {
                    throw ValidationException::withMessages([
                        'voucher' => 'Product return refund vouchers can only be changed by processing a product return.',
                    ]);
                }
                if ($voucher->voucherable_type === PurchaseReturn::class) {
                    throw ValidationException::withMessages([
                        'voucher' => 'Purchase return refund vouchers can only be changed by processing a purchase return.',
                    ]);
                }
                $amount = number_format($this->moneyToCents($validated['amount']) / 100, 2, '.', '');
                $originalType = $voucher->voucher_type;
                $newType = $validated['voucher_type'] ?? $originalType;
                $typeChanged = $newType !== $originalType;
                $linkedLedger = in_array($voucher->voucherable_type, [
                    CustomerLedger::class,
                    Supplierledger::class,
                    SaleInvoice::class,
                ], true);
                $oldAmountCents = $this->moneyToCents($voucher->amount);
                $newAmountCents = $this->moneyToCents($amount);

                if (($typeChanged || $voucher->ledger_reversal_data !== null)
                    && $linkedLedger
                    && $newAmountCents !== $oldAmountCents) {
                    throw ValidationException::withMessages([
                        'amount' => 'The amount of a linked voucher must stay unchanged when changing its type or restoring its ledger entry.',
                    ]);
                }

                if ($voucher->ledger_reversal_data !== null) {
                    if ($typeChanged) {
                        $reversalData = $voucher->ledger_reversal_data;
                        if ($newType !== ($reversalData['original_type'] ?? null)) {
                            throw ValidationException::withMessages([
                                'voucher_type' => 'A reversed linked voucher can only be restored to its original type.',
                            ]);
                        }

                        $this->restoreLinkedVoucher($voucher, $reversalData, $validated['voucher_date']);
                        $voucher->ledger_reversal_data = null;
                    }
                } elseif ($typeChanged) {
                    $reversalData = $this->reverseLinkedVoucher($voucher);
                    if ($reversalData !== null) {
                        $voucher->ledger_reversal_data = [
                            ...$reversalData,
                            'original_type' => $originalType,
                        ];
                    }
                } else {
                    if ($voucher->voucherable_type === Supplierledger::class) {
                        $this->updateSupplierPayment($voucher, $validated['voucher_date'], $amount);
                    } elseif ($voucher->voucherable_type === CustomerLedger::class) {
                        // voucher head বদলালে customer receipt history-র payment method-ও মিলিয়ে রাখে।
                        $this->updateCustomerPayment(
                            $voucher,
                            $validated['voucher_date'],
                            $amount,
                            $this->paymentMethodForVoucherHead(
                                $validated['expense_income_type'] ?? $voucher->expense_income_type
                            )
                        );
                    } elseif ($voucher->voucherable_type === SaleInvoice::class) {
                        $this->updateSaleInvoicePayment($voucher, $amount);
                    }
                }

                $voucher->expense_income_type = $validated['expense_income_type'] ?? $voucher->expense_income_type;
                if ($request->has('reference')) {
                    $voucher->reference = $validated['reference'] ?? null;
                }
                if ($request->has('description')) {
                    $voucher->description = $validated['description'] ?? null;
                }

                $voucher->update([
                    'voucher_date' => $validated['voucher_date'],
                    'amount' => $amount,
                    'voucher_type' => $newType,
                    'voucher_code' => $typeChanged && $voucher->voucher_code
                        ? preg_replace('/^(DBV|CRV)-/', $newType === 'debit' ? 'DBV-' : 'CRV-', $voucher->voucher_code)
                        : $voucher->voucher_code,
                    'ledger_reversal_data' => $voucher->ledger_reversal_data,
                ]);
            });
        }

        return redirect()->route('voucher-report.combined', $request->only(['from_date', 'to_date', 'voucher', 'created_by']))
            ->with('success', 'Voucher updated successfully.');
    }

    /**
     * Combined report row মুছে দেওয়ার আগে linked supplier/customer payment ও balance সমন্বয় করে।
     */
    public function destroy(Request $request, string $category, int $voucherId): RedirectResponse
    {
        if ($category === 'employee') {
            DB::transaction(function () use ($voucherId) {
                EmployeePaymentVoucher::query()->lockForUpdate()->findOrFail($voucherId)->delete();
            });
        } else {
            $voucherSource = VoucherEntry::query()
                ->where('voucher_type', $category)
                ->findOrFail($voucherId);
            // একই date/amount-এর initial voucher থাকলেও তার আগে থাকা voucher-টিকে invoice voucher হিসেবে চেনা হয়।
            $isCustomerInstallment = $this->isCustomerInstallmentVoucher($voucherSource);
            $saleInvoiceId = match ($voucherSource->voucherable_type) {
                SaleInvoice::class => $voucherSource->voucherable_id,
                CustomerLedger::class => $isCustomerInstallment
                    ? null
                    : CustomerLedger::query()
                        ->whereKey($voucherSource->voucherable_id)
                        ->value('sale_invoice_id'),
                default => null,
            };

            if ($saleInvoiceId) {
                $voidService = app(SaleInvoiceVoidService::class);
                $invoice = SaleInvoice::query()->findOrFail((int) $saleInvoiceId);
                if (! $voidService->canVoid($invoice)) {
                    return redirect()->route('voucher-report.combined', $request->only(['from_date', 'to_date', 'voucher', 'created_by']))
                        ->with('warning', 'You do not have permission to void this sale invoice, so the voucher was not deleted.');
                }

                $invoiceNo = $voidService->void((int) $saleInvoiceId);

                return redirect()->route('voucher-report.combined', $request->only(['from_date', 'to_date', 'voucher', 'created_by']))
                    ->with('success', "Invoice {$invoiceNo} was voided; its stock and payment entries were reversed.");
            }

            DB::transaction(function () use ($category, $voucherId) {
                $voucher = VoucherEntry::query()
                    ->where('voucher_type', $category)
                    ->lockForUpdate()
                    ->findOrFail($voucherId);
                if ($voucher->voucherable_type === ProductReturn::class) {
                    throw ValidationException::withMessages([
                        'voucher' => 'Product return refund vouchers can only be removed by voiding the related invoice.',
                    ]);
                }
                if ($voucher->voucherable_type === PurchaseReturn::class) {
                    throw ValidationException::withMessages([
                        'voucher' => 'Purchase return refund vouchers can only be removed by voiding the related purchase return.',
                    ]);
                }

                if ($voucher->ledger_reversal_data === null
                    && $voucher->voucherable_type === Supplierledger::class) {
                    $this->deleteSupplierPayment($voucher);
                } elseif ($voucher->ledger_reversal_data === null
                    && $voucher->voucherable_type === CustomerLedger::class) {
                    $this->deleteCustomerPayment($voucher);
                }

                $voucher->delete();
            });
        }

        return redirect()->route('voucher-report.combined', $request->only(['from_date', 'to_date', 'voucher', 'created_by']))
            ->with('success', 'Voucher deleted successfully.');
    }

    /**
     * Downloads every voucher in the selected combined-report period.
     */
    public function export(Request $request): StreamedResponse|RedirectResponse
    {
        $validator = Validator::make($request->query(), [
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'voucher' => ['nullable', 'string', 'max:100'],
            'created_by' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        /*
         * পুরোনো Daily/Monthly validation reference হিসেবে রাখা হলো:
         * 'period' => ['nullable', 'in:daily,monthly'],
         * 'date' => ['nullable', 'required_if:period,daily', 'date'],
         * 'month' => ['nullable', 'required_if:period,monthly', 'date_format:Y-m'],
         */
        if ($validator->fails()) {
            return redirect()->route('voucher-report.combined')
                ->withErrors($validator)
                ->withInput($request->query());
        }

        $filters = $validator->validated();
        $startDate = $filters['from_date'] ?? today()->toDateString();
        $endDate = $filters['to_date'] ?? $startDate;
        $periodLabel = Carbon::parse($startDate)->format('d M Y')
            .' - '
            .Carbon::parse($endDate)->format('d M Y');

        /*
         * পুরোনো Daily/Monthly date calculation reference হিসেবে রাখা হলো:
         * $period = $filters['period'] ?? 'daily';
         * if ($period === 'monthly') {
         *     $selectedMonth = Carbon::createFromFormat('Y-m', $filters['month'] ?? today()->format('Y-m'));
         *     $startDate = $selectedMonth->copy()->startOfMonth()->toDateString();
         *     $endDate = $selectedMonth->copy()->endOfMonth()->toDateString();
         *     $periodLabel = $selectedMonth->format('F Y');
         * } else {
         *     $startDate = $filters['date'] ?? today()->toDateString();
         *     $endDate = $startDate;
         *     $periodLabel = Carbon::parse($startDate)->format('d M Y');
         * }
         */
        $voucherSearch = $filters['voucher'] ?? null;
        $createdBy = isset($filters['created_by']) ? (int) $filters['created_by'] : null;
        $totals = $this->combinedVoucherQuery($startDate, $endDate, $voucherSearch, $createdBy)
            ->selectRaw("SUM(CASE WHEN voucher_category = 'employee' THEN 1 ELSE 0 END) as employee_voucher_count")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'debit' THEN 1 ELSE 0 END) as debit_voucher_count")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'credit' AND (payment_method = 'cash' OR payment_method IS NULL) THEN 1 ELSE 0 END) as credit_voucher_count")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'employee' THEN amount ELSE 0 END) as employee_total")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'debit' THEN amount ELSE 0 END) as debit_total")
            ->selectRaw("SUM(CASE WHEN voucher_category = 'credit' AND (payment_method = 'cash' OR payment_method IS NULL) THEN amount ELSE 0 END) as credit_total")
            ->first();
        $vouchers = $this->combinedVoucherQuery($startDate, $endDate, $voucherSearch, $createdBy)
            ->orderByDesc('report_date')
            ->orderByDesc('voucher_code')
            ->cursor();
        $bankMfsTotals = $this->combinedVoucherQuery($startDate, $endDate, $voucherSearch, $createdBy)
            ->whereIn('voucher_category', ['debit', 'credit'])
            ->whereNotNull('payment_method')
            ->where('payment_method', '!=', 'cash')
            ->selectRaw("SUM(CASE WHEN payment_method = 'bank' THEN CASE WHEN voucher_category = 'debit' THEN -amount ELSE amount END ELSE 0 END) as cash_at_bank_total")
            ->selectRaw("SUM(CASE WHEN payment_method != 'bank' THEN CASE WHEN voucher_category = 'debit' THEN -amount ELSE amount END ELSE 0 END) as mfs_total")
            ->first();
        $bankMfsVouchers = $this->combinedVoucherQuery($startDate, $endDate, $voucherSearch, $createdBy)
            ->whereIn('voucher_category', ['debit', 'credit'])
            ->whereNotNull('payment_method')
            ->where('payment_method', '!=', 'cash')
            ->orderByDesc('report_date')
            ->orderByDesc('voucher_code')
            ->cursor();

        return ExcelCsvExport::download('cashbook-report-'.now()->format('Ymd-His').'.csv', function (callable $writeRow) use ( // downloaded file-এর নাম CashBook রাখে।
            $periodLabel,
            $totals,
            $vouchers,
            $bankMfsTotals,
            $bankMfsVouchers
        ): void {
            $writeRow(['CashBook Report']); // export file-এর report title-কে CashBook নামে দেখায়।
            $writeRow(['Period', $periodLabel]);
            $writeRow(['Employee Voucher Count', (int) $totals->employee_voucher_count]);
            $writeRow(['Debit Voucher Count', (int) $totals->debit_voucher_count]);
            $writeRow(['Credit Voucher Count', (int) $totals->credit_voucher_count]);
            $writeRow(['Employee Voucher Total', number_format((float) $totals->employee_total, 2, '.', '')]);
            $writeRow(['Total Debit', number_format((float) $totals->debit_total, 2, '.', '')]);
            $writeRow(['Total Credit', number_format((float) $totals->credit_total, 2, '.', '')]);
            $writeRow(['CashAtBank', number_format((float) $bankMfsTotals->cash_at_bank_total, 2, '.', '')]);
            $writeRow(['MFS Total', number_format((float) $bankMfsTotals->mfs_total, 2, '.', '')]);
            $writeRow([]);
            $writeRow(['Date', 'Voucher No.', 'Voucher Type', 'Voucher Head', 'Debit', 'Credit', 'Employee', 'Created By', 'Reference / Description']);

            foreach ($vouchers as $voucher) {
                $isCredit = $voucher->voucher_category === 'credit';
                $voucherType = $voucher->voucher_category === 'employee'
                    ? 'Employee'
                    : (VoucherEntry::TYPES[$voucher->voucher_category] ?? $voucher->voucher_category);
                $voucherHead = $voucher->voucher_category === 'employee'
                    ? (EmployeePaymentVoucher::EXPENSE_TYPES[$voucher->voucher_head] ?? $voucher->voucher_head)
                    : match ($voucher->voucher_head) {
                        'CashAtBank' => 'Bank Transaction',
                        'MFS' => 'MFS Transaction',
                        default => $voucher->voucher_head,
                    };

                $writeRow([
                    Carbon::parse($voucher->report_date)->format('Y-m-d'),
                    $voucher->voucher_code,
                    $voucherType,
                    $voucherHead,
                    $isCredit ? '' : number_format((float) $voucher->amount, 2, '.', ''),
                    $isCredit ? number_format((float) $voucher->amount, 2, '.', '') : '',
                    $voucher->employee_name,
                    $voucher->created_by_name,
                    $voucher->reference ?: $voucher->description,
                ]);
            }

            $writeRow([]);
            $writeRow(['Bank/MFS Summary']);
            $writeRow(['Date', 'Voucher No.', 'Category', 'Payment Method', 'Amount', 'Reference / Description']);
            foreach ($bankMfsVouchers as $voucher) {
                $category = $voucher->payment_method === 'bank' ? 'Bank Transaction' : 'MFS Transaction';
                // CashBook export-এ debit-কে negative দেখিয়ে Bank/MFS থেকে বাদ দেয়।
                $signedAmount = $voucher->voucher_category === 'debit'
                    ? -(float) $voucher->amount
                    : (float) $voucher->amount;
                $writeRow([
                    Carbon::parse($voucher->report_date)->format('Y-m-d'),
                    $voucher->voucher_code,
                    $category,
                    $voucher->payment_method,
                    number_format($signedAmount, 2, '.', ''),
                    $voucher->reference ?: $voucher->description,
                ]);
            }
        });
    }

    /**
     * Builds the shared union query for combined report rows.
     */
    private function combinedVoucherQuery(
        string $startDate,
        string $endDate,
        ?string $voucherSearch = null,
        ?int $createdBy = null
    ): Builder
    {
        $employeeVouchers = DB::table('employee_payment_vouchers')
            ->leftJoin('users as creators', 'creators.id', '=', 'employee_payment_vouchers.created_by')
            ->whereBetween(DB::raw('DATE(employee_payment_vouchers.payment_date)'), [$startDate, $endDate])
            ->select('employee_payment_vouchers.payment_date as report_date')
            ->addSelect('employee_payment_vouchers.id as voucher_id')
            ->addSelect('employee_payment_vouchers.voucher_no as voucher_code')
            ->selectRaw("'employee' as voucher_category")
            ->addSelect('employee_payment_vouchers.expense_type as voucher_head')
            ->addSelect('employee_payment_vouchers.employee_name')
            ->addSelect('employee_payment_vouchers.created_by as created_by_id')
            ->selectRaw("COALESCE(creators.name, 'Unknown / legacy voucher') as created_by_name")
            ->addSelect('employee_payment_vouchers.amount')
            ->addSelect('employee_payment_vouchers.reference')
            ->addSelect('employee_payment_vouchers.notes as description')
            ->selectRaw('NULL as voucherable_type')
            ->selectRaw('NULL as voucherable_id')
            ->selectRaw('NULL as payment_method');

        $generalVouchers = DB::table('voucher_entries')
            ->leftJoin('customer_ledgers as voucher_customer_ledgers', function ($join) {
                $join->on('voucher_customer_ledgers.id', '=', 'voucher_entries.voucherable_id')
                    ->where('voucher_entries.voucherable_type', CustomerLedger::class);
            })
            ->leftJoin('sale_invoices as voucher_sale_invoices', function ($join) {
                $join->on('voucher_sale_invoices.id', '=', 'voucher_entries.voucherable_id')
                    ->where('voucher_entries.voucherable_type', SaleInvoice::class);
            })
            ->leftJoin('product_returns as voucher_product_returns', function ($join) {
                $join->on('voucher_product_returns.id', '=', 'voucher_entries.voucherable_id')
                    ->where('voucher_entries.voucherable_type', ProductReturn::class);
            })
            ->leftJoin('sale_invoices as return_sale_invoices', 'return_sale_invoices.id', '=', 'voucher_product_returns.sale_invoice_id')
            ->whereBetween(DB::raw('DATE(voucher_entries.voucher_date)'), [$startDate, $endDate])
            ->select('voucher_entries.voucher_date as report_date')
            ->addSelect('voucher_entries.id as voucher_id')
            ->addSelect('voucher_entries.voucher_code')
            ->addSelect('voucher_entries.voucher_type as voucher_category')
            ->addSelect('voucher_entries.expense_income_type as voucher_head')
            ->selectRaw('NULL as employee_name')
            ->addSelect('voucher_entries.created_by as created_by_id')
            ->addSelect('voucher_entries.created_by_name')
            ->addSelect('voucher_entries.amount')
            ->addSelect('voucher_entries.reference')
            ->addSelect('voucher_entries.description')
            ->addSelect('voucher_entries.voucherable_type')
            ->addSelect('voucher_entries.voucherable_id')
            // Voucher head, পুরোনো receipt এবং return-এর মূল invoice-এর method দিয়ে Bank/MFS channel নির্ধারণ হয়।
            // Bank, Bank- Debit ও Bank- Credit account-কে Cash at Bank channel হিসেবে চেনে।
            ->selectRaw(
                "CASE " .
                "WHEN voucher_entries.expense_income_type IN ('CashAtBank', 'Bank Transaction', 'Bank', 'Bank- Debit', 'Bank- Credit') THEN 'bank' " .
                "WHEN voucher_entries.expense_income_type IN ('MFS', 'MFS Transaction') THEN 'mfs' " .
                "WHEN voucher_entries.expense_income_type = 'Cash' THEN 'cash' " .
                "WHEN voucher_product_returns.id IS NOT NULL THEN return_sale_invoices.payment_method " .
                "WHEN EXISTS (SELECT 1 FROM customer_ledger_payments AS child_payments " .
                "WHERE child_payments.customer_ledger_id = voucher_customer_ledgers.id " .
                "AND child_payments.payment_date = voucher_entries.voucher_date " .
                "AND child_payments.amount = voucher_entries.amount) THEN COALESCE((SELECT child_payments.payment_method " .
                "FROM customer_ledger_payments AS child_payments " .
                "WHERE child_payments.customer_ledger_id = voucher_customer_ledgers.id " .
                "AND child_payments.payment_date = voucher_entries.voucher_date " .
                "AND child_payments.amount = voucher_entries.amount " .
                "ORDER BY child_payments.id LIMIT 1), 'mfs') " .
                "ELSE COALESCE(voucher_customer_ledgers.payment_method, voucher_sale_invoices.payment_method) " .
                "END as payment_method"
            );

        $query = DB::query()->fromSub($employeeVouchers->unionAll($generalVouchers), 'combined_vouchers');

        if ($voucherSearch !== null && $voucherSearch !== '') {
            $searchTerm = '%'.$voucherSearch.'%';
            // Voucher code ছাড়াও invoice reference ও description খুঁজে return Debit দ্রুত পাওয়া যায়।
            $query->where(function (Builder $searchQuery) use ($searchTerm) {
                $searchQuery->where('voucher_code', 'like', $searchTerm)
                    ->orWhere('reference', 'like', $searchTerm)
                    ->orWhere('description', 'like', $searchTerm);
            });
        }

        if ($createdBy !== null) {
            $query->where('created_by_id', $createdBy);
        }

        return $query;
    }

    private function reverseLinkedVoucher(VoucherEntry $voucher): ?array
    {
        $amountCents = $this->moneyToCents($voucher->amount);

        if ($voucher->voucherable_type === CustomerLedger::class) {
            if ($voucher->voucher_type !== 'credit') {
                throw ValidationException::withMessages([
                    'voucher_type' => 'A customer receipt can only be reversed from Credit to Debit.',
                ]);
            }

            $ledger = CustomerLedger::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
            $payment = CustomerLedgerPayment::query()
                ->where('customer_ledger_id', $ledger->id)
                ->whereDate('payment_date', $voucher->voucher_date)
                ->where('amount', $voucher->amount)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();
            $receivedCents = $this->moneyToCents($ledger->payment_amount);
            $childPaymentsCents = $this->moneyToCents(
                DB::table('customer_ledger_payments')->where('customer_ledger_id', $ledger->id)->sum('amount')
            );

            if (($payment && $receivedCents < $amountCents)
                || (! $payment && $receivedCents - $childPaymentsCents < $amountCents)) {
                throw ValidationException::withMessages([
                    'amount' => 'The linked customer payment could not be matched to its ledger history.',
                ]);
            }

            $source = $payment
                ? 'customer_installment'
                : ($ledger->entry_type === 'sale' ? 'customer_initial' : 'customer_payment');
            $paymentSnapshot = $payment ? [
                'payment_date' => $payment->payment_date->toDateString(),
                'amount' => (string) $payment->amount,
                'payment_method' => $payment->payment_method,
                'received_by' => $payment->received_by,
                'notes' => $payment->notes,
            ] : null;

            $payment?->delete();
            $dueCents = $this->moneyToCents($ledger->due_amount);
            $ledger->update([
                'payment_amount' => number_format(($receivedCents - $amountCents) / 100, 2, '.', ''),
                'due_amount' => number_format(($dueCents + ($ledger->entry_type === 'sale' ? $amountCents : 0)) / 100, 2, '.', ''),
            ]);

            if ($source === 'customer_initial' && $ledger->sale_invoice_id) {
                $invoice = SaleInvoice::query()->lockForUpdate()->findOrFail($ledger->sale_invoice_id);
                $invoicePaidCents = $this->moneyToCents($invoice->amount_paid);
                if ($invoicePaidCents < $amountCents) {
                    throw ValidationException::withMessages([
                        'amount' => 'The linked invoice payment could not be reversed safely.',
                    ]);
                }
                $invoice->update([
                    'amount_paid' => number_format(($invoicePaidCents - $amountCents) / 100, 2, '.', ''),
                    'due_amount' => number_format(($this->moneyToCents($invoice->due_amount) + $amountCents) / 100, 2, '.', ''),
                ]);
            }

            return ['source' => $source, 'payment' => $paymentSnapshot];
        }

        if ($voucher->voucherable_type === SaleInvoice::class) {
            if ($voucher->voucher_type !== 'credit') {
                throw ValidationException::withMessages([
                    'voucher_type' => 'A sales receipt can only be reversed from Credit to Debit.',
                ]);
            }

            $invoice = SaleInvoice::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
            $paidCents = $this->moneyToCents($invoice->amount_paid);
            if ($paidCents < $amountCents) {
                throw ValidationException::withMessages([
                    'amount' => 'The linked invoice payment could not be reversed safely.',
                ]);
            }
            $invoice->update([
                'amount_paid' => number_format(($paidCents - $amountCents) / 100, 2, '.', ''),
                'due_amount' => number_format(($this->moneyToCents($invoice->due_amount) + $amountCents) / 100, 2, '.', ''),
            ]);

            return ['source' => 'sale_invoice'];
        }

        if ($voucher->voucherable_type === Supplierledger::class) {
            if ($voucher->voucher_type !== 'debit') {
                throw ValidationException::withMessages([
                    'voucher_type' => 'A supplier payment can only be reversed from Debit to Credit.',
                ]);
            }

            $ledger = Supplierledger::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
            if ($ledger->purchaseReturns()->exists()) {
                throw ValidationException::withMessages([
                    'voucher' => 'Supplier payment vouchers cannot be changed after a purchase return has been recorded.',
                ]);
            }
            $payment = SupplierLedgerPayment::query()
                ->where('supplierledger_id', $ledger->id)
                ->whereDate('payment_date', $voucher->voucher_date)
                ->where('amount', $voucher->amount)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();
            $paidCents = $this->moneyToCents($ledger->payment);
            $childPaymentsCents = $this->moneyToCents(
                DB::table('supplier_ledger_payments')->where('supplierledger_id', $ledger->id)->sum('amount')
            );

            if (($payment && $paidCents < $amountCents)
                || (! $payment && $paidCents - $childPaymentsCents < $amountCents)) {
                throw ValidationException::withMessages([
                    'amount' => 'The linked supplier payment could not be matched to its ledger history.',
                ]);
            }

            $paymentSnapshot = $payment ? [
                'payment_date' => $payment->payment_date->toDateString(),
                'amount' => (string) $payment->amount,
                'created_by' => $payment->created_by,
                'payment_method' => $payment->payment_method,
                'notes' => $payment->notes,
            ] : null;
            $payment?->delete();
            $ledger->update([
                'payment' => number_format(($paidCents - $amountCents) / 100, 2, '.', ''),
                'due' => number_format(($this->moneyToCents($ledger->due) + $amountCents) / 100, 2, '.', ''),
            ]);

            return [
                'source' => $payment ? 'supplier_installment' : 'supplier_initial',
                'payment' => $paymentSnapshot,
            ];
        }

        return null;
    }

    private function restoreLinkedVoucher(VoucherEntry $voucher, array $reversalData, string $date): void
    {
        $amountCents = $this->moneyToCents($voucher->amount);
        $source = $reversalData['source'] ?? null;

        if (in_array($source, ['customer_initial', 'customer_installment', 'customer_payment'], true)) {
            $ledger = CustomerLedger::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
            $receivedCents = $this->moneyToCents($ledger->payment_amount);
            $dueCents = $this->moneyToCents($ledger->due_amount);
            if ($ledger->entry_type === 'sale' && $dueCents < $amountCents) {
                throw ValidationException::withMessages([
                    'amount' => 'The customer ledger no longer has enough due to restore this payment.',
                ]);
            }

            if ($source === 'customer_installment') {
                $payment = $reversalData['payment'] ?? [];
                $receiverId = isset($payment['received_by']) && User::query()->whereKey($payment['received_by'])->exists()
                    ? $payment['received_by']
                    : null;
                CustomerLedgerPayment::create([
                    'customer_ledger_id' => $ledger->id,
                    'payment_date' => $date,
                    'amount' => number_format($amountCents / 100, 2, '.', ''),
                    'payment_method' => $payment['payment_method'] ?? null,
                    'received_by' => $receiverId,
                    'notes' => $payment['notes'] ?? null,
                ]);
            }

            $ledger->update([
                'payment_amount' => number_format(($receivedCents + $amountCents) / 100, 2, '.', ''),
                'due_amount' => number_format(($dueCents - ($ledger->entry_type === 'sale' ? $amountCents : 0)) / 100, 2, '.', ''),
            ]);

            if ($source === 'customer_initial' && $ledger->sale_invoice_id) {
                $invoice = SaleInvoice::query()->lockForUpdate()->findOrFail($ledger->sale_invoice_id);
                $invoiceDueCents = $this->moneyToCents($invoice->due_amount);
                if ($invoiceDueCents < $amountCents) {
                    throw ValidationException::withMessages([
                        'amount' => 'The linked invoice no longer has enough due to restore this payment.',
                    ]);
                }
                $invoice->update([
                    'amount_paid' => number_format(($this->moneyToCents($invoice->amount_paid) + $amountCents) / 100, 2, '.', ''),
                    'due_amount' => number_format(($invoiceDueCents - $amountCents) / 100, 2, '.', ''),
                ]);
            }

            return;
        }

        if ($source === 'sale_invoice') {
            $invoice = SaleInvoice::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
            $invoiceDueCents = $this->moneyToCents($invoice->due_amount);
            if ($invoiceDueCents < $amountCents) {
                throw ValidationException::withMessages([
                    'amount' => 'The linked invoice no longer has enough due to restore this payment.',
                ]);
            }
            $invoice->update([
                'amount_paid' => number_format(($this->moneyToCents($invoice->amount_paid) + $amountCents) / 100, 2, '.', ''),
                'due_amount' => number_format(($invoiceDueCents - $amountCents) / 100, 2, '.', ''),
            ]);

            return;
        }

        if (in_array($source, ['supplier_initial', 'supplier_installment'], true)) {
            $ledger = Supplierledger::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
            if ($ledger->purchaseReturns()->exists()) {
                throw ValidationException::withMessages([
                    'voucher' => 'Supplier payment vouchers cannot be changed after a purchase return has been recorded.',
                ]);
            }
            $dueCents = $this->moneyToCents($ledger->due);
            if ($dueCents < $amountCents) {
                throw ValidationException::withMessages([
                    'amount' => 'The supplier ledger no longer has enough due to restore this payment.',
                ]);
            }

            if ($source === 'supplier_installment') {
                $payment = $reversalData['payment'] ?? [];
                $creatorId = isset($payment['created_by']) && User::query()->whereKey($payment['created_by'])->exists()
                    ? $payment['created_by']
                    : null;
                SupplierLedgerPayment::create([
                    'supplierledger_id' => $ledger->id,
                    'payment_date' => $date,
                    'amount' => number_format($amountCents / 100, 2, '.', ''),
                    'payment_method' => $payment['payment_method'] ?? null,
                    'notes' => $payment['notes'] ?? null,
                    'created_by' => $creatorId,
                ]);
            }

            $ledger->update([
                'payment' => number_format(($this->moneyToCents($ledger->payment) + $amountCents) / 100, 2, '.', ''),
                'due' => number_format(($dueCents - $amountCents) / 100, 2, '.', ''),
            ]);

            return;
        }

        throw ValidationException::withMessages([
            'voucher_type' => 'The linked ledger history could not be restored safely.',
        ]);
    }

    private function updateSupplierPayment(VoucherEntry $voucher, string $date, string $amount): void
    {
        $ledger = Supplierledger::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
        if ($ledger->purchaseReturns()->exists()) {
            throw ValidationException::withMessages([
                'voucher' => 'Supplier payment vouchers cannot be changed after a purchase return has been recorded.',
            ]);
        }
        $payment = SupplierLedgerPayment::query()
            ->where('supplierledger_id', $ledger->id)
            ->whereDate('payment_date', $voucher->voucher_date)
            ->where('amount', $voucher->amount)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        $oldCents = $this->moneyToCents($voucher->amount);
        $newCents = $this->moneyToCents($amount);
        $paidCents = $this->moneyToCents($ledger->payment);
        $dueCents = $this->moneyToCents($ledger->due);

        if ($newCents > 9_999_999_999) {
            throw ValidationException::withMessages([
                'amount' => 'Supplier payment cannot exceed ৳99,999,999.99.',
            ]);
        }

        if ($newCents > $dueCents + $oldCents) {
            throw ValidationException::withMessages([
                'amount' => 'Payment cannot be greater than the current due plus this payment.',
            ]);
        }

        if ($payment) {
            $payment->update([
                'payment_date' => $date,
                'amount' => $amount,
            ]);
        } elseif ($paidCents - $this->moneyToCents(DB::table('supplier_ledger_payments')->where('supplierledger_id', $ledger->id)->sum('amount')) < $oldCents) {
            throw ValidationException::withMessages([
                'amount' => 'The linked supplier payment could not be matched to its ledger history.',
            ]);
        }

        $ledger->update([
            'payment' => number_format(($paidCents - $oldCents + $newCents) / 100, 2, '.', ''),
            'due' => number_format(($dueCents + $oldCents - $newCents) / 100, 2, '.', ''),
        ]);
    }

    private function deleteSupplierPayment(VoucherEntry $voucher): void
    {
        $ledger = Supplierledger::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
        if ($ledger->purchaseReturns()->exists()) {
            throw ValidationException::withMessages([
                'voucher' => 'Supplier payment vouchers cannot be removed after a purchase return has been recorded.',
            ]);
        }
        $payment = SupplierLedgerPayment::query()
            ->where('supplierledger_id', $ledger->id)
            ->whereDate('payment_date', $voucher->voucher_date)
            ->where('amount', $voucher->amount)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();
        $oldCents = $this->moneyToCents($voucher->amount);
        $paidCents = $this->moneyToCents($ledger->payment);

        if ($payment) {
            $payment->delete();
        } elseif ($paidCents - $this->moneyToCents(DB::table('supplier_ledger_payments')->where('supplierledger_id', $ledger->id)->sum('amount')) < $oldCents) {
            throw ValidationException::withMessages([
                'amount' => 'The linked supplier payment could not be matched to its ledger history.',
            ]);
        }

        $ledger->update([
            'payment' => number_format(($paidCents - $oldCents) / 100, 2, '.', ''),
            'due' => number_format(($this->moneyToCents($ledger->due) + $oldCents) / 100, 2, '.', ''),
        ]);
    }

    // Bank/MFS/Cash voucher head-কে payment history-তে ব্যবহৃত সংক্ষিপ্ত method-এ রূপান্তর করে।
    private function paymentMethodForVoucherHead(?string $voucherHead): ?string
    {
        return match ($voucherHead) {
            'CashAtBank', 'Bank Transaction' => 'bank',
            'MFS', 'MFS Transaction' => 'mfs',
            'Cash' => 'cash',
            default => null,
        };
    }

    private function updateCustomerPayment(
        VoucherEntry $voucher,
        string $date,
        string $amount,
        ?string $paymentMethod = null
    ): void
    {
        $ledger = CustomerLedger::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
        $payment = CustomerLedgerPayment::query()
            ->where('customer_ledger_id', $ledger->id)
            ->whereDate('payment_date', $voucher->voucher_date)
            ->where('amount', $voucher->amount)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        $oldCents = $this->moneyToCents($voucher->amount);
        $newCents = $this->moneyToCents($amount);
        $receivedCents = $this->moneyToCents($ledger->payment_amount);
        $dueCents = $this->moneyToCents($ledger->due_amount);

        if ($newCents > $dueCents + $oldCents) {
            throw ValidationException::withMessages([
                'amount' => 'Payment cannot be greater than the current due plus this payment.',
            ]);
        }

        if ($payment) {
            $paymentUpdates = [
                'payment_date' => $date,
                'amount' => $amount,
            ];
            if ($paymentMethod !== null) {
                $paymentUpdates['payment_method'] = $paymentMethod;
            }
            $payment->update($paymentUpdates);
        } elseif ($receivedCents - $this->moneyToCents(DB::table('customer_ledger_payments')->where('customer_ledger_id', $ledger->id)->sum('amount')) < $oldCents) {
            throw ValidationException::withMessages([
                'amount' => 'The linked customer payment could not be matched to its ledger history.',
            ]);
        }

        $ledgerUpdates = [
            'payment_amount' => number_format(($receivedCents - $oldCents + $newCents) / 100, 2, '.', ''),
            'due_amount' => number_format(($dueCents + $oldCents - $newCents) / 100, 2, '.', ''),
        ];
        if (! $payment && $paymentMethod !== null) {
            $ledgerUpdates['payment_method'] = $paymentMethod;
        }
        $ledger->update($ledgerUpdates);

        if (! $payment && $ledger->entry_type === 'sale' && $ledger->sale_invoice_id) {
            $invoice = SaleInvoice::query()->lockForUpdate()->findOrFail($ledger->sale_invoice_id);
            $invoicePaidCents = $this->moneyToCents($invoice->amount_paid);
            if ($invoicePaidCents < $oldCents) {
                throw ValidationException::withMessages([
                    'amount' => 'The linked invoice payment could not be updated safely.',
                ]);
            }
            $invoiceDueCents = $this->moneyToCents($invoice->due_amount);
            if ($newCents > $invoiceDueCents + $oldCents) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment cannot be greater than the linked invoice due plus this payment.',
                ]);
            }
            $invoiceUpdates = [
                'amount_paid' => number_format(($invoicePaidCents - $oldCents + $newCents) / 100, 2, '.', ''),
                'due_amount' => number_format(($invoiceDueCents + $oldCents - $newCents) / 100, 2, '.', ''),
            ];
            if ($paymentMethod !== null) {
                $invoiceUpdates['payment_method'] = $paymentMethod;
            }
            $invoice->update($invoiceUpdates);
        }
    }

    private function updateSaleInvoicePayment(VoucherEntry $voucher, string $amount): void
    {
        $invoice = SaleInvoice::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
        $oldCents = $this->moneyToCents($voucher->amount);
        $newCents = $this->moneyToCents($amount);
        $paidCents = $this->moneyToCents($invoice->amount_paid);
        $dueCents = $this->moneyToCents($invoice->due_amount);

        if ($newCents > $dueCents + $oldCents) {
            throw ValidationException::withMessages([
                'amount' => 'Payment cannot be greater than the linked invoice due plus this payment.',
            ]);
        }

        if ($paidCents < $oldCents) {
            throw ValidationException::withMessages([
                'amount' => 'The linked invoice payment could not be updated safely.',
            ]);
        }

        $invoice->update([
            'amount_paid' => number_format(($paidCents - $oldCents + $newCents) / 100, 2, '.', ''),
            'due_amount' => number_format(($dueCents + $oldCents - $newCents) / 100, 2, '.', ''),
        ]);
    }

    // একই date ও amount-এর child payment-এর তুলনায় অতিরিক্ত প্রথম voucher-টি initial sale payment।
    private function isCustomerInstallmentVoucher(VoucherEntry $voucher): bool
    {
        if ($voucher->voucherable_type !== CustomerLedger::class) {
            return false;
        }

        if (($voucher->ledger_reversal_data['source'] ?? null) === 'customer_installment') {
            return true;
        }

        $matchingPayments = CustomerLedgerPayment::query()
            ->where('customer_ledger_id', $voucher->voucherable_id)
            ->whereDate('payment_date', $voucher->voucher_date)
            ->where('amount', $voucher->amount)
            ->count();

        if ($matchingPayments === 0) {
            return false;
        }

        $matchingVouchers = VoucherEntry::query()
            ->where('voucherable_type', CustomerLedger::class)
            ->where('voucherable_id', $voucher->voucherable_id)
            ->where('voucher_type', $voucher->voucher_type)
            ->whereDate('voucher_date', $voucher->voucher_date)
            ->where('amount', $voucher->amount)
            ->orderBy('id')
            ->pluck('id');
        $voucherIndex = $matchingVouchers->search($voucher->id);
        $initialVoucherCount = max($matchingVouchers->count() - $matchingPayments, 0);

        return $voucherIndex !== false && $voucherIndex >= $initialVoucherCount;
    }

    private function deleteCustomerPayment(VoucherEntry $voucher): void
    {
        $ledger = CustomerLedger::query()->lockForUpdate()->findOrFail($voucher->voucherable_id);
        $payment = CustomerLedgerPayment::query()
            ->where('customer_ledger_id', $ledger->id)
            ->whereDate('payment_date', $voucher->voucher_date)
            ->where('amount', $voucher->amount)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();
        $oldCents = $this->moneyToCents($voucher->amount);
        $receivedCents = $this->moneyToCents($ledger->payment_amount);

        if ($payment) {
            $payment->delete();
        } elseif ($receivedCents - $this->moneyToCents(DB::table('customer_ledger_payments')->where('customer_ledger_id', $ledger->id)->sum('amount')) < $oldCents) {
            throw ValidationException::withMessages([
                'amount' => 'The linked customer payment could not be matched to its ledger history.',
            ]);
        }

        $ledger->update([
            'payment_amount' => number_format(($receivedCents - $oldCents) / 100, 2, '.', ''),
            'due_amount' => number_format(($this->moneyToCents($ledger->due_amount) + $oldCents) / 100, 2, '.', ''),
        ]);
    }

    private function moneyToCents(mixed $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
