<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\VoucherType;
use App\Http\Requests\Accounting\AccountRequest;
use App\Http\Requests\Accounting\VoucherRequest;
use App\Models\Account;
use App\Models\Voucher;
use App\Services\AccountingService;
use App\Support\ErpCache;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class AccountingController
{
    use ApiResponse;

    public function __construct(private readonly AccountingService $accountingService) {}

    public function chartOfAccounts(): JsonResponse
    {
        return $this->success($this->accountingService->chartOfAccounts());
    }

    public function accountsList(Request $request): JsonResponse
    {
        $paymentOnly = $request->query('payment_only') === '1';
        $cacheKey = $paymentOnly ? 'erp.accounts.list.payment' : 'erp.accounts.list.all';

        $accounts = Cache::remember($cacheKey, now()->addMinutes(15), static fn (): array => Account::query()
            ->with('subsidiary.control.group')
            ->when($paymentOnly, fn ($q) => $q->where('is_payment_account', true))
            ->where('is_active', true)
            ->orderBy('code')
            ->get()
            ->map(fn (Account $a): array => [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'group' => $a->subsidiary->control->group->name,
                'control' => $a->subsidiary->control->name,
                'subsidiary' => $a->subsidiary->name,
                'is_payment_account' => $a->is_payment_account,
                'opening_balance' => (float) $a->opening_balance,
            ])
            ->all());

        return $this->success($accounts);
    }

    public function storeAccount(AccountRequest $request): JsonResponse
    {
        $data = $request->validated();
        $account = Account::query()->create([
            'account_subsidiary_id' => (int) $data['account_subsidiary_id'],
            'code' => 'ACC-'.strtoupper(substr(uniqid(), -5)),
            'name' => trim((string) $data['name']),
            'opening_balance' => (float) ($data['opening_balance'] ?? 0),
            'is_payment_account' => (bool) ($data['is_payment_account'] ?? false),
            'is_system' => false,
        ]);

        $this->accountingService->invalidateCache();

        return $this->created($account, 'Ledger account created.');
    }

    public function vouchersIndex(Request $request): JsonResponse
    {
        $type = $request->query('voucher_type') ? (string) $request->query('voucher_type') : '';
        $vouchers = ErpCache::remember('accounting', 'vouchers.'.$type, 180, static fn (): array => Voucher::query()
            ->with('entries.account:id,code,name')
            ->when($type !== '', fn ($q) => $q->where('voucher_type', $type))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Voucher $v): array => [
                'id' => $v->id,
                'invoice_no' => $v->invoice_no,
                'voucher_type' => $v->voucher_type->value,
                'date' => $v->date->toDateString(),
                'reference' => $v->reference,
                'narration' => $v->narration,
                'total_amount' => (float) $v->total_amount,
                'status' => $v->status,
                'entries' => $v->entries->map(fn ($e): array => [
                    'account_name' => $e->account->name,
                    'account_code' => $e->account->code,
                    'debit' => (float) $e->debit,
                    'credit' => (float) $e->credit,
                ])->all(),
            ])
            ->all());

        return $this->success($vouchers);
    }

    public function vouchersStore(VoucherRequest $request): JsonResponse
    {
        $data = $request->validated();
        $voucher = $this->accountingService->postBalancedVoucher(
            VoucherType::from((string) $data['voucher_type']),
            [
                'company_id' => 1,
                'date' => $data['date'],
                'reference' => $data['reference'] ?? null,
                'narration' => $data['narration'],
                'created_by' => $request->user()?->id,
            ],
            $data['entries'],
        );

        return $this->created([
            'id' => $voucher->id,
            'invoice_no' => $voucher->invoice_no,
            'total_amount' => (float) $voucher->total_amount,
        ], 'Balanced voucher posted to general ledger.');
    }

    public function trialBalance(Request $request): JsonResponse
    {
        return $this->success($this->accountingService->trialBalance($request->only(['from_date', 'to_date'])));
    }

    public function incomeStatement(Request $request): JsonResponse
    {
        return $this->success($this->accountingService->incomeStatement($request->only(['from_date', 'to_date'])));
    }

    public function balanceSheet(Request $request): JsonResponse
    {
        return $this->success($this->accountingService->balanceSheet($request->query('to_date') ? (string) $request->query('to_date') : null));
    }

    public function accountLedger(Request $request): JsonResponse
    {
        $accountId = (int) $request->query('account_id', 0);
        if ($accountId <= 0) {
            return $this->success(null);
        }

        return $this->success($this->accountingService->accountLedger(
            $accountId,
            $request->query('from_date') ? (string) $request->query('from_date') : null,
            $request->query('to_date') ? (string) $request->query('to_date') : null,
        ));
    }
}
