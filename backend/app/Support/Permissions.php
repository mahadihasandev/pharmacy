<?php

declare(strict_types=1);

namespace App\Support;

final class Permissions
{
    /**
     * @return array<int, array{key: string, label: string, group: string, description: string}>
     */
    public static function catalog(): array
    {
        return [
            ['key' => 'dashboard.view', 'label' => 'Dashboard', 'group' => 'Overview', 'description' => 'View KPI summary, alerts, and overview metrics'],
            ['key' => 'pos.access', 'label' => 'POS Terminal', 'group' => 'Operations', 'description' => 'Use POS billing, holds, and quick customer creation'],
            ['key' => 'sales.manage', 'label' => 'Sales & Returns', 'group' => 'Operations', 'description' => 'View sales invoices, process returns, and collect dues'],
            ['key' => 'purchases.manage', 'label' => 'Purchases', 'group' => 'Operations', 'description' => 'Record supplier purchases and auto requisitions'],
            ['key' => 'products.manage', 'label' => 'Medicines & Catalog', 'group' => 'Inventory', 'description' => 'Create/edit products and master dictionaries'],
            ['key' => 'inventory.manage', 'label' => 'Stock & Batches', 'group' => 'Inventory', 'description' => 'View stock valuation, expiry batches, and adjust stock'],
            ['key' => 'parties.manage', 'label' => 'Customers & Suppliers', 'group' => 'Parties', 'description' => 'Manage customer/supplier ledgers and pay suppliers'],
            ['key' => 'accounting.manage', 'label' => 'Accounting & COA', 'group' => 'Finance', 'description' => 'View COA, post vouchers, and view financial statements'],
            ['key' => 'reports.view', 'label' => 'Business Analytics', 'group' => 'Reports', 'description' => 'Access profit, stock alert, and due customer reports'],
            ['key' => 'settings.manage', 'label' => 'Company Settings', 'group' => 'System', 'description' => 'Update organization profile and tax identifiers'],
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function allKeys(): array
    {
        return array_column(self::catalog(), 'key');
    }

    /**
     * @return array<int, string>
     */
    public static function designations(): array
    {
        return [
            'Owner / Managing Director',
            'Chief Pharmacist',
            'Staff Pharmacist',
            'POS Cashier',
            'Accounts Officer',
            'Inventory Manager',
            'Branch Supervisor',
        ];
    }
}
