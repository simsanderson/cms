<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** PayPal's Orders API: the buyer pays on PayPal's own pages, so no card ever touches this site. */
class PayPal
{
    /** Offered currencies. These take no decimals. */
    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'CAD', 'AUD', 'NZD', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN', 'CZK', 'HUF', 'JPY', 'TWD', 'MXN', 'PHP', 'SGD', 'HKD', 'THB', 'ILS'];

    private const WHOLE = ['HUF', 'JPY', 'TWD'];

    public static function decimals(string $currency): int
    {
        return in_array($currency, self::WHOLE, true) ? 0 : 2;
    }

    public static function amount(float $amount, string $currency): string
    {
        return number_format($amount, self::decimals($currency), '.', '');
    }

    public function configured(): bool
    {
        $saved = Setting::group('paypal');

        return filled($saved['client_id'] ?? null) && filled($saved['secret'] ?? null);
    }

    public function live(): bool
    {
        return (Setting::group('paypal')['mode'] ?? 'sandbox') === 'live';
    }

    /** Throws when the keys are wrong or PayPal cannot be reached. */
    public function token(): string
    {
        $saved = Setting::group('paypal');
        $key = 'paypal-token:'.sha1(($saved['client_id'] ?? '').($saved['secret'] ?? '').($saved['mode'] ?? ''));

        if ($token = Cache::get($key)) {
            return $token;
        }

        $reply = Http::asForm()->timeout(20)
            ->withBasicAuth($saved['client_id'] ?? '', $saved['secret'] ?? '')
            ->post($this->base().'/v1/oauth2/token', ['grant_type' => 'client_credentials'])
            ->throw();

        Cache::put($key, $reply->json('access_token'), max(60, (int) $reply->json('expires_in') - 60));

        return $reply->json('access_token');
    }

    /** @return array{id: string, url: string} the order, and where to send the buyer to approve it */
    public function createOrder(string $amount, string $currency, string $description, string $return, string $cancel, string $once): array
    {
        $order = $this->client()->withHeaders(['PayPal-Request-Id' => $once])->post($this->base().'/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'description' => mb_substr($description, 0, 127),
                'amount' => ['currency_code' => $currency, 'value' => $amount],
            ]],
            'payment_source' => ['paypal' => ['experience_context' => [
                'return_url' => $return,
                'cancel_url' => $cancel,
                'user_action' => 'PAY_NOW',
                'shipping_preference' => 'NO_SHIPPING',
            ]]],
        ])->throw()->json();

        $link = collect($order['links'] ?? [])->first(fn (array $link) => in_array($link['rel'], ['payer-action', 'approve'], true));

        abort_if(! $link, 502);

        return ['id' => $order['id'], 'url' => $link['href']];
    }

    /** Takes the money the buyer approved. Asking twice with the same $once takes it once. */
    public function capture(string $order, string $once): array
    {
        return $this->client()->withHeaders(['PayPal-Request-Id' => $once, 'Prefer' => 'return=representation'])
            ->withBody('{}', 'application/json')
            ->post($this->base().'/v2/checkout/orders/'.rawurlencode($order).'/capture')
            ->throw()->json();
    }

    public function order(string $order): array
    {
        return $this->client()->get($this->base().'/v2/checkout/orders/'.rawurlencode($order))->throw()->json();
    }

    /** What has become of money that was taken. */
    public function captured(string $capture): array
    {
        return $this->client()->get($this->base().'/v2/payments/captures/'.rawurlencode($capture))->throw()->json();
    }

    /** Gives back money taken, all of it or a part. Asking twice with the same $once gives it back once. */
    public function refund(string $capture, string $amount, string $currency, string $once): array
    {
        return $this->client()->withHeaders(['PayPal-Request-Id' => $once, 'Prefer' => 'return=representation'])
            ->post($this->base().'/v2/payments/captures/'.rawurlencode($capture).'/refund', ['amount' => ['value' => $amount, 'currency_code' => $currency]])
            ->throw()->json();
    }

    /** What subscriptions are sold under in PayPal's books. */
    public function createProduct(string $name): string
    {
        return $this->client()->post($this->base().'/v1/catalogs/products', ['name' => mb_substr($name, 0, 127), 'type' => 'SERVICE'])->throw()->json('id');
    }

    /**
     * A set number of payments, or with a count of 0 payments until cancelled, the first taken when the buyer agrees.
     *
     * @return array{id: string, url: string} the subscription, and where the buyer agrees to it
     */
    public function createSubscription(string $product, string $name, string $amount, string $currency, int $count, string $return, string $cancel, string $once, string $every = 'MONTH', ?string $first = null): array
    {
        $plan = $this->client()->withHeaders(['PayPal-Request-Id' => $once.'-plan'])->post($this->base().'/v1/billing/plans', [
            'product_id' => $product,
            'name' => mb_substr($name, 0, 127),
            'billing_cycles' => [
                // A different price for the first period, then the usual one.
                ...($first === null ? [] : [[
                    'frequency' => ['interval_unit' => $every, 'interval_count' => 1],
                    'tenure_type' => 'TRIAL', 'sequence' => 1, 'total_cycles' => 1,
                    'pricing_scheme' => ['fixed_price' => ['value' => $first, 'currency_code' => $currency]],
                ]]),
                [
                    'frequency' => ['interval_unit' => $every, 'interval_count' => 1],
                    'tenure_type' => 'REGULAR', 'sequence' => $first === null ? 1 : 2, 'total_cycles' => $count,
                    'pricing_scheme' => ['fixed_price' => ['value' => $amount, 'currency_code' => $currency]],
                ],
            ],
            // A missed one is asked for again with the next; after three in a row PayPal pauses.
            'payment_preferences' => ['auto_bill_outstanding' => true, 'payment_failure_threshold' => 3],
        ])->throw()->json('id');

        $made = $this->client()->withHeaders(['PayPal-Request-Id' => $once])->post($this->base().'/v1/billing/subscriptions', [
            'plan_id' => $plan,
            'application_context' => ['return_url' => $return, 'cancel_url' => $cancel, 'user_action' => 'SUBSCRIBE_NOW', 'shipping_preference' => 'NO_SHIPPING'],
        ])->throw()->json();

        $link = collect($made['links'] ?? [])->firstWhere('rel', 'approve');

        abort_if(! $link, 502);

        return ['id' => $made['id'], 'url' => $link['href']];
    }

    public function subscription(string $id): array
    {
        return $this->client()->get($this->base().'/v1/billing/subscriptions/'.rawurlencode($id))->throw()->json();
    }

    /** The payments made or tried on a subscription. */
    public function transactions(string $id, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $zulu = fn (\DateTimeInterface $at) => gmdate('Y-m-d\TH:i:s\Z', $at->getTimestamp());

        return $this->client()->get($this->base().'/v1/billing/subscriptions/'.rawurlencode($id).'/transactions', ['start_time' => $zulu($from), 'end_time' => $zulu($to)])
            ->throw()->json('transactions') ?? [];
    }

    public function cancelSubscription(string $id, string $reason): void
    {
        $this->client()->post($this->base().'/v1/billing/subscriptions/'.rawurlencode($id).'/cancel', ['reason' => mb_substr($reason, 0, 128)])->throw();
    }

    private function client(): PendingRequest
    {
        return Http::withToken($this->token())->acceptJson()->timeout(30);
    }

    private function base(): string
    {
        return $this->live() ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }
}
