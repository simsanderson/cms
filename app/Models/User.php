<?php

namespace App\Models;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Translation\HasLocalePreference;
use App\Services\Languages;
use App\Services\MailConfig;
use Illuminate\Support\Facades\Storage;
use App\Support\Uploads;
use Illuminate\Support\Str;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected $fillable = ['name', 'email', 'password', 'role', 'member_level_id', 'number', 'also'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $attributes = ['role' => 'member'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'also' => 'array',
            'answers' => 'array',
            'notices' => 'array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    protected function email(): Attribute
    {
        return Attribute::set(fn (?string $email) => $email === null ? null : mb_strtolower(trim($email)));
    }

    /** What this person is written to in, the password reset included. */
    public function preferredLocale(): string
    {
        return isset(Languages::all()[$this->locale ?? '']) ? $this->locale : Languages::site();
    }

    public function turnOffTwoStepSignIn(): void
    {
        $this->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    }

    /** Their own picture, where they have added one. */
    public function avatarUrl(): ?string
    {
        return $this->avatar ? Storage::disk('uploads')->url($this->avatar) : null;
    }

    public function memberLevel(): BelongsTo
    {
        return $this->belongsTo(MemberLevel::class);
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class);
    }

    public function siteGrants(): HasMany
    {
        return $this->hasMany(SiteGrant::class);
    }

    public function hasTwoStepSignIn(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /** Connected sites this person may administer. The owner reaches all of them. */
    public function reachableSites(): Builder
    {
        $query = ConnectedSite::query();

        if ($this->role === Role::Owner || $this->siteGrants()->where('all_sites', true)->exists()) {
            return $query;
        }

        $circleIds = $this->siteGrants()->whereNotNull('circle_id')->pluck('circle_id');
        $siteIds = $this->siteGrants()->whereNotNull('connected_site_id')->pluck('connected_site_id');

        return $query->where(fn (Builder $q) => $q
            ->whereIn('id', $siteIds)
            ->orWhereHas('circles', fn (Builder $c) => $c->whereIn('circles.id', $circleIds)));
    }

    /** Nothing to send with is said on the screen, not thrown at the person asking. */
    public function sendPasswordResetNotification($token): void
    {
        if (MailConfig::ready()) {
            $this->notify(new ResetPassword($token));
        }
    }

    /** A number once held is remembered, so the count never gives it to someone else. */
    private static function remember(?string ...$numbers): void
    {
        foreach (array_filter($numbers, 'filled') as $number) {
            DB::table('used_numbers')->insertOrIgnore(['number' => mb_strtolower($number)]);
        }
    }

    public static function numberUsed(string $number): bool
    {
        $number = mb_strtolower($number);

        return DB::table('used_numbers')->where('number', $number)->exists() || self::whereRaw('lower(number) = ?', [$number])->exists();
    }

    protected static function booted(): void
    {
        static::saved(function (User $user) {
            if ($user->wasRecentlyCreated || $user->wasChanged('number')) {
                self::remember($user->number, $user->getOriginal('number'));
            }
        });
        static::deleted(fn (User $user) => self::remember($user->number));
        // Nothing goes on being taken from someone who has no account here to stop it from.
        static::deleting(fn (User $user) => \App\Models\FormEntry::where('user_id', $user->id)->whereIn('recurring', ['pending', 'active'])->get()
            ->each(fn (\App\Models\FormEntry $entry) => app(\App\Services\Recurring::class)->stop($entry)));
        static::deleted(function (User $user) {
            if ($user->avatar) {
                Storage::disk('uploads')->delete($user->avatar);
            }
        });
        // A new password or address ends what was let in under the old one.
        static::updated(function (User $user) {
            if ($user->wasChanged(['password', 'email'])) {
                ApiKey::where('user_id', $user->id)->delete();
            }
        });
        // What they handed in goes with them.
        static::deleted(fn (User $user) => Storage::disk('local')->deleteDirectory('submissions/'.$user->id));

        // So do the files sent at sign-up, once no answer points at them.
        static::deleted(fn (User $user) => Uploads::forget($user->answers));
        static::updated(function (User $user) {
            if ($user->wasChanged('answers')) {
                $still = array_column($user->answers ?? [], 'file');
                Uploads::forget(array_filter($user->getOriginal('answers') ?? [], fn (array $answer) => ! in_array($answer['file'] ?? null, $still, true)));
            }
        });

        // "Remember me" cookies made before a password change stop working.
        static::updating(function (User $user) {
            if ($user->isDirty('password')) {
                $user->remember_token = Str::random(60);
            }
        });
    }

    /**
     * An import has found this address among the old site's people. Where nobody ever proved it was
     * theirs, whoever typed it loses the password: only the mailbox's owner gets in, by a reset link.
     */
    public function claimFromImport(): void
    {
        if ($this->pending === 'email') {
            $this->forceFill(['password' => Str::random(40), 'answers' => null, 'pending' => null])->save();
        }
    }

    /** Whether their main role, or another job they hold, is one of these. */
    public function holds(Role ...$roles): bool
    {
        // Someone who is not staff holds nothing, whatever is left over in the list.
        return $this->role->isStaff() && (in_array($this->role, $roles, true)
            || array_intersect((array) $this->also, array_map(fn (Role $role) => $role->value, $roles)) !== []);
    }

    /** @return list<int> courses they teach in a term that is not over */
    public function teaching(): array
    {
        if (! \App\Services\Academy::on() || ! $this->holds(Role::Instructor, Role::Principal)) {
            return [];
        }

        return SchoolClass::whereJsonContains('teachers', $this->id)->whereHas('term', fn ($query) => $query->current())
            ->pluck('course_id')->map(intval(...))->unique()->values()->all();
    }

    /** Whether they write this course's lessons, assignments and tests. */
    public function writes(int $course): bool
    {
        return $this->role->editsContent() || $this->holds(Role::Principal) || in_array($course, $this->teaching(), true);
    }
}
