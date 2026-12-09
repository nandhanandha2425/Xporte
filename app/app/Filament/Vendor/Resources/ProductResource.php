<?php

namespace App\Filament\Vendor\Resources;

use App\Domain\Products\ProductDuplicator;
use App\Domain\Products\RevisionService;
use App\Enums\ProductStatus;
use App\Enums\RevisionState;
use App\Filament\Vendor\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Vendor\Resources\ProductResource\Pages\EditProduct;
use App\Filament\Vendor\Resources\ProductResource\Pages\ListProducts;
use App\Models\Product;
use App\Models\ProductRevision;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Supplier My Products resource (/vendor/products, docs/plan.md §8.2, §9.2):
 * manages product drafts, revision submissions, withdrawals, publishing, duplication, and private preview.
 */
class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'products';

    protected static ?string $navigationLabel = 'My products';

    protected static ?int $navigationSort = 1;

    /** @return Builder<Product> */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $vendorId = $user instanceof User ? $user->vendor_id : null;

        return Product::query()
            ->with(['workingRevision', 'liveRevision', 'vendor'])
            ->where('vendor_id', $vendorId ?? -1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('Product')
                    ->state(fn (Product $record): string => ($record->workingRevision ?? $record->liveRevision)->name ?? 'Untitled')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $term = '%'.strtolower($search).'%';

                        return $query->whereHas('revisions', fn (Builder $sub) => $sub->whereRaw('LOWER(name) LIKE ?', [$term]));
                    }),
                TextColumn::make('display_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Product $record): string => $record->displayStatus()),
                TextColumn::make('update_badge')
                    ->label('Revision status')
                    ->badge()
                    ->state(fn (Product $record): ?string => $record->updateBadge())
                    ->placeholder('—'),
                IconColumn::make('is_featured')
                    ->label('Featured')
                    ->boolean(),
                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->dateTime()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Edit')
                    ->authorize('update'),
                Action::make('preview')
                    ->label('Preview')
                    ->authorize('preview')
                    ->visible(fn (Product $record): bool => self::previewRevision($record) !== null)
                    ->url(fn (Product $record): string => route('products.preview', self::previewRevision($record)))
                    ->openUrlInNewTab(),
                Action::make('submit')
                    ->label('Submit for review')
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->visible(fn (Product $record): bool => in_array(
                        $record->workingRevision?->state,
                        [RevisionState::Draft, RevisionState::Rejected],
                        true,
                    ))
                    ->action(function (Product $record, RevisionService $revisions): void {
                        $working = $record->workingRevision;
                        abort_unless($working instanceof ProductRevision, 404);
                        $revisions->submit(self::actor(), $working);
                        Notification::make()->success()->title('Submitted for approval')->send();
                    }),
                Action::make('withdraw')
                    ->label('Withdraw')
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->visible(fn (Product $record): bool => $record->workingRevision?->state === RevisionState::PendingApproval)
                    ->action(function (Product $record, RevisionService $revisions): void {
                        $working = $record->workingRevision;
                        abort_unless($working instanceof ProductRevision, 404);
                        $revisions->withdraw(self::actor(), $working);
                        Notification::make()->success()->title('Submission withdrawn')->send();
                    }),
                Action::make('publish')
                    ->label('Publish')
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->visible(fn (Product $record): bool => $record->live_revision_id !== null && in_array($record->status, [ProductStatus::Draft, ProductStatus::Inactive], true))
                    ->action(function (Product $record, RevisionService $revisions): void {
                        $revisions->setPublished(self::actor(), $record, true);
                        Notification::make()->success()->title('Product published')->send();
                    }),
                Action::make('unpublish')
                    ->label('Unpublish')
                    ->authorize('update')
                    ->requiresConfirmation()
                    ->visible(fn (Product $record): bool => $record->status === ProductStatus::Published)
                    ->action(function (Product $record, RevisionService $revisions): void {
                        $revisions->setPublished(self::actor(), $record, false, 'Unpublished by supplier');
                        Notification::make()->success()->title('Product unpublished')->send();
                    }),
                Action::make('duplicate')
                    ->label('Duplicate')
                    ->authorize('duplicate')
                    ->requiresConfirmation()
                    ->action(function (Product $record, ProductDuplicator $duplicator): void {
                        $copy = $duplicator->duplicate(self::actor(), $record);
                        Notification::make()->success()->title('Duplicated into a new draft')->send();
                        redirect(static::getUrl('edit', ['record' => $copy]));
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }

    private static function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    private static function previewRevision(Product $product): ?ProductRevision
    {
        return $product->workingRevision ?? $product->liveRevision;
    }
}
