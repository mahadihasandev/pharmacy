<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Category;
use App\Models\Generic;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductType;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Support\ErpCache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CatalogService
{
    public const LOOKUPS_CACHE_KEY = 'erp.catalog.lookups';

    /** @var array<string, class-string<Model>> */
    private const DICTIONARY_MODELS = [
        'categories' => Category::class,
        'units' => Unit::class,
        'generics' => Generic::class,
        'product-types' => ProductType::class,
    ];

    /**
     * @return array<string, mixed>
     */
    public function lookups(): array
    {
        return Cache::remember(self::LOOKUPS_CACHE_KEY, now()->addMinutes(15), fn (): array => [
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'slug'])->toArray(),
            'units' => Unit::query()->orderBy('name')->get(['id', 'name', 'slug'])->toArray(),
            'generics' => Generic::query()->orderBy('name')->get(['id', 'name', 'slug'])->toArray(),
            'product_types' => ProductType::query()->orderBy('name')->get(['id', 'name', 'slug'])->toArray(),
        ]);
    }

    public function listDictionary(string $resource)
    {
        $modelClass = $this->resolveDictionary($resource);

        return $modelClass::query()->orderBy('name')->get(['id', 'name', 'slug']);
    }

    public function createDictionaryItem(string $resource, string $name): Model
    {
        $modelClass = $this->resolveDictionary($resource);
        $clean = trim($name);

        $record = $modelClass::query()->create([
            'name' => $clean,
            'slug' => Str::slug($clean).'-'.substr(uniqid(), -4),
        ]);

        Cache::forget(self::LOOKUPS_CACHE_KEY);

        return $record;
    }

    public function deleteDictionaryItem(string $resource, int $id): void
    {
        $modelClass = $this->resolveDictionary($resource);
        $record = $modelClass::query()->findOrFail($id);

        try {
            $record->delete();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'item' => ['This item is referenced by existing products and cannot be deleted.'],
            ]);
        }

        Cache::forget(self::LOOKUPS_CACHE_KEY);
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateProducts(array $filters): LengthAwarePaginator
    {
        $perPage = min(max((int) ($filters['per_page'] ?? 12), 1), 60);

        return Product::query()
            ->with([
                'supplier:id,name',
                'category:id,name',
                'generic:id,name',
                'productType:id,name',
                'bigUnit:id,name',
                'smallUnit:id,name',
            ])
            ->filter($filters)
            ->orderByDesc('is_pinned_pos')
            ->orderBy('name')
            ->paginate($perPage);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createProduct(array $data): Product
    {
        return DB::transaction(function () use ($data): Product {
            $conversion = max(1, (int) $data['pack_conversion']);
            $mrp = (float) $data['mrp'];
            $openingBig = (int) ($data['opening_big_qty'] ?? 0);
            $openingSmall = (int) ($data['opening_small_qty'] ?? 0);
            $initialSmallStock = ($openingBig * $conversion) + $openingSmall;

            $product = Product::query()->create([
                'company_id' => 1,
                'supplier_id' => (int) $data['supplier_id'],
                'category_id' => $data['category_id'] ?? null,
                'generic_id' => (int) $data['generic_id'],
                'product_type_id' => (int) $data['product_type_id'],
                'big_unit_id' => (int) $data['big_unit_id'],
                'small_unit_id' => (int) $data['small_unit_id'],
                'pack_conversion' => $conversion,
                'name' => trim((string) $data['name']),
                'code' => strtoupper(trim((string) $data['code'])),
                'barcode' => isset($data['barcode']) ? trim((string) $data['barcode']) : null,
                'rack_no' => isset($data['rack_no']) ? trim((string) $data['rack_no']) : null,
                'unit_price' => (float) $data['unit_price'],
                'mrp' => $mrp,
                'small_price' => round($mrp / $conversion, 4),
                'discount_percent' => (float) ($data['discount_percent'] ?? 0),
                'alert_quantity' => (int) ($data['alert_quantity'] ?? 5),
                'auto_order_quantity' => (int) ($data['auto_order_quantity'] ?? 10),
                'stock_small_qty' => $initialSmallStock,
                'description' => $data['description'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'is_pinned_pos' => (bool) ($data['is_pinned_pos'] ?? false),
            ]);

            if ($initialSmallStock > 0) {
                $batch = ProductBatch::query()->create([
                    'company_id' => 1,
                    'product_id' => $product->id,
                    'supplier_id' => $product->supplier_id,
                    'batch_no' => 'OPEN-'.now()->format('ym'),
                    'expiry_date' => now()->addMonths(18)->toDateString(),
                    'purchased_small_qty' => $initialSmallStock,
                    'remaining_small_qty' => $initialSmallStock,
                    'unit_cost' => $product->unit_price,
                ]);

                StockMovement::query()->create([
                    'company_id' => 1,
                    'product_id' => $product->id,
                    'batch_id' => $batch->id,
                    'date' => now()->toDateString(),
                    'movement_type' => 'opening',
                    'invoice_no' => 'OPENING',
                    'paid_in_small_qty' => $initialSmallStock,
                    'valuation_rate' => $product->unit_price,
                    'balance_small_qty' => $initialSmallStock,
                ]);
            }

            Cache::forget(DashboardService::CACHE_KEY);
            ErpCache::bump('catalog', 'inventory', 'reports');

            return $product->load([
                'supplier:id,name',
                'category:id,name',
                'generic:id,name',
                'productType:id,name',
                'bigUnit:id,name',
                'smallUnit:id,name',
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProduct(Product $product, array $data): Product
    {
        if (isset($data['pack_conversion']) || isset($data['mrp'])) {
            $conversion = max(1, (int) ($data['pack_conversion'] ?? $product->pack_conversion));
            $mrp = (float) ($data['mrp'] ?? $product->mrp);
            $data['small_price'] = round($mrp / $conversion, 4);
        }

        if (isset($data['code'])) {
            $data['code'] = strtoupper(trim((string) $data['code']));
        }

        $product->update($data);
        Cache::forget(DashboardService::CACHE_KEY);
        ErpCache::bump('catalog', 'inventory', 'reports');

        return $product->fresh([
            'supplier:id,name',
            'category:id,name',
            'generic:id,name',
            'productType:id,name',
            'bigUnit:id,name',
            'smallUnit:id,name',
        ]);
    }

    public function toggleProductStatus(Product $product): Product
    {
        $product->update(['is_active' => ! $product->is_active]);
        Cache::forget(DashboardService::CACHE_KEY);
        ErpCache::bump('catalog', 'inventory', 'reports');

        return $product;
    }

    /**
     * @return class-string<Model>
     */
    private function resolveDictionary(string $resource): string
    {
        if (! isset(self::DICTIONARY_MODELS[$resource])) {
            abort(404, 'Unknown catalog dictionary.');
        }

        return self::DICTIONARY_MODELS[$resource];
    }
}
