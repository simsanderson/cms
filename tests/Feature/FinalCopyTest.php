<?php

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Setting;
use App\Models\User;
use App\Models\Video;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/** The export of TutorImportTest, made later: optionally with a lesson added and a student joined. */
function laterExport(bool $more): string
{
    $path = tutorExport();

    if ($more) {
        $zip = new ZipArchive;
        $zip->open($path);
        $data = json_decode($zip->getFromName('courses/1/1.json'), true);
        $data['data'][0]['data']['course']['post_modified_gmt'] = '2030-02-10 10:00:00';
        $data['data'][0]['data']['course']['contents'][0]['children'][] = ['ID' => 14, 'post_type' => 'lesson', 'post_title' => 'Two', 'post_status' => 'publish', 'menu_order' => 3, 'post_content' => 'New.', 'meta' => [], 'post_date_gmt' => '2030-02-10 10:00:00'];
        $zip->addFromString('courses/1/1.json', json_encode($data));
        $zip->addFromString('courses/1/enrollments.json', json_encode(['data' => [['data' => ['enrollments' => [['enrollment' => ['post_status' => 'completed'], 'student' => ['ID' => 104]]]]]]]));
        $zip->close();
    }

    return $path;
}

test('the last copy adds only what is new, keeps what was done here and lists what changed there', function () {
    Storage::fake('local');
    Storage::fake('uploads');
    Notification::fake();
    Http::fake(['old.example/essay.pdf' => Http::response('%PDF-1.4 essay')]);
    Setting::saveGroup('copy', ['on' => true]);

    $people = [
        ['id' => 100, 'email' => 'ann@example.com', 'name' => 'Ann', 'levels' => [['id' => 4]]],
        ['id' => 101, 'email' => 'bo@example.com', 'name' => 'Bo', 'levels' => []],
    ];
    $plan = ['site' => 'https://old.example', 'library_category' => 'Videos', 'programs' => [['title' => 'Diploma', 'level' => 4, 'category' => 'Diploma']], 'people' => $people];
    $folder = sys_get_temp_dir().'/final-'.bin2hex(random_bytes(4));
    mkdir($folder);
    file_put_contents("$folder/first.json", json_encode($plan));
    $this->artisan('cms:import-tutor', ['export' => laterExport(false), 'plan' => "$folder/first.json"])->assertSuccessful();

    // Work done here since: a course renamed, a lesson rewritten, a student's place ended.
    $course = Course::firstWhere('title', 'Listening');
    $course->update(['title' => 'Listening well', 'slug' => 'listening-well']);
    $course->lessons->sole()->update(['body' => '<p>Rewritten here.</p>']);
    Enrollment::where('user_id', User::firstWhere('email', 'bo@example.com')->id)->update(['ended_at' => now()]);

    copy(laterExport(true), "$folder/courses.zip");
    $plan['people'][] = ['id' => 104, 'email' => 'di@example.com', 'name' => 'Di', 'levels' => []];
    file_put_contents("$folder/plan.json", json_encode($plan));
    file_put_contents("$folder/ticks.json", json_encode(['di@example.com' => [14, 21, 999]]));
    file_put_contents("$folder/final.json", json_encode(['site' => 'https://old.example', 'since' => '2030-01-31', 'tutor' => ['export' => 'courses.zip', 'plan' => 'plan.json'], 'ticks' => 'ticks.json']));

    foreach ([1, 2] as $run) {
        $this->artisan('cms:final-copy', ['folder' => $folder])
            ->expectsQuestion('Application password on the old site', '')
            ->expectsOutputToContain('Listening well')->assertSuccessful();
    }

    $di = User::firstWhere('email', 'di@example.com');
    expect([Course::count(), Video::count(), User::count()])->toBe([2, 1, 3])
        ->and($course->fresh()->title)->toBe('Listening well')
        ->and($course->lessons()->pluck('title')->all())->toBe(['One', 'Two'])
        ->and($course->lessons()->first()->body)->toBe('<p>Rewritten here.</p>')
        ->and(Enrollment::where('user_id', User::firstWhere('email', 'bo@example.com')->id)->whereNull('ended_at')->exists())->toBeFalse()
        ->and(Enrollment::where('user_id', $di->id)->where('course_id', $course->id)->exists())->toBeTrue()
        ->and(DB::table('lesson_progress')->where('user_id', $di->id)->count())->toBe(1)
        ->and(DB::table('video_watching')->where('user_id', $di->id)->where('watched', true)->count())->toBe(1);
    Notification::assertNothingSent();
});

test('a last copy without its files brings nothing', function () {
    Setting::saveGroup('copy', ['on' => true]);
    $folder = sys_get_temp_dir().'/final-'.bin2hex(random_bytes(4));
    mkdir($folder);
    file_put_contents("$folder/final.json", json_encode(['site' => 'https://old.example', 'since' => '2030-01-31', 'ticks' => 'gone.json']));

    $this->artisan('cms:final-copy', ['folder' => $folder])->expectsQuestion('Application password on the old site', '')->assertFailed();
});
