<?php

use App\Domain\Accounts\SavedProducts;
use App\Enums\AccountType;
use App\Enums\DbActor;
use App\Models\Catalog\CatalogProduct;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Wishlist;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshDatabaseWithCatalog;

/* Wishlist (docs/plan.md §9.3): customers save products from cards and product pages and find them on /wishlist. */

uses(RefreshDatabaseWithCatalog::class);

// Seeds the demo catalog through the upload-scan and approval workflow, which needs the container moderation
// pipeline. Shared hosting holds every image for staff review, so the demo cannot self-publish there.
beforeEach(function (): void {
    if (! Dialect::hasModerationTooling()) {
        $this->markTestSkipped('Requires the container moderation pipeline (ClamAV, Tesseract, zbar).');
    }
});

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('quarantine');
    Storage::fake('public');
    $this->seed(DemoCatalogSeeder::class);
    $this->products = CatalogProduct::query()->orderBy('name')->pluck('name', 'slug')->all();
    $this->customer = User::factory()->create()->fresh();
});

it('saves and removes products, most recent first', function () {
    [$first, $second] = array_keys($this->products);
    $this->actingAs($this->customer);

    $this->get('/wishlist')->assertOk()
        ->assertSee(['Wishlist', 'Your wishlist is empty', 'Profile'])
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->postJson("/wishlist/{$first}")->assertOk()->assertExactJson(['saved' => true, 'message' => 'Saved to your wishlist.']);
    // Without JavaScript the form posts and the customer returns to the product.
    $this->from("/products/{$second}")->post("/wishlist/{$second}")
        ->assertRedirect("/products/{$second}")
        ->assertSessionHas('status', 'Saved to your wishlist.');

    $page = $this->get('/wishlist')->assertOk()
        ->assertSee('2 saved products')
        ->assertSeeInOrder([e($this->products[$second]), e($this->products[$first])], false);
    expect(substr_count((string) $page->getContent(), 'aria-pressed="true"'))->toBe(2);

    $this->get("/products/{$first}")->assertOk()
        ->assertSee('data-wishlist-form', false)
        ->assertSee('aria-pressed="true"', false);
    $this->get('/products')->assertOk()->assertSee('aria-label="Save '.e($this->products[$first]).'"', false);

    $this->postJson("/wishlist/{$first}")->assertOk()->assertJson(['saved' => false, 'message' => 'Removed from your wishlist.']);
    $this->get('/wishlist')->assertSee('1 saved product')->assertDontSee(e($this->products[$first]), false);

    $this->postJson('/wishlist/not-a-product')->assertNotFound();
});

it('keeps each wishlist private to its customer', function () {
    $slug = array_key_first($this->products);
    app(SavedProducts::class)->toggle($this->customer, CatalogProduct::query()->where('slug', $slug)->sole());
    $other = User::factory()->create()->fresh();

    $this->actingAs($other)->get('/wishlist')->assertOk()->assertSee('Your wishlist is empty');

    // Row-level security: another customer cannot read the row even with a direct query.
    $context = app(DatabaseContext::class);
    $context->forUser($other);
    expect(Wishlist::query()->count())->toBe(0);
    $context->forUser($this->customer);
    expect(Wishlist::query()->count())->toBe(1);
    $context->set(DbActor::System);
});

it('sends guests to sign in and gives suppliers and staff no wishlist', function () {
    $slug = array_key_first($this->products);
    $toggle = route('storefront.wishlist.toggle', ['slug' => $slug]);

    // Guests see the heart; saving takes them to sign in first.
    $this->get("/products/{$slug}")->assertOk()->assertSee('action="'.$toggle.'"', false)->assertDontSee('data-wishlist-form', false);
    $this->post("/wishlist/{$slug}")->assertRedirect('/login');

    $supplier = User::query()->where('account_type', AccountType::Vendor)->firstOrFail();
    $this->actingAs($supplier);
    $this->get("/products/{$slug}")->assertOk()->assertDontSee($toggle, false)->assertDontSee('>Wishlist<', false);
    $this->post("/wishlist/{$slug}")->assertForbidden();
});

it('counts only published saves toward the wishlist limit and keeps unavailable saves', function () {
    [$first, $second] = array_keys($this->products);
    $vendor = Vendor::query()->findOrFail(CatalogProduct::query()->where('slug', $first)->value('vendor_id'));
    $unavailable = Product::factory()->count(SavedProducts::LIMIT)->for($vendor)->create();
    DB::table('wishlists')->insert(array_map(
        fn (int $id): array => ['customer_id' => $this->customer->id, 'product_id' => $id, 'created_at' => now()],
        $unavailable->modelKeys(),
    ));

    $this->actingAs($this->customer)->get('/wishlist')->assertOk()->assertSee('Your wishlist is empty');
    $this->postJson('/wishlist/'.$first)->assertOk()->assertJsonPath('saved', true);
    expect(Wishlist::query()->where('customer_id', $this->customer->id)->count())->toBe(SavedProducts::LIMIT + 1);

    DB::table('catalog_products')->insert($unavailable->map(fn (Product $product): array => [
        'product_id' => $product->id,
        'vendor_id' => $vendor->id,
        'slug' => $product->slug,
        'name' => 'Republished product '.$product->id,
        'unit' => 'piece',
        'country_of_origin' => 'IN',
    ])->all());

    $this->get('/wishlist')->assertOk()->assertSee(SavedProducts::LIMIT.' saved products');
    $this->postJson('/wishlist/'.$second)
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Your wishlist is full. Remove a product to save another.');
});
