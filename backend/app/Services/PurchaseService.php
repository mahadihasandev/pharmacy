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
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseRequisition;
use App\Models\PurchaseRequisitionItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PurchaseService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly AccountingService $accountingService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Purchase
    {
        return DB::transaction(function () use ($data): Purchase {
            $supplier = Party::query()->findOrFail((int) $data['supplier_id']);
            if ($supplier->type !== PartyType::Supplier) {
                throw ValidationException::withMessages(['supplier_id' => ['Selected party must be a supplier.']]);
            }
            $purchaseType = (string) ($data['purchase_type'] ?? 'individual');
            $invoiceNo = sprintf('PUR-%s-%s', now()->format('ymd'), strtoupper(substr(uniqid(), -5)));
            $date = (string) $data['date'];

            $gross = 0.0;
            $preparedItems = [];

            foreach ($data['items'] as $row) {
                $product = Product::query()->findOrFail((int) $row['product_id']);
                $bigQty = (int) ($row['big_qty'] ?? 0);
                $smallQty = (int) ($row['small_qty'] ?? 0);
                $bonusBig = (int) ($row['bonus_big_qty'] ?? 0);
                $paidSmall = $product->toSmallUnits($bigQty, $smallQty);
                $bonusSmall = $product->toSmallUnits($bonusBig, 0);

                if ($paidSmall <= 0 && $bonusSmall <= 0) {
                    throw ValidationException::withMessages(['items' => ["Quantity required for {$product->name}."]]);
                }

                $unitPrice = (float) ($row['unit_price'] ?? $product->unit_price);
                $mrp = (float) ($row['mrp'] ?? $product->mrp);
                $subtotal = round(($paidSmall / max(1, $product->pack_conversion)) * $unitPrice, 2);
                $gross += $subtotal;

                $preparedItems[] = [
                    'product' => $product,
                    'batch_no' => (string) ($row['batch_no'] ?? 'B-'.now()->format('ymd')),
                    'expiry_date' => $row['expiry_date'] ?? now()->addMonths(18)->toDateString(),
                    'big_qty' => $bigQty,
                    'small_qty' => $smallQty,
                    'bonus_big_qty' => $bonusBig,
                    'paid_small' => $paidSmall,
                    'bonus_small' => $bonusSmall,
                    'unit_price' => $unitPrice,
                    'mrp' => $mrp,
                    'subtotal' => $subtotal,
                ];
            }

            $discountType = DiscountType::from((string) ($data['discount_type'] ?? 'flat'));
            $discountVal = (float) ($data['discount_value'] ?? 0);
            $discountAmount = $discountType->compute($gross, $discountVal);

            $splType = DiscountType::from((string) ($data['spl_discount_type'] ?? 'flat'));
            $splVal = (float) ($data['spl_discount_value'] ?? 0);
            $splAmount = $splType->compute(max(0, $gross - $discountAmount), $splVal);

            $grandTotal = round(max(0, $gross - $discountAmount - $splAmount), 2);
            $paidAmount = round(min($grandTotal, max(0, (float) ($data['paid_amount'] ?? 0))), 2);
            $dueAmount = round(max(0, $grandTotal - $paidAmount), 2);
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

            $purchase = Purchase::query()->create([
                'company_id' => 1,
                'supplier_id' => $supplier->id,
                'payment_account_id' => $paymentAccountId,
                'purchase_type' => $purchaseType,
                'invoice_no' => $invoiceNo,
                'reference_bill_no' => $data['reference_bill_no'] ?? null,
                'date' => $date,
                'gross_amount' => round($gross, 2),
                'discount_type' => $discountType,
                'discount_value' => $discountVal,
                'discount_amount' => $discountAmount,
                'spl_discount_type' => $splType,
                'spl_discount_value' => $splVal,
                'spl_discount_amount' => $splAmount,
                'grand_total' => $grandTotal,
                'paid_amount' => $paidAmount,
                'due_amount' => $dueAmount,
                'created_by' => $data['created_by'] ?? null,
            ]);

            $movementType = $purchaseType === 'instant' ? MovementType::InstantPurchase : MovementType::Purchase;

            foreach ($preparedItems as $item) {
                $batch = $this->inventoryService->addBatchStock(
                    product: $item['product'],
                    supplierId: $supplier->id,
                    batchNo: $item['batch_no'],
                    expiryDate: $item['expiry_date'],
                    paidSmallQty: $item['paid_small'],
                    bonusSmallQty: $item['bonus_small'],
                    unitCost: $item['unit_price'],
                    movementType: $movementType,
                    invoiceNo: $invoiceNo,
                    date: $date,
                );

                PurchaseItem::query()->create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $item['product']->id,
                    'batch_id' => $batch->id,
                    'batch_no' => $batch->batch_no,
                    'expiry_date' => $item['expiry_date'],
                    'big_qty' => $item['big_qty'],
                    'small_qty' => $item['small_qty'],
                    'bonus_big_qty' => $item['bonus_big_qty'],
                    'unit_price' => $item['unit_price'],
                    'mrp' => $item['mrp'],
                    'subtotal' => $item['subtotal'],
                ]);
            }

            if ($grandTotal > 0) {
                $supplierAccountId = $supplier->account_id ?? $this->accountingService->accountIdByKey('payables');
                $lines = [
                    ['account_id' => $this->accountingService->accountIdByKey('purchase'), 'debit' => $grandTotal, 'credit' => 0.0],
                ];
                if ($paidAmount > 0 && $paymentAccountId !== null) {
                    $lines[] = ['account_id' => $paymentAccountId, 'debit' => 0.0, 'credit' => $paidAmount];
                }
                if ($dueAmount > 0) {
                    $lines[] = ['account_id' => $supplierAccountId, 'debit' => 0.0, 'credit' => $dueAmount];
                }

                $this->accountingService->postBalancedVoucher(
                    VoucherType::Purchase,
                    [
                        'company_id' => 1,
                        'date' => $date,
                        'reference' => $invoiceNo,
                        'narration' => "Purchase from {$supplier->name} ({$invoiceNo})",
                        'source_type' => Purchase::class,
                        'source_id' => $purchase->id,
                        'created_by' => $data['created_by'] ?? null,
                        'invoice_prefix' => 'PUR',
                    ],
                    $lines,
                );
            }

            Cache::forget(DashboardService::CACHE_KEY);

            return $purchase->load(['supplier:id,name', 'items.product:id,name,code']);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function autoRequisitionCandidates(int $supplierId): array
    {
        return Product::query()
            ->with(['bigUnit:id,name'])
            ->where('supplier_id', $supplierId)
            ->where('is_active', true)
            ->whereRaw('stock_small_qty <= (alert_quantity * pack_conversion)')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $p): array => [
                'product_id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'unit_name' => $p->bigUnit->name,
                'current_stock' => $p->bigStockFloat(),
                'alert_quantity' => $p->alert_quantity,
                'big_qty' => max(1, $p->auto_order_quantity),
                'unit_price' => (float) $p->unit_price,
                'subtotal' => round(max(1, $p->auto_order_quantity) * (float) $p->unit_price, 2),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createRequisition(array $data): PurchaseRequisition
    {
        return DB::transaction(function () use ($data): PurchaseRequisition {
            $invoiceNo = sprintf('REQ-%s-%s', now()->format('ymd'), strtoupper(substr(uniqid(), -5)));
            $total = 0.0;
            $items = [];

            foreach ($data['items'] as $row) {
                $product = Product::query()->findOrFail((int) $row['product_id']);
                $bigQty = (int) ($row['big_qty'] ?? 0);
                $smallQty = (int) ($row['small_qty'] ?? 0);
                $price = (float) ($row['unit_price'] ?? $product->unit_price);
                $sub = round(($product->toSmallUnits($bigQty, $smallQty) / max(1, $product->pack_conversion)) * $price, 2);
                $total += $sub;

                $items[] = [
                    'product_id' => $product->id,
                    'big_qty' => $bigQty,
                    'small_qty' => $smallQty,
                    'unit_price' => $price,
                    'subtotal' => $sub,
                ];
            }

            $requisition = PurchaseRequisition::query()->create([
                'company_id' => 1,
                'supplier_id' => (int) $data['supplier_id'],
                'invoice_no' => $invoiceNo,
                'date' => $data['date'],
                'requisition_type' => $data['requisition_type'] ?? 'manual',
                'status' => 'pending',
                'total_amount' => round($total, 2),
                'created_by' => $data['created_by'] ?? null,
            ]);

            foreach ($items as $item) {
                PurchaseRequisitionItem::query()->create([
                    'purchase_requisition_id' => $requisition->id,
                    ...$item,
                ]);
            }

            return $requisition->load(['supplier:id,name', 'items.product:id,name,code']);
        });
    }
}
