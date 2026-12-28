<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use App\Support\Search;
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

        $page = $this->query($request)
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
            'columns' => collect($this->columns())->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'sortable' => in_array($key, $this->sortable, true)])->values(),
            'rows' => collect($page->items())->map(fn (Model $record) => [
                'id' => $record->getKey(),
                'cells' => $this->cells($record),
                'actions' => array_values(array_filter($this->actions($record))),
            ]),
            'headerActions' => array_values(array_filter($this->headerActions())),
            'lists' => (object) $this->lists(),
            'searchable' => $this->searchable !== [],
            'search' => $search,
            'sort' => $sort,
            'direction' => $direction,
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
        ]);
    }
}
