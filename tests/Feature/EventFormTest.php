<?php

use App\Models\Event;
use App\Models\Form;
use App\Models\FormEntry;
use Illuminate\Support\Facades\Crypt;

test('an event shows its registration form, which charges by the number and can be paid later', function () {
    $form = Form::create(['name' => 'Conference', 'slug' => 'conference', 'open' => true, 'notify' => [], 'fields' => [
        ['key' => 'who', 'label' => 'Who is coming', 'type' => 'heading', 'required' => false, 'options' => []],
        ['key' => 'adults', 'label' => 'Adults', 'type' => 'number', 'required' => true, 'options' => [], 'price' => 35, 'width' => 'half'],
        ['key' => 'teens', 'label' => 'Teens', 'type' => 'number', 'required' => false, 'options' => []],
    ], 'payment' => ['type' => 'count', 'currency' => 'USD', 'amount' => '0.00', 'description' => '', 'later' => true]]);
    Event::create(['title' => 'Summit', 'slug' => 'summit', 'starts_at' => now()->addMonth(), 'timezone' => 'UTC', 'audience' => 'all', 'published' => true, 'form_id' => $form->id]);

    $this->get('/events/summit')->assertOk()->assertSee('Adults')->assertSee('35.00 USD each')->assertSee('Payment is made later.')
        ->assertSee('<h3 class="ask">Who is coming</h3>', false)->assertSee('class="ask half"', false);

    $send = fn (array $answers) => $this->post('/form/conference', ['f' => $answers, 'hp_at' => Crypt::encryptString((string) (now()->timestamp - 10))])->assertSessionHasNoErrors();
    $send(['adults' => '3', 'teens' => '2']);

    expect(array_column(FormEntry::sole()->answers, 'label'))->toBe(['Adults', 'Teens']);
    expect(FormEntry::sole()->payment)->toMatchArray(['status' => 'later', 'amount' => '105.00', 'currency' => 'USD']);
});
