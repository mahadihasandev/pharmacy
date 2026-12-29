<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('balance_type', 16)->index();
            $table->timestamps();
        });

        Schema::create('account_controls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_group_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->timestamps();

            $table->unique(['account_group_id', 'name']);
        });

        Schema::create('account_subsidiaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_control_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->timestamps();

            $table->unique(['account_control_id', 'name']);
        });

        Schema::create('accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_subsidiary_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name', 150)->index();
            $table->string('system_key', 64)->nullable()->unique();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->boolean('is_payment_account')->default(false)->index();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('voucher_type', 32)->index();
            $table->string('invoice_no', 64)->unique();
            $table->date('date')->index();
            $table->string('reference', 120)->nullable();
            $table->string('narration', 500)->nullable();
            $table->decimal('total_amount', 14, 2)->default(0);
            $table->string('status', 24)->default('posted')->index();
            $table->string('source_type', 64)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['source_type', 'source_id']);
            $table->index(['date', 'voucher_type']);
        });

        Schema::create('voucher_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('voucher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->date('date')->index();
            $table->string('narration', 255)->nullable();
            $table->decimal('debit', 14, 2)->default(0);
            $table->decimal('credit', 14, 2)->default(0);
            $table->timestamps();

            $table->index(['account_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voucher_entries');
        Schema::dropIfExists('vouchers');
        Schema::dropIfExists('accounts');
        Schema::dropIfExists('account_subsidiaries');
        Schema::dropIfExists('account_controls');
        Schema::dropIfExists('account_groups');
    }
};
