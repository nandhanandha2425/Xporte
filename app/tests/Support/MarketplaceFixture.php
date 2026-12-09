<?php

namespace Tests\Support;

use App\Auth\Roles;
use App\Enums\DbActor;
use App\Models\Category;
use App\Models\CustomerProfile;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\Quotation;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Two vendors (a, b) and two customers (x, y) with a row in every vendor-owned and customer-owned table, written in
 * the system context. Customer x's quotation is sent to both vendors in parallel; vendor a may see the budget, vendor
 * b may not. Used by the row-level security tests (AC-08).
 */
final class MarketplaceFixture
{
    /** @var array<string, Vendor> */
    public array $vendors = [];

    /** @var array<string, User> */
    public array $vendorUsers = [];

    /** @var array<string, Product> */
    public array $products = [];

    /** @var array<string, User> */
    public array $customers = [];

    /** @var array<string, int> customer => visible quotation id */
    public array $quotations = [];

    /** @var array<string, int> customer => quotation awaiting email verification */
    public array $pendingQuotations = [];

    /** @var array<string, int> vendor => request id (both for customer x's quotation) */
    public array $requests = [];

    public User $staff;

    public static function build(): self
    {
        $fixture = new self;
        app(DatabaseContext::class)->set(DbActor::System);

        $fixture->staff = User::factory()->staff(Roles::ADMIN)->create();
        $category = Category::factory()->create();

        foreach (['a', 'b'] as $key) {
            $fixture->addVendor($key, $category);
        }
        foreach (['x', 'y'] as $key) {
            $fixture->addCustomer($key);
        }
        foreach (['a', 'b'] as $key) {
            $fixture->addRequest($key, shareBudget: $key === 'a');
        }

        return $fixture;
    }

    private function addVendor(string $key, Category $category): void
    {
        $vendor = Vendor::factory()->create();
        $this->vendors[$key] = $vendor;
        $this->vendorUsers[$key] = User::factory()->vendor($vendor)->create();
        $vendorId = $vendor->id;

        DB::table('category_vendor')->insert(['vendor_id' => $vendorId, 'category_id' => $category->id]);

        $product = Product::factory()->published()->create(['vendor_id' => $vendorId])->fresh();
        assert($product instanceof Product);
        $this->products[$key] = $product;
        $revisionId = (int) $product->live_revision_id;
        $offeringId = (int) DB::table('product_offerings')->where('revision_id', $revisionId)->value('id');

        DB::table('product_revision_media')->insert([
            'revision_id' => $revisionId, 'vendor_id' => $vendorId, 'media_id' => self::media('product', $product->id, vendorId: $vendorId),
        ]);
        DB::table('product_specifications')->insert(['revision_id' => $revisionId, 'vendor_id' => $vendorId, 'name' => 'Material', 'value' => 'Cotton']);
        DB::table('product_variants')->insert(['revision_id' => $revisionId, 'vendor_id' => $vendorId, 'attribute' => 'Colour']);
        DB::table('product_offering_price_tiers')->insert(['offering_id' => $offeringId, 'vendor_id' => $vendorId, 'min_qty' => 100, 'vendor_unit_price' => '90.00']);
        DB::table('product_customizations')->insert(['offering_id' => $offeringId, 'vendor_id' => $vendorId, 'kind' => 'logo', 'description' => 'Printed logo']);
        ProductInventory::factory()->create(['product_id' => $product->id, 'vendor_id' => $vendorId]);
        DB::table('product_offering_controls')->insert(['product_id' => $product->id, 'vendor_id' => $vendorId, 'offering_type' => 'ready_to_ship']);
    }

    private function addCustomer(string $key): void
    {
        $customer = User::factory()->create();
        $this->customers[$key] = $customer;
        CustomerProfile::factory()->create(['user_id' => $customer->id]);
        DB::table('wishlists')->insert(['customer_id' => $customer->id, 'product_id' => $this->products['a']->id]);

        $quotation = Quotation::factory()->create(['customer_id' => $customer->id]);
        $this->quotations[$key] = $quotation->id;
        $this->pendingQuotations[$key] = Quotation::factory()->pendingVerification()->create(['customer_id' => $customer->id])->id;

        $owner = ['quotation_id' => $quotation->id, 'customer_id' => $customer->id];
        DB::table('quotation_items')->insert([...$owner, 'product_id' => $this->products['a']->id, 'product_name' => 'Sample tote', 'quantity' => 200, 'unit' => 'piece']);

        foreach ([1 => 'sent', 2 => 'draft'] as $revision => $status) {
            $offerId = DB::table('quotation_offers')->insertGetId([...$owner, 'revision' => $revision, 'number' => "{$quotation->code}-R{$revision}", 'status' => $status]);
            DB::table('quotation_offer_lines')->insert(['offer_id' => $offerId, 'customer_id' => $customer->id, 'description' => 'Tote', 'quantity' => 200, 'unit' => 'piece', 'customer_unit_price' => '120.00', 'line_total' => '24000.00']);
            DB::table('quotation_offer_charges')->insert(['offer_id' => $offerId, 'customer_id' => $customer->id, 'kind' => 'shipping', 'customer_amount' => '500.00']);
        }

        DB::table('quotation_status_history')->insert([
            [...$owner, 'to_status' => 'new', 'customer_visible' => true],
            [...$owner, 'to_status' => 'under_review', 'customer_visible' => false],
        ]);
        DB::table('quotation_messages')->insert([
            [...$owner, 'channel' => 'customer', 'sender_id' => $this->staff->id, 'sender_role' => 'staff', 'body' => 'Sent to customer', 'sent_at' => now()],
            [...$owner, 'channel' => 'customer', 'sender_id' => $this->staff->id, 'sender_role' => 'staff', 'body' => 'Draft reply', 'sent_at' => null],
        ]);
        self::media('quotation', $quotation->id, customerId: $customer->id);
    }

    private function addRequest(string $vendorKey, bool $shareBudget): void
    {
        $vendorId = $this->vendors[$vendorKey]->id;
        $quotationId = $this->quotations['x'];

        $requestId = DB::table('quotation_vendor_requests')->insertGetId([
            'quotation_id' => $quotationId,
            'vendor_id' => $vendorId,
            'quotation_code' => (string) DB::table('quotations')->where('id', $quotationId)->value('code'),
            'brief' => "Brief for vendor {$vendorKey}",
            'share_budget' => $shareBudget,
            'shared_budget' => $shareBudget ? '45000.00' : null,
            'respond_by' => now()->addDays(2),
            'assigned_at' => now(),
        ]);
        $this->requests[$vendorKey] = $requestId;

        $itemId = DB::table('quotation_vendor_request_items')->insertGetId([
            'request_id' => $requestId, 'vendor_id' => $vendorId,
            'quotation_item_id' => (int) DB::table('quotation_items')->where('quotation_id', $quotationId)->value('id'),
            'product_id' => $this->products[$vendorKey]->id, 'product_name' => 'Sample tote', 'quantity' => 200, 'unit' => 'piece',
        ]);
        DB::table('quotation_vendor_request_media')->insert([
            'request_id' => $requestId, 'vendor_id' => $vendorId,
            'media_id' => self::media('quotation_vendor_request', $requestId, vendorId: $vendorId), 'shared_at' => now(),
        ]);
        $responseId = DB::table('quotation_responses')->insertGetId([
            'request_id' => $requestId, 'vendor_id' => $vendorId, 'valid_until' => now()->addDays(10)->toDateString(), 'submitted_at' => now(),
        ]);
        DB::table('quotation_response_lines')->insert(['response_id' => $responseId, 'vendor_id' => $vendorId, 'request_item_id' => $itemId, 'unit_price' => '85.00']);
        DB::table('quotation_messages')->insert([
            'quotation_id' => $quotationId, 'channel' => 'vendor', 'vendor_request_id' => $requestId, 'vendor_id' => $vendorId,
            'sender_id' => $this->staff->id, 'sender_role' => 'staff', 'body' => 'Please quote', 'sent_at' => now(),
        ]);
    }

    private static function media(string $modelType, int $modelId, ?int $vendorId = null, ?int $customerId = null): int
    {
        return DB::table('media')->insertGetId([
            'model_type' => $modelType, 'model_id' => $modelId, 'uuid' => (string) Str::uuid(),
            'collection_name' => 'documents', 'name' => 'file', 'file_name' => 'file.pdf', 'mime_type' => 'application/pdf',
            'disk' => 'local', 'conversions_disk' => 'local', 'size' => 10,
            'manipulations' => '[]', 'custom_properties' => '[]', 'generated_conversions' => '[]', 'responsive_images' => '[]',
            'vendor_id' => $vendorId, 'customer_id' => $customerId, 'moderation_status' => 'clean',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
