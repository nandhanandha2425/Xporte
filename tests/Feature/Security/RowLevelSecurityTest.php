<?php

use App\Enums\DbActor;
use App\Exceptions\RowNotWritable;
use App\Models\Product;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MarketplaceFixture;

/*
 * AC-08: PostgreSQL row-level security (docs/plan.md v2.1 #7). Raw SQL against every protected table, in each
 * database context: a vendor sees only its own rows, a customer only their own visible rows, an unset or public
 * context nothing, staff and the system everything. Writes for another owner, references to another vendor's rows
 * and self-approval are refused by the database itself.
 */

uses(RefreshDatabase::class);

// These assertions describe PostgreSQL-specific infrastructure: row-level security policies, the mp_catalog
// role, pg_catalog introspection and the server's own settings. MySQL has none of them, so this suite is
// skipped there; tests/Feature/Security/TenantIsolationTest.php covers the same boundaries on MySQL.
beforeEach(function (): void {
    if (! Dialect::isPgsql()) {
        $this->markTestSkipped('PostgreSQL-only: row-level security and the catalog role do not exist on MySQL.');
    }
});

/** Laravel's own tables, which hold no marketplace data. */
const INFRASTRUCTURE_TABLES = ['cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'password_reset_tokens', 'sessions'];

/** Reference data every application context may read (RowLevelSecurity::readableReference). */
const REFERENCE_TABLES = [
    'settings', 'permissions', 'roles', 'model_has_permissions', 'model_has_roles', 'role_has_permissions',
    'categories', 'banners', 'cms_pages', 'faqs', 'announcements', 'catalog_vendors', 'catalog_products', 'catalog_product_offerings',
];

/** Tables (and the briefs view) that hold vendor-owned rows, with the column naming the vendor. */
const VENDOR_SCOPED = [
    'vendors' => 'id', 'users' => 'vendor_id', 'category_vendor' => 'vendor_id', 'products' => 'vendor_id',
    'product_revisions' => 'vendor_id', 'product_revision_media' => 'vendor_id', 'product_specifications' => 'vendor_id',
    'product_variants' => 'vendor_id', 'product_offerings' => 'vendor_id', 'product_offering_price_tiers' => 'vendor_id',
    'product_customizations' => 'vendor_id', 'product_inventory' => 'vendor_id', 'product_offering_controls' => 'vendor_id',
    'quotation_vendor_requests' => 'vendor_id', 'quotation_vendor_request_items' => 'vendor_id',
    'quotation_vendor_request_media' => 'vendor_id', 'quotation_responses' => 'vendor_id', 'quotation_response_lines' => 'vendor_id',
    'quotation_messages' => 'vendor_id', 'media' => 'vendor_id', 'vendor_quotation_briefs' => 'vendor_id',
];

/** Tables with a vendor_id column that vendors never read: staff-only markup rules and the public catalog copy. */
const VENDOR_ID_EXCEPTIONS = ['markup_rules', 'catalog_vendors', 'catalog_products'];

function databaseAs(?DbActor $actor, ?int $userId = null, ?int $vendorId = null): void
{
    app(DatabaseContext::class)->set($actor, $userId, $vendorId);
}

/** @return list<string> */
function protectedRelations(): array
{
    $tables = collect(DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'"))->pluck('tablename');

    return $tables->reject(fn (string $table) => in_array($table, INFRASTRUCTURE_TABLES, true))->sort()->values()->all();
}

/** @return list<int> distinct values of $column visible in the current context */
function visibleOwners(string $relation, string $column): array
{
    return collect(DB::select("SELECT DISTINCT {$column} AS owner FROM {$relation} WHERE {$column} IS NOT NULL ORDER BY 1"))
        ->pluck('owner')->map(fn ($id) => (int) $id)->all();
}

function rowCount(string $relation): int
{
    return (int) DB::scalar("SELECT count(*) FROM {$relation}");
}

/** Runs $statement in a savepoint and returns the SQLSTATE it failed with, or null if it succeeded. */
function sqlState(callable $statement): ?string
{
    try {
        DB::transaction(fn () => $statement());
    } catch (QueryException $exception) {
        return (string) $exception->getCode();
    }

    return null;
}

it('forces row-level security on every table except Laravel infrastructure tables', function () {
    $tables = collect(DB::select(
        "SELECT c.relname, c.relrowsecurity, c.relforcerowsecurity FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
          WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p')"
    ));

    $unprotected = $tables->reject(fn ($t) => $t->relrowsecurity && $t->relforcerowsecurity)->pluck('relname')->sort()->values()->all();

    expect($unprotected)->toBe(INFRASTRUCTURE_TABLES);
});

it('limits every table with a vendor_id column to its vendor, apart from recorded exceptions', function () {
    $withVendorId = collect(DB::select(
        "SELECT c.table_name FROM information_schema.columns c JOIN information_schema.tables t USING (table_schema, table_name)
          WHERE c.table_schema = 'public' AND c.column_name = 'vendor_id' AND t.table_type = 'BASE TABLE'"
    ))->pluck('table_name');

    $vendorPolicyTables = collect(DB::select(
        "SELECT DISTINCT tablename FROM pg_policies WHERE schemaname = 'public'
            AND (coalesce(qual, '') LIKE '%app_vendor_id()%' OR coalesce(with_check, '') LIKE '%app_vendor_id()%')"
    ))->pluck('tablename');

    $missing = $withVendorId->diff($vendorPolicyTables)->diff(VENDOR_ID_EXCEPTIONS)->values()->all();
    expect($missing)->toBe([])
        ->and($withVendorId->diff(VENDOR_ID_EXCEPTIONS)->sort()->values()->all())
        ->toBe(collect(VENDOR_SCOPED)->keys()->reject(fn ($t) => in_array($t, ['vendors', 'vendor_quotation_briefs'], true))->sort()->values()->all());
});

it('runs the briefs view with the reader\'s permissions', function () {
    $options = DB::scalar("SELECT array_to_string(reloptions, ',') FROM pg_class WHERE relname = 'vendor_quotation_briefs'");

    expect($options)->toContain('security_invoker=true')->toContain('security_barrier=true');
});

it('shows a vendor only its own rows in every vendor-owned table and the briefs view', function () {
    $fixture = MarketplaceFixture::build();

    foreach (['a', 'b'] as $key) {
        $vendor = $fixture->vendors[$key];
        databaseAs(DbActor::Vendor, $fixture->vendorUsers[$key]->id, $vendor->id);

        foreach (VENDOR_SCOPED as $relation => $column) {
            expect(visibleOwners($relation, $column))->toBe([$vendor->id], "vendor {$key} reading {$relation}");
        }
    }
});

it('shows a vendor nothing from customer, staff-only or other private tables', function () {
    $fixture = MarketplaceFixture::build();
    databaseAs(DbActor::Vendor, $fixture->vendorUsers['a']->id, $fixture->vendors['a']->id);

    $vendorReadable = [...array_keys(VENDOR_SCOPED), ...REFERENCE_TABLES, 'notifications'];
    foreach (protectedRelations() as $table) {
        if (! in_array($table, $vendorReadable, true)) {
            expect(rowCount($table))->toBe(0, "vendor reading {$table}");
        }
    }
});

it('shows nothing without a context, or in the anonymous public context', function (?DbActor $actor) {
    MarketplaceFixture::build();
    databaseAs($actor);

    foreach ([...protectedRelations(), 'vendor_quotation_briefs'] as $relation) {
        if (! in_array($relation, REFERENCE_TABLES, true)) {
            expect(rowCount($relation))->toBe(0, "{$relation} with actor ".($actor->value ?? 'none'));
        }
    }
})->with(['no context' => [null], 'public' => [DbActor::Public]]);

it('lets staff and the system read every row', function () {
    $fixture = MarketplaceFixture::build();

    $counts = [];
    foreach ([...protectedRelations(), 'vendor_quotation_briefs'] as $relation) {
        $counts[$relation] = rowCount($relation);
    }
    expect($counts['products'])->toBe(2)->and($counts['quotation_vendor_requests'])->toBe(2);

    databaseAs(DbActor::Staff, $fixture->staff->id);
    foreach ($counts as $relation => $count) {
        $expected = $relation === 'quotations' ? $count - count($fixture->pendingQuotations) : $count;
        expect(rowCount($relation))->toBe($expected, "staff reading {$relation}");
    }
});

it('shows a customer only their own rows, and only the parts meant for them', function () {
    $fixture = MarketplaceFixture::build();
    $customer = $fixture->customers['x'];
    databaseAs(DbActor::Customer, $customer->id);

    // Own rows only.
    foreach (['quotations', 'quotation_items', 'quotation_offers', 'quotation_offer_lines', 'quotation_offer_charges', 'quotation_status_history', 'wishlists'] as $table) {
        expect(visibleOwners($table, 'customer_id'))->toBe([$customer->id], $table);
    }
    expect(visibleOwners('customer_profiles', 'user_id'))->toBe([$customer->id])
        ->and(visibleOwners('media', 'customer_id'))->toBe([$customer->id])
        ->and(visibleOwners('users', 'id'))->toBe([$customer->id]);

    // ... and only what is meant for them: no unverified request, draft offer, internal history or unsent message.
    expect(DB::table('quotations')->pluck('id')->all())->toBe([$fixture->quotations['x']])
        ->and(DB::table('quotation_offers')->pluck('status')->all())->toBe(['sent'])
        ->and(rowCount('quotation_offer_lines'))->toBe(1)
        ->and(rowCount('quotation_offer_charges'))->toBe(1)
        ->and(DB::table('quotation_status_history')->pluck('to_status')->all())->toBe(['new'])
        ->and(DB::table('quotation_messages')->pluck('body')->all())->toBe(['Sent to customer']);

    // Nothing vendor-owned, staff-only or belonging to the other customer.
    $customerReadable = ['quotations', 'quotation_items', 'quotation_offers', 'quotation_offer_lines', 'quotation_offer_charges',
        'quotation_status_history', 'quotation_messages', 'customer_profiles', 'wishlists', 'media', 'users', 'notifications', ...REFERENCE_TABLES];
    foreach ([...protectedRelations(), 'vendor_quotation_briefs'] as $relation) {
        if (! in_array($relation, $customerReadable, true)) {
            expect(rowCount($relation))->toBe(0, "customer reading {$relation}");
        }
    }
});

it('refuses rows written for another vendor', function () {
    $fixture = MarketplaceFixture::build();
    [$a, $b] = [$fixture->vendors['a'], $fixture->vendors['b']];
    databaseAs(DbActor::Vendor, $fixture->vendorUsers['a']->id, $a->id);

    expect(sqlState(fn () => DB::table('products')->insert(['vendor_id' => $b->id, 'slug' => 'not-mine'])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('product_offering_controls')->where('vendor_id', $a->id)->update(['vendor_id' => $b->id])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('quotation_response_lines')->where('vendor_id', $a->id)->update(['vendor_id' => $b->id])))->toBe('42501');

    // Updating or deleting another vendor's rows matches nothing.
    expect(DB::table('product_inventory')->where('vendor_id', $b->id)->update(['quantity' => 0]))->toBe(0)
        ->and(DB::table('product_specifications')->where('vendor_id', $b->id)->delete())->toBe(0);
});

it('refuses references to another vendor\'s rows through composite foreign keys', function () {
    $fixture = MarketplaceFixture::build();
    $a = $fixture->vendors['a'];
    $productB = $fixture->products['b'];
    $mediaB = DB::table('media')->where('vendor_id', $fixture->vendors['b']->id)->value('id');
    databaseAs(DbActor::Vendor, $fixture->vendorUsers['a']->id, $a->id);

    expect(sqlState(fn () => DB::table('product_revisions')->insert([
        'product_id' => $productB->id, 'vendor_id' => $a->id, 'number' => 99, 'name' => 'Hijack',
    ])))->toBe('23503')
        ->and(sqlState(fn () => DB::table('product_offering_controls')->insert([
            'product_id' => $productB->id, 'vendor_id' => $a->id, 'offering_type' => 'pre_order',
        ])))->toBe('23503')
        ->and(sqlState(fn () => DB::table('product_revision_media')->where('vendor_id', $a->id)->update(['media_id' => $mediaB])))->toBe('23503');
});

it('keeps vendor messages tied to their quotation and pending moderation on arrival', function () {
    $fixture = MarketplaceFixture::build();
    $vendor = $fixture->vendors['a'];
    $sender = $fixture->vendorUsers['a'];
    databaseAs(DbActor::Vendor, $sender->id, $vendor->id);

    $message = [
        'quotation_id' => $fixture->quotations['x'],
        'channel' => 'vendor',
        'vendor_request_id' => $fixture->requests['a'],
        'vendor_id' => $vendor->id,
        'sender_id' => $sender->id,
        'sender_role' => 'vendor',
        'body' => 'A new response for review.',
    ];

    expect(sqlState(fn () => DB::table('quotation_messages')->insert($message)))->toBeNull()
        ->and(sqlState(fn () => DB::table('quotation_messages')->insert([...$message, 'quotation_id' => $fixture->quotations['y']])))->toBe('23503')
        ->and(sqlState(fn () => DB::table('quotation_messages')->insert([...$message, 'sent_at' => now()])))->toBe('42501');
});

it('stops vendors approving, publishing or featuring their own records', function () {
    $fixture = MarketplaceFixture::build();
    $a = $fixture->vendors['a'];
    $productA = $fixture->products['a'];
    databaseAs(DbActor::Vendor, $fixture->vendorUsers['a']->id, $a->id);

    expect(sqlState(fn () => DB::table('products')->insert(['vendor_id' => $a->id, 'slug' => 'new-draft'])))->toBeNull()
        ->and(sqlState(fn () => DB::table('products')->insert(['vendor_id' => $a->id, 'slug' => 'self-published', 'status' => 'published'])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('products')->where('id', $productA->id)->update(['is_featured' => true])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('products')->where('id', $productA->id)->update(['status' => 'inactive'])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('product_revisions')->insert(['product_id' => $productA->id, 'vendor_id' => $a->id, 'number' => 3, 'name' => 'Pre-approved', 'state' => 'approved'])))->toBe('42501')
        // The fixture vendor is approved; any change of status, in either direction, is a staff decision.
        ->and(sqlState(fn () => DB::table('vendors')->where('id', $a->id)->update(['status' => 'draft'])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('vendors')->where('id', $a->id)->update(['verified_at' => now()])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('quotation_responses')->where('vendor_id', $a->id)->update(['is_late' => false, 'submitted_at' => now()->subYear()])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('media')->where('vendor_id', $a->id)->update(['moderation_status' => 'cleared'])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('users')->where('id', $fixture->vendorUsers['a']->id)->update(['account_type' => 'staff'])))->toBe('42501');

    // A vendor's own working revision starts as a draft awaiting moderation, and only staff may move it on.
    $draft = DB::table('product_revisions')->insertGetId(['product_id' => $productA->id, 'vendor_id' => $a->id, 'number' => 2, 'name' => 'Edited name']);
    expect(DB::table('product_revisions')->where('id', $draft)->first(['state', 'moderation_status']))
        ->toEqual((object) ['state' => 'draft', 'moderation_status' => 'pending'])
        ->and(sqlState(fn () => DB::table('product_revisions')->where('id', $draft)->update(['state' => 'approved'])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('product_revisions')->where('id', $draft)->update(['moderation_status' => 'clean'])))->toBe('42501')
        ->and(sqlState(fn () => DB::table('product_revisions')->where('id', $draft)->update(['name' => 'Edited again'])))->toBeNull();

    // Ordinary edits to their own content are allowed.
    expect(sqlState(fn () => DB::table('vendors')->where('id', $a->id)->update(['description' => 'Updated description'])))->toBeNull()
        ->and(sqlState(fn () => DB::table('product_inventory')->where('vendor_id', $a->id)->update(['quantity' => 42])))->toBeNull();
});

it('stops customers changing their own account type, status or verification', function () {
    $fixture = MarketplaceFixture::build();
    $customer = $fixture->customers['x'];
    databaseAs(DbActor::Customer, $customer->id);

    foreach (['account_type' => 'staff', 'status' => 'suspended', 'is_guest' => true, 'email_verified_at' => now()->subYear()] as $column => $value) {
        expect(sqlState(fn () => DB::table('users')->where('id', $customer->id)->update([$column => $value])))->toBe('42501', $column);
    }
    expect(sqlState(fn () => DB::table('users')->where('id', $customer->id)->update(['name' => 'New Name'])))->toBeNull()
        ->and(DB::table('users')->where('id', $fixture->customers['y']->id)->update(['name' => 'Not mine']))->toBe(0);
});

it('shows each vendor only its own brief, with the budget only when the admin shared it', function () {
    $fixture = MarketplaceFixture::build();

    $columns = collect(DB::select("SELECT column_name FROM information_schema.columns WHERE table_name = 'vendor_quotation_briefs'"))->pluck('column_name');
    expect($columns->filter(fn (string $c) => str_starts_with($c, 'contact_') || str_starts_with($c, 'customer') || $c === 'target_budget')->all())->toBe([]);

    foreach (['a' => '45000.00', 'b' => null] as $key => $budget) {
        databaseAs(DbActor::Vendor, $fixture->vendorUsers[$key]->id, $fixture->vendors[$key]->id);
        $briefs = DB::table('vendor_quotation_briefs')->get();

        expect($briefs)->toHaveCount(1)
            ->and($briefs[0]->id)->toBe($fixture->requests[$key])
            ->and($briefs[0]->shared_budget)->toBe($budget)
            ->and((int) $briefs[0]->items_count)->toBe(1);
    }
});

it('throws instead of reporting success when a save or delete touches a hidden row', function () {
    $fixture = MarketplaceFixture::build();
    $productB = Product::query()->findOrFail($fixture->products['b']->id);
    databaseAs(DbActor::Vendor, $fixture->vendorUsers['a']->id, $fixture->vendors['a']->id);

    expect(fn () => $productB->forceFill(['slug' => 'changed-by-a'])->save())->toThrow(RowNotWritable::class)
        ->and(fn () => $productB->delete())->toThrow(RowNotWritable::class);

    databaseAs(DbActor::System);
    expect(Product::query()->findOrFail($productB->id)->slug)->toBe($fixture->products['b']->slug);
});
