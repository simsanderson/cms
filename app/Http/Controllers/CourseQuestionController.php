<?php

namespace App\Http\Controllers;

use App\Support\Told;
use App\Support\OwnStudents;
use App\Http\Controllers\Concerns\OpensCourses;
use App\Models\Course;
use App\Models\CourseQuestion;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** A student asks about a course, or writes back under their own question. */
class CourseQuestionController extends Controller
{
    use OpensCourses;

    public function store(Request $request, string $slug, Notifier $notifier)
    {
        $course = Course::where('slug', $slug)->firstOrFail();

        if ($this->shut($course)) {
            abort(403);
        }

        $data = $request->validate([
            'question' => ['required', 'string', 'max:5000'],
            'lesson' => ['nullable', 'integer'],
            'under' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        $lesson = isset($data['lesson']) ? $course->lessons()->find($data['lesson']) : null;
        // Only under a question of their own.
        $under = isset($data['under']) ? CourseQuestion::where('course_id', $course->id)->where('user_id', $user->id)->whereNull('parent_id')->findOrFail($data['under']) : null;

        $said = CourseQuestion::create([
            'course_id' => $course->id, 'lesson_id' => $under ? $under->lesson_id : $lesson?->id, 'user_id' => $user->id,
            'parent_id' => $under?->id, 'name' => $user->name, 'body' => trim($data['question']),
        ]);
        $root = $under ?? $said;
        $root->update(['answered_at' => null]);

        $staff = User::all()->filter(fn (User $one) => $one->id !== $user->id && Gate::forUser($one)->allows('mark')
            && (OwnStudents::for($one)?->has($course->id, $user->id) ?? true));
        [$people, $addresses] = Told::who('questions', $staff);
        $notifier->send($people, fn () => __('A question about :course', ['course' => $course->title]),
            $user->name.': '.Str::limit($said->body, 500), url("/admin/questions/{$root->id}"), $addresses, 'question');

        return redirect('/courses/'.$course->slug.($lesson ? '/'.$lesson->id : '').'#questions')->with('question_sent', true);
    }
}
