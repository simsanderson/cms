<?php

use App\Models\Application;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\User;
use App\Models\Video;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

function tutorExport(): string
{
    $video = fn (string $id) => ['_video' => [['source' => 'youtube', 'source_youtube' => "https://youtu.be/$id", 'runtime' => ['hours' => '00', 'minutes' => '10', 'seconds' => '5']]]];
    $item = fn (int $id, string $type, string $title, int $order, array $meta = [], array $more = []) => ['ID' => $id, 'post_type' => $type, 'post_title' => $title, 'post_status' => 'publish', 'menu_order' => $order, 'post_content' => 'Read this.', 'meta' => $meta] + $more;
    $course = fn (string $title, string $category, array $children) => ['post_title' => $title, 'post_name' => str($title)->slug()->value(), 'post_status' => 'publish', 'post_content' => '', 'meta' => [],
        'taxonomies' => ['categories' => [['name' => $category]]], 'contents' => [['post_title' => 'All', 'menu_order' => 0, 'children' => $children]]];
    $wrap = fn (array $data) => json_encode(['data' => array_map(fn ($one) => ['data' => $one], $data)]);

    $path = tempnam(sys_get_temp_dir(), 'tutor');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('courses/1/1.json', $wrap([['course' => $course('Listening', 'Diploma', [
        $item(11, 'lesson', 'One', 0, $video('dQw4w9WgXcQ')),
        $item(12, 'tutor_quiz', 'Check', 1, ['tutor_quiz_option' => [['passing_grade' => '80']]], ['question_answer' => [
            ['question' => ['question_id' => '5', 'question_type' => 'multiple_choice', 'question_title' => 'Which?'], 'answers' => [
                ['answer_id' => '7', 'answer_title' => 'This', 'is_correct' => '1', 'answer_order' => '1'], ['answer_id' => '8', 'answer_title' => 'That', 'is_correct' => '0', 'answer_order' => '2']]],
        ]]),
        $item(13, 'tutor_assignments', 'Essay', 2, ['assignment_option' => [['total_mark' => '10', 'pass_mark' => '5']]]),
    ])]]));
    $zip->addFromString('courses/1/enrollments.json', $wrap([['enrollments' => [['enrollment' => ['post_status' => 'completed'], 'student' => ['ID' => 101]]]]]));
    $zip->addFromString('courses/1/progress.json', $wrap([['progress' => [
        'course_completion' => [['completion' => ['user_id' => '100', 'comment_date' => '2026-01-02 10:00:00']]],
        'quiz_attempts_and_answers' => [['quiz_id' => '12', 'user_id' => '100', 'attempt_status' => 'attempt_ended', 'result' => 'pass', 'total_marks' => '1', 'earned_marks' => '1', 'attempt_started_at' => '2026-01-01 10:00:00',
            'quiz_attempt_answers' => [['question_id' => '5', 'given_answer' => '7', 'is_correct' => '1']]]],
        'submitted_assignments' => [['comment_post_ID' => '13', 'user_id' => '100', 'comment_approved' => 'submitted', 'comment_content' => 'My essay', 'comment_date' => '2026-01-01 11:00:00',
            'assignment_meta' => ['assignment_mark' => ['4'], 'evaluate_time' => ['2026-01-02'], 'uploaded_attachments' => [json_encode([['url' => 'https://old.example/essay.pdf', 'name' => 'essay.pdf']])]]]],
    ]]]));
    $zip->addFromString('courses/2/2.json', $wrap([['course' => $course('Listening - Videos', 'Videos', [$item(21, 'lesson', 'One', 0, $video('dQw4w9WgXcQ'))])]]));
    $zip->addFromString('courses/3/3.json', $wrap([['course' => $course('Extra', 'Loose', [])]]));
    $zip->close();

    return $path;
}

test('courses, tests, plans and students come over, and nobody is told', function () {
    Storage::fake('local');
    Storage::fake('uploads');
    Notification::fake();
    Http::fake(['old.example/essay.pdf' => Http::response('%PDF-1.4 essay')]);
    Setting::saveGroup('copy', ['on' => true]);

    $plan = tempnam(sys_get_temp_dir(), 'plan');
    file_put_contents($plan, json_encode([
        'site' => 'https://old.example', 'library_category' => 'Videos', 'library_levels' => ['11' => 1], 'subscription' => ['monthly' => 20, 'yearly' => 180],
        'programs' => [['title' => 'Diploma', 'level' => 4, 'awaiting' => 5, 'category' => 'Diploma', 'price' => 100, 'library' => true]],
        'people' => [
            ['id' => 100, 'email' => 'ann@example.com', 'name' => 'Ann', 'registered' => ['gmt' => '2025-05-01 10:00:00'], 'roles' => ['subscriber'], 'levels' => [['id' => 4, 'start' => '2026-01-01']]],
            ['id' => 101, 'email' => 'bo@example.com', 'name' => 'Bo', 'roles' => ['subscriber'], 'levels' => [['id' => 11, 'start' => '2026-01-01']]],
            ['id' => 102, 'email' => 'cy@example.com', 'name' => 'Cy', 'roles' => ['subscriber'], 'levels' => [['id' => 5]]],
            ['id' => 103, 'email' => 'boss@example.com', 'name' => 'Boss', 'roles' => ['administrator']],
        ],
    ]));
    $export = tutorExport();

    $this->artisan('cms:import-tutor', ['export' => $export, 'plan' => $plan])->assertSuccessful();

    $course = Course::firstWhere('title', 'Listening');
    [$test, $essay] = $course->works;
    $ann = User::firstWhere('email', 'ann@example.com');
    $bo = User::firstWhere('email', 'bo@example.com');

    expect($course->lessons->sole()->video_url)->toBe('https://youtu.be/dQw4w9WgXcQ')
        ->and($course->lessons->sole()->minutes)->toBe(11)
        ->and($test->questions[0])->toMatchArray(['type' => 'one', 'options' => ['This', 'That'], 'right' => [0]])
        ->and($essay->pass_mark)->toBe(50)
        ->and(Video::sole()->title)->toBe('Listening: One')
        ->and(Program::sole()->courses->pluck('title')->all())->toBe(['Listening'])
        ->and(Course::firstWhere('title', 'Extra')->approval)->toBeTrue()
        ->and(Enrollment::where('user_id', $ann->id)->whereNotNull('program_id')->exists())->toBeTrue()
        ->and(Enrollment::where('user_id', $bo->id)->whereNotNull('course_id')->exists())->toBeTrue()
        ->and(Enrollment::where('user_id', $bo->id)->whereNotNull('member_level_id')->sole()->ends_at->isFuture())->toBeTrue()
        ->and(Application::sole()->status)->toBe('waiting')
        ->and(User::where('email', 'boss@example.com')->sole()->role)->toBe(App\Enums\Role::Admin)
        ->and(DB::table('lesson_progress')->where('user_id', $ann->id)->count())->toBe(1)
        ->and(DB::table('program_students')->where('user_id', $ann->id)->whereNotNull('finished_at')->exists())->toBeTrue()
        ->and(Submission::where('work_id', $test->id)->sole()->answers[0]['given'])->toBe(0)
        ->and(Submission::where('work_id', $essay->id)->sole())->status->toBe('redo')->score->toBe(40)->file_name->toBe('essay.pdf');

    // Run again, nothing is doubled.
    $this->artisan('cms:import-tutor', ['export' => $export, 'plan' => $plan])->assertSuccessful();
    expect([Course::count(), Video::count(), Submission::count(), User::count()])->toBe([2, 1, 2, 4]);
    Notification::assertNothingSent();
});
