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

    private function client(): PendingRequest
    {
        return Http::withToken($this->token())->acceptJson()->timeout(30);
    }

    private function base(): string
    {
        return $this->live() ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }
}
