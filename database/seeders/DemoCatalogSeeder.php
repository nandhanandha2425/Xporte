<?php

namespace Database\Seeders;

use App\Auth\PermissionSync;
use App\Auth\Roles;
use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Moderation\ReviewUpload;
use App\Domain\Products\RevisionService;
use App\Enums\AccountType;
use App\Enums\BusinessType;
use App\Enums\DbActor;
use App\Enums\MarkupScope;
use App\Enums\ModerationStatus;
use App\Enums\OfferingType;
use App\Enums\ReviewDecision;
use App\Enums\UserStatus;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Models\Category;
use App\Models\CmsPage;
use App\Models\Faq;
use App\Models\MarkupRule;
use App\Models\Media;
use App\Models\ModerationScan;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Database\DatabaseContext;
use App\Support\Database\Dialect;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sample catalog for local development and design reviews (docs/plan.md §14 manual walkthrough):
 * `./dev artisan db:seed --class=DemoCatalogSeeder`.
 *
 * Every product goes through the real workflow: the supplier creates a draft, the photo is quarantined and scanned
 * (ClamAV, file type, OCR and QR checks), the supplier submits, and a catalog reviewer approves and publishes, which
 * updates the public catalog copy. Suppliers, people and contact details are fictional; email addresses use the
 * reserved .invalid domain and none of the accounts has a password. The photos in database/seeders/demo were
 * generated for this project and show no text, logos or people.
 */
class DemoCatalogSeeder extends Seeder
{
    private const string EMAIL_DOMAIN = 'demo.invalid';

    public function run(
        DatabaseContext $context,
        RevisionService $revisions,
        QuarantineUploads $uploads,
        PermissionSync $permissions,
    ): void {
        if (app()->isProduction() && ! config('marketplace.allow_demo_seed')) {
            throw new RuntimeException('The demo catalog is for local development only.');
        }

        if ($this->alreadySeeded($context)) {
            $this->command?->warn('This demo catalog is already present. Run `./dev artisan migrate:fresh` first to start again.');

            return;
        }

        // Scans, catalog updates and notifications run in this process, one after the other, so each product is
        // approved only after its photo has been checked.
        config(['queue.default' => 'sync']);
        $permissions->sync();

        $reviewer = $context->asSystem(fn () => $this->reviewer());
        $categories = $context->asSystem(fn () => $this->categories());
        $context->asSystem(fn () => $this->markup());
        $context->asSystem(fn () => $this->content());

        /** @var array<string, array{0: Vendor, 1: User}> $suppliers a supplier with several products is created once */
        $suppliers = [];
        foreach ($this->catalog() as $entry) {
            $category = $categories[$entry['category']];
            $name = $entry['vendor']['name'];
            if (isset($suppliers[$name])) {
                [$vendor, $owner] = $suppliers[$name];
                $context->asSystem(fn () => $vendor->categories()->syncWithoutDetaching(array_values(array_unique(array_filter([$category->parent_id, $category->id])))));
            } else {
                $vendor = $context->asSystem(fn () => $this->vendor($entry['vendor'], $category));
                $owner = $context->asSystem(fn () => $this->supplierAccount($vendor));
                $suppliers[$name] = [$vendor, $owner];
            }

            $context->forUser($owner);
            $product = $revisions->createProduct($owner, $vendor, [
                ...$entry['product'],
                'category_id' => $categories[$entry['category']]->parent_id ?? $categories[$entry['category']]->id,
                'subcategory_id' => $categories[$entry['category']]->id,
            ]);
            $photo = $uploads->store($product, $this->photo($entry['photo']), 'images');
            $this->assertScannedClean($context, $photo, $entry['photo']);
            $this->clearHeldPhoto($context, $photo, $reviewer);

            $revisions->saveDraft($owner, $product->workingRevision()->firstOrFail(), [
                'media_links' => [[
                    'media_id' => $photo->id,
                    'collection' => 'images',
                    'is_primary' => true,
                    'alt_text' => $entry['alt'],
                ]],
            ]);
            $submitted = $revisions->submit($owner, $product->workingRevision()->firstOrFail());

            $context->forUser($reviewer);
            $published = $revisions->approve($reviewer, $submitted->fresh() ?? $submitted, publish: true);
            if ($entry['featured']) {
                $revisions->toggleFeatured($reviewer, $published);
            }
            $context->set(DbActor::System);

            $this->command?->info("Published {$published->liveRevision?->name}");
        }
    }

    /**
     * Sample FAQs, and placeholder terms and privacy pages so the content page layout can be reviewed. The placeholder
     * text says it is not real; the About page uses the built-in description until an admin publishes one.
     */
    protected function content(): void
    {
        $sample = '<p><strong>Sample text for local development.</strong> Replace this page with the marketplace\'s reviewed %s before launch.</p>'
            .'<h2>Quotations</h2><p>Prices on the website are indicative. A quotation states the final price, taxes and delivery terms for your quantity.</p>'
            .'<h2>Contact</h2><p>Questions about this page can be sent through the contact form.</p>';
        foreach (['terms' => ['Terms of Use', 'terms of use'], 'privacy' => ['Privacy Policy', 'privacy policy']] as $slug => [$title, $name]) {
            CmsPage::query()->firstOrCreate(['slug' => $slug], [
                'title' => $title,
                'body' => sprintf($sample, $name),
                'is_published' => true,
                'published_at' => now(),
            ]);
        }

        $faqs = [
            ['Quotations', 'Are the prices on the website final?', 'No. Website prices are indicative, per unit and exclude GST. Your quotation confirms the price for your quantity, with taxes and delivery shown separately.'],
            ['Quotations', 'How does a quotation work?', "Send one request with the products and quantities you need.\nOur team checks prices and terms with suitable suppliers and sends you one offer."],
            ['Sourcing', 'What is the difference between Ready to Ship, Pre-Order and White Labeling?', 'Ready to Ship products are in stock for quicker dispatch. Pre-Order reserves quantities ahead of a production run. White Labeling makes or packages products for your brand.'],
            ['Sourcing', 'What is a minimum order quantity?', 'The smallest quantity a supplier accepts for a sourcing option. Each option on a product page shows its own minimum order and lead time.'],
            ['Suppliers', 'Who can sell on the marketplace?', 'Registered businesses. Our team reviews every supplier application before the supplier can list products.'],
            ['Suppliers', 'Will buyers see my phone number or email address?', 'No. Buyers deal with our team, and supplier contact details are never shown on the website or shared with buyers.'],
            ['Suppliers', 'How are products approved?', 'Each new product, and each later change, is reviewed before it goes live. Your current listing stays live while a change is reviewed.'],
            ['Account', 'What is the wishlist for?', 'Save products while you compare suppliers, then request a quotation when you are ready. Your wishlist is private to your account.'],
        ];
        foreach ($faqs as $order => [$topic, $question, $answer]) {
            Faq::query()->firstOrCreate(['question' => $question], ['answer' => $answer, 'topic' => $topic, 'sort_order' => $order + 1, 'is_published' => true]);
        }
    }

    /** Whether this seeder's data is already in the database. */
    protected function alreadySeeded(DatabaseContext $context): bool
    {
        return $context->asSystem(fn () => Vendor::query()->where('business_email', 'like', '%@'.self::EMAIL_DOMAIN)->exists());
    }

    /** The folder under database/ that holds this seeder's photos. */
    protected function photoDirectory(): string
    {
        return 'seeders/demo';
    }

    /** A catalog moderator who approves the sample products. It has no password, so nobody can sign in as it. */
    protected function reviewer(): User
    {
        $existing = User::query()->where('email', 'catalog.reviewer@'.self::EMAIL_DOMAIN)->first();
        if ($existing instanceof User) {
            return $existing;
        }

        $user = new User(['name' => 'Demo catalog reviewer', 'email' => 'catalog.reviewer@'.self::EMAIL_DOMAIN]);
        $user->forceFill([
            'account_type' => AccountType::Staff,
            'status' => UserStatus::Active,
            'email_verified_at' => now(),
        ])->save();
        $user->assignRole(Roles::CATALOG);

        return $user->fresh() ?? $user;
    }

    /** @return array<string, Category> Subcategories by slug, each with its parent. */
    protected function categories(): array
    {
        $subcategories = [];
        foreach ($this->categoryTree() as $order => $entry) {
            [$name, $description, $hsn, $children] = $entry;
            $parent = Category::query()->create([
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $description,
                'sort_order' => $order,
                'is_active' => true,
                'is_featured' => true,
                'default_gst_rate' => '18',
                'default_hsn_code' => $hsn,
                'filter_attributes' => $entry[4] ?? null,
            ]);
            foreach ($children as $childOrder => [$childName, $childDescription]) {
                $child = Category::query()->create([
                    'parent_id' => $parent->id,
                    'name' => $childName,
                    'slug' => Str::slug($childName),
                    'description' => $childDescription,
                    'sort_order' => $childOrder,
                    'is_active' => true,
                    'default_gst_rate' => '18',
                    'default_hsn_code' => $hsn,
                ]);
                $subcategories[$child->slug] = $child;
            }
        }

        return $subcategories;
    }

    /**
     * Top-level categories with their subcategories: [name, description, HSN code, [[child, description]…], filters?].
     *
     * @return list<array{0: string, 1: string, 2: string, 3: list<array{0: string, 1: string}>, 4?: list<array{label: string, options: list<string>}>}>
     */
    protected function categoryTree(): array
    {
        return [
            ['Bags & Textiles', 'Cotton, canvas and jute bags, pouches and textile goods.', '42022220', [
                ['Tote Bags', 'Canvas and cotton tote bags for retail and gifting.'],
                ['Pouches', 'Drawstring and zip pouches.'],
            ]],
            ['Packaging', 'Boxes, mailers and protective packaging for shipping and retail.', '48191010', [
                ['Corrugated Boxes', 'Shipping cartons and mailer boxes in kraft and white board.'],
                ['Paper Bags', 'Kraft and coated paper bags.'],
            ]],
            ['Drinkware', 'Bottles, flasks, tumblers and mugs.', '96170019', [
                ['Steel Bottles', 'Single and double-wall stainless steel bottles.'],
                ['Mugs & Tumblers', 'Ceramic mugs and insulated tumblers.'],
            ]],
            ['Industrial Supplies', 'Bearings, fasteners and power-transmission parts.', '84821011', [
                ['Bearings', 'Ball, roller and pillow-block bearings.'],
                ['Fasteners', 'Bolts, nuts, washers and shaft collars.'],
            ]],
        ];
    }

    /** A 12% marketplace markup, unless an active global rule already exists. */
    protected function markup(): void
    {
        if (MarkupRule::query()->where('scope', MarkupScope::Global)->where('is_active', true)->exists()) {
            return;
        }

        (new MarkupRule)->forceFill([
            'scope' => MarkupScope::Global,
            'offering_type' => null,
            'percent' => '12.00',
            'fixed_amount' => '0.00',
            'is_active' => true,
            'notes' => 'Demo catalog default markup',
        ])->save();
    }

    /** @param array{name: string, type: BusinessType, since: int, verified: bool, city: string, state: string, pincode: string, about: string} $profile */
    protected function vendor(array $profile, Category $category): Vendor
    {
        $slug = Str::slug($profile['name']);
        $vendor = new Vendor([
            'company_name' => $profile['name'],
            'business_type' => $profile['type'],
            'description' => $profile['about'],
            'year_established' => $profile['since'],
            'owner_name' => 'Demo Owner',
            'business_email' => $slug.'@'.self::EMAIL_DOMAIN,
            'mobile' => '9000000'.str_pad((string) (crc32($slug) % 1000), 3, '0', STR_PAD_LEFT),
            'address_line1' => 'Demo address, not a real location',
            'city' => $profile['city'],
            'state_code' => $profile['state'],
            'pincode' => $profile['pincode'],
            'country_code' => 'IN',
        ]);
        $vendor->forceFill([
            'slug' => $slug,
            'status' => VendorStatus::Approved,
            'source' => VendorSource::AdminCreated,
            'submitted_at' => now()->subDays(30),
            'approved_at' => now()->subDays(28),
            'verified_at' => $profile['verified'] ? now()->subDays(27) : null,
        ])->save();
        $vendor->categories()->attach(array_values(array_unique(array_filter([$category->parent_id, $category->id]))));

        return $vendor;
    }

    protected function supplierAccount(Vendor $vendor): User
    {
        $user = new User(['name' => $vendor->company_name.' (demo)', 'email' => 'owner.'.$vendor->slug.'@'.self::EMAIL_DOMAIN]);
        $user->forceFill([
            'account_type' => AccountType::Vendor,
            'vendor_id' => $vendor->id,
            'status' => UserStatus::Active,
            'email_verified_at' => now(),
        ])->save();

        return $user->fresh() ?? $user;
    }

    protected function photo(string $file): UploadedFile
    {
        $path = database_path($this->photoDirectory().'/'.$file);
        $copy = tempnam(sys_get_temp_dir(), 'demo-photo');
        if ($copy === false || ! copy($path, $copy)) {
            throw new RuntimeException("Could not read the demo photo {$file}.");
        }

        return new UploadedFile($copy, $file, 'image/jpeg', null, true);
    }

    /**
     * Without ClamAV and OCR an image is held for review (see assertScannedClean) and a product cannot be approved
     * until staff clear it. These are the repository's own demo photographs, so the demo reviewer clears them, which is
     * the same step staff take in the moderation queue.
     */
    protected function clearHeldPhoto(DatabaseContext $context, Media $photo, User $reviewer): void
    {
        if (Dialect::hasModerationTooling()) {
            return;
        }

        $context->forUser($reviewer);
        $scan = ModerationScan::query()->where('scannable_type', $photo->getMorphClass())->where('scannable_id', $photo->getKey())->latest('id')->firstOrFail();
        app(ReviewUpload::class)->decide($reviewer, $scan, ReviewDecision::Cleared, 'Demo photograph from the repository.');
    }

    protected function assertScannedClean(DatabaseContext $context, Media $photo, string $file): void
    {
        $status = $context->asSystem(fn () => Media::query()->whereKey($photo->id)->value('moderation_status'));

        // On the shared-hosting profile there is no ClamAV and no OCR, so an image is deliberately held for review
        // rather than auto-approved. That is the correct outcome there, and it is what staff see in the queue.
        if (! Dialect::hasModerationTooling()) {
            if ($status !== ModerationStatus::Flagged && $status !== ModerationStatus::Flagged->value) {
                $label = $status instanceof ModerationStatus ? $status->value : (string) $status;
                throw new RuntimeException("The demo photo {$file} should be awaiting review on the shared profile, but is {$label}.");
            }

            return;
        }

        if ($status !== ModerationStatus::Clean && $status !== ModerationStatus::Clean->value) {
            $label = $status instanceof ModerationStatus ? $status->value : (string) $status;
            throw new RuntimeException("The demo photo {$file} did not pass the upload scan (status: {$label}). Is the clamav service running?");
        }
    }

    /**
     * @return list<array{
     *     vendor: array{name: string, type: BusinessType, since: int, verified: bool, city: string, state: string, pincode: string, about: string},
     *     category: string, photo: string, alt: string, featured: bool, product: array<string, mixed>
     * }>
     */
    protected function catalog(): array
    {
        return [
            [
                'vendor' => [
                    'name' => 'Coastal Weaves',
                    'type' => BusinessType::Manufacturer,
                    'since' => 2009,
                    'verified' => true,
                    'city' => 'Tiruppur',
                    'state' => '33',
                    'pincode' => '641601',
                    'about' => 'Cotton and canvas bag maker supplying retailers, events and corporate gifting teams across India.',
                ],
                'category' => 'tote-bags',
                'photo' => 'canvas-tote-bags.jpg',
                'alt' => 'Natural canvas tote bags, two standing and one folded',
                'featured' => true,
                'product' => [
                    'name' => 'Heavy cotton canvas tote bag, 12 oz',
                    'short_description' => 'Natural undyed canvas tote with long handles and a reinforced base, ready for your print or label.',
                    'description' => '<p>A sturdy everyday tote made from 12 oz cotton canvas. Double-stitched handles and a box-stitched base carry up to 10 kg.</p><ul><li>Fits A4 files and laptops up to 14 inches</li><li>Screen printing and woven labels on request</li><li>Washable at 30 °C</li></ul>',
                    'unit' => 'piece',
                    'country_of_origin' => 'IN',
                    'hsn_code' => '42022220',
                    'packaging_details' => '50 bags per polybag, 200 bags per export carton.',
                    'certifications' => ['OEKO-TEX Standard 100'],
                    'tags' => ['canvas', 'tote bag', 'cotton', 'reusable'],
                    'specifications' => [
                        ['name' => 'Material', 'value' => '100% cotton canvas, 12 oz'],
                        ['name' => 'Size', 'value' => '38 × 42 × 10 cm'],
                        ['name' => 'Handle length', 'value' => '60 cm'],
                        ['name' => 'Weight', 'value' => '210 g'],
                    ],
                    'variants' => [
                        ['attribute' => 'Colour', 'values' => ['Natural', 'Black', 'Navy']],
                        ['attribute' => 'Size', 'values' => ['Standard', 'Large']],
                    ],
                    'offerings' => [
                        [
                            'offering_type' => OfferingType::WhiteLabeling->value,
                            'vendor_price_min' => '118.00',
                            'vendor_price_max' => '165.00',
                            'moq' => 500,
                            'lead_time_min_days' => 18,
                            'lead_time_max_days' => 25,
                            'sample_available' => true,
                            'sample_vendor_price' => '450.00',
                            'customization_moq' => 500,
                            'price_tiers' => [
                                ['min_qty' => 500, 'max_qty' => 999, 'vendor_unit_price' => '165.00'],
                                ['min_qty' => 1000, 'max_qty' => 4999, 'vendor_unit_price' => '139.00'],
                                ['min_qty' => 5000, 'max_qty' => null, 'vendor_unit_price' => '118.00'],
                            ],
                            'customizations' => [
                                ['kind' => 'logo', 'description' => 'Screen print, one colour, one side', 'vendor_extra_charge' => '8.00'],
                                ['kind' => 'label', 'description' => 'Woven brand label on the inside seam', 'vendor_extra_charge' => '5.00'],
                            ],
                        ],
                        [
                            'offering_type' => OfferingType::ReadyToShip->value,
                            'vendor_price_min' => '135.00',
                            'vendor_price_max' => '149.00',
                            'moq' => 100,
                            'lead_time_min_days' => 3,
                            'lead_time_max_days' => 5,
                            'package_quantity' => 50,
                            'price_tiers' => [
                                ['min_qty' => 100, 'max_qty' => 499, 'vendor_unit_price' => '149.00'],
                                ['min_qty' => 500, 'max_qty' => null, 'vendor_unit_price' => '135.00'],
                            ],
                        ],
                    ],
                    'inventory' => [
                        ['offering_type' => OfferingType::ReadyToShip->value, 'quantity' => 4200, 'low_stock_threshold' => 500, 'warehouse_label' => 'DEMO-PRIVATE-WAREHOUSE'],
                        ['offering_type' => OfferingType::WhiteLabeling->value, 'quantity' => 40000],
                    ],
                ],
            ],
            [
                'vendor' => [
                    'name' => 'Orbit Precision Components',
                    'type' => BusinessType::Manufacturer,
                    'since' => 1998,
                    'verified' => true,
                    'city' => 'Rajkot',
                    'state' => '24',
                    'pincode' => '360003',
                    'about' => 'Bearings and shaft accessories for pumps, motors and agricultural machinery.',
                ],
                'category' => 'bearings',
                'photo' => 'ball-bearings.jpg',
                'alt' => 'Two steel ball bearings and a shaft collar',
                'featured' => false,
                'product' => [
                    'name' => 'Deep groove ball bearing 6205-2RS',
                    'short_description' => 'Sealed chrome-steel bearing, 25 mm bore, for motors, pumps and conveyors.',
                    'description' => '<p>Sealed on both sides with rubber seals and pre-lubricated for long service life. Dimensions follow ISO 15.</p><ul><li>Low-noise grade, tested on every batch</li><li>C3 clearance available for production orders</li></ul>',
                    'unit' => 'piece',
                    'country_of_origin' => 'IN',
                    'hsn_code' => '84821011',
                    'packaging_details' => 'Individually boxed, 100 pieces per carton.',
                    'certifications' => ['ISO 9001:2015'],
                    'tags' => ['bearing', '6205', 'ball bearing'],
                    'specifications' => [
                        ['name' => 'Bore', 'value' => '25 mm'],
                        ['name' => 'Outer diameter', 'value' => '52 mm'],
                        ['name' => 'Width', 'value' => '15 mm'],
                        ['name' => 'Seals', 'value' => 'Rubber seals on both sides (2RS)'],
                        ['name' => 'Material', 'value' => 'Chrome steel'],
                        ['name' => 'Dynamic load rating', 'value' => '14.8 kN'],
                    ],
                    'variants' => [
                        ['attribute' => 'Seal type', 'values' => ['Open', 'Metal shields (ZZ)', 'Rubber seals (2RS)']],
                    ],
                    'offerings' => [
                        [
                            'offering_type' => OfferingType::ReadyToShip->value,
                            'vendor_price_min' => '62.00',
                            'vendor_price_max' => '78.00',
                            'moq' => 100,
                            'lead_time_min_days' => 2,
                            'lead_time_max_days' => 4,
                            'package_quantity' => 10,
                            'price_tiers' => [
                                ['min_qty' => 100, 'max_qty' => 999, 'vendor_unit_price' => '78.00'],
                                ['min_qty' => 1000, 'max_qty' => 4999, 'vendor_unit_price' => '69.00'],
                                ['min_qty' => 5000, 'max_qty' => null, 'vendor_unit_price' => '62.00'],
                            ],
                        ],
                        [
                            'offering_type' => OfferingType::PreOrder->value,
                            'vendor_price_min' => '55.00',
                            'moq' => 10000,
                            'lead_time_min_days' => 30,
                            'lead_time_max_days' => 40,
                            'available_from' => now()->addDays(20)->toDateString(),
                            'estimated_delivery_date' => now()->addDays(45)->toDateString(),
                            'production_specs' => 'C3 clearance and your own printed boxes are available on production orders.',
                        ],
                    ],
                    'inventory' => [
                        ['offering_type' => OfferingType::ReadyToShip->value, 'quantity' => 18000, 'low_stock_threshold' => 2000, 'warehouse_label' => 'DEMO-PRIVATE-WAREHOUSE'],
                        ['offering_type' => OfferingType::PreOrder->value, 'quantity' => 60000],
                    ],
                ],
            ],
            [
                'vendor' => [
                    'name' => 'Sundial Housewares',
                    'type' => BusinessType::Wholesaler,
                    'since' => 2014,
                    'verified' => false,
                    'city' => 'Mumbai',
                    'state' => '27',
                    'pincode' => '400072',
                    'about' => 'Drinkware and kitchen essentials for retail chains and corporate gifting.',
                ],
                'category' => 'steel-bottles',
                'photo' => 'steel-bottles.jpg',
                'alt' => 'Three stainless steel bottles in navy, ivory and brushed steel',
                'featured' => true,
                'product' => [
                    'name' => 'Double-wall stainless steel bottle, 750 ml',
                    'short_description' => 'Vacuum-insulated SS 304 bottle that keeps drinks cold for 24 hours and hot for 12.',
                    'description' => '<p>Leak-proof screw cap and a powder-coated matte finish that resists scratches. Food-grade stainless steel inside and out.</p><ul><li>Laser engraving and custom gift boxes for branded orders</li><li>Hand wash only</li></ul>',
                    'unit' => 'piece',
                    'country_of_origin' => 'IN',
                    'hsn_code' => '96170019',
                    'packaging_details' => 'Individual gift box, 40 bottles per carton.',
                    'certifications' => ['Food-grade SS 304'],
                    'tags' => ['bottle', 'stainless steel', 'insulated', 'corporate gift'],
                    'specifications' => [
                        ['name' => 'Capacity', 'value' => '750 ml'],
                        ['name' => 'Material', 'value' => 'SS 304 stainless steel'],
                        ['name' => 'Insulation', 'value' => 'Double-wall vacuum'],
                        ['name' => 'Keeps cold / hot', 'value' => '24 hours / 12 hours'],
                        ['name' => 'Finish', 'value' => 'Powder-coated matte'],
                    ],
                    'variants' => [
                        ['attribute' => 'Colour', 'values' => ['Slate navy', 'Ivory', 'Brushed steel']],
                    ],
                    'offerings' => [
                        [
                            'offering_type' => OfferingType::WhiteLabeling->value,
                            'vendor_price_min' => '285.00',
                            'vendor_price_max' => '340.00',
                            'moq' => 300,
                            'lead_time_min_days' => 20,
                            'lead_time_max_days' => 30,
                            'sample_available' => true,
                            'sample_vendor_price' => '650.00',
                            'customization_moq' => 300,
                            'price_tiers' => [
                                ['min_qty' => 300, 'max_qty' => 999, 'vendor_unit_price' => '340.00'],
                                ['min_qty' => 1000, 'max_qty' => null, 'vendor_unit_price' => '285.00'],
                            ],
                            'customizations' => [
                                ['kind' => 'logo', 'description' => 'Laser-engraved logo', 'vendor_extra_charge' => '18.00'],
                                ['kind' => 'packaging', 'description' => 'Printed gift box in your colours', 'vendor_extra_charge' => '25.00'],
                            ],
                        ],
                        [
                            'offering_type' => OfferingType::PreOrder->value,
                            'vendor_price_min' => '255.00',
                            'moq' => 2000,
                            'lead_time_min_days' => 35,
                            'lead_time_max_days' => 45,
                            'available_from' => now()->addDays(30)->toDateString(),
                            'estimated_delivery_date' => now()->addDays(50)->toDateString(),
                            'production_specs' => 'Custom Pantone colours from 2,000 bottles per colour.',
                        ],
                    ],
                    'inventory' => [
                        ['offering_type' => OfferingType::WhiteLabeling->value, 'quantity' => 15000],
                        ['offering_type' => OfferingType::PreOrder->value, 'quantity' => 12000],
                    ],
                ],
            ],
            [
                'vendor' => [
                    'name' => 'Greenfold Packaging',
                    'type' => BusinessType::Manufacturer,
                    'since' => 2016,
                    'verified' => true,
                    'city' => 'Pune',
                    'state' => '27',
                    'pincode' => '411019',
                    'about' => 'Corrugated mailers and shipping cartons for online sellers and D2C brands.',
                ],
                'category' => 'corrugated-boxes',
                'photo' => 'kraft-mailer-boxes.jpg',
                'alt' => 'Two kraft corrugated mailer boxes, one open',
                'featured' => false,
                'product' => [
                    'name' => 'Kraft corrugated mailer box, 3-ply',
                    'short_description' => 'Self-locking E-flute mailer box for apparel, accessories and subscription kits.',
                    'description' => '<p>Folds without tape and ships flat to save storage space. Strong enough for courier handling at up to 2 kg.</p><ul><li>Custom sizes from 1,000 boxes</li><li>One or two-colour printing for branded orders</li></ul>',
                    'unit' => 'piece',
                    'country_of_origin' => 'IN',
                    'hsn_code' => '48191010',
                    'packaging_details' => 'Supplied flat, 100 boxes per bundle.',
                    'certifications' => ['FSC Mix board on request'],
                    'tags' => ['mailer box', 'corrugated', 'kraft', 'e-commerce packaging'],
                    'specifications' => [
                        ['name' => 'Board', 'value' => '3-ply E-flute kraft'],
                        ['name' => 'Inner size', 'value' => '30 × 22 × 8 cm'],
                        ['name' => 'Bursting strength', 'value' => '12 kg/cm²'],
                        ['name' => 'Print', 'value' => 'Unprinted'],
                    ],
                    'variants' => [
                        ['attribute' => 'Size', 'values' => ['Small, 22 × 16 × 6 cm', 'Medium, 30 × 22 × 8 cm', 'Large, 40 × 30 × 12 cm']],
                    ],
                    'offerings' => [
                        [
                            'offering_type' => OfferingType::ReadyToShip->value,
                            'vendor_price_min' => '21.00',
                            'vendor_price_max' => '26.00',
                            'moq' => 250,
                            'lead_time_min_days' => 2,
                            'lead_time_max_days' => 3,
                            'package_quantity' => 100,
                            'price_tiers' => [
                                ['min_qty' => 250, 'max_qty' => 999, 'vendor_unit_price' => '26.00'],
                                ['min_qty' => 1000, 'max_qty' => 4999, 'vendor_unit_price' => '23.00'],
                                ['min_qty' => 5000, 'max_qty' => null, 'vendor_unit_price' => '21.00'],
                            ],
                        ],
                        [
                            'offering_type' => OfferingType::WhiteLabeling->value,
                            'vendor_price_min' => '24.00',
                            'vendor_price_max' => '31.00',
                            'moq' => 1000,
                            'lead_time_min_days' => 10,
                            'lead_time_max_days' => 14,
                            'sample_available' => true,
                            'sample_vendor_price' => '150.00',
                            'customization_moq' => 1000,
                            'price_tiers' => [
                                ['min_qty' => 1000, 'max_qty' => 4999, 'vendor_unit_price' => '31.00'],
                                ['min_qty' => 5000, 'max_qty' => null, 'vendor_unit_price' => '24.00'],
                            ],
                            'customizations' => [
                                ['kind' => 'logo', 'description' => 'One-colour flexo print', 'vendor_extra_charge' => '3.50'],
                                ['kind' => 'colour', 'description' => 'Two-colour print', 'vendor_extra_charge' => '5.80'],
                            ],
                        ],
                    ],
                    'inventory' => [
                        ['offering_type' => OfferingType::ReadyToShip->value, 'quantity' => 26000, 'low_stock_threshold' => 3000, 'warehouse_label' => 'DEMO-PRIVATE-WAREHOUSE'],
                        ['offering_type' => OfferingType::WhiteLabeling->value, 'quantity' => 150000],
                    ],
                ],
            ],
        ];
    }
}
