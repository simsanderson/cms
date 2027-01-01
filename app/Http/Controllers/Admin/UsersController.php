<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use App\Services\Notifier;
use App\Enums\Role;
use App\Models\Circle;
use App\Models\ConnectedSite;
use App\Models\MemberLevel;
use App\Models\SiteGrant;
use App\Models\User;
use App\Services\RemoteUsers;
use App\Support\Act;
use App\Support\Field;
use App\Support\Duplicates;
use App\Support\MemberNumber;
use App\Support\SignupMessages;
use App\Support\Notice;
use App\Support\Questions;
use App\Services\MailConfig;
use App\Support\SiteUrl;
use App\Services\CopyMode;
use Illuminate\Support\Facades\Password as PasswordLinks;
use App\Support\Uploads;
use App\Support\Registration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UsersController extends ListController
{
    protected array $searchable = ['name', 'email', 'number'];

    protected array $sortable = ['name', 'number'];

    private Duplicates $duplicates;

    public function __construct()
    {
        $this->duplicates = new Duplicates;
    }

    protected function title(): string
    {
        return __('Users');
    }

    protected function query(Request $request): Builder
    {
        return User::with('memberLevel');
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), ...(MemberNumber::settings()['on'] ? ['number' => __('Number')] : []), 'email' => __('Email'), 'role' => __('Role'), 'level' => __('Member level'), 'status' => __('Status')];
    }

    protected function cells(Model $user): array
    {
        return ['name' => $user->name, 'number' => $user->number, 'email' => $user->email, 'role' => collect([$user->role, ...array_filter(array_map(Role::tryFrom(...), (array) $user->also))])->map(fn (Role $role) => $role->label())->implode(', '), 'level' => $user->memberLevel?->name, 'status' => match ($user->pending) {
            'approval' => collect([__('Waiting for approval'), $this->duplicates->line($user)])->filter()->implode(' · '),
            'email' => __('Email not confirmed'),
            'invite' => __('Invited'),
            default => $user->removal_asked_at ? __('Asked to be removed') : __('Active'),
        }];
    }

    protected function headerActions(): array
    {
        return [
            Act::go(__('Download (spreadsheet)'), '/admin/users/download', true),
            Act::form(__('New user'), '/admin/users', $this->fields(true), ['role' => Role::Member->value]),
        ];
    }

    /** Everything about one person, on one page. */
    public function show(User $user)
    {
        return Inertia::render('person', \App\Services\Person::about($user, auth()->user()) + [
            'back' => '/admin/users',
            'donations' => auth()->user()->can('money') ? "/admin/users/{$user->id}/donations" : null,
        ]);
    }

    public function download()
    {
        $rows = User::query()->orderBy('name')->lazy()->map(fn (User $user) => [
            $user->name, $user->email, $user->number, $user->role->label(), $user->created_at?->format('Y-m-d'),
        ]);

        return \App\Support\Csv::download('people.csv', [__('Name'), __('Email'), __('Member number'), __('Role'), __('Joined')], $rows);
    }

    protected function actions(Model $user): array
    {
        $mine = auth()->user();
        $mayChange = $this->mayChange($user);

        $sites = $mine->can('sites') ? $mine->reachableSites()->orderBy('name')->pluck('name', 'id')->all() : [];
        // No one is made an owner from another site.
        $remoteRoles = collect($this->roles())->reject(fn (Role $role) => $role === Role::Owner)->mapWithKeys(fn (Role $role) => [$role->value => $role->label()])->all();

        // What they sent at sign-up, to be read before they are approved.
        $files = collect($user->answers)->filter(fn (array $answer) => isset($answer['file']))
            ->map(fn (array $answer) => Act::go(__('Download :name', ['name' => $answer['value']]), "/admin/users/{$user->id}/files/{$answer['key']}", true))->values()->all();

        return [
            Act::go(__('Open'), "/admin/users/{$user->id}"),
            ...(\App\Services\Academy::on() && $mine->can('learning') && \App\Models\Grade::where('user_id', $user->id)->exists()
                ? [Act::go(__('Transcript'), "/admin/academy/transcripts/{$user->id}", true)] : []),
            ...($mayChange ? $files : []),
            $sites && $mayChange && ! $user->pending ? Act::form(__('Add to sites'), "/admin/users/{$user->id}/add-to-sites", [
                Field::make('about', __('What happens'), 'note', help: __('An account is made there with the same name and email. An account already there is not changed.')),
                Field::make('sites', __('Sites'), 'multiselect', $sites),
                Field::make('role', __('Role there'), 'select', $remoteRoles),
            ], ['sites' => [], 'role' => $user->role === Role::Owner ? Role::Admin->value : $user->role->value], submit: __('Add')) : null,
            $mine->role === Role::Owner && $user->hasTwoStepSignIn() && ! $user->is($mine)
                ? Act::send(__('Turn off two-step'), "/admin/users/{$user->id}/two-step-off", confirm: __('Turn off two-step sign-in for :name? Do this only for someone who has lost their phone and backup codes.', ['name' => $user->name])) : null,
            $user->pending === 'approval' ? Act::send(__('Approve'), "/admin/users/{$user->id}/approve") : null,
            $user->pending === 'approval' ? Act::form(__('Decline'), "/admin/users/{$user->id}/decline", [
                Field::make('about', __('What happens'), 'note', help: __('They are emailed that the account was not approved, and it is removed.')),
                Field::make('reason', __('Reason to give them (optional)'), 'textarea'),
            ], ['reason' => ''], submit: __('Decline')) : null,
            $mayChange && ! $user->pending && ! $user->number && MemberNumber::settings()['on'] ? $this->numberAction($user) : null,
            $mayChange && ! $user->pending && ! $user->is($mine) ? Act::send(__('Email password link'), "/admin/users/{$user->id}/password-email", confirm: __('Email :name a link for setting a new password?', ['name' => $user->name])) : null,
            $mayChange && ! $user->pending && ! $user->is($mine) ? Act::send(__('Get password link'), "/admin/users/{$user->id}/password-link") : null,
            // The owner already reaches everything; only admins can use connected sites at all.
            $mine->can('owner-sites') && $user->role === Role::Admin ? Act::form(__('Site access'), "/admin/users/{$user->id}/site-access", [
                Field::make('all_sites', __('Every connected site'), 'toggle'),
                Field::make('circles', __('Circles'), 'multiselect', Circle::pluck('name', 'id')->all(), hideWhen: 'all_sites'),
                Field::make('sites', __('Sites'), 'multiselect', ConnectedSite::pluck('name', 'id')->all(), hideWhen: 'all_sites'),
            ], [
                'all_sites' => $user->siteGrants()->where('all_sites', true)->exists(),
                'circles' => $user->siteGrants()->whereNotNull('circle_id')->pluck('circle_id')->map(strval(...))->all(),
                'sites' => $user->siteGrants()->whereNotNull('connected_site_id')->pluck('connected_site_id')->map(strval(...))->all(),
            ]) : null,
            $mayChange ? Act::form(__('Edit'), "/admin/users/{$user->id}", $this->fields(false, $user), [
                'name' => $user->name, 'email' => $user->email, 'password' => '', 'role' => $user->role->value, 'also' => (array) $user->also,
                'member_level_id' => (string) $user->member_level_id, 'number' => (string) $user->number,
            ], 'put', heading: __('Edit :name', ['name' => $user->name])) : null,
            $mayChange && ! $user->is($mine) ? Act::delete("/admin/users/{$user->id}", __('Delete :name?', ['name' => $user->name])) : null,
        ];
    }

    public function store(Request $request)
    {
        $user = User::create($this->validated($request));

        // Saved all the same: two people can share a name. Staff are told, and can delete it.
        if ($line = (new Duplicates)->line($user)) {
            Notice::stay(__('Saved'), $line);
        } else {
            Notice::success(__('Saved'));
        }

        return back();
    }

    public function file(User $user, string $key)
    {
        abort_unless($this->mayChange($user), 403);

        return Uploads::download($user->answers, $key);
    }

    public function update(Request $request, User $user)
    {
        abort_unless($this->mayChange($user), 403);
        $data = $this->validated($request, $user);

        if ($user->role === Role::Owner && $data['role'] !== Role::Owner->value && User::where('role', Role::Owner->value)->count() < 2) {
            throw ValidationException::withMessages(['role' => __('This is the only owner. Make someone else an owner first.')]);
        }

        if ($user->is($request->user()) && mb_strtolower($data['email']) !== $user->email) {
            throw ValidationException::withMessages(['email' => __('Change your own email from your profile.')]);
        }

        $user->update($data);

        if ($user->is($request->user())) {
            Auth::setUser($user);
        }

        Notice::success(__('Saved'));

        return back();
    }

    public function destroy(User $user)
    {
        abort_unless($this->mayChange($user) && ! $user->is(auth()->user()), 403);
        $user->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    public function addToSites(Request $request, User $user, RemoteUsers $remote)
    {
        abort_unless($this->mayChange($user) && ! $user->pending, 403);

        $data = $request->validate([
            'sites' => ['required', 'array'], 'sites.*' => ['integer'],
            'role' => ['required', Rule::in(array_map(fn (Role $role) => $role->value, $this->roles())), Rule::notIn([Role::Owner->value])],
        ]);
        $did = ['added' => [], 'exists' => [], '' => []];

        foreach ($request->user()->reachableSites()->whereKey($data['sites'])->get() as $site) {
            $did[(string) $remote->add($site, $user, Role::from($data['role']))][] = $site->name;
        }

        if ($did['']) {
            Notice::error(__('Not added on :names', ['names' => implode(', ', $did[''])]), __('That site has to allow this one to add accounts: Connected Sites, Edit.'));
        }

        if ($did['exists']) {
            Notice::success(__('Already had an account on :names', ['names' => implode(', ', $did['exists'])]));
        }

        if ($did['added']) {
            Notice::success(__('Added on :names', ['names' => implode(', ', $did['added'])]));
        }

        return back();
    }

    /** A link for someone to set their own password, to hand to them some other way than email. */
    public function passwordLink(User $user)
    {
        abort_unless($this->mayChange($user) && ! $user->pending, 403);

        $token = PasswordLinks::broker()->createToken($user);

        Notice::copy(
            __('Password link for :name', ['name' => $user->name]),
            __('Send this to them and nobody else: whoever opens it can set their password. It works once, for :minutes minutes.', ['minutes' => config('auth.passwords.users.expire')]),
            SiteUrl::own(route('password.reset', ['token' => $token, 'email' => $user->email])),
        );

        return back();
    }

    public function passwordEmail(User $user)
    {
        abort_unless($this->mayChange($user) && ! $user->pending, 403);

        if (CopyMode::on() && ! $user->role->isStaff()) {
            Notice::error(__('Not sent'), __('This is a test site, so only staff get email. Use Get password link instead.'));
        } elseif (! MailConfig::ready()) {
            Notice::error(__('Email is not set up yet'), __('Use Get password link instead, or set email up in Settings.'));
        } else {
            try {
                PasswordLinks::sendResetLink(['email' => $user->email]) === PasswordLinks::RESET_LINK_SENT
                    ? Notice::success(__('Link sent to :email', ['email' => $user->email]))
                    : Notice::error(__('Not sent'), __('A link was sent a moment ago. Wait a minute and try again.'));
            } catch (\Throwable $e) {
                report($e);
                Notice::error(__('Not sent'), __('The email could not be sent. Check the email settings.'));
            }
        }

        return back();
    }

    public function twoStepOff(User $user)
    {
        $user->turnOffTwoStepSignIn();

        app(Notifier::class)->send([$user], fn () => __('Two-step sign-in was turned off'),
            fn () => __('An owner turned off two-step sign-in for your account at :site. Turn it on again from your profile.', ['site' => config('app.name')]), route('login'));

        Notice::success(__('Two-step sign-in is off for them.'));

        return back();
    }

    public function approve(User $user)
    {
        abort_unless($user->pending === 'approval', 404);
        $user->forceFill(['pending' => null])->save();
        MemberNumber::issue($user);

        $failed = SignupMessages::approved($user);

        $failed
            ? Notice::error(__('Approved, but the email to them was not sent'), implode(', ', $failed))
            : Notice::success(__('Approved'));

        return back();
    }

    /** Turns a sign-up down: they are told, and the account goes, so the address is free again. */
    /** To whoever the site chose, what the person was told. */
    private function sendCopy(\Closure $title, \Closure $body): void
    {
        if ($addresses = Registration::settings()['copies'] ?? []) {
            app(Notifier::class)->send([], $title, $body, null, $addresses);
        }
    }

    public function decline(Request $request, User $user)
    {
        abort_unless($user->pending === 'approval', 404);
        $reason = trim((string) $request->validate(['reason' => ['nullable', 'string', 'max:1000']])['reason'] ?? '');

        $failed = app(Notifier::class)->send([$user], fn () => __('Your account was not approved'),
            fn () => trim(SignupMessages::get('declined', ['name' => $user->name])."\n".$reason));
        $this->sendCopy(fn () => __(':name was declined', ['name' => $user->name]), fn () => trim(SignupMessages::get('declined', ['name' => $user->name])."\n".$reason));
        $user->delete();

        $failed
            ? Notice::error(__('Declined, but the email to them was not sent'), implode(', ', $failed))
            : Notice::success(__('Declined'));

        return back();
    }

    /** Numbers someone by hand, asking what the site asks at sign-up, as the number may be made of it. */
    public function number(Request $request, User $user)
    {
        abort_unless($this->mayChange($user) && ! $user->pending && ! $user->number && MemberNumber::settings()['on'], 403);

        $questions = $this->numberQuestions();
        // The modal's inputs are flat, q_key, so their errors land beside them.
        [$rules, $names] = Questions::answering($questions);
        $flat = fn (array $by) => array_combine(array_map(fn (string $key) => 'q_'.substr($key, 2), array_keys($by)), $by);
        $data = $request->validate($flat($rules) + [
            'number' => ['nullable', 'string', 'max:60', 'not_regex:/@/', Rule::unique('users')->ignore($user)],
        ], [], $flat($names));
        $chosen = trim((string) ($data['number'] ?? ''));
        // What the box was filled with, worked out before the new answers are kept.
        $offered = (string) MemberNumber::preview($user);
        $sent = [];

        foreach ($questions as $question) {
            $sent[$question['key']] = $data['q_'.$question['key']] ?? null;
        }

        if ($questions) {
            // Files cannot be sent again from here, so what they sent stays.
            $files = array_filter($user->answers ?? [], fn (array $answer) => isset($answer['file']));
            $user->forceFill(['answers' => [...Questions::answers($questions, $sent), ...$files]])->save();
        }

        // The offered number is issued in the usual way, so the count moves on; any other is kept as typed.
        if ($chosen !== '' && $chosen !== $offered) {
            $user->forceFill(['number' => $chosen])->save();
        } else {
            MemberNumber::issue($user);
        }

        if (! $user->number) {
            Notice::error(__('No number could be made from those answers.'));

            return back();
        }

        Notice::success(__('Their number is :number.', ['number' => $user->number]));

        return back();
    }

    /** The sign-up questions, requiring what the number is made of. */
    private function numberQuestions(): array
    {
        $pattern = MemberNumber::settings()['pattern'];

        return array_map(fn (array $question) => ['required' => MemberNumber::needs($pattern, $question['label'])] + $question,
            array_values(array_filter(Questions::asked(Registration::questions()), fn (array $question) => $question['type'] !== 'file')));
    }

    /** @return array<string, mixed> */
    private function numberAction(User $user): array
    {
        $url = "/admin/users/{$user->id}/number";
        $questions = $this->numberQuestions();

        $next = (string) MemberNumber::preview($user);
        $number = Field::make('number', __('Member number'), help: __('Leave as it is for the next number.'));

        $given = collect($user->answers)->pluck('value', 'key');
        $fields = $values = [];

        foreach ($questions as $question) {
            $name = 'q_'.$question['key'];
            [$type, $options] = match ($question['type']) {
                'select' => ['select', ['' => __('Choose')] + array_combine($question['options'], $question['options'])],
                'checkbox' => ['toggle', []],
                'textarea' => ['textarea', []],
                default => ['text', []],
            };
            $fields[] = Field::make($name, $question['label'].($question['required'] ? ' *' : ''), $type, $options);
            $values[$name] = $type === 'toggle' ? $given->get($question['key']) === __('Yes') : (string) $given->get($question['key'], '');
        }

        return Act::form(__('Give number'), $url, [...$fields, $number], $values + ['number' => $next]);
    }

    public function siteAccess(Request $request, User $user)
    {
        abort_unless($user->role === Role::Admin, 403);

        $data = $request->validate([
            'all_sites' => ['boolean'],
            'circles' => ['array'], 'circles.*' => ['integer', 'exists:circles,id'],
            'sites' => ['array'], 'sites.*' => ['integer', 'exists:connected_sites,id'],
        ]);

        $grants = ! empty($data['all_sites']) ? [['all_sites' => true]] : [
            ...array_map(fn ($id) => ['circle_id' => $id], $data['circles'] ?? []),
            ...array_map(fn ($id) => ['connected_site_id' => $id], $data['sites'] ?? []),
        ];

        DB::transaction(function () use ($user, $grants) {
            SiteGrant::where('user_id', $user->id)->delete();

            foreach ($grants as $grant) {
                SiteGrant::create(['user_id' => $user->id] + $grant);
            }
        });

        Notice::success(__('Saved'));

        return back();
    }

    private function mayChange(User $user): bool
    {
        return auth()->user()->role === Role::Owner || $user->role !== Role::Owner;
    }

    /** @return array<int, array<string, mixed>> */
    private function fields(bool $new, ?User $user = null): array
    {
        $answers = collect($user?->answers)->map(fn ($answer) => $answer['label'].': '.$answer['value'])->implode("\n");

        return [
            ...($answers ? [Field::make('answers', __('Sign-up answers'), 'note', help: $answers)] : []),
            Field::make('name', __('Name')),
            Field::make('email', __('Email'), 'email'),
            Field::make('number', __('Member number'), help: $new && ($next = MemberNumber::preview(new User)) ? __('Leave empty for none. The next number is :number.', ['number' => $next]) : ($new && MemberNumber::settings()['on'] ? __('Leave empty, then use Give number: this site\'s numbers depend on sign-up answers.') : __('Leave empty for none.'))),
            Field::make('password', __('Password'), 'password', help: $new ? __('12 characters or more.') : __('Leave empty to keep the current password.')),
            Field::make('role', __('Role'), 'select', collect($this->roles())->mapWithKeys(fn (Role $role) => [$role->value => $role->label()])->all()),
            Field::make('also', __('Other jobs'), 'multiselect', collect(Role::jobs())->mapWithKeys(fn (Role $role) => [$role->value => $role->label()])->all(),
                __('For staff who do more than one job, such as a principal who also teaches.')),
            Field::make('member_level_id', __('Member level'), 'select', ['' => __('None')] + MemberLevel::orderBy('rank')->pluck('name', 'id')->all()),
        ];
    }

    /** Only an owner can make another owner. */
    private function roles(): array
    {
        return array_filter(Role::cases(), fn (Role $role) => $role !== Role::Owner || auth()->user()->role === Role::Owner);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::defaults()],
            'role' => ['required', Rule::in(array_map(fn (Role $role) => $role->value, $this->roles()))],
            'member_level_id' => ['nullable', 'exists:member_levels,id'],
            'also' => ['sometimes', 'array'], 'also.*' => [Rule::in(array_map(fn (Role $role) => $role->value, Role::jobs()))],
            'number' => ['nullable', 'string', 'max:60', 'not_regex:/@/', Rule::unique('users')->ignore($user)],
        ]);

        $data['number'] = trim((string) ($data['number'] ?? '')) ?: null;

        $also = array_values(array_diff($data['also'] ?? [], [$data['role']]));
        unset($data['also']);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        // A member holds no job, and a list not sent is left as it was.
        if ($data['role'] === Role::Member->value) {
            $data['also'] = null;
        } elseif ($request->has('also')) {
            $data['also'] = $also ?: null;
        }

        return $data;
    }

    protected function filters(): array
    {
        return [
            'role' => ['label' => __('Role'), 'options' => collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->value => $role->label()])->all(),
                'apply' => fn ($query, string $value) => $query->where(fn ($query) => $query->where('role', $value)->orWhereJsonContains('also', $value))],
            'status' => ['label' => __('Status'), 'options' => ['active' => __('Active'), 'approval' => __('Waiting for approval'), 'invite' => __('Invited'), 'removal' => __('Asked to be removed')],
                'apply' => fn ($query, string $value) => match ($value) {
                    'active' => $query->whereNull('pending'),
                    'removal' => $query->whereNotNull('removal_asked_at'),
                    default => $query->where('pending', $value),
                }],
        ];
    }

    protected function about(): ?string
    {
        return __('Everyone with an account.');
    }
}
