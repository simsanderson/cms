<?php

use App\Models\User;
use App\Services\MemberImport;
use App\Services\WordPressImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

test('members come with their numbers, the count follows on, and nobody is told', function () {
    Mail::fake();
    Notification::fake();
    $account = fn (int $id, string $role, string $number, string $status = '') => [
        'id' => $id, 'role' => $role, 'email' => "person$id@example.test", 'username' => $number, 'first_name' => 'Person', 'last_name' => (string) $id, 'date_created_gmt' => '2024-03-01T10:00:00',
        'billing' => ['company' => 'Hill Church', 'country' => 'US', 'state' => 'TX', 'city' => '', 'phone' => ''],
        'meta_data' => [['key' => 'chapter_id', 'value' => $number], ['key' => 'account_status', 'value' => $status]],
    ];
    Http::fake(['*/wc/v3/customers*' => Http::response([
        $account(1, 'somemember', 'US-TX004'), $account(2, 'somemember', 'US-TX007', 'pending'), $account(3, 'administrator', 'US-TX009'),
    ])]);

    $import = new MemberImport(app(WordPressImport::class)->from('https://old.example', 'name', 'word'));
    expect($import->members('chapter_id'))->toBe(['added' => 3, 'had' => 0])
        ->and($import->members('chapter_id'))->toBe(['added' => 0, 'had' => 3])
        ->and(User::where('number', 'US-TX009')->sole()->role)->toBe(App\Enums\Role::Admin);

    $first = User::where('number', 'US-TX004')->sole();
    expect($first->created_at->toDateString())->toBe('2024-03-01')
        ->and(collect($first->answers)->pluck('value', 'label')->all())->toBe(['Organisation' => 'Hill Church', 'Country' => 'US', 'State' => 'TX'])
        ->and(User::where('number', 'US-TX007')->sole()->pending)->toBe('approval')
        ->and(User::numberUsed('us-tx009'))->toBeTrue()
        ->and((int) DB::table('member_counters')->where('scope', 'us-tx#')->value('last'))->toBe(9);

    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
});

test('a new password can be asked for by member number, and an unknown one is answered the same', function () {
    Notification::fake();
    $member = person(App\Enums\Role::Member);
    $member->forceFill(['number' => 'US-TX004'])->save();

    $known = $this->post('/admin/forgot-password', ['email' => 'US-TX004']);
    $unknown = $this->post('/admin/forgot-password', ['email' => 'US-TX999']);

    $known->assertSessionHasNoErrors();
    $unknown->assertSessionHasNoErrors();
    expect(session('status'))->not->toBeNull();
});
