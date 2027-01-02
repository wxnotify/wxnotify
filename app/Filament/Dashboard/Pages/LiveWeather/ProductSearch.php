<?php

namespace App\Filament\Dashboard\Pages\LiveWeather;

use App\Actions\Products\ListLiveProducts;
use App\Actions\Products\ListProductTypes;
use App\Actions\Products\SearchProducts;
use App\Filament\Dashboard\Pages\LiveWeather\Concerns\LimitsDataCalls;
use App\Http\Requests\SearchProductsRequest;
use App\Support\IssuingOffice;
use App\Support\Timezones;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * The search on the Product Feed page: the app's archive search (SearchProducts), shown in the live
 * feed's place while it has something to show. The page hides the feed on `product-search-showing`;
 * the recent searches are kept by the view, in the browser.
 */
class ProductSearch extends Component
{
    use LimitsDataCalls;

    protected const PAGE_SIZE = 25;

    protected const SEARCHES_PER_MINUTE = 60;

    protected const FAILED = 'WxNotify could not search products. Try again in a moment.';

    public const PERIODS = ['' => 'Any time', 'hour' => 'Past hour', 'day' => 'Past 24 hours', 'week' => 'Past 7 days', 'month' => 'Past 30 days'];

    public string $query = '';

    public ?int $type = null;

    public string $wfo = '';

    public string $period = '';

    public bool $filtersOpen = false;

    /** @var list<array<string, mixed>> */
    #[Locked]
    public array $results = [];

    /** @var array<string, mixed> the filters of the results on screen; the cursor belongs to them */
    #[Locked]
    public array $searched = [];

    #[Locked]
    public ?string $cursor = null;

    #[Locked]
    public bool $showing = false;

    public ?string $message = null;

    public function search(): void
    {
        $this->message = null;
        $filters = [
            'q' => trim($this->query),
            'type' => $this->type,
            'wfo' => strtoupper($this->wfo),
            'period' => $this->period,
        ];

        if (mb_strlen($filters['q']) === 1) {
            $this->stopShowing('Type at least 2 characters to search.');

            return;
        }

        if (array_filter($filters) === []) {
            $this->stopShowing();

            return;
        }

        $page = $this->page($filters);

        if ($page === null) {
            $this->stopShowing(self::FAILED);

            return;
        }

        $this->searched = $filters;
        [$this->results, $this->cursor] = $page;
        $this->show(true);
        $this->dispatch('product-search-ran', ...$filters, label: $this->label($filters));
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['type', 'wfo', 'period'], true)) {
            $this->search();
        }
    }

    public function loadMore(): void
    {
        if ($this->cursor === null) {
            return;
        }

        $page = $this->page($this->searched, $this->cursor);

        if ($page === null) {
            $this->message = self::FAILED;

            return;
        }

        $this->message = null;
        $this->results = [...$this->results, ...$page[0]];
        $this->cursor = $page[1];
    }

    public function backToLive(): void
    {
        $this->reset('query', 'type', 'wfo', 'period', 'message');
        $this->stopShowing();
    }

    /**
     * A recent search comes from the browser's storage, so it is checked like any request before it
     * is put in the form.
     */
    public function runRecent(mixed $entry): void
    {
        $filters = is_array($entry) ? array_intersect_key($entry, SearchProductsRequest::filterRules()) : [];

        if ($filters === [] || Validator::make($filters, SearchProductsRequest::filterRules())->fails()) {
            $this->stopShowing(self::FAILED);

            return;
        }

        $this->query = (string) ($filters['q'] ?? '');
        $this->type = isset($filters['type']) ? (int) $filters['type'] : null;
        $this->wfo = (string) ($filters['wfo'] ?? '');
        $this->period = (string) ($filters['period'] ?? '');
        $this->search();
    }

    public function render(): View
    {
        return view('filament.dashboard.pages.live-weather.product-search', [
            'typeGroups' => $this->filtersOpen ? app(ListProductTypes::class)() : [],
            'offices' => $this->filtersOpen ? IssuingOffice::options() : [],
            'timezone' => Timezones::forUserOrDefault(auth()->user()),
        ]);
    }

    /**
     * One page of rows and the cursor of the next, or null when the search is refused (over budget,
     * a filter the rules reject) or fails.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: list<array<string, mixed>>, 1: ?string}|null
     */
    private function page(array $filters, ?string $before = null): ?array
    {
        if (Validator::make($filters, SearchProductsRequest::filterRules())->fails()
            || $this->callLimited('product-search', self::SEARCHES_PER_MINUTE)) {
            return null;
        }

        try {
            $page = app(SearchProducts::class)($filters, self::PAGE_SIZE, $before);

            return [app(ListLiveProducts::class)->rows($page['products']), $page['next_cursor']];
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * "AFD · Tornado Warning · MOB · Past 7 days": whichever were used.
     *
     * @param  array{q: string, type: ?int, wfo: string, period: string}  $filters
     */
    private function label(array $filters): string
    {
        $type = $filters['type'] === null ? null : collect(app(ListProductTypes::class)())
            ->flatMap(fn (array $group): array => $group['products'])
            ->firstWhere('id', $filters['type'])['name'] ?? null;

        return implode(' · ', array_filter([
            $filters['q'],
            $type,
            $filters['wfo'],
            $filters['period'] === '' ? null : self::PERIODS[$filters['period']],
        ]));
    }

    private function stopShowing(?string $message = null): void
    {
        $this->message = $message;
        $this->results = [];
        $this->searched = [];
        $this->cursor = null;
        $this->show(false);
    }

    private function show(bool $showing): void
    {
        if ($this->showing !== $showing) {
            $this->showing = $showing;
            $this->dispatch('product-search-showing', showing: $showing);
        }
    }
}
