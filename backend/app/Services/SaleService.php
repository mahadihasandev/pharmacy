<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DiscountType;
use App\Enums\MovementType;
use App\Enums\PartyType;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\Party;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaleService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AccountingService $accountingService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Sale
    {
        return DB::transaction(function () use ($data): Sale {
            $customer = Party::query()->findOrFail((int) $data['customer_id']);
            if ($customer->type !== PartyType::Customer) {
                throw ValidationException::withMessages(['customer_id' => ['Selected party must be a customer.']]);
            }
            $channel = (string) ($data['sale_channel'] ?? 'pos');
            $invoiceNo = sprintf('INV-%s-%s', now()->format('ymd'), strtoupper(substr(uniqid(), -5)));
            $date = (string) ($data['date'] ?? now()->toDateString());

            $gross = 0.0;
            $totalCost = 0.0;
            $totalVat = 0.0;
            $prepared = [];

            foreach ($data['items'] as $row) {
                /** @var Product $product */
                $product = Product::query()->findOrFail((int) $row['product_id']);
                $bigQty = (int) ($row['big_qty'] ?? 0);
                $smallQty = (int) ($row['small_qty'] ?? 0);
                $totalSmall = $product->toSmallUnits($bigQty, $smallQty);

                if ($totalSmall <= 0) {
                    throw ValidationException::withMessages(['items' => ["Quantity required for {$product->name}."]]);
                }

                // Always enforce server-side product MRP to prevent client price tampering
                $unitMrp = (float) $product->mrp;
                $bigEquiv = $totalSmall / max(1, $product->pack_conversion);
                $rawLine = round($bigEquiv * $unitMrp, 2);
                $lineDiscount = min($rawLine, round(max(0, (float) ($row['line_discount'] ?? 0)), 2));
                $vat = round(max(0, (float) ($row['vat_amount'] ?? 0)), 2);
                $subtotal = round(max(0, $rawLine - $lineDiscount), 2);
                $lineCost = round($bigEquiv * (float) $product->unit_price, 2);

                $gross += $subtotal;
                $totalCost += $lineCost;
                $totalVat += $vat;

                $prepared[] = [
                    'product' => $product,
                    'big_qty' => $bigQty,
                    'small_qty' => $smallQty,
                    'total_small' => $totalSmall,
                    'unit_mrp' => $unitMrp,
                    'unit_cost_snapshot' => (float) $product->unit_price,
                    'line_discount' => $lineDiscount,
                    'vat_amount' => $vat,
                    'subtotal' => $subtotal,
                ];
            }

            $totalVat = round($totalVat + max(0, (float) ($data['total_vat'] ?? 0)), 2);

            $discountType = DiscountType::from((string) ($data['discount_type'] ?? 'flat'));
            $discountVal = (float) ($data['discount_value'] ?? 0);
            $discountAmount = $discountType->compute($gross, $discountVal);

            $splType = DiscountType::from((string) ($data['spl_discount_type'] ?? 'flat'));
            $splVal = (float) ($data['spl_discount_value'] ?? 0);
            $splAmount = $splType->compute(max(0, $gross - $discountAmount), $splVal);

            $grandTotal = round(max(0, $gross - $discountAmount - $splAmount + $totalVat), 2);
            $receivedAmount = round(max(0, (float) ($data['received_amount'] ?? $data['paid_amount'] ?? $grandTotal)), 2);
            $paidRequested = isset($data['paid_amount']) ? (float) $data['paid_amount'] : min($grandTotal, $receivedAmount);
            $paidAmount = round(min($grandTotal, max(0, $paidRequested)), 2);
            $dueAmount = round(max(0, $grandTotal - $paidAmount), 2);
            $changeAmount = round(max(0, $receivedAmount - $paidAmount), 2);

            if ($customer->is_walk_in && $dueAmount > 0) {
                throw ValidationException::withMessages([
                    'paid_amount' => ['Walk-in Cash Customer sales must be paid in full. Select a named customer for credit sales.'],
                ]);
            }

            $paymentAccountId = $paidAmount > 0
                ? (int) ($data['payment_account_id'] ?? $this->accountingService->accountIdByKey('cash'))
                : null;

            if ($paymentAccountId !== null) {
                $validPaymentAccount = Account::query()
                    ->where('id', $paymentAccountId)
                    ->where('is_payment_account', true)
                    ->where('is_active', true)
                    ->exists();
                if (! $validPaymentAccount) {
                    throw ValidationException::withMessages(['payment_account_id' => ['Selected payment account is invalid or inactive.']]);
                }
            }

            $sale = Sale::query()->create([
                'company_id' => 1,
                'customer_id' => $customer->id,
                'payment_account_id' => $paymentAccountId,
                'sale_channel' => $channel,
                'invoice_no' => $invoiceNo,
                'date' => $date,
                'gross_amount' => round($gross, 2),
                'discount_type' => $discountType,
                'discount_value' => $discountVal,
                'discount_amount' => $discountAmount,
                'spl_discount_type' => $splType,
                'spl_discount_value' => $splVal,
                'spl_discount_amount' => $splAmount,
                'total_vat' => round($totalVat, 2),
                'grand_total' => $grandTotal,
                'total_cost' => round($totalCost, 2),
                'paid_amount' => $paidAmount,
                'received_amount' => $receivedAmount,
                'change_amount' => $changeAmount,
                'due_amount' => $dueAmount,
                'print_without_discount' => (bool) ($data['print_without_discount'] ?? false),
                'note' => $data['note'] ?? null,
                'created_by' => $data['created_by'] ?? null,
            ]);

            $movementType = $channel === 'pos' ? MovementType::PosSale : MovementType::Sale;

            foreach ($prepared as $item) {
                $this->inventoryService->deductStockFefo(
                    product: $item['product'],
                    smallQty: $item['total_small'],
                    movementType: $movementType,
                    invoiceNo: $invoiceNo,
                    date: $date,
                );

                SaleItem::query()->create([
                    'sale_id' => $sale->id,
                    'product_id' => $item['product']->id,
                    'big_qty' => $item['big_qty'],
                    'small_qty' => $item['small_qty'],
                    'unit_mrp' => $item['unit_mrp'],
                    'unit_cost_snapshot' => $item['unit_cost_snapshot'],
                    'line_discount' => $item['line_discount'],
                    'vat_amount' => $item['vat_amount'],
                    'subtotal' => $item['subtotal'],
                ]);
            }

            if ($grandTotal > 0) {
                $customerAccountId = $customer->account_id ?? $this->accountingService->accountIdByKey('receivables');
                $salesRevenue = round(max(0, $grandTotal - $totalVat), 2);
                $lines = [];

                if ($paidAmount > 0 && $paymentAccountId !== null) {
                    $lines[] = ['account_id' => $paymentAccountId, 'debit' => $paidAmount, 'credit' => 0.0];
                }
                if ($dueAmount > 0) {
                    $lines[] = ['account_id' => $customerAccountId, 'debit' => $dueAmount, 'credit' => 0.0];
                }
                if ($salesRevenue > 0) {
                    $lines[] = ['account_id' => $this->accountingService->accountIdByKey('sales'), 'debit' => 0.0, 'credit' => $salesRevenue];
                }
                if ($totalVat > 0) {
                    $lines[] = ['account_id' => $this->accountingService->accountIdByKey('vat_revenue'), 'debit' => 0.0, 'credit' => round($totalVat, 2)];
                }

                $this->accountingService->postBalancedVoucher(
                    VoucherType::Sale,
                    [
                        'company_id' => 1,
                        'date' => $date,
                        'reference' => $invoiceNo,
                        'narration' => "Sale to {$customer->name} ({$invoiceNo})",
                        'source_type' => Sale::class,
                        'source_id' => $sale->id,
                        'created_by' => $data['created_by'] ?? null,
                        'invoice_prefix' => 'SAL',
                    ],
                    $lines,
                );
            }

            Cache::forget(DashboardService::CACHE_KEY);

            return $sale->load(['customer:id,name,mobile', 'items.product:id,name,code,pack_conversion']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createReturn(array $data): SaleReturn
    {
        return DB::transaction(function () use ($data): SaleReturn {
            $sale = Sale::query()->with(['customer', 'items.product'])->findOrFail((int) $data['sale_id']);
            $returnNo = sprintf('RET-%s-%s', now()->format('ymd'), strtoupper(substr(uniqid(), -5)));
            $date = (string) ($data['date'] ?? now()->toDateString());

            $soldByProduct = [];
            $soldUnitPriceByProduct = [];
            foreach ($sale->items as $saleItem) {
                $pid = (int) $saleItem->product_id;
                $itemSmall = $saleItem->product->toSmallUnits(
                    (int) $saleItem->big_qty,
                    (int) $saleItem->small_qty,
                );
                $soldByProduct[$pid] = ($soldByProduct[$pid] ?? 0) + $itemSmall;
                if ($itemSmall > 0) {
                    $bigEquivSold = $itemSmall / max(1, $saleItem->product->pack_conversion);
                    $soldUnitPriceByProduct[$pid] = round((float) $saleItem->subtotal / $bigEquivSold, 2);
                }
            }

            $alreadyReturnedByProduct = [];
            $priorReturnItems = SaleReturnItem::query()
                ->with('product:id,pack_conversion')
                ->whereHas('saleReturn', fn ($q) => $q->where('sale_id', $sale->id))
                ->get();
            foreach ($priorReturnItems as $prev) {
                $pid = (int) $prev->product_id;
                $alreadyReturnedByProduct[$pid] = ($alreadyReturnedByProduct[$pid] ?? 0) + $prev->product->toSmallUnits(
                    (int) $prev->big_qty,
                    (int) $prev->small_qty,
                );
            }

            $requestedByProduct = [];
            $totalReturn = 0.0;
            $prepared = [];

            foreach ($data['items'] as $row) {
                $product = Product::query()->findOrFail((int) $row['product_id']);
                $bigQty = (int) ($row['big_qty'] ?? 0);
                $smallQty = (int) ($row['small_qty'] ?? 0);
                $totalSmall = $product->toSmallUnits($bigQty, $smallQty);

                if ($totalSmall <= 0) {
                    continue;
                }

                $soldSmall = $soldByProduct[$product->id] ?? 0;
                $prevReturnedSmall = $alreadyReturnedByProduct[$product->id] ?? 0;
                $requestedSmall = ($requestedByProduct[$product->id] ?? 0) + $totalSmall;
                $remainingReturnable = max(0, $soldSmall - $prevReturnedSmall);

                if ($soldSmall <= 0 || $requestedSmall > $remainingReturnable) {
                    throw ValidationException::withMessages([
                        'items' => ["Return quantity for {$product->name} exceeds remaining returnable quantity on {$sale->invoice_no}."],
                    ]);
                }
                $requestedByProduct[$product->id] = $requestedSmall;

                // Always derive return price from the original invoice line to prevent refund tampering
                $unitPrice = (float) ($soldUnitPriceByProduct[$product->id] ?? $product->mrp);
                $subtotal = round(($totalSmall / max(1, $product->pack_conversion)) * $unitPrice, 2);
                $totalReturn += $subtotal;

                $prepared[] = [
                    'product' => $product,
                    'big_qty' => $bigQty,
                    'small_qty' => $smallQty,
                    'total_small' => $totalSmall,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                ];
            }

            if ($prepared === []) {
                throw ValidationException::withMessages(['items' => ['Select at least one item to return.']]);
            }

            $saleReturn = SaleReturn::query()->create([
                'company_id' => 1,
                'sale_id' => $sale->id,
                'customer_id' => $sale->customer_id,
                'return_no' => $returnNo,
                'date' => $date,
                'total_return_amount' => round($totalReturn, 2),
                'reason' => $data['reason'] ?? null,
                'created_by' => $data['created_by'] ?? null,
            ]);

            foreach ($prepared as $item) {
                $this->inventoryService->addBatchStock(
                    product: $item['product'],
                    supplierId: $item['product']->supplier_id,
                    batchNo: 'RET-'.now()->format('ym'),
                    expiryDate: now()->addMonths(12)->toDateString(),
                    paidSmallQty: $item['total_small'],
                    bonusSmallQty: 0,
                    unitCost: (float) $item['product']->unit_price,
                    movementType: MovementType::SaleReturn,
                    invoiceNo: $returnNo,
                    date: $date,
                );

                SaleReturnItem::query()->create([
                    'sale_return_id' => $saleReturn->id,
                    'product_id' => $item['product']->id,
                    'big_qty' => $item['big_qty'],
                    'small_qty' => $item['small_qty'],
                    'unit_price' => $item['unit_price'],
                    'subtotal' => $item['subtotal'],
                ]);
            }

            $totalReturnRounded = round($totalReturn, 2);
            $creditAppliedToDue = round(min((float) $sale->due_amount, $totalReturnRounded), 2);
            $cashRefund = round(max(0, $totalReturnRounded - $creditAppliedToDue), 2);

            if ($creditAppliedToDue > 0) {
                $sale->update([
                    'due_amount' => round((float) $sale->due_amount - $creditAppliedToDue, 2),
                ]);
            }

            $refundAccountId = $sale->payment_account_id ?? $this->accountingService->accountIdByKey('cash');
            $customerAccountId = $sale->customer->account_id ?? $this->accountingService->accountIdByKey('receivables');

            $voucherLines = [
                ['account_id' => $this->accountingService->accountIdByKey('sales_return'), 'debit' => $totalReturnRounded, 'credit' => 0.0],
            ];
            if ($creditAppliedToDue > 0) {
                $voucherLines[] = ['account_id' => $customerAccountId, 'debit' => 0.0, 'credit' => $creditAppliedToDue];
            }
            if ($cashRefund > 0) {
                $voucherLines[] = ['account_id' => $refundAccountId, 'debit' => 0.0, 'credit' => $cashRefund];
            }

            $this->accountingService->postBalancedVoucher(
                VoucherType::SaleReturn,
                [
                    'company_id' => 1,
                    'date' => $date,
                    'reference' => $returnNo,
                    'narration' => "Sale return against {$sale->invoice_no}",
                    'source_type' => SaleReturn::class,
                    'source_id' => $saleReturn->id,
                    'created_by' => $data['created_by'] ?? null,
                    'invoice_prefix' => 'RET',
                ],
                $voucherLines,
            );

            Cache::forget(DashboardService::CACHE_KEY);

            return $saleReturn->load(['sale:id,invoice_no', 'customer:id,name', 'items.product:id,name,code']);
        });
    }
}
