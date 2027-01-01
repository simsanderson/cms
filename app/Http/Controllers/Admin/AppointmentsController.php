<?php

namespace App\Http\Controllers\Admin;

use App\Models\Appointment;
use App\Services\Appointments;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Who has booked which time. */
class AppointmentsController extends ListController
{
    protected array $searchable = ['name', 'email'];

    protected array $sortable = ['starts_at', 'name'];

    protected string $defaultSort = 'starts_at';

    protected function title(): string
    {
        return __('Appointments');
    }

    protected function query(Request $request): Builder
    {
        return Appointment::query()->with('type');
    }

    protected function filters(): array
    {
        return ['when' => ['label' => __('Show'), 'options' => ['coming' => __('Coming'), 'past' => __('Past')], 'default' => 'coming',
            'apply' => fn (Builder $query, string $value) => $query->where('starts_at', $value === 'coming' ? '>=' : '<', now()->utc()->subHour())]];
    }

    protected function columns(): array
    {
        return ['starts_at' => __('When'), 'what' => __('What'), 'name' => __('Name'), 'reach' => __('Email or phone'), 'note' => __('Note')];
    }

    protected function cells(Model $one): array
    {
        return ['starts_at' => $one->when(), 'what' => $one->type->name, 'name' => $one->name, 'reach' => trim($one->email.' '.$one->phone), 'note' => $one->note];
    }

    protected function headerActions(): array
    {
        return [Act::go(__('What can be booked'), '/admin/appointment-types'), Act::go(__('View'), url('/book'), true)];
    }

    protected function actions(Model $one): array
    {
        return [Act::send(__('Cancel it'), "/admin/appointments/{$one->id}", 'delete', __('Cancel :name’s appointment? They are told.', ['name' => $one->name]), true)];
    }

    protected function emptyText(): ?string
    {
        return __('No times are booked. Set up what can be booked, then share the address /book.');
    }

    public function destroy(int $id, Appointments $appointments)
    {
        $one = Appointment::with(['type', 'user'])->findOrFail($id);

        if ($one->starts_at->isFuture()) {
            $appointments->cancelled($one, true);
        }

        $one->delete();
        Notice::success(__('Cancelled'));

        return back();
    }
}
