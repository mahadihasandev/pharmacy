<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\BalanceType;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\AccountGroup;
use App\Models\Voucher;
use App\Models\VoucherEntry;
use App\Support\ErpCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AccountingService
{
    public const COA_CACHE_KEY = 'erp.coa.tree';

    public function accountIdByKey(string $systemKey): int
    {
        /** @var array<string, int> $map */
        $map = Cache::remember('erp.accounts.system_keys', now()->addMinutes(30), fn (): array => Account::query()
            ->whereNotNull('system_key')
            ->pluck('id', 'system_key')
            ->all());

        if (! isset($map[$systemKey])) {
            throw ValidationException::withMessages([
                'account' => ["System ledger account '{$systemKey}' is not configured."],
            ]);
        }

        return (int) $map[$systemKey];
    }

    /**
     * @param  array{
     *   company_id: int,
     *   date: string,
     *   reference?: string|null,
     *   narration?: string|null,
     *   status?: string,
     *   source_type?: string|null,
     *   source_id?: int|null,
     *   created_by?: int|null,
     *   invoice_prefix?: string
     * }  $header
     * @param  array<int, array{account_id: int, debit: float, credit: float, narration?: string|null}>  $lines
     */
    public function postBalancedVoucher(VoucherType $type, array $header, array $lines): Voucher
    {
        $filtered = array_values(array_filter(
            $lines,
            fn (array $line): bool => round((float) $line['debit'], 2) > 0 || round((float) $line['credit'], 2) > 0,
        ));

        if ($filtered === []) {
            throw ValidationException::withMessages([
                'entries' => ['Voucher must contain at least one non-zero entry line.'],
            ]);
        }

        $totalDebit = round(array_sum(array_map(fn (array $l): float => (float) $l['debit'], $filtered)), 2);
        $totalCredit = round(array_sum(array_map(fn (array $l): float => (float) $l['credit'], $filtered)), 2);

        if (abs($totalDebit - $totalCredit) > 0.01) {
            throw ValidationException::withMessages([
                'entries' => ["Double-entry imbalance: Debit ({$totalDebit}) must equal Credit ({$totalCredit})."],
            ]);
        }

        return DB::transaction(function () use ($type, $header, $filtered, $totalDebit): Voucher {
            $prefix = $header['invoice_prefix'] ?? strtoupper(substr($type->value, 0, 3));
            $invoiceNo = sprintf('%s-%s-%s', $prefix, now()->format('ymd'), strtoupper(substr(uniqid('', true), -5)));

            $voucher = Voucher::query()->create([
                'company_id' => $header['company_id'],
                'voucher_type' => $type,
                'invoice_no' => $invoiceNo,
                'date' => $header['date'],
                'reference' => $header['reference'] ?? null,
                'narration' => $header['narration'] ?? null,
                'total_amount' => $totalDebit,
                'status' => $header['status'] ?? 'posted',
                'source_type' => $header['source_type'] ?? null,
                'source_id' => $header['source_id'] ?? null,
                'created_by' => $header['created_by'] ?? null,
            ]);

            foreach ($filtered as $line) {
                VoucherEntry::query()->create([
                    'voucher_id' => $voucher->id,
                    'account_id' => (int) $line['account_id'],
                    'date' => $header['date'],
                    'narration' => $line['narration'] ?? $header['narration'] ?? null,
                    'debit' => round((float) $line['debit'], 2),
                    'credit' => round((float) $line['credit'], 2),
                ]);
            }

            $this->invalidateCache();

            return $voucher->load('entries.account:id,code,name');
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function chartOfAccounts(): array
    {
        return Cache::remember(self::COA_CACHE_KEY, now()->addMinutes(5), function (): array {
            $totals = $this->accountActivityTotals();

            return AccountGroup::query()
                ->with([
                    'controls.subsidiaries.accounts' => fn ($q) => $q->orderBy('code'),
                ])
                ->orderBy('id')
                ->get()
                ->map(function (AccountGroup $group) use ($totals): array {
                    $isDebitNormal = $group->balance_type === BalanceType::Debit;

                    return [
                        'id' => $group->id,
                        'name' => $group->name,
                        'balance_type' => $group->balance_type->value,
                        'controls' => $group->controls->map(fn ($control): array => [
                            'id' => $control->id,
                            'name' => $control->name,
                            'subsidiaries' => $control->subsidiaries->map(fn ($sub): array => [
                                'id' => $sub->id,
                                'name' => $sub->name,
                                'accounts' => $sub->accounts->map(function (Account $account) use ($totals, $isDebitNormal): array {
                                    $act = $totals[$account->id] ?? ['debit' => 0.0, 'credit' => 0.0];
                                    $net = $isDebitNormal
                                        ? (float) $account->opening_balance + $act['debit'] - $act['credit']
                                        : (float) $account->opening_balance + $act['credit'] - $act['debit'];

                                    return [
                                        'id' => $account->id,
                                        'code' => $account->code,
                                        'name' => $account->name,
                                        'opening_balance' => (float) $account->opening_balance,
                                        'is_payment_account' => $account->is_payment_account,
                                        'is_system' => $account->is_system,
                                        'balance' => round($net, 2),
                                    ];
                                })->values()->all(),
                            ])->values()->all(),
                        ])->values()->all(),
                    ];
                })
                ->values()
                ->all();
        });
    }

    /**
     * @param  array{from_date?: string|null, to_date?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function trialBalance(array $filters): array
    {
        $from = $filters['from_date'] ?? null;
        $to = $filters['to_date'] ?? null;
        $key = 'tb.'.md5((string) $from.'|'.(string) $to);

        return ErpCache::remember('accounting', $key, 180, function () use ($from, $to): array {
            $totals = $this->accountActivityTotals($from, $to);
            $rows = [];
            $grandDebit = 0.0;
            $grandCredit = 0.0;

            $accounts = Account::query()
                ->with('subsidiary.control.group')
                ->where('is_active', true)
                ->orderBy('code')
                ->get();

            foreach ($accounts as $account) {
                $group = $account->subsidiary->control->group;
                $isDebitNormal = $group->balance_type === BalanceType::Debit;
                $act = $totals[$account->id] ?? ['debit' => 0.0, 'credit' => 0.0];
                $opening = (float) $account->opening_balance;
                $raw = $isDebitNormal
                    ? $opening + $act['debit'] - $act['credit']
                    : $opening + $act['credit'] - $act['debit'];

                $debit = 0.0;
                $credit = 0.0;
                if ($isDebitNormal) {
                    if ($raw >= 0) {
                        $debit = round($raw, 2);
                    } else {
                        $credit = round(abs($raw), 2);
                    }
                } else {
                    if ($raw >= 0) {
                        $credit = round($raw, 2);
                    } else {
                        $debit = round(abs($raw), 2);
                    }
                }

                if ($debit === 0.0 && $credit === 0.0) {
                    continue;
                }

                $grandDebit += $debit;
                $grandCredit += $credit;

                $rows[] = [
                    'account_id' => $account->id,
                    'code' => $account->code,
                    'name' => $account->name,
                    'group' => $group->name,
                    'control' => $account->subsidiary->control->name,
                    'subsidiary' => $account->subsidiary->name,
                    'debit' => $debit,
                    'credit' => $credit,
                ];
            }

            return [
                'rows' => $rows,
                'total_debit' => round($grandDebit, 2),
                'total_credit' => round($grandCredit, 2),
            ];
        });
    }

    /**
     * @param  array{from_date?: string|null, to_date?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function incomeStatement(array $filters): array
    {
        $cacheKey = 'income.'.md5(json_encode($filters) ?: '');

        return ErpCache::remember('accounting', $cacheKey, 180, function () use ($filters): array {
            $totals = $this->accountActivityTotals($filters['from_date'] ?? null, $filters['to_date'] ?? null);
            $accounts = Account::query()->with('subsidiary.control.group')->get();

            $sales = 0.0;
            $salesReturn = 0.0;
            $purchases = 0.0;
            $purchaseReturn = 0.0;
            $operatingExpenses = 0.0;
            $otherIncome = 0.0;
            $financialExpenses = 0.0;

            foreach ($accounts as $account) {
                $act = $totals[$account->id] ?? ['debit' => 0.0, 'credit' => 0.0];
                $groupName = $account->subsidiary->control->group->name;
                $controlName = $account->subsidiary->control->name;

                if ($account->system_key === 'sales') {
                    $sales += $act['credit'] - $act['debit'];
                } elseif ($account->system_key === 'sales_return' || $groupName === 'Sales Return') {
                    $salesReturn += $act['debit'] - $act['credit'];
                } elseif ($account->system_key === 'purchase' || $groupName === 'Purchase') {
                    $purchases += $act['debit'] - $act['credit'];
                } elseif ($account->system_key === 'purchase_return' || $groupName === 'Purchase Return') {
                    $purchaseReturn += $act['credit'] - $act['debit'];
                } elseif ($groupName === 'Revenue') {
                    $otherIncome += $act['credit'] - $act['debit'];
                } elseif ($groupName === 'Expenses') {
                    if (str_contains(strtolower($controlName), 'interest')) {
                        $financialExpenses += $act['debit'] - $act['credit'];
                    } else {
                        $operatingExpenses += $act['debit'] - $act['credit'];
                    }
                }
            }

            $netSales = round($sales - $salesReturn, 2);
            $cogs = round($purchases - $purchaseReturn, 2);
            $grossProfit = round($netSales - $cogs, 2);
            $operatingProfit = round($grossProfit - $operatingExpenses, 2);
            $ebit = round($operatingProfit + $otherIncome, 2);
            $netProfit = round($ebit - $financialExpenses, 2);

            return [
                'lines' => [
                    ['label' => 'Sales Revenue', 'amount' => round($sales, 2), 'type' => 'line'],
                    ['label' => 'Less: Sales Return', 'amount' => round($salesReturn, 2), 'type' => 'deduct'],
                    ['label' => 'Net Sales', 'amount' => $netSales, 'type' => 'subtotal'],
                    ['label' => 'Less: Cost of Purchases (Net)', 'amount' => $cogs, 'type' => 'deduct'],
                    ['label' => 'Gross Profit', 'amount' => $grossProfit, 'type' => 'subtotal'],
                    ['label' => 'Less: Operating Expenses', 'amount' => round($operatingExpenses, 2), 'type' => 'deduct'],
                    ['label' => 'Operating Profit', 'amount' => $operatingProfit, 'type' => 'subtotal'],
                    ['label' => 'Add: Non-Operating & Service Income', 'amount' => round($otherIncome, 2), 'type' => 'line'],
                    ['label' => 'EBIT (Earnings Before Interest & Tax)', 'amount' => $ebit, 'type' => 'subtotal'],
                    ['label' => 'Less: Financial Expenses', 'amount' => round($financialExpenses, 2), 'type' => 'deduct'],
                    ['label' => 'Net Profit / (Loss)', 'amount' => $netProfit, 'type' => 'total'],
                ],
                'net_profit' => $netProfit,
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function balanceSheet(?string $toDate = null): array
    {
        $cacheKey = 'balance.'.($toDate ?? 'all');

        return ErpCache::remember('accounting', $cacheKey, 180, function () use ($toDate): array {
            $totals = $this->accountActivityTotals(null, $toDate);
            $accounts = Account::query()->with('subsidiary.control.group')->get();
            $income = $this->incomeStatement(['to_date' => $toDate]);

            $assets = 0.0;
            $liabilities = 0.0;
            $equity = 0.0;
            $assetItems = [];
            $liabilityItems = [];
            $equityItems = [];

            foreach ($accounts as $account) {
                $group = $account->subsidiary->control->group;
                $act = $totals[$account->id] ?? ['debit' => 0.0, 'credit' => 0.0];
                $isDebit = $group->balance_type === BalanceType::Debit;
                $balance = round(
                    (float) $account->opening_balance + ($isDebit ? $act['debit'] - $act['credit'] : $act['credit'] - $act['debit']),
                    2
                );

                if ($balance === 0.0) {
                    continue;
                }

                if ($group->name === 'Asset') {
                    $assets += $balance;
                    $assetItems[] = ['name' => $account->name, 'control' => $account->subsidiary->control->name, 'balance' => $balance];
                } elseif ($group->name === 'Accumulated Depreciation') {
                    $assets -= $balance;
                    $assetItems[] = ['name' => $account->name, 'control' => 'Less: Accum. Depreciation', 'balance' => -$balance];
                } elseif ($group->name === 'Liabilities') {
                    $liabilities += $balance;
                    $liabilityItems[] = ['name' => $account->name, 'control' => $account->subsidiary->control->name, 'balance' => $balance];
                } elseif ($group->name === 'Owners Equity') {
                    $equity += $balance;
                    $equityItems[] = ['name' => $account->name, 'control' => $account->subsidiary->control->name, 'balance' => $balance];
                }
            }

            $netProfit = (float) $income['net_profit'];
            $equity += $netProfit;
            $equityItems[] = ['name' => 'Current Period Net Profit / (Loss)', 'control' => 'Retained Earnings', 'balance' => $netProfit];

            return [
                'assets' => $assetItems,
                'total_assets' => round($assets, 2),
                'liabilities' => $liabilityItems,
                'total_liabilities' => round($liabilities, 2),
                'equity' => $equityItems,
                'total_equity' => round($equity, 2),
                'total_liabilities_and_equity' => round($liabilities + $equity, 2),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function accountLedger(int $accountId, ?string $fromDate = null, ?string $toDate = null): array
    {
        $account = Account::query()->with('subsidiary.control.group')->findOrFail($accountId);
        $isDebitNormal = $account->subsidiary->control->group->balance_type === BalanceType::Debit;

        $opening = (float) $account->opening_balance;
        if ($fromDate) {
            $prior = VoucherEntry::query()
                ->where('account_id', $accountId)
                ->whereDate('date', '<', $fromDate)
                ->selectRaw('COALESCE(SUM(debit), 0) as d, COALESCE(SUM(credit), 0) as c')
                ->first();
            $opening += $isDebitNormal
                ? ((float) ($prior->d ?? 0) - (float) ($prior->c ?? 0))
                : ((float) ($prior->c ?? 0) - (float) ($prior->d ?? 0));
        }

        $entries = VoucherEntry::query()
            ->with('voucher:id,invoice_no,voucher_type')
            ->where('account_id', $accountId)
            ->when($fromDate, fn ($q) => $q->whereDate('date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('date', '<=', $toDate))
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $running = round($opening, 2);
        $rows = [];

        foreach ($entries as $entry) {
            $debit = (float) $entry->debit;
            $credit = (float) $entry->credit;
            $running = round($running + ($isDebitNormal ? $debit - $credit : $credit - $debit), 2);

            $rows[] = [
                'id' => $entry->id,
                'date' => $entry->date->toDateString(),
                'voucher_no' => $entry->voucher->invoice_no,
                'voucher_type' => $entry->voucher->voucher_type->value,
                'narration' => $entry->narration,
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $running,
            ];
        }

        return [
            'account' => [
                'id' => $account->id,
                'code' => $account->code,
                'name' => $account->name,
                'balance_type' => $account->subsidiary->control->group->balance_type->value,
            ],
            'opening_balance' => round($opening, 2),
            'closing_balance' => $running,
            'rows' => $rows,
        ];
    }

    public function invalidateCache(): void
    {
        Cache::forget(self::COA_CACHE_KEY);
        Cache::forget('erp.accounts.system_keys');
        Cache::forget('erp.accounts.list.all');
        Cache::forget('erp.accounts.list.payment');
        Cache::forget('erp.parties.all');
        Cache::forget('erp.parties.customer');
        Cache::forget('erp.parties.supplier');
        Cache::forget(DashboardService::CACHE_KEY);
        ErpCache::bump('accounting', 'parties', 'sales', 'purchases', 'reports');
    }

    /**
     * @return array<int, array{debit: float, credit: float}>
     */
    private function accountActivityTotals(?string $fromDate = null, ?string $toDate = null): array
    {
        return VoucherEntry::query()
            ->when($fromDate, fn ($q) => $q->whereDate('date', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('date', '<=', $toDate))
            ->groupBy('account_id')
            ->selectRaw('account_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(credit), 0) as total_credit')
            ->get()
            ->mapWithKeys(fn ($row): array => [
                (int) $row->account_id => [
                    'debit' => (float) $row->total_debit,
                    'credit' => (float) $row->total_credit,
                ],
            ])
            ->all();
    }
}
