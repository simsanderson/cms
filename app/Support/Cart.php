<?php

namespace App\Support;

use App\Models\DiscountCode;
use App\Models\Product;
use App\Models\SavedCart;
use App\Models\User;
use Illuminate\Support\Collection;

/** What a visitor has picked out, kept with their visit as "product:choice" => how many. */
class Cart
{
    public const MOST = 99;

    public const LINES = 50;

    /** @return array<string, int> */
    public static function raw(): array
    {
        $cart = session('cart');

        // Signed in again later: what was left is still there.
        if ($cart === null && ($user = auth()->user()) && $user->id) {
            $cart = SavedCart::where('user_id', $user->id)->first()?->items;
            if ($cart) {
                session(['cart' => $cart]);
            }
        }

        return $cart ?? [];
    }

    public static function put(string $key, int $quantity): void
    {
        $cart = self::raw();

        if ($quantity < 1) {
            unset($cart[$key]);
        } elseif (isset($cart[$key]) || count($cart) < self::LINES) {
            $cart[$key] = min($quantity, self::MOST);
        }

        session(['cart' => $cart]);
        self::remember($cart);
    }

    public static function clear(): void
    {
        session()->forget(['cart', 'order', 'code']);
        self::remember([]);
    }

    /** @param  array<string, int>  $cart */
    private static function remember(array $cart): void
    {
        if (! ($id = auth()->user()?->id)) {
            return;
        }

        $cart === []
            ? SavedCart::where('user_id', $id)->delete()
            : SavedCart::updateOrCreate(['user_id' => $id], ['items' => $cart, 'changed_at' => now(), 'reminded_at' => null]);
    }

    /** The discount code this visitor has given, if it is still one. */
    public static function code(): ?DiscountCode
    {
        return DiscountCode::named(session('code'));
    }

    /** @return list<int> what the code takes off each of these lines */
    public static function off(Collection $lines): array
    {
        $given = $lines->map(fn ($line) => ['product' => $line->product->id, 'total' => $line->price * $line->quantity])->values()->all();

        return self::code()?->off($given) ?? array_fill(0, count($given), 0);
    }

    /**
     * Each line as it stands now. What has gone from sale, or is not for this person, is left out.
     *
     * @return Collection<int, object{key: string, product: Product, choice: ?\App\Models\ProductVariant, quantity: int, price: int, stock: ?int}>
     */
    public static function lines(?User $user): Collection
    {
        $cart = self::raw();
        $audience = new Audience($user);
        $products = Product::with(['variants', 'image'])->where('published', true)->whereIn('id', array_map(intval(...), array_keys($cart)))->get()->keyBy('id');

        return collect($cart)->map(function (int $quantity, string $key) use ($products, $audience) {
            [$id, $variant] = array_map(intval(...), explode(':', $key.':0'));
            $product = $products->get($id);

            if (! $product || ! $audience->allows($product->audience)) {
                return null;
            }

            $choice = $variant ? $product->variants->firstWhere('id', $variant) : null;

            if (($variant && ! $choice) || (! $variant && $product->variants->isNotEmpty())) {
                return null;
            }

            $kind = $choice?->digital ? 'download' : $product->kind;

            return (object) [
                'key' => $key, 'product' => $product, 'choice' => $choice, 'kind' => $kind,
                // A file is bought once.
                'quantity' => $kind === 'download' ? 1 : $quantity,
                'price' => $choice?->price ?? $product->price,
                'stock' => $choice ? $choice->stock : $product->stock,
            ];
        })->filter()->values();
    }
}
