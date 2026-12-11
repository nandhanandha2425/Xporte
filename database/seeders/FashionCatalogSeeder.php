<?php

namespace Database\Seeders;

use App\Auth\PermissionSync;
use App\Domain\Catalog\CatalogProjector;
use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Products\RevisionService;
use App\Enums\BusinessType;
use App\Enums\DbActor;
use App\Enums\ModerationStatus;
use App\Enums\OfferingType;
use App\Enums\ProductStatus;
use App\Enums\VendorStatus;
use App\Enums\YoutubeVideoStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\Vendor;
use App\Models\YoutubeVideo;
use App\Settings\CatalogSettings;
use App\Support\Database\DatabaseContext;
use Illuminate\Support\Str;

/**
 * Fashion demo catalog for local development and design reviews: `./dev artisan db:seed --class=FashionCatalogSeeder`.
 *
 * It adds the marketplace's five main categories (Leather Garments, Knitwear, Outerwear, Apparel, Bags & Accessories)
 * with their subcategories and buyer filters, six suppliers and eleven products. Everything goes through the real
 * workflow, exactly like DemoCatalogSeeder (upload scan, submission, staff approval, public catalog projection).
 *
 * The photos in database/seeders/fashion are Unsplash photographs (licence and sources in docs/dependencies.md), except
 * the down jacket, which is still a flat illustration from generate-images.py until a suitable photo is found. No brands,
 * text or people appear in them. Suppliers, people and contact details are fictional. When the older sample catalog (bags, packaging,
 * bearings, bottles) is present, its products are taken off sale and its categories hidden, so the storefront shows
 * fashion only.
 */
class FashionCatalogSeeder extends DemoCatalogSeeder
{
    /** @var list<string> the older sample suppliers */
    /** A public, embeddable video used as a stand-in until suppliers add their own. */
    private const string PLACEHOLDER_VIDEO = 'jNQXAC9IVRw';

    private const array CLASSIC_SUPPLIERS = ['coastal-weaves', 'greenfold-packaging', 'orbit-precision-components', 'sundial-housewares'];

    public function run(
        DatabaseContext $context,
        RevisionService $revisions,
        QuarantineUploads $uploads,
        PermissionSync $permissions,
    ): void {
        parent::run($context, $revisions, $uploads, $permissions);

        $context->asSystem(function () use ($context, $revisions): void {
            $this->retireClassicSamples($context, $revisions);
            app(CatalogProjector::class)->rebuildAll();
        });
        $this->seedDisplayRates();
    }

    protected function alreadySeeded(DatabaseContext $context): bool
    {
        return $context->asSystem(fn () => Vendor::query()->where('slug', 'agra-heritage-leathers')->exists());
    }

    /**
     * Gives every supplier an approved company video, so the supplier cards and profiles show video. Demo only: all
     * suppliers share YouTube's first public video as a stand-in, and real suppliers add their own link in the
     * supplier panel (Company Profile), after which it goes through the usual review.
     */
    protected function vendor(array $profile, Category $category): Vendor
    {
        $vendor = parent::vendor($profile, $category);
        YoutubeVideo::query()->firstOrCreate(['video_id' => self::PLACEHOLDER_VIDEO], [
            'title' => 'Placeholder company video',
            'channel_title' => 'Demo',
            'status' => YoutubeVideoStatus::Approved,
            'is_public' => true,
            'is_embeddable' => true,
            'last_checked_at' => now(),
        ]);
        $vendor->forceFill(['youtube_video_id' => self::PLACEHOLDER_VIDEO])->save();
        $this->attachShowroomClip($vendor);

        return $vendor;
    }

    /**
     * Gives a supplier its own uploaded showroom clip when database/seeders/fashion/videos/{slug}.mp4 exists, stored the
     * way an approved upload is (private disk, cleared by staff) so the catalog projection publishes it to the card
     * and profile. The clips are demo footage; suppliers replace them from Company Profile.
     */
    private function attachShowroomClip(Vendor $vendor): void
    {
        $clip = database_path('seeders/fashion/videos/'.$vendor->slug.'.mp4');
        if (! is_file($clip)) {
            return;
        }

        $media = $vendor->addMedia($clip)
            ->preservingOriginal()
            ->usingName('Uploaded file')
            ->usingFileName(Str::uuid().'.mp4')
            ->toMediaCollection('video', 'local');
        $media->forceFill(['moderation_status' => ModerationStatus::Cleared])->save();
    }

    /** Display-currency rates for the price switcher (INR is the base). Real rates are set in Admin → Settings. */
    private function seedDisplayRates(): void
    {
        $settings = app(CatalogSettings::class);
        if ($settings->display_rates === []) {
            $settings->display_rates = ['USD' => '84.00', 'EUR' => '91.00', 'GBP' => '107.00', 'AED' => '22.90'];
            $settings->save();
        }
    }

    protected function photoDirectory(): string
    {
        return 'seeders/fashion';
    }

    /** Takes the older sample products off sale and hides their categories. */
    private function retireClassicSamples(DatabaseContext $context, RevisionService $revisions): void
    {
        $reviewer = $this->reviewer();
        $products = Product::query()->whereIn('vendor_id', Vendor::query()->whereIn('slug', self::CLASSIC_SUPPLIERS)->select('id'))
            ->where('status', ProductStatus::Published)->get();
        foreach ($products as $product) {
            $context->forUser($reviewer);
            $revisions->setPublished($reviewer, $product, false, 'Replaced by the fashion sample catalog');
        }
        $context->set(DbActor::System);

        // Suspended suppliers leave the public supplier list, so no card is left with no products.
        $projector = app(CatalogProjector::class);
        foreach (Vendor::query()->whereIn('slug', self::CLASSIC_SUPPLIERS)->where('status', VendorStatus::Approved)->get() as $vendor) {
            $vendor->forceFill([
                'status' => VendorStatus::Suspended,
                'suspended_at' => now(),
                'suspension_reason' => 'Replaced by the fashion sample catalog',
            ])->save();
            $projector->syncVendor($vendor);
        }

        $classic = Category::query()->whereIn('slug', ['bags-textiles', 'packaging', 'drinkware', 'industrial-supplies'])->pluck('id');
        Category::query()->whereIn('id', $classic)->orWhereIn('parent_id', $classic)->update(['is_active' => false]);
    }

    /**
     * Buyer filters per top-level category. Suppliers describe products with specifications of the same names
     * ("Material: Cotton, Linen"), and buyers filter by the options listed here.
     *
     * @return array<string, list<array{label: string, options: list<string>}>>
     */
    private function filters(): array
    {
        $gender = ['label' => 'Gender', 'options' => ['Men', 'Women', 'Unisex']];
        $season = ['label' => 'Season', 'options' => ['Spring/Summer', 'Autumn/Winter', 'All season']];
        $colour = ['label' => 'Colour', 'options' => ['Black', 'White', 'Beige', 'Brown', 'Tan', 'Navy', 'Blue', 'Grey', 'Green', 'Olive', 'Red', 'Yellow']];

        return [
            'leather' => [
                ['label' => 'Leather type', 'options' => ['Lambskin', 'Goatskin', 'Cowhide', 'Buffalo', 'Suede', 'Vegan leather']],
                ['label' => 'Finish', 'options' => ['Matte', 'Glossy', 'Distressed', 'Waxed']],
                ['label' => 'Lining', 'options' => ['Satin', 'Cotton', 'Fleece', 'Unlined']],
                $gender, $season, $colour,
            ],
            'knitwear' => [
                ['label' => 'Yarn', 'options' => ['Merino wool', 'Cotton', 'Cashmere', 'Lambswool', 'Acrylic', 'Linen blend', 'Recycled blend']],
                ['label' => 'Gauge', 'options' => ['3GG', '5GG', '7GG', '12GG', '14GG']],
                ['label' => 'Knit style', 'options' => ['Plain knit', 'Cable knit', 'Rib knit', 'Jacquard', 'Fair Isle']],
                $gender, $season, $colour,
            ],
            'outerwear' => [
                ['label' => 'Shell fabric', 'options' => ['Nylon', 'Polyester', 'Cotton', 'Wool blend', 'Recycled polyester']],
                ['label' => 'Insulation', 'options' => ['Down', 'Synthetic fill', 'Fleece', 'Unlined']],
                ['label' => 'Water resistance', 'options' => ['Water-resistant', 'Waterproof', 'None']],
                $gender, $season, $colour,
            ],
            'apparel' => [
                ['label' => 'Garment type', 'options' => ['Shirts', 'T-shirts', 'Trousers', 'Jeans', 'Dresses', 'Tops', 'Skirts', 'Shorts', 'Rompers & sets']],
                ['label' => 'Fabric', 'options' => ['Cotton', 'Linen', 'Viscose', 'Polyester', 'Denim', 'Silk', 'Blend']],
                ['label' => 'Fit', 'options' => ['Regular', 'Slim', 'Relaxed', 'Oversized']],
                ['label' => 'Occasion', 'options' => ['Casual', 'Formal', 'Sportswear', 'Loungewear']],
                $season, $colour,
            ],
            'bags' => [
                ['label' => 'Material', 'options' => ['Leather', 'Canvas', 'Nylon', 'Jute', 'Polyester', 'Vegan leather']],
                ['label' => 'Style', 'options' => ['Tote', 'Satchel', 'Backpack', 'Crossbody', 'Clutch']],
                ['label' => 'Hardware', 'options' => ['Gold', 'Silver', 'Gunmetal']],
                $colour,
            ],
        ];
    }

    protected function categoryTree(): array
    {
        $filters = $this->filters();

        return [
            ['Leather Garments', 'Jackets, coats and leather pieces made to your pattern and specification.', '42031010', [
                ['Jackets', 'Biker, bomber and fashion jackets in lambskin, goatskin and cowhide.'],
                ['Coats & Trenches', 'Long leather coats and trenches.'],
                ['Trousers & Skirts', 'Leather trousers, skirts and shorts.'],
                ['Waistcoats', 'Leather waistcoats and vests.'],
            ], $filters['leather']],
            ['Knitwear', 'Flat-knit and circular-knit sweaters, cardigans and accessories.', '61101200', [
                ['Sweaters & Pullovers', 'Crew, V-neck and polo knit sweaters.'],
                ['Cardigans', 'Button-through and open cardigans.'],
                ['Knit Tops & Dresses', 'Fine-gauge knit tops and dresses.'],
                ['Knit Accessories', 'Scarves, hats and gloves.'],
            ], $filters['knitwear']],
            ['Outerwear', 'Down, parka, rainwear and wool outerwear for every season.', '62011200', [
                ['Puffer & Down Jackets', 'Insulated puffer and down jackets.'],
                ['Parkas & Rainwear', 'Parkas, rain jackets and windbreakers.'],
                ['Wool Coats', 'Tailored wool and wool-blend coats.'],
                ['Fleece & Gilets', 'Fleece jackets and sleeveless gilets.'],
            ], $filters['outerwear']],
            ['Apparel', 'Everyday and occasion clothing for men, women and children.', '62059090', [
                ["Men's Wear", 'Shirts, trousers, jackets and sets for men.'],
                ["Women's Wear", 'Dresses, tops, skirts and sets for women.'],
                ["Kids' Wear", 'Clothing for babies and children.'],
            ], $filters['apparel']],
            ['Bags & Accessories', 'Handbags, backpacks, totes, belts and small accessories.', '42022100', [
                ['Handbags', 'Leather and fabric handbags.'],
                ['Backpacks & Totes', 'Backpacks, totes and travel bags.'],
                ['Belts & Wallets', 'Belts, wallets and small leather goods.'],
                ['Scarves & Caps', 'Scarves, shawls, caps and hats.'],
            ], $filters['bags']],
        ];
    }

    /** @return list<array{vendor: array{name: string, type: BusinessType, since: int, verified: bool, city: string, state: string, pincode: string, about: string}, category: string, photo: string, alt: string, featured: bool, product: array<string, mixed>}> */
    protected function catalog(): array
    {
        $agra = [
            'name' => 'Agra Heritage Leathers', 'type' => BusinessType::Manufacturer, 'since' => 1994, 'verified' => true,
            'city' => 'Agra', 'state' => '09', 'pincode' => '282001',
            'about' => 'Leather garment manufacturer making jackets and coats for European and North American labels, with in-house pattern making, cutting, stitching and finishing.',
        ];
        $tiruppur = [
            'name' => 'Tiruppur Knit Studio', 'type' => BusinessType::Manufacturer, 'since' => 2006, 'verified' => true,
            'city' => 'Tiruppur', 'state' => '33', 'pincode' => '641604',
            'about' => 'Knitwear manufacturer producing flat-knit sweaters and cardigans in wool, cotton and blended yarns, from sampling to bulk.',
        ];
        $ludhiana = [
            'name' => 'Ludhiana Outerworks', 'type' => BusinessType::Manufacturer, 'since' => 2001, 'verified' => true,
            'city' => 'Ludhiana', 'state' => '03', 'pincode' => '141003',
            'about' => 'Outerwear specialist making down, synthetic-fill and waterproof jackets for cold-weather and outdoor brands.',
        ];
        $jaipur = [
            'name' => 'Jaipur Linen House', 'type' => BusinessType::Manufacturer, 'since' => 2012, 'verified' => true,
            'city' => 'Jaipur', 'state' => '08', 'pincode' => '302001',
            'about' => 'Linen and cotton apparel for men and women, with hand block printing and natural dyeing done in-house.',
        ];
        $loom = [
            'name' => 'Little Loom Kidswear', 'type' => BusinessType::Manufacturer, 'since' => 2015, 'verified' => false,
            'city' => 'Noida', 'state' => '09', 'pincode' => '201301',
            'about' => 'Organic cotton clothing for babies and children, made in GOTS-certified facilities.',
        ];
        $kanpur = [
            'name' => 'Kanpur Carry Co', 'type' => BusinessType::Manufacturer, 'since' => 1989, 'verified' => true,
            'city' => 'Kanpur', 'state' => '09', 'pincode' => '208001',
            'about' => 'Leather and canvas bag maker supplying handbags, backpacks and travel goods to fashion brands.',
        ];

        return [
            $this->entry($agra, 'jackets', 'leather-biker-jacket.jpg', 'Tan leather jacket hanging from a wooden rail on a plain wall', true, [
                'name' => 'Lambskin leather biker jacket',
                'short_description' => 'Soft lambskin biker jacket with asymmetric zip, quilted shoulder panels and satin lining, made to your pattern.',
                'description' => '<p>A classic biker silhouette in full-grain lambskin. Cut and stitched in our Agra factory, with YKK zips and a hand-finished hem.</p><ul><li>Pattern making and grading from your tech pack</li><li>Choice of hardware, lining and trims</li><li>Sample in 15 days</li></ul>',
                'unit' => 'piece', 'hsn_code' => '42031010',
                'packaging_details' => 'Each jacket in a garment bag, 10 per export carton.',
                'certifications' => ['LWG Gold', 'ISO 9001:2015'],
                'tags' => ['leather jacket', 'biker', 'lambskin'],
                'specifications' => [
                    ['name' => 'Leather type', 'value' => 'Lambskin'], ['name' => 'Finish', 'value' => 'Matte'], ['name' => 'Lining', 'value' => 'Satin'],
                    ['name' => 'Gender', 'value' => 'Men, Women, Unisex'], ['name' => 'Season', 'value' => 'Autumn/Winter'],
                    ['name' => 'Leather thickness', 'value' => '0.8 to 1.0 mm'], ['name' => 'Sizes', 'value' => 'XS to XXL'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Black', 'Brown', 'Tan']], ['attribute' => 'Size', 'values' => ['XS', 'S', 'M', 'L', 'XL', 'XXL']]],
                'offerings' => [
                    $this->customManufacturing('4800.00', '5900.00', 50, 25, 35, [[50, 149, '5900.00'], [150, 499, '5300.00'], [500, null, '4800.00']], '9500.00', 'Your label and hardware engraving'),
                    $this->preOrder('4600.00', 100, 40, 55, 30, 60, 'Autumn/Winter collection, ordered by the end of next month. Colours and sizes confirmed at order.'),
                    $this->readyToShip('5400.00', '6200.00', 20, 4, 7, [[20, 99, '6200.00'], [100, null, '5400.00']], 5),
                ],
            ]),
            $this->entry($agra, 'coats-trenches', 'leather-trench-coat.jpg', 'Long coats and jackets in neutral tones hanging on a rail', false, [
                'name' => 'Double-breasted leather trench coat',
                'short_description' => 'Knee-length trench in supple goatskin with storm flap, belt and removable lining.',
                'description' => '<p>A tailored trench with a double-breasted front, storm flap and belt. Fully lined and finished with horn-effect buttons.</p><ul><li>Removable quilted lining</li><li>Sleeve tabs and gun flap</li></ul>',
                'unit' => 'piece', 'hsn_code' => '42031010',
                'packaging_details' => 'Garment bag, 6 per export carton.',
                'certifications' => ['LWG Gold'],
                'tags' => ['trench coat', 'leather coat', 'goatskin'],
                'specifications' => [
                    ['name' => 'Leather type', 'value' => 'Goatskin'], ['name' => 'Finish', 'value' => 'Matte'], ['name' => 'Lining', 'value' => 'Cotton'],
                    ['name' => 'Gender', 'value' => 'Women'], ['name' => 'Season', 'value' => 'Autumn/Winter'], ['name' => 'Length', 'value' => '105 cm (size M)'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Black', 'Brown']]],
                'offerings' => [
                    $this->customManufacturing('6200.00', '7600.00', 30, 30, 40, [[30, 99, '7600.00'], [100, null, '6200.00']], '12000.00', 'Your label inside the collar'),
                    $this->preOrder('6000.00', 60, 45, 60, 35, 65, 'Made to order in your colour. Final measurements confirmed with an approved sample.'),
                ],
            ]),
            $this->entry($tiruppur, 'sweaters-pullovers', 'merino-crew-sweater.jpg', 'Folded fine-gauge knit sweaters in camel and chocolate brown', true, [
                'name' => 'Merino wool crew-neck sweater',
                'short_description' => 'Fine 12GG merino crew-neck with ribbed cuffs and hem, soft and machine washable.',
                'description' => '<p>A year-round layering piece in extra-fine merino. Fully-fashioned knitting gives a clean shoulder and neckline.</p><ul><li>Superwash merino, machine washable at 30 °C</li><li>Own colours dyed to Pantone reference</li></ul>',
                'unit' => 'piece', 'hsn_code' => '61101200',
                'packaging_details' => 'Folded in a polybag, 25 per carton.',
                'certifications' => ['OEKO-TEX Standard 100', 'Responsible Wool Standard'],
                'tags' => ['merino', 'sweater', 'crew neck'],
                'specifications' => [
                    ['name' => 'Yarn', 'value' => 'Merino wool'], ['name' => 'Gauge', 'value' => '12GG'], ['name' => 'Knit style', 'value' => 'Plain knit, Rib knit'],
                    ['name' => 'Gender', 'value' => 'Men, Women, Unisex'], ['name' => 'Season', 'value' => 'All season'], ['name' => 'Weight', 'value' => '320 g (size M)'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Navy', 'Grey', 'Beige', 'Green']], ['attribute' => 'Size', 'values' => ['S', 'M', 'L', 'XL']]],
                'offerings' => [
                    $this->customManufacturing('720.00', '940.00', 200, 30, 40, [[200, 499, '940.00'], [500, 999, '820.00'], [1000, null, '720.00']], '1800.00', 'Your woven or printed neck label'),
                    $this->readyToShip('880.00', '1050.00', 100, 4, 6, [[100, 499, '1050.00'], [500, null, '880.00']], 25),
                ],
            ]),
            $this->entry($tiruppur, 'cardigans', 'cable-knit-cardigan.jpg', 'Close view of a chunky ribbed knit in warm honey on a folded sweater', false, [
                'name' => 'Cable-knit cotton cardigan',
                'short_description' => 'Chunky 5GG cable-knit cardigan in combed cotton with wooden buttons.',
                'description' => '<p>A relaxed, button-through cardigan with a cable front panel and ribbed trims. Made in natural-dyed cotton.</p><ul><li>Wooden or corozo buttons</li><li>Pockets optional</li></ul>',
                'unit' => 'piece', 'hsn_code' => '61101200',
                'packaging_details' => 'Folded in a polybag, 20 per carton.',
                'certifications' => ['OEKO-TEX Standard 100', 'GOTS'],
                'tags' => ['cardigan', 'cable knit', 'cotton'],
                'specifications' => [
                    ['name' => 'Yarn', 'value' => 'Cotton'], ['name' => 'Gauge', 'value' => '5GG'], ['name' => 'Knit style', 'value' => 'Cable knit, Rib knit'],
                    ['name' => 'Gender', 'value' => 'Women'], ['name' => 'Season', 'value' => 'Autumn/Winter'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Beige', 'Navy', 'Red']], ['attribute' => 'Size', 'values' => ['S', 'M', 'L']]],
                'offerings' => [
                    $this->customManufacturing('860.00', '1180.00', 150, 35, 45, [[150, 499, '1180.00'], [500, null, '860.00']], '2200.00', 'Your own buttons and labels'),
                    $this->preOrder('820.00', 300, 45, 55, 30, 60, 'Winter capsule, delivery in 8 weeks from order confirmation.'),
                ],
            ]),
            $this->entry($ludhiana, 'puffer-down-jackets', 'down-puffer-jacket.jpg', 'Navy quilted down puffer jacket with funnel collar', true, [
                'name' => 'Lightweight down puffer jacket',
                'short_description' => '90/10 down puffer with a recycled nylon shell, packable and water-resistant.',
                'description' => '<p>A warm, lightweight puffer with horizontal baffles and a funnel collar. Packs into its own pocket.</p><ul><li>90/10 white duck down, 700 fill power</li><li>DWR water-resistant finish</li></ul>',
                'unit' => 'piece', 'hsn_code' => '62011200',
                'packaging_details' => 'Compressed in a polybag, 12 per carton.',
                'certifications' => ['RDS (Responsible Down Standard)', 'bluesign'],
                'tags' => ['puffer', 'down jacket', 'packable'],
                'specifications' => [
                    ['name' => 'Shell fabric', 'value' => 'Recycled polyester'], ['name' => 'Insulation', 'value' => 'Down'], ['name' => 'Water resistance', 'value' => 'Water-resistant'],
                    ['name' => 'Gender', 'value' => 'Men, Women'], ['name' => 'Season', 'value' => 'Autumn/Winter'], ['name' => 'Fill power', 'value' => '700'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Navy', 'Black', 'Olive']], ['attribute' => 'Size', 'values' => ['S', 'M', 'L', 'XL']]],
                'offerings' => [
                    $this->preOrder('1650.00', 200, 45, 60, 30, 65, 'Autumn/Winter run. Your colours and labels are included from 500 pieces.'),
                    $this->readyToShip('2100.00', '2500.00', 50, 4, 7, [[50, 199, '2500.00'], [200, null, '2100.00']], 10),
                ],
            ]),
            $this->entry($ludhiana, 'parkas-rainwear', 'waterproof-rain-parka.jpg', 'Yellow waterproof hooded rain jacket hanging in the open air', false, [
                'name' => 'Waterproof hooded rain parka',
                'short_description' => 'Taped-seam waterproof parka with adjustable hood, storm flap and patch pockets.',
                'description' => '<p>A hard-wearing rain parka with fully taped seams and a two-way zip. Mesh-lined and breathable.</p><ul><li>10,000 mm waterproof rating</li><li>Adjustable hood and hem drawcords</li></ul>',
                'unit' => 'piece', 'hsn_code' => '62011200',
                'packaging_details' => 'Polybag, 15 per carton.',
                'certifications' => ['OEKO-TEX Standard 100'],
                'tags' => ['parka', 'rain jacket', 'waterproof'],
                'specifications' => [
                    ['name' => 'Shell fabric', 'value' => 'Nylon'], ['name' => 'Insulation', 'value' => 'Unlined'], ['name' => 'Water resistance', 'value' => 'Waterproof'],
                    ['name' => 'Gender', 'value' => 'Men, Women, Unisex'], ['name' => 'Season', 'value' => 'All season'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Yellow', 'Navy', 'Green']], ['attribute' => 'Size', 'values' => ['S', 'M', 'L', 'XL']]],
                'offerings' => [
                    $this->customManufacturing('1250.00', '1600.00', 150, 30, 40, [[150, 499, '1600.00'], [500, null, '1250.00']], '3000.00', 'Your logo patch and woven labels'),
                    $this->readyToShip('1500.00', '1800.00', 50, 4, 7, [[50, 199, '1800.00'], [200, null, '1500.00']], 10),
                ],
            ]),
            $this->entry($jaipur, 'mens-wear', 'linen-camp-shirt.jpg', 'Short-sleeve camp-collar shirt hanging on a hook against a cream wall', false, [
                'name' => 'Linen camp-collar shirt',
                'short_description' => 'Relaxed camp-collar shirt in washed European linen with short sleeves and a straight hem.',
                'description' => '<p>A breathable summer shirt in pre-washed linen, with a soft drape and corozo buttons.</p><ul><li>Garment washed for a lived-in feel</li><li>Own prints and dyes available</li></ul>',
                'unit' => 'piece', 'hsn_code' => '62052000',
                'packaging_details' => 'Folded with collar card, 40 per carton.',
                'certifications' => ['OEKO-TEX Standard 100'],
                'tags' => ['linen shirt', 'camp collar', 'summer'],
                'specifications' => [
                    ['name' => 'Garment type', 'value' => 'Shirts'], ['name' => 'Fabric', 'value' => 'Linen'], ['name' => 'Fit', 'value' => 'Relaxed'],
                    ['name' => 'Occasion', 'value' => 'Casual'], ['name' => 'Season', 'value' => 'Spring/Summer'], ['name' => 'Gender', 'value' => 'Men'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Blue', 'White', 'Beige', 'Green']], ['attribute' => 'Size', 'values' => ['S', 'M', 'L', 'XL', 'XXL']]],
                'offerings' => [
                    $this->customManufacturing('460.00', '620.00', 300, 25, 35, [[300, 999, '620.00'], [1000, null, '460.00']], '900.00', 'Your label and hang tag'),
                    $this->readyToShip('560.00', '690.00', 100, 3, 6, [[100, 499, '690.00'], [500, null, '560.00']], 40),
                ],
            ]),
            $this->entry($jaipur, 'womens-wear', 'block-print-cotton-dress.jpg', 'Dresses and tops hanging on a boutique rail, including a printed dress', true, [
                'name' => 'Hand block-print cotton dress',
                'short_description' => 'A-line cotton dress with hand block printing, adjustable straps and side pockets.',
                'description' => '<p>A summer dress printed by hand with natural-dye blocks in our Jaipur workshop. Each run has small, lovely variations.</p><ul><li>Pockets in the side seams</li><li>Your own block designs can be carved for production orders</li></ul>',
                'unit' => 'piece', 'hsn_code' => '62044200',
                'packaging_details' => 'Folded in a recycled paper bag, 30 per carton.',
                'certifications' => ['OEKO-TEX Standard 100', 'GOTS'],
                'tags' => ['dress', 'block print', 'cotton'],
                'specifications' => [
                    ['name' => 'Garment type', 'value' => 'Dresses'], ['name' => 'Fabric', 'value' => 'Cotton'], ['name' => 'Fit', 'value' => 'Regular'],
                    ['name' => 'Occasion', 'value' => 'Casual'], ['name' => 'Season', 'value' => 'Spring/Summer'], ['name' => 'Gender', 'value' => 'Women'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Red', 'Blue', 'Yellow']], ['attribute' => 'Size', 'values' => ['XS', 'S', 'M', 'L', 'XL']]],
                'offerings' => [
                    $this->customManufacturing('420.00', '560.00', 200, 30, 40, [[200, 499, '560.00'], [500, null, '420.00']], '800.00', 'Your own print design carved into blocks'),
                    $this->preOrder('400.00', 300, 40, 50, 30, 55, 'Spring/Summer print story. Colourways confirmed at order.'),
                    $this->readyToShip('520.00', '640.00', 100, 3, 6, [[100, 499, '640.00'], [500, null, '520.00']], 30),
                ],
            ]),
            $this->entry($loom, 'kids-wear', 'organic-cotton-romper.jpg', 'Cream cotton children\'s top and shorts laid flat on a white linen cloth', false, [
                'name' => 'Organic cotton baby romper',
                'short_description' => 'Soft interlock romper with snap buttons and envelope shoulders, GOTS-certified organic cotton.',
                'description' => '<p>A gentle everyday romper for babies, made from certified organic cotton interlock. Nickel-free snaps and flat seams keep it comfortable.</p>',
                'unit' => 'piece', 'hsn_code' => '61112000',
                'packaging_details' => 'Folded in a compostable bag, 60 per carton.',
                'certifications' => ['GOTS', 'OEKO-TEX Standard 100'],
                'tags' => ['baby romper', 'organic cotton', 'kids'],
                'specifications' => [
                    ['name' => 'Garment type', 'value' => 'Rompers & sets'], ['name' => 'Fabric', 'value' => 'Cotton'], ['name' => 'Fit', 'value' => 'Regular'],
                    ['name' => 'Occasion', 'value' => 'Casual, Loungewear'], ['name' => 'Season', 'value' => 'All season'], ['name' => 'Age range', 'value' => '0 to 24 months'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Yellow', 'White', 'Beige', 'Blue']], ['attribute' => 'Size', 'values' => ['0-3M', '3-6M', '6-12M', '12-24M']]],
                'offerings' => [
                    $this->customManufacturing('270.00', '350.00', 300, 25, 35, [[300, 999, '350.00'], [1000, null, '270.00']], '600.00', 'Your label and printed packaging'),
                    $this->readyToShip('330.00', '420.00', 120, 3, 6, [[120, 599, '420.00'], [600, null, '330.00']], 60),
                ],
            ]),
            $this->entry($kanpur, 'handbags', 'leather-handbag.jpg', 'Close view of tan full-grain leather with a stitched handle', true, [
                'name' => 'Structured leather top-handle handbag',
                'short_description' => 'Full-grain cowhide handbag with a brass clasp, suede-lined interior and zip pocket.',
                'description' => '<p>A structured top-handle bag with a flap and turn-lock. Made from vegetable-tanned cowhide that develops a patina with use.</p><ul><li>Suede-lined interior with zip pocket</li><li>Hardware and lining colours to your specification</li></ul>',
                'unit' => 'piece', 'hsn_code' => '42022100',
                'packaging_details' => 'Dust bag and branded box, 12 per carton.',
                'certifications' => ['LWG Gold'],
                'tags' => ['handbag', 'leather bag', 'top handle'],
                'specifications' => [
                    ['name' => 'Material', 'value' => 'Leather'], ['name' => 'Leather type', 'value' => 'Cowhide'], ['name' => 'Style', 'value' => 'Satchel'],
                    ['name' => 'Hardware', 'value' => 'Gold'], ['name' => 'Size', 'value' => '30 × 22 × 12 cm'], ['name' => 'Gender', 'value' => 'Women'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Tan', 'Black', 'Brown', 'Red']]],
                'offerings' => [
                    $this->customManufacturing('1900.00', '2600.00', 50, 30, 40, [[50, 199, '2600.00'], [200, null, '1900.00']], '4200.00', 'Your logo embossing and hardware engraving'),
                    $this->readyToShip('2300.00', '2900.00', 24, 4, 7, [[24, 99, '2900.00'], [100, null, '2300.00']], 12),
                ],
            ]),
            $this->entry($kanpur, 'backpacks-totes', 'canvas-backpack.jpg', 'Brown roll-top backpack with front pockets resting on dry grass', false, [
                'name' => 'Waxed canvas everyday backpack',
                'short_description' => 'Roll-top-style backpack in waxed cotton canvas with leather trims and a padded laptop sleeve.',
                'description' => '<p>A durable everyday backpack in 14 oz waxed canvas with leather straps and a padded 15-inch laptop sleeve.</p><ul><li>Water-resistant wax finish</li><li>Brass or gunmetal hardware</li></ul>',
                'unit' => 'piece', 'hsn_code' => '42029200',
                'packaging_details' => 'Polybag, 10 per carton.',
                'certifications' => ['OEKO-TEX Standard 100'],
                'tags' => ['backpack', 'canvas', 'waxed canvas'],
                'specifications' => [
                    ['name' => 'Material', 'value' => 'Canvas'], ['name' => 'Style', 'value' => 'Backpack'], ['name' => 'Hardware', 'value' => 'Gunmetal'],
                    ['name' => 'Capacity', 'value' => '22 litres'], ['name' => 'Gender', 'value' => 'Unisex'],
                ],
                'variants' => [['attribute' => 'Colour', 'values' => ['Olive', 'Black', 'Beige']]],
                'offerings' => [
                    $this->customManufacturing('700.00', '940.00', 200, 30, 40, [[200, 499, '940.00'], [500, null, '700.00']], '1500.00', 'Your logo patch or embossing'),
                    $this->preOrder('680.00', 400, 40, 55, 30, 60, 'Next production run. Colours and trims confirmed at order.'),
                    $this->readyToShip('820.00', '990.00', 60, 3, 6, [[60, 299, '990.00'], [300, null, '820.00']], 10),
                ],
            ]),
        ];
    }

    /**
     * One catalog entry, with the stock and capacity rows derived from its offerings.
     *
     * @param  array{name: string, type: BusinessType, since: int, verified: bool, city: string, state: string, pincode: string, about: string}  $vendor
     * @param  array<string, mixed>  $product
     * @return array{vendor: array{name: string, type: BusinessType, since: int, verified: bool, city: string, state: string, pincode: string, about: string}, category: string, photo: string, alt: string, featured: bool, product: array<string, mixed>}
     */
    private function entry(array $vendor, string $category, string $photo, string $alt, bool $featured, array $product): array
    {
        $inventory = [];
        foreach ($product['offerings'] as $offering) {
            $inventory[] = $offering['offering_type'] === OfferingType::ReadyToShip->value
                ? ['offering_type' => $offering['offering_type'], 'quantity' => 900, 'low_stock_threshold' => 100, 'warehouse_label' => 'DEMO-PRIVATE-WAREHOUSE']
                : ['offering_type' => $offering['offering_type'], 'quantity' => 20000];
        }

        return [
            'vendor' => $vendor,
            'category' => $category,
            'photo' => $photo,
            'alt' => $alt,
            'featured' => $featured,
            'product' => [...$product, 'country_of_origin' => 'IN', 'inventory' => $inventory],
        ];
    }

    /**
     * @param  list<array{0: int, 1: int|null, 2: string}>  $tiers
     * @return array<string, mixed>
     */
    private function customManufacturing(string $min, string $max, int $moq, int $leadMin, int $leadMax, array $tiers, string $samplePrice, string $customization): array
    {
        return [
            'offering_type' => OfferingType::WhiteLabeling->value,
            'vendor_price_min' => $min,
            'vendor_price_max' => $max,
            'moq' => $moq,
            'lead_time_min_days' => $leadMin,
            'lead_time_max_days' => $leadMax,
            'sample_available' => true,
            'sample_vendor_price' => $samplePrice,
            'customization_moq' => $moq,
            'price_tiers' => array_map(fn (array $tier): array => ['min_qty' => $tier[0], 'max_qty' => $tier[1], 'vendor_unit_price' => $tier[2]], $tiers),
            'customizations' => [
                ['kind' => 'label', 'description' => $customization, 'vendor_extra_charge' => '12.00'],
                ['kind' => 'colour', 'description' => 'Colour matched to your Pantone reference', 'vendor_extra_charge' => '25.00'],
            ],
        ];
    }

    /**
     * @param  list<array{0: int, 1: int|null, 2: string}>  $tiers
     * @return array<string, mixed>
     */
    private function readyToShip(string $min, string $max, int $moq, int $leadMin, int $leadMax, array $tiers, int $package): array
    {
        return [
            'offering_type' => OfferingType::ReadyToShip->value,
            'vendor_price_min' => $min,
            'vendor_price_max' => $max,
            'moq' => $moq,
            'lead_time_min_days' => $leadMin,
            'lead_time_max_days' => $leadMax,
            'package_quantity' => $package,
            'price_tiers' => array_map(fn (array $tier): array => ['min_qty' => $tier[0], 'max_qty' => $tier[1], 'vendor_unit_price' => $tier[2]], $tiers),
        ];
    }

    /** @return array<string, mixed> */
    private function preOrder(string $min, int $moq, int $leadMin, int $leadMax, int $startInDays, int $deliveryInDays, string $specs): array
    {
        return [
            'offering_type' => OfferingType::PreOrder->value,
            'vendor_price_min' => $min,
            'moq' => $moq,
            'lead_time_min_days' => $leadMin,
            'lead_time_max_days' => $leadMax,
            'available_from' => now()->addDays($startInDays)->toDateString(),
            'estimated_delivery_date' => now()->addDays($deliveryInDays)->toDateString(),
            'production_specs' => $specs,
        ];
    }
}
