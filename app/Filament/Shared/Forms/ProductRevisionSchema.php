<?php

namespace App\Filament\Shared\Forms;

use App\Domain\Catalog\FilterAttributes;
use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Products\RevisionService;
use App\Enums\ChargeBasis;
use App\Enums\CustomizationKind;
use App\Enums\OfferingType;
use App\Enums\VendorStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductRevision;
use App\Models\ProductRevisionMedia;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\NoContactInfo;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Http\UploadedFile;

/**
 * Shared 6-step product creation wizard, revision edit schema, and state/service mapper
 * (docs/plan.md §8.2, §9.1, §9.2). Used by both Vendor and Admin product flows without duplicating fields.
 */
final class ProductRevisionSchema
{
    /** @return list<Step> */
    public static function steps(bool $withVendorSelect = false): array
    {
        return [
            Step::make('Offering types')
                ->schema(array_values(array_filter([
                    $withVendorSelect
                        ? Select::make('vendor_id')
                            ->label('Supplier')
                            ->searchable()
                            ->options(fn (): array => Vendor::query()
                                ->where('status', VendorStatus::Approved)
                                ->orderBy('company_name')
                                ->pluck('company_name', 'id')
                                ->all())
                            ->required()
                        : null,
                    self::offeringTypesComponent(),
                ]))),
            Step::make('Basics')->schema(self::basicsComponents()),
            Step::make('Media')->schema(self::mediaComponents(includeExisting: false)),
            Step::make('Details')->schema(self::detailsComponents()),
            Step::make('Terms')->schema([self::termsTabs(includeInitialInventory: true)]),
            Step::make('Review')
                ->schema([
                    Section::make('Product summary')->schema([
                        Grid::make(2)->schema([
                            Placeholder::make('summary_name')->label('Product name')
                                ->content(fn (Get $get): string => (string) ($get('name') ?: '—')),
                            Placeholder::make('summary_offerings')->label('Offering types')
                                ->content(function (Get $get): string {
                                    $selected = (array) $get('selected_offerings');
                                    $labels = array_map(
                                        fn (string $v): string => OfferingType::tryFrom($v)?->getLabel() ?? $v,
                                        $selected,
                                    );

                                    return $labels === [] ? 'None selected' : implode(', ', $labels);
                                }),
                            Placeholder::make('summary_unit')->label('Unit & origin')
                                ->content(fn (Get $get): string => trim((string) $get('unit').' · '.(string) $get('country_of_origin')) ?: '—'),
                        ]),
                    ]),
                    Checkbox::make('submit_now')
                        ->label('Submit immediately for marketplace approval')
                        ->default(true),
                ]),
        ];
    }

    /** @return list<Component> */
    public static function editComponents(): array
    {
        return [
            Section::make('Offering types')->schema([self::offeringTypesComponent()]),
            Section::make('Basics')->schema(self::basicsComponents()),
            Section::make('Media')->schema(self::mediaComponents(includeExisting: true)),
            Section::make('Details')->schema(self::detailsComponents()),
            Section::make('Offering terms & pricing')->schema([self::termsTabs(includeInitialInventory: false)]),
        ];
    }

    /** @return array<string, mixed> */
    public static function fromRevision(ProductRevision $revision): array
    {
        $revision->loadMissing([
            'specifications',
            'variants',
            'mediaLinks.media',
            'offerings.priceTiers',
            'offerings.customizations',
        ]);

        $selectedOfferings = [];
        $offeringBlocks = [];

        foreach ($revision->offerings as $offering) {
            $type = $offering->offering_type->value;
            $selectedOfferings[] = $type;
            $offeringBlocks['offering_'.$type] = [
                'moq' => $offering->moq,
                'vendor_price_min' => $offering->vendor_price_min,
                'vendor_price_max' => $offering->vendor_price_max,
                'lead_time_min_days' => $offering->lead_time_min_days,
                'lead_time_max_days' => $offering->lead_time_max_days,
                'package_quantity' => $offering->package_quantity,
                'available_from' => $offering->available_from?->toDateString(),
                'estimated_delivery_date' => $offering->estimated_delivery_date?->toDateString(),
                'production_specs' => $offering->production_specs,
                'sample_available' => $offering->sample_available,
                'sample_vendor_price' => $offering->sample_vendor_price,
                'customization_moq' => $offering->customization_moq,
                'notes' => $offering->notes,
                'price_tiers' => $offering->priceTiers->sortBy('min_qty')->map(fn ($tier): array => [
                    'min_qty' => $tier->min_qty,
                    'max_qty' => $tier->max_qty,
                    'vendor_unit_price' => $tier->vendor_unit_price,
                ])->values()->all(),
                'customizations' => $offering->customizations->sortBy(['sort_order', 'id'])->map(fn ($custom): array => [
                    'kind' => $custom->kind->value,
                    'description' => $custom->description,
                    'vendor_extra_charge' => $custom->vendor_extra_charge,
                    'charge_basis' => $custom->charge_basis->value,
                    'min_qty' => $custom->min_qty,
                ])->values()->all(),
            ];
        }

        $existingLinks = $revision->mediaLinks
            ->filter(fn (ProductRevisionMedia $link): bool => $link->media !== null && $link->media->getCustomProperty('retired', false) !== true)
            ->sortBy(['collection', 'sort_order', 'id'])
            ->map(fn (ProductRevisionMedia $link): array => [
                'media_id' => $link->media_id,
                'file_label' => ($link->media->file_name ?? 'File #'.$link->media_id).' ('.$link->collection.' · '.($link->media?->moderation_status->getLabel() ?? 'pending').')',
                'collection' => $link->collection,
                'is_primary' => $link->is_primary,
                'alt_text' => $link->alt_text,
            ])
            ->values()
            ->all();

        return [
            'selected_offerings' => $selectedOfferings,
            'name' => $revision->name,
            'category_id' => $revision->category_id,
            'subcategory_id' => $revision->subcategory_id,
            'unit' => $revision->unit,
            'country_of_origin' => $revision->country_of_origin,
            'hsn_code' => $revision->hsn_code,
            'short_description' => $revision->short_description,
            'description' => $revision->description,
            'packaging_details' => $revision->packaging_details,
            'certifications' => array_values((array) $revision->certifications),
            'tags' => array_values((array) $revision->tags),
            'youtube_video_id' => $revision->youtube_video_id ? 'https://www.youtube.com/watch?v='.$revision->youtube_video_id : null,
            'specifications' => $revision->specifications->sortBy(['sort_order', 'id'])->map(fn ($spec): array => [
                'group' => $spec->group,
                'name' => $spec->name,
                'value' => $spec->value,
            ])->values()->all(),
            'variants' => $revision->variants->sortBy(['sort_order', 'id'])->map(fn ($variant): array => [
                'attribute' => $variant->attribute,
                'values' => array_values((array) $variant->values),
            ])->values()->all(),
            'existing_media_links' => $existingLinks,
            'new_images' => [],
            'new_documents' => [],
            ...$offeringBlocks,
        ];
    }

    /**
     * Converts Filament form state into RevisionService::createProduct()/saveDraft() payload.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function toServicePayload(array $data): array
    {
        $selectedOfferings = array_values(array_map('strval', (array) ($data['selected_offerings'] ?? [])));
        $offerings = [];
        $inventory = [];

        foreach ($selectedOfferings as $typeValue) {
            $type = OfferingType::tryFrom($typeValue);
            if (! $type instanceof OfferingType) {
                continue;
            }
            $block = (array) ($data['offering_'.$typeValue] ?? []);
            $offerings[] = [
                'offering_type' => $typeValue,
                'vendor_price_min' => $block['vendor_price_min'] ?? null,
                'vendor_price_max' => $block['vendor_price_max'] ?? null,
                'moq' => max(1, (int) ($block['moq'] ?? 1)),
                'lead_time_min_days' => $block['lead_time_min_days'] ?? null,
                'lead_time_max_days' => $block['lead_time_max_days'] ?? null,
                'package_quantity' => $block['package_quantity'] ?? null,
                'available_from' => $block['available_from'] ?? null,
                'estimated_delivery_date' => $block['estimated_delivery_date'] ?? null,
                'production_specs' => $block['production_specs'] ?? null,
                'sample_available' => (bool) ($block['sample_available'] ?? false),
                'sample_vendor_price' => $block['sample_vendor_price'] ?? null,
                'customization_moq' => $block['customization_moq'] ?? null,
                'notes' => $block['notes'] ?? null,
                'price_tiers' => array_values((array) ($block['price_tiers'] ?? [])),
                'customizations' => array_values((array) ($block['customizations'] ?? [])),
            ];

            if (array_key_exists('initial_quantity', $block) && $block['initial_quantity'] !== null && $block['initial_quantity'] !== '') {
                $inventory[] = [
                    'offering_type' => $typeValue,
                    'quantity' => (int) $block['initial_quantity'],
                    'low_stock_threshold' => $block['initial_low_stock_threshold'] ?? null,
                    'warehouse_label' => $block['initial_warehouse_label'] ?? null,
                    'available_from' => $block['available_from'] ?? null,
                ];
            }
        }

        return [
            'name' => trim((string) ($data['name'] ?? '')),
            'category_id' => filled($data['category_id'] ?? null) ? (int) $data['category_id'] : null,
            'subcategory_id' => filled($data['subcategory_id'] ?? null) ? (int) $data['subcategory_id'] : null,
            'short_description' => $data['short_description'] ?? null,
            'description' => $data['description'] ?? null,
            'unit' => trim((string) ($data['unit'] ?? 'piece')) ?: 'piece',
            'country_of_origin' => strtoupper(trim((string) ($data['country_of_origin'] ?? 'IN'))) ?: 'IN',
            'hsn_code' => $data['hsn_code'] ?? null,
            'packaging_details' => $data['packaging_details'] ?? null,
            'certifications' => array_values((array) ($data['certifications'] ?? [])),
            'tags' => array_values((array) ($data['tags'] ?? [])),
            'youtube_video_id' => $data['youtube_video_id'] ?? null,
            'specifications' => array_values((array) ($data['specifications'] ?? [])),
            'variants' => array_values((array) ($data['variants'] ?? [])),
            'offerings' => $offerings,
            'inventory' => $inventory,
        ];
    }

    /**
     * Stores newly uploaded files through QuarantineUploads and returns the complete media_links array.
     *
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function collectMediaLinks(Product $product, array $data, QuarantineUploads $uploads): array
    {
        $links = [];
        $sortOrder = 0;

        foreach ((array) ($data['existing_media_links'] ?? []) as $existing) {
            if (! is_array($existing) || empty($existing['media_id'])) {
                continue;
            }
            $links[] = [
                'media_id' => (int) $existing['media_id'],
                'collection' => (string) ($existing['collection'] ?? 'images'),
                'sort_order' => $sortOrder++,
                'is_primary' => (bool) ($existing['is_primary'] ?? false),
                'alt_text' => $existing['alt_text'] ?? null,
            ];
        }

        $hasPrimaryImage = collect($links)->contains(fn (array $link): bool => $link['collection'] === 'images' && $link['is_primary']);

        foreach ((array) ($data['new_images'] ?? []) as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $media = $uploads->store($product, $file, 'images');
            $links[] = [
                'media_id' => $media->id,
                'collection' => 'images',
                'sort_order' => $sortOrder++,
                'is_primary' => ! $hasPrimaryImage,
                'alt_text' => null,
            ];
            $hasPrimaryImage = true;
        }

        foreach ((array) ($data['new_documents'] ?? []) as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $media = $uploads->store($product, $file, 'documents');
            $links[] = [
                'media_id' => $media->id,
                'collection' => 'documents',
                'sort_order' => $sortOrder++,
                'is_primary' => false,
                'alt_text' => null,
            ];
        }

        return $links;
    }

    /** @param array<string, mixed> $data */
    public static function createProductFromForm(
        User $actor,
        Vendor $vendor,
        array $data,
        RevisionService $revisions,
        QuarantineUploads $uploads,
    ): Product {
        $product = $revisions->createProduct($actor, $vendor, self::toServicePayload($data));
        $working = $product->workingRevision;

        if ($working instanceof ProductRevision) {
            $links = self::collectMediaLinks($product, $data, $uploads);
            if ($links !== []) {
                $working = $revisions->saveDraft($actor, $working, ['media_links' => $links]);
            }
            if ((bool) ($data['submit_now'] ?? false)) {
                $revisions->submit($actor, $working->refresh());
            }
        }

        return $product->refresh()->load(['workingRevision', 'liveRevision']);
    }

    /** @param array<string, mixed> $data */
    public static function saveRevisionFromForm(
        User $actor,
        Product $product,
        ProductRevision $working,
        array $data,
        RevisionService $revisions,
        QuarantineUploads $uploads,
    ): Product {
        $payload = self::toServicePayload($data);
        $payload['media_links'] = self::collectMediaLinks($product, $data, $uploads);
        $revisions->saveDraft($actor, $working, $payload);

        return $product->refresh()->load(['workingRevision', 'liveRevision']);
    }

    /** @return list<array<string, string|int|null>> */
    public static function inventorySnapshotFor(Product $product): array
    {
        return array_values(ProductInventory::query()
            ->where('product_id', $product->id)
            ->orderBy('offering_type')
            ->get()
            ->map(fn (ProductInventory $row): array => [
                'offering_type' => $row->offering_type->getLabel(),
                'quantity' => $row->quantity,
                'warehouse_label' => $row->warehouse_label,
            ])
            ->all());
    }

    private static function offeringTypesComponent(): CheckboxList
    {
        return CheckboxList::make('selected_offerings')
            ->label('How do you supply this product?')
            ->options([
                OfferingType::ReadyToShip->value => OfferingType::ReadyToShip->getLabel(),
                OfferingType::PreOrder->value => OfferingType::PreOrder->getLabel(),
                OfferingType::WhiteLabeling->value => OfferingType::WhiteLabeling->getLabel(),
            ])
            ->descriptions([
                OfferingType::ReadyToShip->value => 'In-stock goods shipped promptly from available inventory.',
                OfferingType::PreOrder->value => 'Scheduled upcoming production batches with allocation windows.',
                OfferingType::WhiteLabeling->value => 'Custom OEM / private-label manufacturing to buyer specs.',
            ])
            ->required()
            ->minItems(1)
            ->columns(['sm' => 3])
            ->live();
    }

    /** @return list<Component> */
    private static function basicsComponents(): array
    {
        return [
            TextInput::make('name')->label('Product name')->required()->maxLength(200)->rule(new NoContactInfo),
            Grid::make(2)->schema([
                Select::make('category_id')
                    ->label('Category')
                    ->searchable()
                    ->options(fn (): array => Category::query()
                        ->whereNull('parent_id')
                        ->where('is_active', true)
                        ->orderBy('sort_order')
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->live()
                    ->afterStateUpdated(fn (callable $set) => $set('subcategory_id', null))
                    ->required(),
                Select::make('subcategory_id')
                    ->label('Subcategory')
                    ->searchable()
                    ->options(fn (Get $get): array => $get('category_id')
                        ? Category::query()
                            ->where('parent_id', (int) $get('category_id'))
                            ->where('is_active', true)
                            ->orderBy('sort_order')
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()
                        : []),
            ]),
            TextInput::make('unit')->label('Unit (e.g. piece, kg, box)')->default('piece')->required()->maxLength(32),
            Textarea::make('short_description')->label('Short description')->rows(2)->maxLength(300)->rule(new NoContactInfo),
            RichEditor::make('description')
                ->label('Detailed description')
                ->toolbarButtons(['bold', 'italic', 'bulletList', 'orderedList', 'h2', 'h3'])
                ->rule(new NoContactInfo)
                ->columnSpanFull(),
        ];
    }

    /** @return list<Component> */
    private static function mediaComponents(bool $includeExisting): array
    {
        $components = [];
        if ($includeExisting) {
            $components[] = Repeater::make('existing_media_links')
                ->label('Attached files & images')
                ->addable(false)
                ->schema([
                    Hidden::make('media_id'),
                    Hidden::make('collection'),
                    Placeholder::make('file_label_view')
                        ->label('File')
                        ->content(fn (Get $get): string => (string) ($get('file_label') ?: 'Attachment')),
                    Toggle::make('is_primary')
                        ->label('Primary image')
                        ->visible(fn (Get $get): bool => $get('collection') === 'images'),
                    TextInput::make('alt_text')->label('Alt text')->maxLength(200),
                ])
                ->columns(3);
        }

        $components[] = FileUpload::make('new_images')
            ->label('Upload product images')
            ->image()
            ->multiple()
            ->storeFiles(false)
            ->maxFiles(10)
            ->maxSize(5120);

        $components[] = FileUpload::make('new_documents')
            ->label('Upload datasheets / brochures / certificates (PDF or Office)')
            ->multiple()
            ->storeFiles(false)
            ->maxFiles(5)
            ->maxSize(10240);

        $components[] = TextInput::make('youtube_video_id')
            ->label('YouTube product video URL (optional)')
            ->maxLength(500);

        return $components;
    }

    /** @return list<Component> */
    private static function detailsComponents(): array
    {
        return [
            Grid::make(2)->schema([
                TextInput::make('country_of_origin')
                    ->label('Country of origin (2-letter code)')
                    ->default('IN')
                    ->required()
                    ->minLength(2)
                    ->maxLength(2),
                TextInput::make('hsn_code')->label('HSN / SAC code')->maxLength(16),
            ]),
            Textarea::make('packaging_details')->rows(2)->maxLength(1000)->rule(new NoContactInfo),
            Grid::make(2)->schema([
                TagsInput::make('certifications')->label('Certifications (e.g. ISO 9001, CE)'),
                TagsInput::make('tags')->label('Search tags'),
            ]),
            Repeater::make('specifications')
                ->schema([
                    TextInput::make('group')->placeholder('Optional group')->maxLength(60),
                    TextInput::make('name')->label('Specification')->required()->maxLength(80)->rule(new NoContactInfo)
                        ->datalist(fn (): array => FilterAttributes::knownLabels()),
                    TextInput::make('value')->required()->maxLength(200)->rule(new NoContactInfo),
                ])
                ->helperText('Buyers can filter by specifications such as Material, Fit or Season. Use those names and separate several values with commas, e.g. Material: Cotton, Linen.')
                ->columns(3)
                ->defaultItems(0),
            Repeater::make('variants')
                ->label('Variant options (optional)')
                ->schema([
                    TextInput::make('attribute')->label('Attribute (e.g. Size, Colour)')->required()->maxLength(60)->rule(new NoContactInfo),
                    TagsInput::make('values')->label('Values')->required(),
                ])
                ->columns(2)
                ->defaultItems(0),
        ];
    }

    private static function termsTabs(bool $includeInitialInventory): Tabs
    {
        $tabs = array_map(function (OfferingType $type) use ($includeInitialInventory): Tab {
            $value = $type->value;

            $fields = [
                Grid::make(3)->schema([
                    TextInput::make('moq')->label('MOQ')->numeric()->integer()->minValue(1)->default(10)->required(),
                    TextInput::make('vendor_price_min')->label('Your price min (INR)')->numeric()->minValue(0)->prefix('₹'),
                    TextInput::make('vendor_price_max')->label('Your price max (INR)')->numeric()->minValue(0)->prefix('₹'),
                ]),
                Grid::make(2)->schema([
                    TextInput::make('lead_time_min_days')->label('Lead time min (days)')->numeric()->integer()->minValue(0),
                    TextInput::make('lead_time_max_days')->label('Lead time max (days)')->numeric()->integer()->minValue(0),
                ]),
            ];

            if ($type === OfferingType::ReadyToShip) {
                $fields[] = TextInput::make('package_quantity')->label('Units per carton / package')->numeric()->integer()->minValue(1);
                if ($includeInitialInventory) {
                    $fields[] = Grid::make(3)->schema([
                        TextInput::make('initial_quantity')->label('Initial stock quantity')->numeric()->integer()->minValue(0)->default(0),
                        TextInput::make('initial_low_stock_threshold')->label('Low-stock threshold')->numeric()->integer()->minValue(0),
                        TextInput::make('initial_warehouse_label')->label('Warehouse label (private)')->maxLength(80),
                    ]);
                }
            } elseif ($type === OfferingType::PreOrder) {
                $fields[] = Grid::make(2)->schema([
                    DatePicker::make('available_from')->label('Available from'),
                    DatePicker::make('estimated_delivery_date')->label('Estimated delivery date'),
                ]);
                $fields[] = Textarea::make('production_specs')->label('Batch / production schedule notes')->rows(2)->rule(new NoContactInfo);
                if ($includeInitialInventory) {
                    $fields[] = TextInput::make('initial_quantity')->label('Initial batch capacity')->numeric()->integer()->minValue(0);
                }
            } elseif ($type === OfferingType::WhiteLabeling) {
                $fields[] = Grid::make(3)->schema([
                    Toggle::make('sample_available')->label('Sample available')->live(),
                    TextInput::make('sample_vendor_price')->label('Sample price (INR)')->numeric()->minValue(0)->prefix('₹')
                        ->visible(fn (Get $get): bool => (bool) $get('sample_available')),
                    TextInput::make('customization_moq')->label('Customization MOQ')->numeric()->integer()->minValue(1),
                ]);
                $fields[] = Repeater::make('customizations')
                    ->schema([
                        Select::make('kind')->options(CustomizationKind::class)->default(CustomizationKind::Logo->value)->required(),
                        TextInput::make('description')->required()->maxLength(200)->rule(new NoContactInfo),
                        TextInput::make('vendor_extra_charge')->label('Extra charge (INR)')->numeric()->minValue(0)->prefix('₹'),
                        Select::make('charge_basis')->options(ChargeBasis::class)->default(ChargeBasis::PerUnit->value)->required(),
                        TextInput::make('min_qty')->label('Min. qty')->numeric()->integer()->minValue(1),
                    ])
                    ->columns(2)
                    ->defaultItems(0);
                if ($includeInitialInventory) {
                    $fields[] = TextInput::make('initial_quantity')->label('Monthly production capacity')->numeric()->integer()->minValue(0);
                }
            }

            $fields[] = Repeater::make('price_tiers')
                ->label('Volume price tiers (your prices, INR)')
                ->schema([
                    TextInput::make('min_qty')->label('Min qty')->numeric()->integer()->minValue(1)->required(),
                    TextInput::make('max_qty')->label('Max qty')->numeric()->integer()->minValue(1),
                    TextInput::make('vendor_unit_price')->label('Unit price (INR)')->numeric()->minValue(0)->prefix('₹')->required(),
                ])
                ->columns(3)
                ->defaultItems(0);

            $fields[] = Textarea::make('notes')->label('Internal / offering notes')->rows(2)->maxLength(1000)->rule(new NoContactInfo);

            return Tab::make($type->getLabel())
                ->statePath('offering_'.$value)
                ->visible(fn (Get $get): bool => in_array($value, (array) $get('selected_offerings'), true))
                ->schema($fields);
        }, OfferingType::cases());

        return Tabs::make('Offering terms')->tabs($tabs)->contained(false);
    }
}
