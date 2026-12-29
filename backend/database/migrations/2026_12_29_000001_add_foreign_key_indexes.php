<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->index('category_id');
            $table->index('generic_id');
            $table->index('product_type_id');
        });

        Schema::table('product_batches', function (Blueprint $table): void {
            $table->index('supplier_id');
        });

        Schema::table('purchase_requisition_items', function (Blueprint $table): void {
            $table->index('purchase_requisition_id');
            $table->index('product_id');
        });

        Schema::table('purchases', function (Blueprint $table): void {
            $table->index('supplier_id');
        });

        Schema::table('purchase_items', function (Blueprint $table): void {
            $table->index('purchase_id');
            $table->index('product_id');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->index('customer_id');
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            $table->index('sale_id');
            $table->index('product_id');
        });

        Schema::table('sale_returns', function (Blueprint $table): void {
            $table->index('sale_id');
            $table->index('customer_id');
        });

        Schema::table('sale_return_items', function (Blueprint $table): void {
            $table->index('sale_return_id');
            $table->index('product_id');
        });

        Schema::table('stock_adjustment_items', function (Blueprint $table): void {
            $table->index('stock_adjustment_id');
            $table->index('product_id');
        });

        Schema::table('party_payments', function (Blueprint $table): void {
            $table->index(['party_id', 'direction']);
        });

        Schema::table('pos_holds', function (Blueprint $table): void {
            $table->index(['company_id', 'user_id']);
        });

        Schema::table('voucher_entries', function (Blueprint $table): void {
            $table->index('voucher_id');
        });
    }

    public function down(): void
    {
        Schema::table('voucher_entries', fn (Blueprint $t) => $t->dropIndex(['voucher_id']));
        Schema::table('pos_holds', fn (Blueprint $t) => $t->dropIndex(['company_id', 'user_id']));
        Schema::table('party_payments', fn (Blueprint $t) => $t->dropIndex(['party_id', 'direction']));
        Schema::table('stock_adjustment_items', fn (Blueprint $t) => $t->dropIndex(['stock_adjustment_id']) && $t->dropIndex(['product_id']));
        Schema::table('sale_return_items', fn (Blueprint $t) => $t->dropIndex(['sale_return_id']) && $t->dropIndex(['product_id']));
        Schema::table('sale_returns', fn (Blueprint $t) => $t->dropIndex(['sale_id']) && $t->dropIndex(['customer_id']));
        Schema::table('sale_items', fn (Blueprint $t) => $t->dropIndex(['sale_id']) && $t->dropIndex(['product_id']));
        Schema::table('sales', fn (Blueprint $t) => $t->dropIndex(['customer_id']));
        Schema::table('purchase_items', fn (Blueprint $t) => $t->dropIndex(['purchase_id']) && $t->dropIndex(['product_id']));
        Schema::table('purchases', fn (Blueprint $t) => $t->dropIndex(['supplier_id']));
        Schema::table('purchase_requisition_items', fn (Blueprint $t) => $t->dropIndex(['purchase_requisition_id']) && $t->dropIndex(['product_id']));
        Schema::table('product_batches', fn (Blueprint $t) => $t->dropIndex(['supplier_id']));
        Schema::table('products', fn (Blueprint $t) => $t->dropIndex(['category_id']) && $t->dropIndex(['generic_id']) && $t->dropIndex(['product_type_id']));
    }
};
