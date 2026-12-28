<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Application;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Order;
use Illuminate\Support\Facades\Mail;

function approvedCourse(array $more = []): Course
{
    return Course::create($more + ['title' => 'Grief', 'slug' => 'grief', 'audience' => 'all', 'published' => true, 'price' => 2500, 'approval' => true]);
}

test('applying, approval that sends the way to pay, and paying enrolls', function () {
    Mail::fake();
    approvedCourse();
    $editor = person(Role::Editor);
    $member = person(Role::Member);
    $this->get('/courses/grief')->assertSee('Sign in to apply')->assertDontSee('Sign in to enroll');

    $this->actingAs($member)->post('/courses/grief/enroll');
    expect(Order::count())->toBe(0);
    $this->post('/courses/grief/apply', ['note' => 'I lead a group.']);
    $this->post('/courses/grief/apply', ['note' => 'Again']);
    expect(Application::sole()->note)->toBe('I lead a group.');
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo($editor->email));
    $this->get('/courses/grief')->assertSee('You have applied.');
    $this->get('/admin/applications')->assertForbidden();

    $id = Application::sole()->id;
    $this->actingAs($editor)->get('/admin/applications')->assertOk()->assertSee('I lead a group.');
    $this->post("/admin/applications/{$id}/approve")->assertRedirect();
    $order = Order::sole();
    expect($order->total)->toBe(2500)->and($order->user_id)->toBe($member->id)->and(Enrollment::count())->toBe(0);
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo($member->email) && str_contains($mail->url ?? '', "/order/{$order->token}/open"));

    $this->actingAs($member)->get("/order/{$order->token}/open")->assertRedirect("/order/{$order->token}");
    $this->get('/courses/grief')->assertSee('You are approved.');
    $this->post('/courses/grief/enroll')->assertRedirect('/order/'.$order->token);
    $order->refresh()->update(['status' => 'paid']);
    expect(Enrollment::count())->toBe(1);
});

test('a declined person cannot pay and may apply again, and a free one enrolls on approval', function () {
    $course = approvedCourse();
    $editor = person(Role::Editor);
    $member = person(Role::Member);
    $this->actingAs($member)->post('/courses/grief/apply');
    $id = Application::sole()->id;
    $this->actingAs($editor)->post("/admin/applications/{$id}/approve");
    $this->post("/admin/applications/{$id}/decline", ['reason' => 'Full this term']);
    $order = Order::sole();
    $this->actingAs($member)->post("/order/{$order->token}/pay")->assertSessionHasErrors('order');
    $this->get('/courses/grief')->assertSee('Your last application was not approved.');
    $this->post('/courses/grief/apply');
    expect(Application::sole()->status)->toBe('waiting');

    $course->update(['price' => 0]);
    $this->actingAs($editor)->post("/admin/applications/{$id}/approve");
    expect(Enrollment::running()->count())->toBe(1);
});

test('approval needs a price', function () {
    $course = approvedCourse();
    $this->actingAs(person(Role::Editor));
    $data = ['title' => 'Grief', 'slug' => 'grief', 'audience' => 'all', 'published' => true, 'approval' => true];
    $this->put("/admin/courses/{$course->id}", $data + ['price' => ''])->assertSessionHasErrors('approval');
    $this->put("/admin/courses/{$course->id}", $data + ['price' => '0'])->assertSessionHasNoErrors();
});
