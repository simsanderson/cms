<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Html;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Brings an old site's WooCommerce products and past orders, and its events from The Events
 * Calendar. It only reads there, and nothing it brings sends anyone a message. What is already
 * here is left as it is, so running it again adds only what is new.
 */
class StoreImport
{
    /** @var array<int, Product> their product number to ours */
    private array $products = [];

    /** @var array<int, int> their choice number to ours */
    private array $choices = [];

    private bool $read = false;

    public function __construct(private WordPressImport $old) {}

    /** @return array{added: int, had: int} */
    public function products(): array
    {
        $added = $had = 0;

        foreach ($this->old->all('wc/v3/products?status=any') as $one) {
            $slug = Str::slug($one['slug'] ?: $one['name']) ?: 'product-'.$one['id'];
            $known = ImportKeys::get('product', $one['id']);
            $product = $known ? Product::find($known) : Product::where('slug', $slug)->first();
            $theirs = $one['type'] === 'variable' ? $this->old->all("wc/v3/products/{$one['id']}/variations?status=any") : [];

            if ($product) {
                $had++;

                if ($this->old->since) {
                    $this->refresh($product, $one, $theirs);
                }
            } elseif ($known || $this->old->older($one['date_created_gmt'] ?? null)) {
                $this->old->leftOut[] = $this->old->words($one['name']);

                continue;
            } else {
                $product = DB::transaction(fn () => $this->add($slug, $one, $theirs));
                $added++;
            }

            ImportKeys::put('product', $one['id'], $product->id);
            $this->products[$one['id']] = $product;

            foreach ($theirs as $choice) {
                if ($ours = $product->variants()->where('name', $this->choiceName($choice))->value('id')) {
                    $this->choices[$choice['id']] = $ours;
                }
            }
        }

        $this->read = true;

        return compact('added', 'had');
    }

    /**
     * Until the switch the old shop sells, so what is on its shelf is what there is. A price is
     * taken only when it was set there after the product was last touched here.
     */
    private function refresh(Product $product, array $one, array $choices): void
    {
        $this->old->noteChange($one['date_modified_gmt'] ?? null, $product->title);
        $newer = ! empty($one['date_modified_gmt']) && CarbonImmutable::parse($one['date_modified_gmt'], 'UTC')->greaterThan($product->updated_at);
        $set = [];

        if (! $choices && ($one['manage_stock'] ?? false) === true) {
            $set['stock'] = max(0, (int) $one['stock_quantity']);
        }

        if ($newer && ! $choices && ($one['price'] ?? '') !== '') {
            $on = ($one['sale_price'] ?? '') !== '' && (float) $one['price'] < (float) $one['regular_price'];
            $set += ['price' => Money::keep((float) $one['price']), 'was_price' => $on ? Money::keep((float) $one['regular_price']) : null];
        }

        if ($set) {
            $product->update($set);
        }

        foreach ($choices as $choice) {
            $variant = $product->variants()->where('name', $this->choiceName($choice))->first();

            if ($variant && ($choice['manage_stock'] ?? false) === true && ! count($choice['downloads'] ?? [])) {
                $variant->update(['stock' => max(0, (int) $choice['stock_quantity'])]);
            }
        }
    }

    private function add(string $slug, array $one, array $choices): Product
    {
        $files = count($one['downloads'] ?? []);
        $download = ! $choices && ($one['downloadable'] || $one['virtual']);
        $prices = array_filter(array_map(fn (array $choice) => (float) $choice['price'], $choices));
        // A category set aside for who may see it says that here by itself.
        $categories = array_values(array_map(fn (array $category) => html_entity_decode($category['name'], ENT_QUOTES | ENT_HTML5), $one['categories']));
        $hidden = collect($one['meta_data'])->firstWhere('key', '_alg_wc_pvbur_visible');
        $pictures = array_values(array_filter(array_map(fn (array $image) => $this->old->picture($image['src'], $image['name'] ?? '', $image['alt'] ?? null), $one['images'] ?? [])));
        $on = $one['sale_price'] !== '' && $one['sale_price'] !== null && (float) $one['price'] < (float) $one['regular_price'];

        $product = Product::create([
            'title' => Str::limit($this->old->words($one['name']), 200, ''), 'slug' => $slug,
            'category' => $categories[0] ?? null, 'also' => array_slice($categories, 1) ?: null,
            'excerpt' => Str::limit($this->old->words($one['short_description']), 497) ?: null,
            'body' => $this->writing($one['description'] ?: $one['short_description']),
            'kind' => $download ? 'download' : 'physical',
            'price' => Money::keep($prices ? min($prices) : (float) $one['price']),
            'was_price' => $on ? Money::keep((float) $one['regular_price']) : null,
            'sku' => $one['sku'] ?: null,
            'stock' => $one['manage_stock'] ? max(0, (int) $one['stock_quantity']) : ($one['stock_status'] === 'outofstock' ? 0 : null),
            'image_id' => $pictures[0] ?? null, 'pictures' => array_slice($pictures, 1) ?: null,
            'audience' => ! empty($hidden['value']) || $one['status'] === 'private' ? 'members' : 'all',
            // There, such a product is shown to all and only its buyers are limited. A private one is not shown.
            'show_to_all' => ! empty($hidden['value']) && $one['status'] !== 'private',
            // A download whose file could not be brought must not be sold.
            'published' => $one['status'] === 'publish' && ! $download,
            'taxable' => $one['tax_status'] === 'taxable',
            'weight' => (float) $one['weight'] ?: null,
            'media_mail' => ($one['shipping_class'] ?? '') === 'media',
        ]);

        if ($download || ($files && ! $choices)) {
            $this->old->left[] = __('“:name” needs its file: add it to the product, then publish it.', ['name' => $product->title]);
        }

        foreach ($choices as $position => $choice) {
            $promised = count($choice['downloads'] ?? []);
            $name = $this->choiceName($choice);
            $product->variants()->create([
                'name' => $name, 'position' => $position, 'price' => Money::keep((float) $choice['price']),
                'sku' => $choice['sku'] ?: null, 'weight' => (float) $choice['weight'] ?: null,
                'digital' => (bool) $choice['virtual'],
                // One that promises a file is not on sale until the file is here.
                'stock' => $promised || $choice['stock_status'] === 'outofstock' ? 0 : ($choice['manage_stock'] === true ? max(0, (int) $choice['stock_quantity']) : null),
            ]);

            if ($promised) {
                $this->old->left[] = __('“:name”, choice “:choice”, needs its file: add it to the choice, then take away the stock of 0.', ['name' => $product->title, 'choice' => $name]);
            }
        }

        return $product;
    }

    private function choiceName(array $choice): string
    {
        return Str::limit(implode(' / ', array_filter(array_map(fn (array $one) => $this->old->words($one['option']), $choice['attributes']))) ?: '#'.$choice['id'], 150, '');
    }

    /** @return array{added: int, had: int} */
    public function orders(): array
    {
        if (! $this->read) {
            $this->products();
        }

        $added = $had = $updated = 0;
        $users = User::pluck('id', 'email')->mapWithKeys(fn (int $id, string $email) => [mb_strtolower($email) => $id]);

        foreach ($this->old->all('wc/v3/orders?status=any&order=asc') as $one) {
            // A basket never finished is not an order.
            if (in_array($one['status'], ['checkout-draft', 'trash'], true)) {
                continue;
            }

            if ($there = Order::where('old_number', (string) $one['number'])->first()) {
                ImportKeys::first('order', (string) $one['number']);
                $had++;
                $updated += (int) $this->moveOn($there, $one);

                continue;
            }

            // Brought before and deleted here since.
            if (! ImportKeys::first('order', (string) $one['number'])) {
                continue;
            }

            DB::transaction(fn () => $this->order($one, $users[mb_strtolower($one['billing']['email'] ?? '')] ?? null));
            $added++;
        }

        return $this->old->since ? compact('added', 'had', 'updated') : compact('added', 'had');
    }

    /** An order that was paid, sent or given back over there since. One changed here later stays as it is. */
    private function moveOn(Order $order, array $one): bool
    {
        if (! $this->old->since || empty($one['date_modified_gmt']) || ! CarbonImmutable::parse($one['date_modified_gmt'], 'UTC')->greaterThan($order->updated_at)) {
            return false;
        }

        $changed = CarbonImmutable::parse($one['date_modified_gmt'], 'UTC');
        $status = $this->status($one['status'], $order->items()->where('kind', 'physical')->exists());
        $refunded = array_sum(array_map(fn (array $refund) => abs((float) $refund['total']), $one['refunds'] ?? []));
        $order->timestamps = false;
        $order->forceFill([
            'status' => $status,
            'money_back' => $one['status'] === 'refunded' ? 'all' : ($refunded ? 'part' : null),
            'paid_at' => empty($one['date_paid_gmt']) ? $order->paid_at : CarbonImmutable::parse($one['date_paid_gmt'], 'UTC'),
            'sent_at' => $status === 'sent' && ! empty($one['date_completed_gmt']) ? CarbonImmutable::parse($one['date_completed_gmt'], 'UTC') : $order->sent_at,
            'updated_at' => $changed,
        ])->save();

        return true;
    }

    private function status(string $theirs, bool $posted): string
    {
        return match ($theirs) {
            'completed' => $posted ? 'sent' : 'paid',
            'processing' => 'paid',
            // Anything not paid for, or given back in full, is over: nothing is waited for or sent.
            default => 'cancelled',
        };
    }

    private function order(array $one, ?int $user): void
    {
        $cents = fn (mixed $amount) => Money::keep(abs((float) $amount));
        $billing = $one['billing'];
        $to = ($one['shipping']['address_1'] ?? '') !== '' ? $one['shipping'] : $billing;
        $at = fn (?string $date) => $date ? CarbonImmutable::parse($date, 'UTC') : null;
        $items = [];

        foreach ($one['line_items'] as $line) {
            $product = $this->products[$line['product_id']] ?? null;
            $choice = $this->choices[$line['variation_id']] ?? null;
            $variant = $choice ? $product?->variants()->find($choice) : null;
            $quantity = max(1, (int) $line['quantity']);
            $price = (int) round($cents($line['subtotal']) / $quantity);
            $said = implode(', ', array_filter(array_map(fn (array $meta) => str_starts_with($meta['key'], '_') || ! is_scalar($meta['display_value'] ?? null) ? null : $this->old->words((string) $meta['display_value']), $line['meta_data'])));

            $items[] = [
                'product_id' => $product?->id, 'variant_id' => $choice, 'title' => Str::limit($this->old->words(($line['parent_name'] ?? null) ?: $line['name']), 250, ''),
                'choice' => Str::limit($said, 150, '') ?: null, 'sku' => $line['sku'] ?: null,
                'kind' => $variant?->digital ? 'download' : ($product->kind ?? 'physical'),
                'file_id' => $variant?->file_id ?? $product?->file_id,
                'price' => $price, 'quantity' => $quantity, 'discount' => max(0, $price * $quantity - $cents($line['total'])),
                'taxable' => (float) $line['total_tax'] > 0,
                'weight' => $variant?->weight ?? $product?->weight, 'media_mail' => (bool) $product?->media_mail,
            ];
        }

        $refunded = array_sum(array_map(fn (array $refund) => $cents($refund['total']), $one['refunds'] ?? []));
        $posted = collect($items)->contains('kind', 'physical');
        $status = $this->status($one['status'], $posted);
        $made = $at($one['date_created_gmt']);

        $order = new Order;
        $order->timestamps = false;
        $order->forceFill([
            'old_number' => (string) $one['number'], 'token' => Str::random(40), 'user_id' => $user,
            'name' => Str::limit(trim($billing['first_name'].' '.$billing['last_name']) ?: ($billing['company'] ?: '—'), 150, ''),
            'email' => $billing['email'] ?: '', 'phone' => Str::limit($billing['phone'] ?? '', 50, '') ?: null,
            'address' => ['line1' => $to['address_1'], 'line2' => $to['address_2'], 'city' => $to['city'], 'region' => $to['state'], 'postcode' => $to['postcode'], 'country' => $to['country']],
            'language' => 'en', 'status' => $status, 'currency' => $one['currency'],
            'subtotal' => array_sum(array_map(fn (array $item) => $item['price'] * $item['quantity'], $items)),
            'discount' => $cents($one['discount_total']), 'code' => Str::limit(mb_strtoupper($one['coupon_lines'][0]['code'] ?? ''), 40, '') ?: null,
            'shipping' => $cents($one['shipping_total']), 'shipping_name' => Str::limit($one['shipping_lines'][0]['method_title'] ?? '', 150, '') ?: null,
            'tax' => $cents($one['total_tax']), 'tax_name' => $one['tax_lines'][0]['label'] ?? null,
            'total' => $cents($one['total']),
            'money_back' => $one['status'] === 'refunded' ? 'all' : ($refunded ? 'part' : null),
            // Whatever was taken from stock was taken there.
            'stock_taken' => true, 'live' => false,
            'paid_at' => $at($one['date_paid_gmt']), 'sent_at' => $status === 'sent' ? $at($one['date_completed_gmt']) : null,
            'created_at' => $made, 'updated_at' => $at($one['date_modified_gmt']) ?? $made,
        ])->save();

        $order->items()->createMany($items);
    }

    /** @return array{added: int, had: int} */
    public function events(): array
    {
        $added = $had = 0;
        $page = 1;

        do {
            $answer = $this->old->get("tribe/events/v1/events?per_page=50&start_date=2000-01-01&end_date=2100-01-01&page=$page")->json();

            foreach ($answer['events'] ?? [] as $one) {
                $slug = Str::slug($one['slug']) ?: 'event-'.$one['id'];
                $known = isset($one['id']) ? ImportKeys::get('event', $one['id']) : null;

                if ($known) {
                    $there = Event::find($known);
                    $there ? $had++ : $this->old->leftOut[] = $this->old->words($one['title']);
                    $there && $this->old->noteChange($one['modified_utc'] ?? null, $there->title);

                    continue;
                }

                // The same series may have one slug for several dates.
                if (($there = Event::where('slug', $slug)->first()) && ! $there->starts_at->equalTo(CarbonImmutable::parse($one['utc_start_date'], 'UTC'))) {
                    $slug .= '-'.substr($one['start_date'], 0, 10);
                    $there = Event::where('slug', $slug)->first();
                }

                if ($there) {
                    $had++;
                    isset($one['id']) && ImportKeys::put('event', $one['id'], $there->id);

                    continue;
                }

                if ($this->old->older($one['date_utc'] ?? null)) {
                    $this->old->leftOut[] = $this->old->words($one['title']);

                    continue;
                }

                $new = $this->event($slug, $one);
                isset($one['id']) && ImportKeys::put('event', $one['id'], $new->id);
                $added++;
            }
        } while ($page++ < (int) ($answer['total_pages'] ?? 1));

        return compact('added', 'had');
    }

    private function event(string $slug, array $one): Event
    {
        $venue = is_array($one['venue'] ?? null) && isset($one['venue']['venue']) ? $one['venue'] : [];
        $zone = in_array($one['timezone'], DateTimeZone::listIdentifiers(), true) ? $one['timezone'] : config('app.timezone');
        $address = implode(', ', array_filter([$venue['address'] ?? null, $venue['city'] ?? null, trim(($venue['stateprovince'] ?? $venue['state'] ?? '').' '.($venue['zip'] ?? ''))]));
        $body = $this->writing($one['description']);
        // From what was kept, so a form's wording is not in it, with a space where one block ends.
        $said = str_replace('<', ' <', $body);

        if (preg_match('~gform_wrapper|wpforms-container|wpcf7|<form~', $one['description'])) {
            $this->old->left[] = __('“:name” had a sign-up form: turn on sign-up for the event, or make the form again.', ['name' => $this->old->words($one['title'])]);
        }

        if (($cost = $this->old->words((string) ($one['cost'] ?? ''))) !== '') {
            $body .= '<p>'.e(__('Cost: :cost', ['cost' => $cost])).'</p>';
        }

        if (preg_match('~^https?://~i', $website = (string) ($one['website'] ?? ''))) {
            $body .= '<p><a href="'.e($website).'">'.e($website).'</a></p>';
        }

        $words = fn (?string $text, int $most) => Str::limit($this->old->words((string) $text), $most - 3) ?: null;

        return Event::create([
            'title' => Str::limit($this->old->words($one['title']), 200, ''), 'slug' => $slug,
            'excerpt' => $words($one['excerpt'] ?: $said, 500), 'body' => $body ?: null,
            'image_id' => empty($one['image']['url']) ? null : $this->old->picture($one['image']['url'], '', null),
            'starts_at' => CarbonImmutable::parse($one['utc_start_date'], 'UTC'), 'ends_at' => CarbonImmutable::parse($one['utc_end_date'], 'UTC'),
            'timezone' => $zone, 'all_day' => (bool) $one['all_day'],
            'place' => $words($venue['venue'] ?? null, 200), 'address' => $words($address, 300),
            'audience' => 'all', 'published' => $one['status'] === 'publish', 'signup' => false,
        ]);
    }

    private function writing(?string $html): string
    {
        return Html::clean($this->old->tidy((string) $html));
    }
}
