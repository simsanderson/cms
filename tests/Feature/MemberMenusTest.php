<?php

use App\Enums\Role;
use App\Models\Group;
use App\Models\MemberLevel;
use App\Models\MenuItem;

function linksFor($user): array
{
    $user ? test()->actingAs($user) : auth()->logout();

    return MenuItem::tree('header')->map(fn (array $node) => $node['item']->label)->all();
}

test('a link for a member level shows to that level and higher, whether their own or a group\'s', function () {
    $silver = MemberLevel::create(['name' => 'Silver', 'rank' => 1]);
    $gold = MemberLevel::create(['name' => 'Gold', 'rank' => 2]);
    MenuItem::create(['location' => 'header', 'label' => 'Silver room', 'url' => '/s', 'position' => 0, 'audience' => "level:{$silver->id}"]);
    MenuItem::create(['location' => 'header', 'label' => 'Gold room', 'url' => '/g', 'position' => 1, 'audience' => "level:{$gold->id}"]);

    $plain = person(Role::Member);
    $member = person(Role::Member);
    $member->forceFill(['member_level_id' => $silver->id])->save();
    $grouped = person(Role::Member);
    $grouped->groups()->attach(Group::create(['name' => 'Elders', 'member_level_id' => $gold->id]));

    expect(linksFor(null))->toBe([])
        ->and(linksFor($plain))->toBe([])
        ->and(linksFor($member))->toBe(['Silver room'])
        ->and(linksFor($grouped))->toBe(['Silver room', 'Gold room'])
        ->and(linksFor(person(Role::Editor)))->toBe(['Silver room', 'Gold room']);

    $gold->delete();
    expect(linksFor($grouped))->toBe([]);
});
