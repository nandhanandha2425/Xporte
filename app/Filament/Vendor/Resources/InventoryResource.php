<?php

namespace App\Filament\Vendor\Resources;

use App\Domain\Products\InventoryService;
use App\Enums\OfferingType;
use App\Filament\Vendor\Resources\InventoryResource\Pages\ListInventory;
use App\Models\Product;
use App\Models\ProductInventory;
use App\Models\ProductOffering;
use App\Models\ProductOfferingControl;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Supplier Inventory resource (/vendor/inventory, docs/plan.md §8.2, §9.2, PR-03):
 * lets approved vendors update live stock/capacity and pause/resume offerings without triggering revision review.
 */
class InventoryResource extends Resource
{
    protected static ?string $model = ProductOffering::class;

    protected static ?string $slug = 'inventory';

    protected static ?string $navigationLabel = 'Inventory';

    protected static ?string $modelLabel = 'Inventory item';

    protected static ?int $navigationSort = 2;

    /** @return Builder<ProductOffering> */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $vendorId = $user instanceof User ? $user->vendor_id : null;

        return ProductOffering::query()
            ->with(['revision.product'])
            ->where('vendor_id', $vendorId ?? -1)
            ->whereHas('revision.product', fn (Builder $query) => $query->whereRaw('product_revisions.id = COALESCE(products.live_revision_id, products.working_revision_id)'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('revision.name')
                    ->label('Product')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('offering_type')
                    ->label('Offering')
                    ->badge(),
                TextColumn::make('live_quantity')
                    ->label('Stock / Capacity')
                    ->state(fn (ProductOffering $record): string => ($row = self::inventoryRow($record)) !== null
                        ? number_format($row->quantity)
                        : 'Not set'),
                TextColumn::make('warehouse')
                    ->label('Warehouse (P)')
                    ->state(fn (ProductOffering $record): ?string => self::inventoryRow($record)?->warehouse_label)
                    ->placeholder('—'),
                TextColumn::make('offering_state')
                    ->label('Availability')
                    ->badge()
                    ->state(fn (ProductOffering $record): string => self::isPaused($record) ? 'Paused' : 'Active'),
            ])
            ->recordActions([
                Action::make('updateInventory')
                    ->label('Update stock / capacity')
                    ->authorize(fn (ProductOffering $record): bool => self::canUpdate($record))
                    ->fillForm(function (ProductOffering $record): array {
                        $row = self::inventoryRow($record);

                        return [
                            'quantity' => $row->quantity ?? 0,
                            'low_stock_threshold' => $row?->low_stock_threshold,
                            'warehouse_label' => $row?->warehouse_label,
                            'available_from' => $row?->available_from?->toDateString(),
                        ];
                    })
                    ->schema(fn (ProductOffering $record): array => array_values(array_filter([
                        TextInput::make('quantity')
                            ->label(match ($record->offering_type) {
                                OfferingType::ReadyToShip => 'Available stock quantity',
                                OfferingType::PreOrder => 'Remaining pre-order capacity',
                                OfferingType::WhiteLabeling => 'Monthly production capacity',
                            })
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required(),
                        $record->offering_type === OfferingType::ReadyToShip
                            ? TextInput::make('low_stock_threshold')->label('Low-stock threshold')->numeric()->integer()->minValue(0)
                            : null,
                        TextInput::make('warehouse_label')->label('Warehouse / facility label (private)')->maxLength(80),
                        $record->offering_type === OfferingType::PreOrder
                            ? DatePicker::make('available_from')->label('Available from')
                            : null,
                    ])))
                    ->action(function (ProductOffering $record, array $data, InventoryService $inventory): void {
                        $user = auth()->user();
                        $product = $record->revision?->product;
                        abort_unless($user instanceof User && $product instanceof Product, 403);

                        $inventory->updateInventory($user, $product, $record->offering_type, [
                            'quantity' => (int) $data['quantity'],
                            'low_stock_threshold' => isset($data['low_stock_threshold']) ? (int) $data['low_stock_threshold'] : null,
                            'warehouse_label' => $data['warehouse_label'] ?? null,
                            'available_from' => $data['available_from'] ?? null,
                        ]);
                        Notification::make()->success()->title('Inventory updated immediately')->send();
                    }),
                Action::make('togglePause')
                    ->label(fn (ProductOffering $record): string => self::isPaused($record) ? 'Resume offering' : 'Pause offering')
                    ->authorize(fn (ProductOffering $record): bool => self::canUpdate($record))
                    ->schema(fn (ProductOffering $record): array => self::isPaused($record)
                        ? []
                        : [Textarea::make('reason')->label('Reason (optional)')->maxLength(500)])
                    ->action(function (ProductOffering $record, array $data, InventoryService $inventory): void {
                        $user = auth()->user();
                        $product = $record->revision?->product;
                        abort_unless($user instanceof User && $product instanceof Product, 403);

                        $nextPaused = ! self::isPaused($record);
                        $inventory->setOfferingPaused($user, $product, $record->offering_type, $nextPaused, $data['reason'] ?? null);
                        Notification::make()
                            ->success()
                            ->title($nextPaused ? 'Offering paused' : 'Offering resumed')
                            ->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListInventory::route('/')];
    }

    private static function canUpdate(ProductOffering $offering): bool
    {
        $user = auth()->user();
        $product = $offering->revision?->product;

        return $user instanceof User && $product instanceof Product && $user->can('update', $product);
    }

    private static function inventoryRow(ProductOffering $offering): ?ProductInventory
    {
        $productId = $offering->revision?->product_id;
        if ($productId === null) {
            return null;
        }

        return ProductInventory::query()
            ->where('product_id', $productId)
            ->where('offering_type', $offering->offering_type)
            ->where('kind', InventoryService::kindForOffering($offering->offering_type))
            ->whereNull('variant_label')
            ->first();
    }

    private static function isPaused(ProductOffering $offering): bool
    {
        $productId = $offering->revision?->product_id;
        if ($productId === null) {
            return false;
        }

        return ProductOfferingControl::query()
            ->where('product_id', $productId)
            ->where('offering_type', $offering->offering_type)
            ->value('is_paused') === true;
    }
}
