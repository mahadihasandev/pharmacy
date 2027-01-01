<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Party\PartyPaymentRequest;
use App\Http\Requests\Party\PartyRequest;
use App\Http\Resources\PartyResource;
use App\Models\Party;
use App\Models\PartyPayment;
use App\Services\PartyService;
use App\Support\ErpCache;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class PartyController
{
    use ApiResponse;

    public function __construct(private readonly PartyService $partyService) {}

    public function index(Request $request): JsonResponse
    {
        $type = $request->query('type') ? (string) $request->query('type') : null;
        $search = $request->query('search') ? (string) $request->query('search') : null;

        if ($search === null && in_array($type, [null, 'customer', 'supplier'], true)) {
            $cacheKey = 'erp.parties.'.($type ?? 'all');
            $rows = Cache::remember(
                $cacheKey,
                now()->addMinutes(5),
                fn (): array => PartyResource::collection($this->partyService->list($type, null))->resolve(),
            );

            return $this->success($rows);
        }

        return $this->success(PartyResource::collection($this->partyService->list($type, $search)));
    }

    public function store(PartyRequest $request): JsonResponse
    {
        $data = $request->validated();

        // POS-only cashiers may only quick-add customers with zero opening balance
        if (! $request->user()?->hasPermission('parties.manage')) {
            if (($data['type'] ?? '') !== 'customer') {
                abort(403, 'You only have permission to add customers from POS.');
            }
            if ((float) ($data['opening_balance'] ?? 0) > 0) {
                abort(403, 'You do not have permission to set opening balances.');
            }
            $data['opening_balance'] = 0;
        }

        $party = $this->partyService->create($data);

        return $this->created(new PartyResource($party), 'Party created and linked to Chart of Accounts.');
    }

    public function update(PartyRequest $request, Party $party): JsonResponse
    {
        if ($party->is_walk_in) {
            abort(403, 'System walk-in customer cannot be modified.');
        }

        $data = $request->validated();
        unset($data['type'], $data['opening_balance']);

        $party->update($data);
        if ($party->account_id && isset($data['name'])) {
            $party->account()->update(['name' => $party->name]);
            ErpCache::bump('accounting');
        }
        Cache::forget('erp.parties.all');
        Cache::forget('erp.parties.customer');
        Cache::forget('erp.parties.supplier');
        ErpCache::bump('parties');
        ErpCache::bump('reports');

        return $this->success(new PartyResource($party->fresh('account:id,code,name')), 'Party updated.');
    }

    public function paymentsIndex(Request $request): JsonResponse
    {
        $direction = (string) $request->query('direction', 'collection');
        if (
            $direction === 'supplier_payment'
            && ! $request->user()?->hasPermission('parties.manage')
            && ! $request->user()?->hasPermission('accounting.manage')
        ) {
            abort(403, 'You do not have permission to view supplier payments.');
        }
        $payments = ErpCache::remember('parties', 'payments.'.$direction, 180, static fn (): array => PartyPayment::query()
            ->with(['party:id,name,mobile', 'paymentAccount:id,name'])
            ->where('direction', $direction)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (PartyPayment $p): array => [
                'id' => $p->id,
                'invoice_no' => $p->invoice_no,
                'date' => $p->date->toDateString(),
                'party_id' => $p->party_id,
                'party_name' => $p->party->name,
                'payment_account' => $p->paymentAccount->name,
                'amount' => (float) $p->amount,
                'remarks' => $p->remarks,
            ])
            ->all());

        return $this->success($payments);
    }

    public function recordPayment(PartyPaymentRequest $request, string $direction): JsonResponse
    {
        if (! in_array($direction, ['collection', 'supplier_payment'], true)) {
            abort(404);
        }

        $payment = $this->partyService->recordPayment($direction, [
            ...$request->validated(),
            'created_by' => $request->user()?->id,
        ]);

        return $this->created([
            'id' => $payment->id,
            'invoice_no' => $payment->invoice_no,
            'date' => $payment->date->toDateString(),
            'party_name' => $payment->party->name,
            'payment_account' => $payment->paymentAccount->name,
            'amount' => (float) $payment->amount,
        ], $direction === 'collection' ? 'Customer due collected.' : 'Supplier payment recorded.');
    }
}
