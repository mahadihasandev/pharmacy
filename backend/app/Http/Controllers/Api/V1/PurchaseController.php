<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Transaction\PurchaseRequest;
use App\Http\Requests\Transaction\RequisitionRequest;
use App\Models\Purchase;
use App\Models\PurchaseRequisition;
use App\Services\PurchaseService;
use App\Support\ErpCache;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PurchaseController
{
    use ApiResponse;

    public function __construct(private readonly PurchaseService $purchaseService) {}

    public function index(Request $request): JsonResponse
    {
        $isDefault = ! $request->query('purchase_type') && ! $request->query('supplier_id')
            && ! $request->query('from_date') && ! $request->query('to_date');

        $fetcher = static fn (): array => Purchase::query()
            ->with(['supplier:id,name', 'paymentAccount:id,name'])
            ->withCount('items')
            ->when($request->query('purchase_type'), fn ($q, $type) => $q->where('purchase_type', (string) $type))
            ->when($request->query('supplier_id'), fn ($q, $id) => $q->where('supplier_id', (int) $id))
            ->when($request->query('from_date'), fn ($q, $d) => $q->whereDate('date', '>=', (string) $d))
            ->when($request->query('to_date'), fn ($q, $d) => $q->whereDate('date', '<=', (string) $d))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Purchase $p): array => [
                'id' => $p->id,
                'invoice_no' => $p->invoice_no,
                'reference_bill_no' => $p->reference_bill_no,
                'purchase_type' => $p->purchase_type,
                'date' => $p->date->toDateString(),
                'supplier_id' => $p->supplier_id,
                'supplier_name' => $p->supplier->name,
                'payment_account' => $p->paymentAccount?->name,
                'items_count' => $p->items_count,
                'gross_amount' => (float) $p->gross_amount,
                'discount_amount' => (float) ($p->discount_amount + $p->spl_discount_amount),
                'grand_total' => (float) $p->grand_total,
                'paid_amount' => (float) $p->paid_amount,
                'due_amount' => (float) $p->due_amount,
            ])
            ->all();

        $purchases = $isDefault ? ErpCache::remember('purchases', 'list', 180, $fetcher) : $fetcher();

        return $this->success($purchases);
    }

    public function store(PurchaseRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (
            ! $request->user()?->hasPermission('purchases.manage')
            && ($data['purchase_type'] ?? 'individual') !== 'instant'
        ) {
            abort(403, 'Only instant POS restock purchases are permitted without Purchases permission.');
        }

        $purchase = $this->purchaseService->create([
            ...$data,
            'created_by' => $request->user()?->id,
        ]);

        return $this->created([
            'id' => $purchase->id,
            'invoice_no' => $purchase->invoice_no,
            'grand_total' => (float) $purchase->grand_total,
            'paid_amount' => (float) $purchase->paid_amount,
            'due_amount' => (float) $purchase->due_amount,
        ], 'Purchase recorded and stock updated.');
    }

    public function requisitionsIndex(Request $request): JsonResponse
    {
        $status = $request->query('status') ? (string) $request->query('status') : '';
        $requisitions = ErpCache::remember('purchases', 'requisitions.'.$status, 180, static fn (): array => PurchaseRequisition::query()
            ->with('supplier:id,name')
            ->withCount('items')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (PurchaseRequisition $r): array => [
                'id' => $r->id,
                'invoice_no' => $r->invoice_no,
                'date' => $r->date->toDateString(),
                'supplier_id' => $r->supplier_id,
                'supplier_name' => $r->supplier->name,
                'requisition_type' => $r->requisition_type,
                'status' => $r->status,
                'items_count' => $r->items_count,
                'total_amount' => (float) $r->total_amount,
            ])
            ->all());

        return $this->success($requisitions);
    }

    public function autoCandidates(Request $request): JsonResponse
    {
        $supplierId = (int) $request->query('supplier_id', 0);
        if ($supplierId <= 0) {
            return $this->success([]);
        }

        return $this->success($this->purchaseService->autoRequisitionCandidates($supplierId));
    }

    public function requisitionsStore(RequisitionRequest $request): JsonResponse
    {
        $req = $this->purchaseService->createRequisition([
            ...$request->validated(),
            'created_by' => $request->user()?->id,
        ]);

        ErpCache::bump('purchases');

        return $this->created([
            'id' => $req->id,
            'invoice_no' => $req->invoice_no,
            'total_amount' => (float) $req->total_amount,
        ], 'Purchase requisition created.');
    }

    public function updateRequisitionStatus(Request $request, PurchaseRequisition $requisition): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:pending,approved,rejected'],
        ]);

        $requisition->update(['status' => $validated['status']]);
        ErpCache::bump('purchases');

        return $this->success(['id' => $requisition->id, 'status' => $requisition->status], 'Requisition status updated.');
    }
}
