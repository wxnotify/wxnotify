<?php

namespace App\Actions\Products;

use App\Models\IngestedProduct;
use App\Support\IssuingOffice;
use App\Support\LiveProductCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The live product list, behind the Live Weather Products page and the app's Live view: real,
 * titled products only, newest first, public fields only (never the bulletin text).
 */
class ListLiveProducts
{
    /**
     * @param  list<LiveProductCategory>  $categories  none selects nothing
     * @return list<array{id: int, name: string, office: ?string, headline: ?string, issued_at: string, category: string, view_url: ?string}>
     */
    public function __invoke(array $categories, int $limit, ?int $afterId = null): array
    {
        $query = $this->listable($categories);

        if ($afterId !== null) {
            $query->where('ingested_products.id', '>', $afterId);
        }

        return $this->buildRows($query->limit($limit)->get());
    }

    /**
     * @param  list<LiveProductCategory>  $categories
     * @return array{id: int, name: string, office: ?string, headline: ?string, issued_at: string, category: string, view_url: ?string}|null
     */
    public function find(array $categories, int $id): ?array
    {
        $product = $this->listable($categories)->whereKey($id)->first();

        return $product === null ? null : $this->buildRows(collect([$product]))[0];
    }

    /**
     * The feed's row shape for products another query found (the archive search), loading what a row needs.
     *
     * @param  Collection<int, IngestedProduct>  $products
     * @return list<array{id: int, name: string, office: ?string, headline: ?string, issued_at: string, category: string, view_url: ?string}>
     */
    public function rows(Collection $products): array
    {
        // A copy as an Eloquent collection, so load() works and replaces any narrower `product` relation.
        $loaded = IngestedProduct::query()->getModel()->newCollection($products->all())
            ->load(['product:id,name,family', 'segments:id,ingested_product_id,position,product_id,vtec_phenomenon,vtec_significance', 'segments.product:id,name']);

        return $this->buildRows($loaded);
    }

    /**
     * Real products only (no test product, no replay copy) in the selected categories, newest
     * first. Only the columns a row needs are selected (never the text).
     *
     * @param  list<LiveProductCategory>  $categories
     * @return Builder<IngestedProduct>
     */
    private function listable(array $categories): Builder
    {
        return IngestedProduct::query()
            ->select(['ingested_products.id', 'ingested_products.cccc', 'ingested_products.ttaaii', 'ingested_products.awipsid', 'ingested_products.received_at', 'ingested_products.product_id', 'ingested_products.view_slug'])
            ->where('ingested_products.is_test', false)
            ->whereNull('ingested_products.replay_of_id')
            ->where(function (Builder $query): void {
                $this->whereTitled($query);
            })
            ->where(function (Builder $query) use ($categories): void {
                $this->whereInCategories($query, $categories);
            })
            ->with(['product:id,name,family', 'segments:id,ingested_product_id,position,product_id,vtec_phenomenon,vtec_significance', 'segments.product:id,name'])
            ->orderByDesc('ingested_products.received_at')
            ->orderByDesc('ingested_products.id');
    }

    /**
     * Hides the untitled products: those whose displayTitle() would fall through to the generic
     * "Weather product" label. Titled means a catalog product with a non-empty name, or a
     * non-blank awipsid, or a non-blank ttaaii (blank mirrors filled(): PHP trim() characters).
     *
     * @param  Builder<IngestedProduct>  $query
     */
    private function whereTitled(Builder $query): void
    {
        $blank = "E' \\t\\n\\r\\x0B'";

        $query->whereExists(fn ($product) => $product->selectRaw('1')
            ->from('products')
            ->whereColumn('products.id', 'ingested_products.product_id')
            ->whereNotNull('products.name')
            ->where('products.name', '<>', ''))
            ->orWhereRaw("btrim(ingested_products.awipsid, {$blank}) <> ''")
            ->orWhereRaw("btrim(ingested_products.ttaaii, {$blank}) <> ''");
    }

    /**
     * @param  Builder<IngestedProduct>  $query
     * @param  list<LiveProductCategory>  $categories
     */
    private function whereInCategories(Builder $query, array $categories): void
    {
        if ($categories === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $mapped = array_merge(...array_map(fn (LiveProductCategory $category): array => $category->families(), LiveProductCategory::cases()));

        foreach ($categories as $category) {
            $query->orWhere(function (Builder $inner) use ($category, $mapped): void {
                if ($category === LiveProductCategory::Other) {
                    $inner->whereDoesntHave('product', fn (Builder $product) => $product->whereIn('family', $mapped));

                    return;
                }

                $inner->whereHas('product', fn (Builder $product) => $product->whereIn('family', $category->families()));
            });
        }
    }

    /**
     * The one place a row is built.
     *
     * @param  Collection<int, IngestedProduct>  $products
     * @return list<array<string, mixed>>
     */
    private function buildRows(Collection $products): array
    {
        return $products->map(fn (IngestedProduct $product): array => [
            'id' => $product->id,
            'name' => $product->displayTitle(),
            'office' => filled($product->cccc) ? IssuingOffice::code($product->cccc) : null,
            'headline' => $product->segments->isEmpty() ? null : implode(' + ', $product->eventNamesFor($product->segments)),
            'issued_at' => $product->received_at->toIso8601String(),
            'category' => LiveProductCategory::forProduct($product->product)->value,
            'view_url' => $product->viewUrl(),
        ])->values()->all();
    }
}
