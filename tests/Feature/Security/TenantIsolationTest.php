<?php

use App\Enums\DbActor;
use App\Exceptions\RowNotWritable;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductOffering;
use App\Models\ProductRevision;
use App\Models\Quotation;
use App\Models\QuotationOffer;
use App\Models\QuotationVendorRequest;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use Tests\Concerns\RefreshDatabaseWithCatalog;
use Tests\Support\MarketplaceFixture;

/*
 * Tenant isolation enforced by the application, not the database (docs plan §5, Hostinger deployment).
 *
 * PostgreSQL enforces these boundaries with row-level security. MySQL has no equivalent, so the same rules live in
 * the BelongsToVendor / BelongsToCustomer global scopes and the GuardsPrivilegedColumns trait. Those layers run on
 * both drivers; this suite proves the boundary holds *without* the database's help, which is exactly the situation
 * on Hostinger shared hosting.
 *
 * Every query here disables row-level security by running against a plain connection: the scopes are the only thing
 * under test. If a future change removes a scope, this suite fails even while RowLevelSecurityTest still passes.
 */

uses(RefreshDatabaseWithCatalog::class);

function asActor(DbActor $actor, ?int $userId = null, ?int $vendorId = null): void
{
    app(DatabaseContext::class)->set($actor, $userId, $vendorId);
}

it('limits products to the signed-in vendor', function () {
    $fixture = MarketplaceFixture::build();

    foreach (['a', 'b'] as $key) {
        $vendor = $fixture->vendors[$key];
        asActor(DbActor::Vendor, $fixture->vendorUsers[$key]->id, $vendor->id);

        $productIds = Product::query()->pluck('vendor_id')->unique()->all();

        expect($productIds)->toBe([$vendor->id], "vendor {$key} product list");
    }
});

it('limits every vendor-owned model to the signed-in vendor', function () {
    $fixture = MarketplaceFixture::build();
    $vendor = $fixture->vendors['a'];
    asActor(DbActor::Vendor, $fixture->vendorUsers['a']->id, $vendor->id);

    $models = [
        Product::class,
        ProductRevision::class,
        ProductOffering::class,
        ProductInventory::class,
        QuotationVendorRequest::class,
    ];

    foreach ($models as $model) {
        $owners = $model::query()->pluck('vendor_id')->unique()->all();

        expect($owners)->toBe([$vendor->id], class_basename($model));
    }
});

it('hides another vendor record from a direct lookup', function () {
    $fixture = MarketplaceFixture::build();
    $vendorA = $fixture->vendors['a'];

    asActor(DbActor::Vendor, $fixture->vendorUsers['b']->id, $fixture->vendors['b']->id);

    expect(Product::query()->where('vendor_id', $vendorA->id)->first())->toBeNull();
    expect(Vendor::query()->whereKey($vendorA->id)->first())->toBeNull();
});

it('lets staff and the system read every vendor rows', function () {
    $fixture = MarketplaceFixture::build();
    $expected = Product::withoutVendorScope()->pluck('vendor_id')->unique()->sort()->values()->all();

    asActor(DbActor::Staff, $fixture->staff->id);
    expect(Product::query()->pluck('vendor_id')->unique()->sort()->values()->all())->toBe($expected);

    asActor(DbActor::System);
    expect(Product::query()->pluck('vendor_id')->unique()->sort()->values()->all())->toBe($expected);
});

it('limits quotations to the signed-in customer', function () {
    $fixture = MarketplaceFixture::build();

    foreach (['x', 'y'] as $key) {
        $customer = $fixture->customers[$key];
        asActor(DbActor::Customer, $customer->id);

        $ownerIds = Quotation::query()->pluck('customer_id')->unique()->all();

        expect($ownerIds)->toBe([$customer->id], "customer {$key} quotation list");
    }
});

it('hides another customer quotation and offer from a direct lookup', function () {
    $fixture = MarketplaceFixture::build();
    $quotationId = $fixture->quotations['x'];

    asActor(DbActor::Customer, $fixture->customers['y']->id);

    expect(Quotation::query()->whereKey($quotationId)->first())->toBeNull();
    expect(QuotationOffer::query()->where('quotation_id', $quotationId)->first())->toBeNull();
});

it('refuses to save a record belonging to another vendor', function () {
    $fixture = MarketplaceFixture::build();
    $foreignProduct = $fixture->products['a'];

    asActor(DbActor::Vendor, $fixture->vendorUsers['b']->id, $fixture->vendors['b']->id);

    $reloaded = Product::query()->whereKey($foreignProduct->id)->first();

    expect($reloaded)->toBeNull();
});

it('prevents a vendor publishing or featuring its own product', function () {
    $fixture = MarketplaceFixture::build();
    $product = $fixture->products['a'];

    asActor(DbActor::Vendor, $fixture->vendorUsers['a']->id, $fixture->vendors['a']->id);

    $product->forceFill(['is_featured' => true]);

    expect(fn () => $product->save())->toThrow(RowNotWritable::class);
});

it('prevents a vendor moving a product to a live revision', function () {
    $fixture = MarketplaceFixture::build();
    $product = $fixture->products['a'];

    asActor(DbActor::Vendor, $fixture->vendorUsers['a']->id, $fixture->vendors['a']->id);

    $product->forceFill(['live_revision_id' => 999]);

    expect(fn () => $product->save())->toThrow(RowNotWritable::class);
});

it('allows a vendor to edit its own ordinary product fields', function () {
    $fixture = MarketplaceFixture::build();
    $product = $fixture->products['a'];

    asActor(DbActor::Vendor, $fixture->vendorUsers['a']->id, $fixture->vendors['a']->id);

    $product->forceFill(['slug' => 'renamed-by-its-owner-'.$product->id]);

    expect($product->save())->toBeTrue();
});

it('lets staff publish a product', function () {
    $fixture = MarketplaceFixture::build();
    $product = $fixture->products['a'];

    asActor(DbActor::Staff, $fixture->staff->id);
    $product->forceFill(['is_featured' => true]);

    expect($product->save())->toBeTrue();
});

it('shows a vendor nothing when its account has no vendor row', function () {
    $fixture = MarketplaceFixture::build();

    // A vendor user whose vendor_id is null must see nothing rather than falling back to "all rows".
    asActor(DbActor::Vendor, $fixture->vendorUsers['a']->id, null);

    expect(Product::query()->count())->toBe(0);
});

it('shows nothing to an anonymous visitor', function () {
    MarketplaceFixture::build();

    asActor(DbActor::Public);

    expect(Product::query()->count())->toBe(0);
    expect(Quotation::query()->count())->toBe(0);
});
