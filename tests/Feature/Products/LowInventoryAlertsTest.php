<?php

use App\Domain\Products\LowInventoryAlerts;
use App\Enums\InventoryKind;
use App\Enums\OfferingType;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductOffering;
use App\Models\User;
use App\Notifications\LowInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

it('notifies only the supplier of live low stock and depleted capacity once per day', function () {
    Notification::fake();
    $first = User::factory()->vendor()->create();
    $other = User::factory()->vendor()->create();
    $product = Product::factory()->published()->create(['vendor_id' => $first->vendor_id]);
    ProductInventory::factory()->for($product)->create(['quantity' => 10, 'low_stock_threshold' => 10]);
    ProductOffering::factory()->create([
        'revision_id' => $product->live_revision_id,
        'vendor_id' => $product->vendor_id,
        'offering_type' => OfferingType::PreOrder,
    ]);
    ProductInventory::factory()->for($product)->create([
        'offering_type' => OfferingType::PreOrder,
        'kind' => InventoryKind::PreOrderCapacity,
        'quantity' => 0,
        'low_stock_threshold' => null,
    ]);
    $healthy = Product::factory()->published()->create(['vendor_id' => $other->vendor_id]);
    ProductInventory::factory()->for($healthy)->create(['quantity' => 75, 'low_stock_threshold' => 10]);

    $alerts = app(LowInventoryAlerts::class);
    $alerts->notify();
    $alerts->notify();
    Notification::assertSentToTimes($first, LowInventory::class, 2);
    Notification::assertNotSentTo($other, LowInventory::class);

    $this->travel(1)->day();
    $alerts->notify();
    Notification::assertSentToTimes($first, LowInventory::class, 4);
});
