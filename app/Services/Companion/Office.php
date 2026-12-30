<?php

namespace App\Services\Companion;

use App\Http\Controllers\Admin\OrdersController;
use App\Http\Controllers\Admin\UsersController;
use App\Models\Course;
use App\Models\MemberLevel;
use App\Models\Order;
use App\Models\Program;
use App\Models\User;
use App\Services\Certificates;
use App\Services\Design;
use App\Services\Enrollment;
use App\Services\Orders;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * People, orders and publishing: what the companion may look at here, and what it may ask to do.
 * Nothing is changed by the AI itself. Each change is put to the owner, and carried out on their
 * yes, the same way the screens do it. Passwords, sign-in codes and keys are never read.
 */
class Office
{
    public const TOOLS = ['find_people', 'read_person', 'list_orders', 'read_order', 'ask_to'];

    /** What it can ask for, and the values each takes. */
    private const ACTIONS = [
        'approve_person' => ['id'], 'rename_person' => ['id', 'name'], 'enroll' => ['id', 'kind', 'what_id', 'months'],
        'give_certificate' => ['id', 'kind', 'what_id'], 'mark_order_sent' => ['id', 'tracking'], 'cancel_order' => ['id'], 'publish_design' => ['piece'],
    ];

    private const KINDS = ['course' => Course::class, 'program' => Program::class, 'level' => MemberLevel::class];

    /** @return list<array<string, mixed>> */
    public static function definitions(): array
    {
        $tool = fn (string $name, string $description, array $properties, array $required = []) => ['type' => 'function', 'function' => [
            'name' => $name, 'description' => $description, 'parameters' => ['type' => 'object', 'properties' => (object) $properties, 'required' => $required],
        ]];
        $text = ['type' => 'string'];
        $id = ['type' => 'integer'];

        return [
            $tool('find_people', 'Accounts on this site, by part of a name, email or member number. Set waiting for those awaiting approval.', ['search' => $text, 'waiting' => ['type' => 'boolean']]),
            $tool('read_person', 'One account: role, number, what they answered at sign-up, what they are enrolled in.', ['id' => $id], ['id']),
            $tool('list_orders', 'Shop orders, newest first.', ['status' => ['type' => 'string', 'enum' => ['waiting', 'held', 'paid', 'sent', 'cancelled']], 'search' => $text]),
            $tool('read_order', 'One order with what was bought.', ['id' => $id], ['id']),
            $tool('ask_to', 'Asks the owner to let something be done; it happens only when they say yes. Actions and values: '
                .collect(self::ACTIONS)->map(fn (array $values, string $name) => $name.'('.implode(', ', $values).')')->implode('; ')
                .'. kind is course, program or level. piece is "look" or "template:<name>" and publishes its draft.',
                ['action' => ['type' => 'string', 'enum' => array_keys(self::ACTIONS)], 'values' => ['type' => 'object'], 'why' => $text], ['action', 'values', 'why']),
        ];
    }

    public function read(string $name, array $input): array
    {
        $search = '%'.addcslashes(trim((string) ($input['search'] ?? '')), '%_\\').'%';

        return match ($name) {
            'find_people' => ['people' => User::query()
                ->when(! empty($input['waiting']), fn ($query) => $query->where('pending', 'approval'))
                ->where(fn ($query) => $query->whereLike('name', $search)->orWhereLike('email', $search)->orWhereLike('number', $search))
                ->latest('id')->limit(50)->get()->map(fn (User $user) => $this->person($user))->all()],
            'read_person' => $this->person($one = User::findOrFail((int) ($input['id'] ?? 0))) + [
                'answers' => collect($one->answers)->map(fn (array $answer) => ['label' => $answer['label'], 'value' => $answer['value']])->all(),
                'enrolled' => \App\Models\Enrolled::where('user_id', $one->id)->get()->map->only(['course_id', 'program_id', 'member_level_id', 'ends_at'])->all(),
            ],
            'list_orders' => ['orders' => Order::query()
                ->when($input['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
                ->where(fn ($query) => $query->whereLike('name', $search)->orWhereLike('email', $search))
                ->latest('id')->limit(50)->get()->map(fn (Order $order) => $this->order($order))->all()],
            'read_order' => $this->order($one = Order::with('items')->findOrFail((int) ($input['id'] ?? 0)))
                + ['items' => $one->items->map->only(['name', 'quantity', 'price'])->all(), 'address' => $one->address, 'tracking' => $one->tracking],
            default => throw new RuntimeException("There is no tool $name."),
        };
    }

    /**
     * What will be asked of the owner, checked now so a mistake goes back to the AI, not to them.
     *
     * @return array{path: string, contents: string, action: array{name: string, values: array<string, mixed>}}
     */
    public function propose(string $name, array $values): array
    {
        $takes = self::ACTIONS[$name] ?? throw new RuntimeException('That cannot be asked for.');
        $values = array_intersect_key($values, array_flip($takes));
        $who = in_array('name', $takes, true) || in_array('kind', $takes, true) || $name === 'approve_person' ? User::findOrFail((int) ($values['id'] ?? 0)) : null;

        $label = match ($name) {
            'approve_person' => __('Approve :name (:email). They are told by email.', ['name' => $who->name, 'email' => $who->email]),
            'rename_person' => __('Change the name :old to :new', ['old' => $who->name, 'new' => $this->newName($values)]),
            'enroll' => __('Enroll :name in :what', ['name' => $who->name, 'what' => $this->title($values)]),
            'give_certificate' => __('Give :name a certificate for :what. They are told by email.', ['name' => $who->name, 'what' => $this->title($values)]),
            'mark_order_sent' => __('Mark order :number as sent. The buyer is told by email.', ['number' => Order::findOrFail((int) ($values['id'] ?? 0))->number()]),
            'cancel_order' => __('Cancel order :number', ['number' => Order::findOrFail((int) ($values['id'] ?? 0))->number()]),
            'publish_design' => __('Publish the draft of :piece, so everyone sees it', ['piece' => $this->piece($values)]),
        };

        return ['path' => $label, 'contents' => json_encode($values, JSON_UNESCAPED_UNICODE), 'action' => ['name' => $name, 'values' => $values]];
    }

    /** Done on the owner's yes. */
    public function carryOut(string $name, array $values): void
    {
        $id = (int) ($values['id'] ?? 0);

        match ($name) {
            'approve_person' => app(UsersController::class)->approve(User::findOrFail($id)),
            'rename_person' => User::findOrFail($id)->update(['name' => $this->newName($values)]),
            'enroll' => app(Enrollment::class)->enroll($this->what($values), User::findOrFail($id)->id, ((int) ($values['months'] ?? 0)) ?: null),
            'give_certificate' => app(Certificates::class)->award($this->what($values), User::findOrFail($id)->id),
            'mark_order_sent' => app(OrdersController::class)->send(Request::create('/', 'POST', ['tracking' => (string) ($values['tracking'] ?? '')]), $id, app(Orders::class)),
            'cancel_order' => app(OrdersController::class)->cancel($id, app(Orders::class)),
            'publish_design' => $this->publish($this->piece($values)),
            default => throw new RuntimeException('That cannot be done.'),
        };
    }

    private function person(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role->value, 'number' => $user->number, 'waiting' => $user->pending, 'joined' => $user->created_at?->toDateString()];
    }

    private function order(Order $order): array
    {
        return ['id' => $order->id, 'number' => $order->number(), 'name' => $order->name, 'email' => $order->email, 'status' => $order->status, 'total' => $order->total, 'currency' => $order->currency];
    }

    private function newName(array $values): string
    {
        $name = trim((string) ($values['name'] ?? ''));

        return $name !== '' && mb_strlen($name) <= 120 ? $name : throw new RuntimeException('Give a name of up to 120 characters.');
    }

    private function what(array $values): Course|Program|MemberLevel
    {
        $class = self::KINDS[$values['kind'] ?? ''] ?? throw new RuntimeException('kind is course, program or level.');

        return $class::findOrFail((int) ($values['what_id'] ?? 0));
    }

    private function title(array $values): string
    {
        $what = $this->what($values);

        return (string) ($what->title ?? $what->name);
    }

    private function piece(array $values): string
    {
        $piece = (string) ($values['piece'] ?? '');

        return Design::draft($piece) !== null ? $piece : throw new RuntimeException('There is no draft of that to publish.');
    }

    private function publish(string $piece): void
    {
        Design::publish($piece, Design::draft($piece));
        Design::discard($piece);
    }
}
