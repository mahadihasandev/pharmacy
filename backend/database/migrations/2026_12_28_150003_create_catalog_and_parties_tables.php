<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['categories', 'units', 'generics', 'product_types'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120)->unique();
                $table->string('slug', 140)->unique();
                $table->timestamps();
            });
        }

        Schema::create('parties', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 16)->index();
            $table->string('name', 150)->index();
            $table->string('short_name', 64)->nullable();
            $table->string('mobile', 32)->nullable()->index();
            $table->string('email', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('bin_no', 64)->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->boolean('is_walk_in')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parties');
        Schema::dropIfExists('product_types');
        Schema::dropIfExists('generics');
        Schema::dropIfExists('units');
        Schema::dropIfExists('categories');
    }
};
