<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GradeItem;
use App\Models\SchoolClass;
use App\Models\User;
use App\Models\Work;
use App\Services\Gradebook;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use RuntimeException;

/** A class's gradebook. Teachers see their own. */
class GradebookController extends Controller
{
    public function show(Request $request, int $id, Gradebook $book)
    {
        $class = $this->mine($request, $id);
        $items = $book->items($class);
        $total = $items->sum('weight');

        return Inertia::render('gradebook', [
            'title' => $class->name(),
            'id' => $class->id,
            'about' => array_values(array_filter([$class->term->name, $class->when(), $class->teacherNames()])),
            'released' => $class->released_at?->translatedFormat('j F Y'),
            'passFail' => $class->pass_fail,
            'manage' => Gate::allows('learning'),
            'choices' => Gradebook::choices($class),
            'items' => $items->map(fn (GradeItem $item) => [
                'id' => $item->id, 'title' => $item->title(), 'linked' => $item->work_id !== null, 'weight' => $item->weight,
                'share' => $total > 0 ? (int) round($item->weight * 100 / $total) : 0,
            ]),
            // How many of the course's assignments and tests are not in the gradebook yet.
            'waiting' => Work::where('course_id', $class->course_id)->where('published', true)->whereNotIn('id', $items->pluck('work_id')->filter())->count(),
            'students' => $book->sheet($class)->map(fn (array $row, int $user) => [
                'user' => $user, 'name' => $row['place']->user->name, 'scores' => $row['scores'], 'missing' => $row['missing'],
                'percent' => $row['so_far'], 'letter' => $row['so_far_grade'], 'override' => $row['place']->grade_override ?? '',
                'final' => $row['final'], 'grade' => $row['grade'],
            ])->values(),
        ]);
    }

    /** Weights, typed scores and chosen grades, all at once. Only what was changed is sent. */
    public function save(Request $request, int $id, Gradebook $book)
    {
        $class = $this->open($request, $id);
        $data = $request->validate([
            'weights' => ['array'], 'weights.*' => ['required', 'numeric', 'min:0', 'max:1000'],
            'scores' => ['array'], 'scores.*' => ['array'], 'scores.*.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'finals' => ['array'], 'finals.*' => ['nullable', Rule::in(Gradebook::choices($class))],
        ]);
        $items = $book->items($class)->keyBy('id');
        $places = $class->registrations()->where('status', 'registered')->get()->keyBy('user_id');

        DB::transaction(function () use ($data, $items, $places) {
            foreach ($data['weights'] ?? [] as $item => $weight) {
                $items->get($item)?->update(['weight' => $weight]);
            }

            foreach ($data['scores'] ?? [] as $user => $given) {
                foreach ($given as $item => $score) {
                    if (! $places->has($user) || ! $items->has($item)) {
                        continue;
                    }

                    $key = ['item_id' => (int) $item, 'user_id' => (int) $user];
                    $score === null || $score === ''
                        ? DB::table('academy_scores')->where($key)->delete()
                        : DB::table('academy_scores')->updateOrInsert($key, ['score' => $score]);
                }
            }

            foreach ($data['finals'] ?? [] as $user => $grade) {
                $places->get($user)?->forceFill(['grade_override' => $grade ?: null])->save();
            }
        });

        Notice::success(__('Saved'));

        return back();
    }

    public function add(Request $request, int $id)
    {
        $class = $this->open($request, $id);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'weight' => ['required', 'numeric', 'min:0', 'max:1000']]);
        GradeItem::create(['class_id' => $class->id] + $data);
        Notice::success(__('Added'));

        return back();
    }

    public function coursework(Request $request, int $id)
    {
        $class = $this->open($request, $id);

        foreach (Work::where('course_id', $class->course_id)->where('published', true)->orderBy('position')->orderBy('id')->pluck('id') as $work) {
            GradeItem::firstOrCreate(['class_id' => $class->id, 'work_id' => $work]);
        }

        Notice::success(__('Added'));

        return back();
    }

    public function remove(Request $request, int $id, int $item)
    {
        $class = $this->open($request, $id);
        GradeItem::where('class_id', $class->id)->findOrFail($item)->delete();
        Notice::success(__('Removed'));

        return back();
    }

    public function release(Request $request, int $id, Gradebook $book)
    {
        try {
            $count = $book->release($this->open($request, $id));
            Notice::success(trans_choice(':count grade released|:count grades released', $count));
        } catch (RuntimeException $e) {
            Notice::error(__('Grades not released'), $e->getMessage());
        }

        return back();
    }

    public function takeBack(Request $request, int $id, Gradebook $book)
    {
        $book->takeBack($this->mine($request, $id));
        Notice::success(__('Grades taken back. Release them again when they are right.'));

        return back();
    }

    public function transcript(int $user, Gradebook $book)
    {
        $student = User::findOrFail($user);

        return response()->view('academy.transcript', ['student' => $student, 'record' => $book->transcript($student->id), 'back' => url()->previous(url('/admin/academy/classes'))])
            ->header('Cache-Control', 'private, no-store');
    }

    private function mine(Request $request, int $id): SchoolClass
    {
        $class = SchoolClass::with(['course', 'term'])->findOrFail($id);
        abort_unless(Gate::allows('courses') || $class->teaches($request->user()), 403);

        return $class;
    }

    /** Released grades are not changed under the students; they are taken back first. */
    private function open(Request $request, int $id): SchoolClass
    {
        $class = $this->mine($request, $id);
        abort_if($class->released_at !== null, 409, __('These grades are released. Take them back to change them.'));

        return $class;
    }
}
