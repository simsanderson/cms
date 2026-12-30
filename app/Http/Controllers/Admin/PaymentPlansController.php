<?php

namespace App\Http\Controllers\Admin;

use App\Models\PaymentPlan;
use App\Services\PaymentPlans;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Who is paying in parts, how far they are, and who has missed one. */
class PaymentPlansController extends ListController
{
    protected array $sortable = ['id'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected array $searchable = ['id'];

    protected function title(): string
    {
        return __('Payment plans');
    }

    /** One never agreed to is not a plan yet. */
    protected function query(Request $request): Builder
    {
        return PaymentPlan::query()->with(['user', 'order.items'])->where(fn ($query) => $query->where('status', '!=', 'pending')->orWhereNotNull('subscription'));
    }

    protected function searchMore(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';
        $query->orWhereHas('order', fn ($order) => $order->where('name', 'like', $like)->orWhere('email', 'like', $like))
            ->orWhereHas('order.items', fn ($item) => $item->where('title', 'like', $like));
    }

    protected function columns(): array
    {
        return ['student' => __('Student'), 'what' => __('Paying for'), 'payments' => __('Payments'), 'next' => __('Next one'), 'id' => __('Since'), 'status' => __('Status')];
    }

    protected function cells(Model $plan): array
    {
        return [
            'student' => $plan->order->name.' ('.$plan->order->email.')',
            'what' => $plan->order->items->first()?->title,
            'payments' => $plan->progress(),
            'next' => $plan->next_at?->translatedFormat('j F Y'),
            'id' => $plan->created_at->translatedFormat('j F Y'),
            'status' => $plan->statusLabel().($plan->live ? '' : ' · '.__('Test')),
        ];
    }

    protected function actions(Model $plan): array
    {
        return [
            auth()->user()->can('users') ? Act::go(__('Order'), "/admin/orders/{$plan->order_id}") : null,
            $plan->running() ? Act::send(__('Check with PayPal'), "/admin/payment-plans/{$plan->id}/check") : null,
            $plan->running() ? Act::send(__('Stop the payments'), "/admin/payment-plans/{$plan->id}", 'delete', __('Take no more payments? What was paid is not given back, and the enrollment stays until you end it under Enrollments.'), true) : null,
        ];
    }

    public function check(int $id, PaymentPlans $plans)
    {
        in_array($plans->check(PaymentPlan::findOrFail($id)), ['unknown'], true)
            ? Notice::error(__('PayPal gave no clear answer'))
            : Notice::success(__('Checked with PayPal'));

        return back();
    }

    public function destroy(int $id, PaymentPlans $plans)
    {
        $plans->stop(PaymentPlan::findOrFail($id))
            ? Notice::success(__('Payments stopped'))
            : Notice::error(__('PayPal would not stop them just now'), __('It will be tried again. You can also cancel it in PayPal.'));

        return back();
    }

    protected function about(): ?string
    {
        return __('Students paying over several months.');
    }
}
