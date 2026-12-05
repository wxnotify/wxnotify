<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Products\ListLiveProducts;
use App\Actions\Products\ListProductTypes;
use App\Actions\Products\SearchProducts;
use App\Http\Controllers\Controller;
use App\Http\Requests\ListLiveProductsRequest;
use App\Http\Requests\SearchProductsRequest;
use App\Http\Resources\Api\V1\ProductResource;
use App\Http\Resources\Api\V1\ProductSearchResultResource;
use App\Models\IngestedProduct;
use App\Support\LiveProductCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    private const LIVE_LIMIT = 50;

    public function index(SearchProductsRequest $request, SearchProducts $search): AnonymousResourceCollection
    {
        $page = $search(
            $request->safe()->only(['q', 'type', 'wfo', 'period']),
            (int) $request->validated('limit', 25),
            $request->validated('before'),
        );

        return ProductSearchResultResource::collection($page['products'])
            ->additional(['meta' => ['next_cursor' => $page['next_cursor']]]);
    }

    /**
     * The newest products, as the Live Weather Products page lists them.
     */
    public function live(ListLiveProductsRequest $request, ListLiveProducts $list): JsonResponse
    {
        $rows = array_map(fn (array $row): array => [
            'id' => $row['id'],
            'name' => $row['name'],
            'office' => $row['office'],
            'headline' => $row['headline'],
            'issued_at' => $row['issued_at'],
            'category' => $row['category'],
            'category_label' => LiveProductCategory::from($row['category'])->label(),
            'view_url' => $row['view_url'],
        ], $list($request->categories(), self::LIVE_LIMIT));

        return response()->json([
            'data' => $rows,
            'meta' => ['categories' => array_map(
                fn (LiveProductCategory $category): array => ['value' => $category->value, 'label' => $category->label()],
                LiveProductCategory::cases(),
            )],
        ]);
    }

    public function types(ListProductTypes $types): JsonResponse
    {
        return response()->json(['data' => $types()]);
    }

    public function show(string $slug): ProductResource
    {
        $product = IngestedProduct::with('product')->where('view_slug', $slug)->first();

        if ($product === null || ($product->is_test && app()->isProduction())) {
            abort(404);
        }

        return new ProductResource($product);
    }
}
