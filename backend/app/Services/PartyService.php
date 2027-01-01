<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PartyType;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\AccountSubsidiary;
use App\Models\Party;
use App\Models\PartyPayment;
use App\Models\Purchase;
use App\Models\Sale;
use App\Support\DbSearch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PartyService
{
    public function __construct(private readonly AccountingService $accountingService) {}

    /**
     * @return Collection<int, Party>
     */
    public function list(?string $type = null, ?string $search = null): Collection
    {
        $op = DbSearch::likeOperator();
        $parties = Party::query()
            ->with('account:id,code,name')
            ->when(filled($type), fn ($q) => $q->where('type', $type))
            ->when(filled($search), function ($q) use ($search, $op): void {
                $like = '%'.trim((string) $search).'%';
                $q->where(fn ($nested) => $nested->where('name', $op, $like)->orWhere('mobile', $op, $like));
            })
            ->where('is_active', true)
            ->orderByDesc('is_walk_in')
            ->orderBy('name')
            ->get();

        return $this->attachCurrentDues($parties);
    }

    /**
     * Compute dues in 3 batched aggregate queries instead of N+1 round-trips per party.
     *
     * @param  Collection<int, Party>  $parties
     * @return Collection<int, Party>
     */
    private function attachCurrentDues(Collection $parties): Collection
    {
        if ($parties->isEmpty()) {
            return $parties;
        }

        $customerIds = $parties->where('type', PartyType::Customer)->pluck('id')->all();
        $supplierIds = $parties->where('type', PartyType::Supplier)->pluck('id')->all();
        $allIds = $parties->pluck('id')->all();

        $salesDue = $customerIds === []
            ? collect()
            : Sale::query()
                ->whereIn('customer_id', $customerIds)
                ->groupBy('customer_id')
                ->selectRaw('customer_id, COALESCE(SUM(due_amount), 0) as total')
                ->pluck('total', 'customer_id');

        $purchaseDue = $supplierIds === []
            ? collect()
            : Purchase::query()
                ->whereIn('supplier_id', $supplierIds)
                ->groupBy('supplier_id')
                ->selectRaw('supplier_id, COALESCE(SUM(due_amount), 0) as total')
                ->pluck('total', 'supplier_id');

        $payments = PartyPayment::query()
            ->whereIn('party_id', $allIds)
            ->groupBy(['party_id', 'direction'])
            ->selectRaw('party_id, direction, COALESCE(SUM(amount), 0) as total')
            ->get()
            ->groupBy('party_id');

        return $parties->map(function (Party $party) use ($salesDue, $purchaseDue, $payments): Party {
            $partyPayments = $payments->get($party->id, collect());
            if ($party->type === PartyType::Customer) {
                $invoicedDue = (float) ($salesDue->get($party->id) ?? 0);
                $collected = (float) ($partyPayments->firstWhere('direction', 'collection')?->total ?? 0);
                $due = round(max(0, (float) $party->opening_balance + $invoicedDue - $collected), 2);
            } else {
                $billedDue = (float) ($purchaseDue->get($party->id) ?? 0);
                $paid = (float) ($partyPayments->firstWhere('direction', 'supplier_payment')?->total ?? 0);
                $due = round(max(0, (float) $party->opening_balance + $billedDue - $paid), 2);
            }

            $party->setAttribute('current_due', $due);

            return $party;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Party
    {
        return DB::transaction(function () use ($data): Party {
            $type = PartyType::from((string) $data['type']);
            $subsidiaryName = $type === PartyType::Customer ? 'Trading Acc Receivables' : 'Trading Acc Payable';

            $subsidiary = AccountSubsidiary::query()
                ->where('name', $subsidiaryName)
                ->firstOrFail();

            $codePrefix = $type === PartyType::Customer ? 'AR' : 'AP';
            $account = Account::query()->create([
                'account_subsidiary_id' => $subsidiary->id,
                'code' => $codePrefix.'-'.strtoupper(substr(uniqid(), -5)),
                'name' => trim((string) $data['name']),
                'opening_balance' => (float) ($data['opening_balance'] ?? 0),
                'is_payment_account' => false,
                'is_system' => false,
            ]);

            $party = Party::query()->create([
                'company_id' => 1,
                'account_id' => $account->id,
                'type' => $type,
                'name' => trim((string) $data['name']),
                'short_name' => $data['short_name'] ?? trim((string) $data['name']),
                'mobile' => $data['mobile'] ?? null,
                'email' => $data['email'] ?? null,
                'address' => $data['address'] ?? null,
                'bin_no' => $data['bin_no'] ?? null,
                'opening_balance' => (float) ($data['opening_balance'] ?? 0),
            ]);

            $this->accountingService->invalidateCache();

            return $party->load('account:id,code,name');
        });
    }

    public function currentDue(Party $party): float
    {
        if ($party->type === PartyType::Customer) {
            $invoicedDue = (float) Sale::query()
                ->where('customer_id', $party->id)
                ->sum('due_amount');
            $collected = (float) PartyPayment::query()
                ->where('party_id', $party->id)
                ->where('direction', 'collection')
                ->sum('amount');

            return round(max(0, (float) $party->opening_balance + $invoicedDue - $collected), 2);
        }

        $billedDue = (float) Purchase::query()
            ->where('supplier_id', $party->id)
            ->sum('due_amount');
        $paid = (float) PartyPayment::query()
            ->where('party_id', $party->id)
            ->where('direction', 'supplier_payment')
            ->sum('amount');

        return round(max(0, (float) $party->opening_balance + $billedDue - $paid), 2);
    }

    /**
     * @param  array{party_id: int, payment_account_id: int, date: string, amount: float, remarks?: string|null, created_by?: int|null}  $data
     */
    public function recordPayment(string $direction, array $data): PartyPayment
    {
        return DB::transaction(function () use ($direction, $data): PartyPayment {
            /** @var Party $party */
            $party = Party::query()->lockForUpdate()->findOrFail((int) $data['party_id']);
            $amount = round((float) $data['amount'], 2);

            if ($direction === 'collection' && $party->type !== PartyType::Customer) {
                throw ValidationException::withMessages(['party_id' => ['Collections can only be recorded for customers.']]);
            }
            if ($direction === 'supplier_payment' && $party->type !== PartyType::Supplier) {
                throw ValidationException::withMessages(['party_id' => ['Supplier payments can only be recorded for suppliers.']]);
            }

            $validPaymentAccount = Account::query()
                ->where('id', (int) $data['payment_account_id'])
                ->where('is_payment_account', true)
                ->where('is_active', true)
                ->exists();
            if (! $validPaymentAccount) {
                throw ValidationException::withMessages(['payment_account_id' => ['Selected payment account is invalid or inactive.']]);
            }

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => ['Amount must be greater than zero.']]);
            }

            $partyAccountId = $party->account_id ?? (
                $direction === 'collection'
                    ? $this->accountingService->accountIdByKey('receivables')
                    : $this->accountingService->accountIdByKey('payables')
            );

            $lines = $direction === 'collection'
                ? [
                    ['account_id' => (int) $data['payment_account_id'], 'debit' => $amount, 'credit' => 0.0],
                    ['account_id' => $partyAccountId, 'debit' => 0.0, 'credit' => $amount],
                ]
                : [
                    ['account_id' => $partyAccountId, 'debit' => $amount, 'credit' => 0.0],
                    ['account_id' => (int) $data['payment_account_id'], 'debit' => 0.0, 'credit' => $amount],
                ];

            $voucher = $this->accountingService->postBalancedVoucher(
                $direction === 'collection' ? VoucherType::Collection : VoucherType::SupplierPayment,
                [
                    'company_id' => 1,
                    'date' => $data['date'],
                    'narration' => $data['remarks'] ?? ($direction === 'collection' ? "Customer due collection: {$party->name}" : "Supplier payment: {$party->name}"),
                    'created_by' => $data['created_by'] ?? null,
                    'invoice_prefix' => $direction === 'collection' ? 'COL' : 'PAY',
                ],
                $lines,
            );

            return PartyPayment::query()->create([
                'company_id' => 1,
                'party_id' => $party->id,
                'payment_account_id' => (int) $data['payment_account_id'],
                'voucher_id' => $voucher->id,
                'direction' => $direction,
                'invoice_no' => $voucher->invoice_no,
                'date' => $data['date'],
                'amount' => $amount,
                'remarks' => $data['remarks'] ?? null,
                'created_by' => $data['created_by'] ?? null,
            ])->load(['party:id,name,mobile', 'paymentAccount:id,name']);
        });
    }
}
