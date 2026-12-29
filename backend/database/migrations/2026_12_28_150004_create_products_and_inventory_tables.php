<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('parties')->restrictOnDelete();
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('generic_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('big_unit_id')->constrained('units')->restrictOnDelete();
            $table->foreignId('small_unit_id')->constrained('units')->restrictOnDelete();
            $table->unsignedInteger('pack_conversion')->default(1);
            $table->string('name', 160)->index();
            $table->string('code', 64)->unique();
            $table->string('barcode', 80)->nullable()->index();
            $table->string('rack_no', 40)->nullable()->index();
            $table->decimal('unit_price', 12, 2);
            $table->decimal('mrp', 12, 2);
            $table->decimal('small_price', 12, 4);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->unsignedInteger('alert_quantity')->default(5);
            $table->unsignedInteger('auto_order_quantity')->default(10);
            $table->integer('stock_small_qty')->default(0)->index();
            $table->integer('bonus_small_qty')->default(0);
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_pinned_pos')->default(false)->index();
            $table->timestamps();

            $table->index(['supplier_id', 'is_active']);
        });

        Schema::create('product_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('parties')->restrictOnDelete();
            $table->string('batch_no', 64)->index();
            $table->date('mfg_date')->nullable();
            $table->date('expiry_date')->nullable()->index();
            $table->integer('purchased_small_qty')->default(0);
            $table->integer('bonus_small_qty')->default(0);
            $table->integer('sold_small_qty')->default(0);
            $table->integer('returned_small_qty')->default(0);
            $table->integer('remaining_small_qty')->default(0)->index();
            $table->integer('remaining_bonus_small_qty')->default(0);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->timestamps();

            $table->index(['product_id', 'expiry_date', 'remaining_small_qty']);
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
            $table->date('date')->index();
            $table->string('movement_type', 32)->index();
            $table->string('invoice_no', 64)->nullable()->index();
            $table->integer('paid_in_small_qty')->default(0);
            $table->integer('bonus_in_small_qty')->default(0);
            $table->integer('out_small_qty')->default(0);
            $table->decimal('valuation_rate', 12, 2)->default(0);
            $table->integer('balance_small_qty')->default(0);
            $table->timestamps();

            $table->index(['product_id', 'date']);
        });

        Schema::create('stock_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('invoice_no', 64)->unique();
            $table->date('date')->index();
            $table->string('type', 24)->default('mixed');
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_adjustment_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('direction', 8);
            $table->string('batch_no', 64)->nullable();
            $table->date('mfg_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->unsignedInteger('big_qty')->default(0);
            $table->unsignedInteger('small_qty')->default(0);
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->string('remarks', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_adjustment_items');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('product_batches');
        Schema::dropIfExists('products');
    }
};
