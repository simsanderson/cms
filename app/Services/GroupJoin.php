<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Form;
use App\Models\FormEntry;
use App\Models\Group;
use App\Models\User;
use App\Support\MemberNumber;
use App\Support\SignupMessages;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Someone who sent a form is let into a group, once staff approve. One with no account is emailed
 * a link to make it with their own password; until then the account cannot be used.
 */
class GroupJoin
{
    public const DAYS = 7;

    public function __construct(private Notifier $notifier) {}

    /** The address the sender gave in the question the form names, or null. */
    public static function address(Form $form, FormEntry $entry): ?string
    {
        $field = $form->automations['group']['field'] ?? null;
        $given = collect($entry->answers)->firstWhere('key', $field)['value'] ?? '';

        return filter_var($given, FILTER_VALIDATE_EMAIL) ? mb_strtolower($given) : null;
    }

    /**
     * @return array{0: string, 1: array<string>} 'added' or 'invited', and what did not go out
     */
    public function approve(Group $group, Form $form, FormEntry $entry): array
    {
        $email = self::address($form, $entry);
        abort_if($email === null, 422);
        $user = User::where('email', $email)->first();

        // No account, or one nobody has yet proved is theirs: they are invited to make it.
        if (! $user || in_array($user->pending, ['email', 'invite'], true)) {
            $user ??= (new User)->forceFill(['email' => $email, 'role' => Role::Member]);

            // What an unconfirmed sign-up typed may be anyone's, so none of it is carried over.
            if (! $user->exists || $user->pending === 'email') {
                $user->forceFill(['name' => $this->name($form, $entry, $email), 'answers' => null, 'locale' => null]);
            }

            $user->forceFill(['password' => Str::random(40), 'pending' => 'invite'])->save();
            $group->users()->syncWithoutDetaching([$user->id]);

            return ['invited', $this->invite($user, $group)];
        }

        $waiting = $user->pending === 'approval';

        if ($waiting) {
            $user->forceFill(['pending' => null])->save();
            MemberNumber::issue($user);
        }

        $group->users()->syncWithoutDetaching([$user->id]);

        $failed = $waiting ? SignupMessages::approved($user) : [];

        return ['added', [...$failed, ...$this->notifier->send([$user], fn () => __('You were added to :group', ['group' => $group->name]),
            fn () => __('You are now part of :group at :site.', ['group' => $group->name, 'site' => config('app.name')]), route('login'))]];
    }

    /** @return array<string> what did not go out */
    private function invite(User $user, Group $group): array
    {
        $link = url(URL::temporarySignedRoute('invite.show', now()->addDays(self::DAYS), ['user' => $user->id, // Tied to the address too: correcting a mistyped one ends the link sent to it.
            'v' => EmailChange::stamp($user)], absolute: false));

        return $this->notifier->send([$user], fn () => __('You are invited to :group', ['group' => $group->name]),
            fn () => __(':site has invited you to join :group. Open the link and choose a password. It works for :days days. If you did not expect this, ignore it.',
                ['site' => config('app.name'), 'group' => $group->name, 'days' => self::DAYS]), $link);
    }

    /** From a question called name, or else the start of the address. */
    private function name(Form $form, FormEntry $entry, string $email): string
    {
        $given = trim((string) (collect($entry->answers)->firstWhere('key', 'name')['value'] ?? ''));

        return Str::limit($given !== '' ? $given : Str::before($email, '@'), 120, '');
    }
}
