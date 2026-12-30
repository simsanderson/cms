<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Media;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\User;
use App\Support\Own;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Giving certificates, and what is written on them. */
class Certificates
{
    public function __construct(private Notifier $notifier) {}

    /** Gives it once. One already given, or withdrawn by staff, is left as it is. */
    public function award(Course|Program $what, int $user, bool $tell = true, ?\DateTimeInterface $at = null): ?Certificate
    {
        $person = User::find($user);

        if (! $person) {
            return null;
        }

        $certificate = Certificate::firstOrCreate(
            ['user_id' => $user, $what instanceof Course ? 'course_id' : 'program_id' => $what->id],
            ['code' => Str::upper(Str::random(12)), 'name' => $person->name, 'title' => $what->title, 'issued_at' => $at ?? now()],
        );

        if ($certificate->wasRecentlyCreated && $tell) {
            $this->notifier->send([$person], fn () => __('You have earned a certificate'),
                fn () => __('For finishing “:what”. You can open it, print it or save it.', ['what' => $what->shown('title')]), $certificate->url(), kind: 'certificate');
        }

        return $certificate;
    }

    /** For those who finished before it was set to give one. They are not written to. */
    public function catchUp(Course|Program $what): void
    {
        if (! $what->certificate) {
            return;
        }

        if ($what instanceof Program) {
            ProgramStudent::where('program_id', $what->id)->whereNotNull('finished_at')->get()
                ->each(fn (ProgramStudent $one) => $this->award($what, $one->user_id, false, $one->finished_at));

            return;
        }

        $progress = app(Progress::class);

        DB::table('lesson_progress')->whereIn('lesson_id', $what->lessons()->pluck('id'))->pluck('user_id')
            ->merge(Submission::whereIn('work_id', $what->works()->pluck('id'))->pluck('user_id'))->unique()
            ->filter(fn ($user) => $progress->course($what, (int) $user)->complete)
            // Dated the day they finished the last lesson, not the day this ran.
            ->each(fn ($user) => $this->award($what, (int) $user, false, ($last = DB::table('lesson_progress')->whereIn('lesson_id', $what->lessons()->pluck('id'))->where('user_id', $user)->max('finished_at')) ? new \DateTimeImmutable($last) : null));
    }

    /**
     * What is written around the name, in the reader's language where the site has the words.
     *
     * @return array{organization: string, heading: string, statement: string, signer: ?string, signer_title: string, logo: ?string, signature: ?string}
     */
    public static function wording(): array
    {
        $saved = Setting::group('certificate');
        $picture = fn (string $key) => ($saved[$key] ?? null) ? Media::where('disk', '!=', 'local')->find($saved[$key])?->url : null;

        return [
            'organization' => Own::t($saved['organization'] ?? null) ?: config('app.name'),
            'heading' => Own::t($saved['heading'] ?? null) ?: __('Certificate of completion'),
            'statement' => Own::t($saved['statement'] ?? null) ?: __('has successfully completed'),
            'signer' => $saved['signer'] ?? null,
            'signer_title' => Own::t($saved['signer_title'] ?? null),
            'logo' => $picture('logo'),
            'signature' => $picture('signature'),
        ];
    }
}
