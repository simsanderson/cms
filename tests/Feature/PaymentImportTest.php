<?php

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Facades\Notification;

test('membership payments come over once as past orders, without card details, and nobody is told', function () {
    Notification::fake();
    Setting::saveGroup('copy', ['on' => true]);
    $buyer = person(App\Enums\Role::Member);
    $file = tempnam(sys_get_temp_dir(), 'pay');
    $head = 'id,user_id,first_name,last_name,user_email,level_name,tax,couponamount,total,accountnumber,status,gateway_environment,discount_code,timestamp';
    $write = fn (string $status) => file_put_contents($file, implode("\n", [$head,
        "7,100,A,Buyer,{$buyer->email},Masters,0,25,75.00,XXXX4242,$status,live,spring,2025-03-04 10:00:00",
        '8,101,B,Other,gone@example.test,Videos,0,0,20,,success,live,,2025-03-05 10:00:00',
        '9,101,B,Other,gone@example.test,Videos,0,0,20,,error,live,,2025-03-05 11:00:00',
        '10,101,B,Other,gone@example.test,Free,0,0,0,,success,live,,2025-03-06 10:00:00',
    ])."\n");

    $write('success');
    $this->artisan('cms:import-payments', ['export' => $file])->assertSuccessful();
    $this->artisan('cms:import-payments', ['export' => $file])->assertSuccessful();

    $first = Order::firstWhere('old_number', 'P7');
    expect(Order::count())->toBe(2)
        ->and($first->only(['user_id', 'status', 'subtotal', 'discount', 'total', 'code']))->toBe(['user_id' => $buyer->id, 'status' => 'paid', 'subtotal' => 10000, 'discount' => 2500, 'total' => 7500, 'code' => 'SPRING'])
        ->and($first->created_at->toDateString())->toBe('2025-03-04')
        ->and($first->items->sole()->title)->toBe('Masters')
        ->and(json_encode([$first->toArray(), $first->items->toArray()]))->not->toContain('4242');
    $this->actingAs($buyer)->get('/account')->assertOk()->assertSee('P7');

    $write('refunded');
    $this->artisan('cms:import-payments', ['export' => $file])->assertSuccessful();
    expect($first->fresh()->only(['status', 'money_back']))->toBe(['status' => 'cancelled', 'money_back' => 'all']);
    Notification::assertNothingSent();
});
