<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use App\Support\Search;
use Closure;
use Inertia\Inertia;
use Inertia\Response;

/** A screen that lists records, with search, sorting, pages and buttons. */
abstract class ListController extends Controller
{
    abstract protected function title(): string;

    abstract protected function query(Request $request): Builder;

    /** @return array<string, string> key => heading */
    abstract protected function columns(): array;

    /** @return array<string, mixed> key => what to show */
    abstract protected function cells(Model $record): array;

    /** One plain line under the heading, saying what the screen is for. */
    protected function about(): ?string
    {
        return null;
    }

    /** @return ?array{label: string, href: string} a link finishing the line under the heading */
    protected function aboutLink(): ?array
    {
        return null;
    }

    /** What to say when there is nothing here, where "add the first one" would not be right. */
    protected function emptyText(): ?string
    {
        return null;
    }

    /** @return array<int, ?array<string, mixed>> */
    protected function actions(Model $record): array
    {
        return [];
    }

    /** @return array<int, ?array<string, mixed>> */
    protected function headerActions(): array
    {
        return [];
    }

    /** @return array<string, array<int, array{value: string, label: string}>> long choices, sent once and named by the fields that use them */
    protected function lists(): array
    {
        return [];
    }

    /**
     * The pick-one boxes above the list. Each narrows it when a choice other than "all" is made.
     *
     * @return array<string, array{label: string, options: array<int|string, string>, apply: Closure, default?: string}>
     */
    protected function filters(): array
    {
        return [];
    }

    /** @return array<int, array{label: string, url: string, confirm: string}> what can be done to the ticked rows at once */
    protected function bulk(): array
    {
        return [];
    }

    /** The filter every list of things that can be published shares. */
    protected function publishedFilter(): array
    {
        return ['label' => __('Published'), 'options' => ['yes' => __('Published'), 'no' => __('Not published')],
            'apply' => fn (Builder $query, string $value) => $query->where('published', $value === 'yes')];
    }

    /** @var array<int, string> columns the search box looks in */
    protected array $searchable = [];

    /** @var array<int, string> columns that can be sorted */
    protected array $sortable = [];

    protected string $defaultSort = 'name';

    protected string $defaultDirection = 'asc';

    /** What else the search box finds, beyond the columns. */
    protected function searchMore(Builder $query, string $search): void {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));
        $sort = in_array($request->query('sort'), $this->sortable, true) ? $request->query('sort') : $this->defaultSort;
        $direction = in_array($request->query('direction'), ['asc', 'desc'], true) ? $request->query('direction') : $this->defaultDirection;

        $filters = $this->filters();
        $chosen = collect($filters)->map(function (array $filter, string $key) use ($request) {
            $value = $request->query($key, $filter['default'] ?? 'all');

            return is_string($value) && array_key_exists($value, $filter['options']) ? $value : 'all';
        });

        $page = $this->query($request)
            ->tap(function (Builder $query) use ($filters, $chosen) {
                foreach ($chosen as $key => $value) {
                    if ($value !== 'all') {
                        $filters[$key]['apply']($query, $value);
                    }
                }
            })
            ->when($search !== '' && $this->searchable !== [], fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                foreach ($this->searchable as $column) {
                    Search::orContains($query, $column, $search);
                }
                $this->searchMore($query, $search);
            }))
            ->orderBy($sort, $direction)
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('list', [
            'title' => $this->title(),
            'about' => $this->about(),
            'aboutLink' => $this->aboutLink(),
            'empty' => $this->emptyText(),
            'columns' => collect($this->columns())->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'sortable' => in_array($key, $this->sortable, true)])->values(),
            'rows' => collect($page->items())->map(fn (Model $record) => [
                'id' => $record->getKey(),
                'cells' => $this->cells($record),
                'actions' => array_values(array_filter($this->actions($record))),
            ]),
            'headerActions' => array_values(array_filter($this->headerActions())),
            'lists' => (object) $this->lists(),
            'filters' => collect($filters)->map(fn (array $filter, string $key) => [
                'key' => $key, 'label' => $filter['label'], 'value' => $chosen[$key], 'default' => $filter['default'] ?? 'all',
                'options' => collect($filter['options'])->map(fn (string $label, $value) => ['value' => (string) $value, 'label' => $label])->values(),
            ])->values(),
            'bulk' => array_values($this->bulk()),
            'searchable' => $this->searchable !== [],
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
        ]);
    }
}
