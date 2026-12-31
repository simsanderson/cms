<?php

namespace App\Services;

use App\Models\Grade;
use App\Models\GradeItem;
use App\Models\Registration;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\Submission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Works out class grades, releases them, and adds them up into a transcript. */
class Gradebook
{
    public const SCALE = "A 90 4\nB 80 3\nC 70 2\nD 60 1\nF 0 0";

    public const PASS = 70;

    public function __construct(private Notifier $notifier) {}

    /** The scale as typed: one letter a line, with the lowest percent for it and its grade points. */
    public static function scaleText(): string
    {
        return (string) (Setting::group('academy')['scale'] ?? self::SCALE);
    }

    public static function pass(): float
    {
        return (float) (Setting::group('academy')['pass'] ?? self::PASS);
    }

    /** @return list<array{letter: string, from: float, points: float}>|null best first; null if a line cannot be read */
    public static function parse(string $text): ?array
    {
        $scale = [];

        foreach (preg_split('~\R~', trim($text)) as $line) {
            if (! preg_match('~^\s*([A-Z][A-Z+\-]{0,2})\s+(\d{1,3}(?:\.\d+)?)\s+(\d{1,2}(?:\.\d+)?)\s*$~i', $line, $found)) {
                return null;
            }

            $letter = strtoupper($found[1]);

            // I and W mean something else, and each letter is listed once.
            if (in_array($letter, ['I', 'W', 'P'], true) || isset($scale[$letter]) || $found[2] > 100) {
                return null;
            }

            $scale[$letter] = ['letter' => $letter, 'from' => (float) $found[2], 'points' => (float) $found[3]];
        }

        usort($scale, fn (array $a, array $b) => $b['from'] <=> $a['from']);

        // Every score has to fall somewhere.
        return $scale && end($scale)['from'] == 0 ? $scale : null;
    }

    public static function scale(): array
    {
        return self::parse(self::scaleText()) ?? self::parse(self::SCALE);
    }

    /** @return list<string> the final grades a teacher may choose by hand */
    public static function choices(SchoolClass $class): array
    {
        return [...($class->pass_fail ? ['P', 'F'] : array_column(self::scale(), 'letter')), 'I', 'W'];
    }

    public function letter(SchoolClass $class, float $percent): string
    {
        if ($class->pass_fail) {
            return $percent >= self::pass() ? 'P' : 'F';
        }

        foreach (self::scale() as $line) {
            if ($percent >= $line['from']) {
                return $line['letter'];
            }
        }

        return 'F';
    }

    /** @return Collection<int, GradeItem> */
    public function items(SchoolClass $class): Collection
    {
        return GradeItem::where('class_id', $class->id)->with('work')->orderBy('id')->get();
    }

    /**
     * Every registered student's scores. A score typed by the teacher stands over the one from what was handed in.
     *
     * @return Collection<int, array<string, mixed>> keyed by the student's id
     */
    public function sheet(SchoolClass $class, ?int $only = null): Collection
    {
        $items = $this->items($class);
        $places = $class->registrations()->where('status', 'registered')->when($only, fn ($query) => $query->where('user_id', $only))
            ->with('user')->get()->sortBy(fn (Registration $one) => mb_strtolower($one->user->name));
        $users = $places->pluck('user_id');
        $typed = DB::table('academy_scores')->whereIn('item_id', $items->pluck('id'))->whereIn('user_id', $users)->get()->groupBy('user_id');
        $handed = Submission::whereIn('work_id', $items->pluck('work_id')->filter())->whereIn('user_id', $users)->get()->groupBy('user_id');

        return $places->mapWithKeys(function (Registration $place) use ($class, $items, $typed, $handed) {
            $mine = $typed->get($place->user_id, collect())->keyBy('item_id');
            $scores = [];

            foreach ($items as $item) {
                $done = $item->work_id ? $handed->get($place->user_id, collect())->where('work_id', $item->work_id) : collect();
                // The best try; a pass nobody put a number on is full marks.
                $auto = $done->whereNotNull('score')->max('score') ?? ($done->contains('status', 'passed') ? 100 : null);
                $own = $mine->get($item->id)?->score;
                $scores[$item->id] = [
                    'auto' => $auto === null ? null : (float) $auto,
                    'typed' => $own === null ? null : (float) $own,
                ];
            }

            $weighted = fn (bool $blankIsZero) => $this->percent($items, $scores, $blankIsZero);
            $soFar = $weighted(false);
            $final = $weighted(true);

            return [$place->user_id => [
                'place' => $place,
                'scores' => $scores,
                'missing' => $items->filter(fn (GradeItem $item) => $item->weight > 0 && $this->score($scores[$item->id]) === null)->count(),
                'so_far' => $soFar,
                'so_far_grade' => $soFar === null ? null : $this->letter($class, $soFar),
                'final' => $final,
                'grade' => $place->grade_override ?: ($final === null ? null : $this->letter($class, $final)),
            ]];
        });
    }

    public function score(array $pair): ?float
    {
        return $pair['typed'] ?? $pair['auto'];
    }

    private function percent(Collection $items, array $scores, bool $blankIsZero): ?float
    {
        [$sum, $weight] = [0.0, 0.0];

        foreach ($items as $item) {
            $score = $this->score($scores[$item->id]);

            if ($score === null && ! $blankIsZero) {
                continue;
            }

            $sum += ($score ?? 0) * $item->weight;
            $weight += $item->weight;
        }

        return $weight > 0 ? round($sum / $weight, 1) : null;
    }

    /** Puts the final grades on the students' transcripts and tells them. */
    public function release(SchoolClass $class): int
    {
        $sheet = $this->sheet($class);
        abort_if($class->released_at !== null, 409);

        if ($sheet->isEmpty()) {
            throw new RuntimeException(__('Nobody is registered yet.'));
        }

        if ($sheet->contains(fn (array $row) => $row['grade'] === null)) {
            throw new RuntimeException(__('Add something to grade, or choose each final grade by hand.'));
        }

        $points = array_column(self::scale(), 'points', 'letter');

        DB::transaction(function () use ($class, $sheet, $points) {
            foreach ($sheet as $user => $row) {
                $grade = $row['grade'];
                // Pass or fail, incomplete and withdrawn stay out of the average.
                $worth = $class->pass_fail ? null : ($points[$grade] ?? null);
                Grade::updateOrCreate(['class_id' => $class->id, 'user_id' => $user], [
                    'term' => $class->term->name, 'term_starts_on' => $class->term->starts_on, 'title' => $class->name(),
                    'credits' => $class->credits, 'percent' => in_array($grade, ['I', 'W'], true) ? null : $row['final'],
                    'grade' => $grade, 'points' => $worth, 'earned' => $grade === 'P' || $worth > 0, 'released_at' => now(),
                ]);
            }

            $class->forceFill(['released_at' => now()])->save();
        });

        foreach (Grade::where('class_id', $class->id)->where('earned', true)->pluck('user_id') as $user) {
            app(Progress::class)->passed($class->course, $user);
        }

        $this->notifier->send($sheet->map(fn (array $row) => $row['place']->user), fn () => __('Your grade is in for :class', ['class' => $class->name()]),
            fn () => __('Your final grade has been released. Sign in to see it.'), url('/academy/grades'));

        return $sheet->count();
    }

    /** Takes released grades off transcripts again, to be put right. */
    public function takeBack(SchoolClass $class): void
    {
        DB::transaction(function () use ($class) {
            Grade::where('class_id', $class->id)->delete();
            $class->forceFill(['released_at' => null])->save();
        });
    }

    /**
     * @return array{terms: list<array<string, mixed>>, average: ?float, earned: float}
     */
    public function transcript(int $user): array
    {
        $grades = Grade::where('user_id', $user)->orderBy('term_starts_on')->orderBy('title')->get();
        $sum = fn (Collection $rows) => [
            'average' => ($counted = $rows->filter(fn (Grade $one) => $one->points !== null && $one->credits > 0))->isEmpty() ? null
                : round($counted->sum(fn (Grade $one) => $one->points * $one->credits) / $counted->sum('credits'), 2),
            'earned' => (float) $rows->where('earned', true)->sum('credits'),
        ];

        return [
            'terms' => $grades->groupBy(fn (Grade $one) => $one->term_starts_on->toDateString().' '.$one->term)
                ->map(fn (Collection $rows) => ['name' => $rows->first()->term, 'grades' => $rows->values()] + $sum($rows))->values()->all(),
        ] + $sum($grades);
    }
}
