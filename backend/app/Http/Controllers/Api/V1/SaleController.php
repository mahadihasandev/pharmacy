<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Transaction\SaleRequest;
use App\Http\Requests\Transaction\SaleReturnRequest;
use App\Models\PosHold;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\SaleService;
use App\Support\DbSearch;
use App\Support\ErpCache;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SaleController
{
    use ApiResponse;

    public function __construct(private readonly SaleService $saleService) {}

    public function index(Request $request): JsonResponse
    {
        $isDefault = ! $request->query('search') && ! $request->query('from_date') && ! $request->query('to_date');
        $fetcher = static fn (): array => Sale::query()
            ->with(['customer:id,name,mobile', 'paymentAccount:id,name'])
            ->withCount('items')
            ->when($request->query('search'), function ($q, $s): void {
                $op = DbSearch::likeOperator();
                $like = '%'.trim((string) $s).'%';
                $q->where(function ($nested) use ($op, $like): void {
                    $nested->where('invoice_no', $op, $like)
                        ->orWhereHas('customer', fn ($c) => $c->where('name', $op, $like));
                });
            })
            ->when($request->query('from_date'), fn ($q, $d) => $q->whereDate('date', '>=', (string) $d))
            ->when($request->query('to_date'), fn ($q, $d) => $q->whereDate('date', '<=', (string) $d))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Sale $s): array => [
                'id' => $s->id,
                'invoice_no' => $s->invoice_no,
                'sale_channel' => $s->sale_channel,
                'date' => $s->date->toDateString(),
                'customer_id' => $s->customer_id,
                'customer_name' => $s->customer->name,
                'customer_mobile' => $s->customer->mobile,
                'payment_account' => $s->paymentAccount?->name,
                'items_count' => $s->items_count,
                'gross_amount' => (float) $s->gross_amount,
                'discount_amount' => (float) ($s->discount_amount + $s->spl_discount_amount),
                'total_vat' => (float) $s->total_vat,
                'grand_total' => (float) $s->grand_total,
                'total_cost' => (float) $s->total_cost,
                'estimated_profit' => round(((float) $s->grand_total - (float) $s->total_vat) - (float) $s->total_cost, 2),
                'paid_amount' => (float) $s->paid_amount,
                'due_amount' => (float) $s->due_amount,
                'change_amount' => (float) $s->change_amount,
            ])
            ->all();

        $sales = $isDefault ? ErpCache::remember('sales', 'list', 180, $fetcher) : $fetcher();

        return $this->success($sales);
    }

    public function showByInvoice(string $invoiceNo): JsonResponse
    {
        $sale = Sale::query()
            ->with(['customer:id,name,mobile', 'paymentAccount:id,name', 'items.product:id,name,code,pack_conversion,mrp'])
            ->where('invoice_no', trim($invoiceNo))
            ->firstOrFail();

        return $this->success([
            'id' => $sale->id,
            'invoice_no' => $sale->invoice_no,
            'date' => $sale->date->toDateString(),
            'customer' => $sale->customer,
            'payment_account' => $sale->paymentAccount?->name,
            'gross_amount' => (float) $sale->gross_amount,
            'discount_amount' => (float) ($sale->discount_amount + $sale->spl_discount_amount),
            'total_vat' => (float) $sale->total_vat,
            'grand_total' => (float) $sale->grand_total,
            'paid_amount' => (float) $sale->paid_amount,
            'due_amount' => (float) $sale->due_amount,
            'change_amount' => (float) $sale->change_amount,
            'print_without_discount' => (bool) $sale->print_without_discount,
            'items' => $sale->items->map(fn ($item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product->name,
                'product_code' => $item->product->code,
                'big_qty' => $item->big_qty,
                'small_qty' => $item->small_qty,
                'unit_mrp' => (float) $item->unit_mrp,
                'subtotal' => (float) $item->subtotal,
            ]),
        ]);
    }

    public function store(SaleRequest $request): JsonResponse
    {
        $sale = $this->saleService->create([
            ...$request->validated(),
            'created_by' => $request->user()?->id,
        ]);

        return $this->created([
            'id' => $sale->id,
            'invoice_no' => $sale->invoice_no,
            'date' => $sale->date->toDateString(),
            'customer' => $sale->customer,
            'gross_amount' => (float) $sale->gross_amount,
            'discount_amount' => (float) ($sale->discount_amount + $sale->spl_discount_amount),
            'total_vat' => (float) $sale->total_vat,
            'grand_total' => (float) $sale->grand_total,
            'paid_amount' => (float) $sale->paid_amount,
            'due_amount' => (float) $sale->due_amount,
            'change_amount' => (float) $sale->change_amount,
            'print_without_discount' => (bool) $sale->print_without_discount,
            'items' => $sale->items->map(fn ($i): array => [
                'product_name' => $i->product->name,
                'big_qty' => $i->big_qty,
                'small_qty' => $i->small_qty,
                'unit_mrp' => (float) $i->unit_mrp,
                'subtotal' => (float) $i->subtotal,
            ]),
        ], "Sale {$sale->invoice_no} completed.");
    }

    public function holdsIndex(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $holds = ErpCache::remember('pos_holds', "user.{$userId}", 180, static fn (): array => PosHold::query()
            ->with('customer:id,name')
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (PosHold $h): array => [
                'id' => $h->id,
                'customer_id' => $h->customer_id,
                'customer' => $h->customer ? ['id' => $h->customer->id, 'name' => $h->customer->name] : null,
                'reference' => $h->reference,
                'cart_payload' => $h->cart_payload,
            ])
            ->all());

        return $this->success($holds);
    }

    public function holdsStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:parties,id'],
            'reference' => ['nullable', 'string', 'max:80'],
            'cart_payload' => ['required', 'array', 'min:1'],
        ]);

        $hold = PosHold::query()->create([
            'company_id' => 1,
            'user_id' => $request->user()->id,
            'customer_id' => (int) $validated['customer_id'],
            'reference' => $validated['reference'] ?? 'Hold '.now()->format('H:i'),
            'cart_payload' => $validated['cart_payload'],
        ])->load('customer:id,name');

        ErpCache::bump('pos_holds');

        return $this->created($hold, 'Sale put on hold.');
    }

    public function holdsDestroy(Request $request, PosHold $hold): JsonResponse
    {
        if ($hold->user_id !== $request->user()->id) {
            abort(403, 'Unauthorized hold record.');
        }

        $hold->delete();
        ErpCache::bump('pos_holds');

        return $this->success(message: 'Held order removed.');
    }

    public function returnsIndex(): JsonResponse
    {
        $returns = ErpCache::remember('sales', 'returns', 180, static fn (): array => SaleReturn::query()
            ->with(['sale:id,invoice_no', 'customer:id,name'])
            ->withCount('items')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (SaleReturn $r): array => [
                'id' => $r->id,
                'return_no' => $r->return_no,
                'invoice_no' => $r->sale->invoice_no,
                'date' => $r->date->toDateString(),
                'customer_name' => $r->customer->name,
                'items_count' => $r->items_count,
                'total_return_amount' => (float) $r->total_return_amount,
                'reason' => $r->reason,
            ])
            ->all());

        return $this->success($returns);
    }

    public function returnsStore(SaleReturnRequest $request): JsonResponse
    {
        $ret = $this->saleService->createReturn([
            ...$request->validated(),
            'created_by' => $request->user()?->id,
        ]);

        return $this->created([
            'id' => $ret->id,
            'return_no' => $ret->return_no,
            'total_return_amount' => (float) $ret->total_return_amount,
        ], 'Sale return processed and stock restored.');
    }
}
