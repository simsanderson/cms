<?php

namespace App\Http\Controllers\Admin;

use App\Models\RemoteCall;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ActivityController extends ListController
{
    protected array $searchable = ['site_name', 'actor'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Activity');
    }

    protected function query(Request $request): Builder
    {
        return RemoteCall::query();
    }

    protected function columns(): array
    {
        return [
            'when' => __('When'), 'site' => __('From site'), 'actor' => __('Who (as that site reports)'),
            'method' => __('Action'), 'path' => __('Where'), 'status' => __('Status'),
        ];
    }

    protected function cells(Model $call): array
    {
        return [
            'when' => $call->created_at->diffForHumans(), 'site' => $call->site_name, 'actor' => $call->actor ?? __('The site itself'),
            'method' => $call->method, 'path' => $call->path, 'status' => $call->status,
        ];
    }

    protected function about(): ?string
    {
        return __('What connected sites asked this one to do.');
    }
}
