<?php

use App\Enums\Role;
use App\Models\MenuItem;
use App\Models\Program;
use App\Models\User;
use App\Services\Enrollment;
use App\Support\Audience;

test('a menu link can be for one program\'s students only', function () {
    $program = Program::create(['title' => 'Masters', 'slug' => 'masters', 'audience' => 'all']);
    MenuItem::create(['location' => 'header', 'label' => 'My masters', 'url' => '/masters', 'position' => 1, 'audience' => "program:{$program->id}"]);
    $user = User::factory()->create(['role' => Role::Member]);
    $seen = fn () => MenuItem::tree('header')->count();

    expect(Audience::options())->toHaveKey("program:{$program->id}");
    $this->actingAs($user);
    expect($seen())->toBe(0);
    app(Enrollment::class)->enroll($program, $user->id, null);
    expect($seen())->toBe(1);
    $this->actingAs(User::factory()->create(['role' => Role::Admin]));
    expect($seen())->toBe(1);
});
