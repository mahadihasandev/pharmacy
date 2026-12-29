<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Catalog\DictionaryItemRequest;
use App\Http\Requests\Catalog\ProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\CatalogService;
use App\Support\ErpCache;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CatalogController
{
    use ApiResponse;

    public function __construct(private readonly CatalogService $catalogService) {}

    public function lookups(): JsonResponse
    {
        return $this->success($this->catalogService->lookups());
    }

    public function dictionaryIndex(string $resource): JsonResponse
    {
        return $this->success($this->catalogService->listDictionary($resource));
    }

    public function dictionaryStore(DictionaryItemRequest $request, string $resource): JsonResponse
    {
        $item = $this->catalogService->createDictionaryItem($resource, (string) $request->validated('name'));

        return $this->created($item, 'Item created.');
    }

    public function dictionaryDestroy(string $resource, int $id): JsonResponse
    {
        $this->catalogService->deleteDictionaryItem($resource, $id);

        return $this->success(message: 'Item deleted.');
    }

    public function productsIndex(Request $request): JsonResponse
    {
        $query = $request->query();
        if (empty($query['search'])) {
            $cacheKey = 'products.'.md5(json_encode($query) ?: '');
            $cached = ErpCache::remember('catalog', $cacheKey, 180, function () use ($query): array {
                $paginator = $this->catalogService->paginateProducts($query);

                return [
                    'data' => ProductResource::collection($paginator->getCollection())->resolve(),
                    'meta' => [
                        'current_page' => $paginator->currentPage(),
                        'last_page' => $paginator->lastPage(),
                        'per_page' => $paginator->perPage(),
                        'total' => $paginator->total(),
                    ],
                ];
            });

            return response()->json([
                'success' => true,
                'message' => 'OK',
                'data' => $cached['data'],
                'meta' => $cached['meta'],
            ]);
        }

        $paginator = $this->catalogService->paginateProducts($query);

        return $this->paginated($paginator, ProductResource::class);
    }

    public function productsStore(ProductRequest $request): JsonResponse
    {
        $product = $this->catalogService->createProduct($request->validated());

        return $this->created(new ProductResource($product), 'Product created.');
    }

    public function productsUpdate(ProductRequest $request, Product $product): JsonResponse
    {
        $updated = $this->catalogService->updateProduct($product, $request->validated());

        return $this->success(new ProductResource($updated), 'Product updated.');
    }

    public function toggleStatus(Product $product): JsonResponse
    {
        $updated = $this->catalogService->toggleProductStatus($product);

        return $this->success([
            'id' => $updated->id,
            'is_active' => $updated->is_active,
        ], $updated->is_active ? 'Product activated.' : 'Product deactivated.');
    }
}
