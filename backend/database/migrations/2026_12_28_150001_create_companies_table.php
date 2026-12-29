<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 160);
            $table->string('business_type', 60)->default('Pharmacy');
            $table->string('code', 32)->default('001');
            $table->string('short_name', 60)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('vat_no', 64)->nullable();
            $table->string('bin_no', 64)->nullable();
            $table->string('tin_no', 64)->nullable();
            $table->string('currency_symbol', 8)->default('৳');
            $table->text('sale_note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
