<?php

namespace App\Domain\Accounts;

use App\Models\Catalog\CatalogProduct;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * A customer's wishlist (docs/plan.md §9.3). Saved rows hold internal product ids and are protected by row-level
 * security; pages only ever see the slugs of products that are still published. Scoped to the request, so product
 * cards on one page share a single lookup, and guests, suppliers and staff cost no queries at all.
 */
final class SavedProducts
{
    public const int LIMIT = 200;

    /** @var array<string, true>|null published slugs the current customer has saved */
    private ?array $slugs = null;

    /** Whether the signed-in user is a customer, the only kind of account with a wishlist. */
    public function available(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isCustomer();
    }

    public function has(string $slug): bool
    {
        return isset($this->slugs()[$slug]);
    }

    /** Saves a published product, or removes it when it is already saved. Returns whether it is now saved. */
    public function toggle(User $customer, CatalogProduct $product): bool
    {
        $removed = Wishlist::query()
            ->where('customer_id', $customer->id)
            ->where('product_id', $product->product_id)
            ->delete();

        if ($removed > 0) {
            unset($this->slugs[$product->slug]);

            return false;
        }

        $publishedCount = Wishlist::query()->where('customer_id', $customer->id)
            ->whereExists(fn ($products) => $products->selectRaw('1')->from('catalog_products')
                ->whereColumn('catalog_products.product_id', 'wishlists.product_id'))
            ->count();
        if ($publishedCount >= self::LIMIT) {
            throw ValidationException::withMessages(['wishlist' => 'Your wishlist is full. Remove a product to save another.']);
        }

        // A double click can race; the unique index keeps one row and the second insert does nothing.
        Wishlist::query()->insertOrIgnore([
            'customer_id' => $customer->id,
            'product_id' => $product->product_id,
            'created_at' => now(),
        ]);
        if ($this->slugs !== null) {
            $this->slugs[$product->slug] = true;
        }

        return true;
    }

    /** @return list<int> candidate ids for the wishlist page, most recent first */
    public function productIds(User $customer): array
    {
        $ids = $this->savedIds($customer);
        if (count($ids) <= self::LIMIT) {
            return $ids;
        }

        // Products can return to the catalog after another save fills the last space.
        $published = CatalogProduct::query()->whereIntegerInRaw('product_id', $ids)->pluck('product_id')->all();

        return array_slice(array_values(array_intersect($ids, $published)), 0, self::LIMIT);
    }

    /** @return list<int> all saved product ids, most recent first */
    private function savedIds(User $customer): array
    {
        return array_values(array_map('intval', Wishlist::query()
            ->where('customer_id', $customer->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->pluck('product_id')
            ->all()));
    }

    /** @return array<string, true> */
    private function slugs(): array
    {
        if ($this->slugs !== null) {
            return $this->slugs;
        }

        $user = Auth::user();
        $ids = $user instanceof User && $user->isCustomer() ? $this->savedIds($user) : [];

        return $this->slugs = $ids === [] ? [] : array_fill_keys(
            array_map('strval', CatalogProduct::query()->whereIntegerInRaw('product_id', $ids)->pluck('slug')->all()),
            true,
        );
    }
}
