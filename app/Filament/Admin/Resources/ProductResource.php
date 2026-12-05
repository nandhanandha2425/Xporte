<?php

namespace App\Filament\Admin\Resources;

use App\Domain\Products\ProductDuplicator;
use App\Domain\Products\RevisionService;
use App\Enums\ProductStatus;
use App\Enums\RevisionState;
use App\Filament\Admin\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Admin\Resources\ProductResource\Pages\ListProducts;
use App\Filament\Admin\Resources\ProductResource\Pages\ReviewProduct;
use App\Models\Product;
use App\Models\ProductRevision;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Admin Product catalog & moderation review resource (/admin/products, docs/plan.md §8.2, §9.1).
 */
class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'products';

    protected static ?int $navigationSort = 2;

    /** @return Builder<Product> */
    public static function getEloquentQuery(): Builder
    {
        return Product::query()
            ->with(['vendor', 'liveRevision', 'workingRevision']);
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
                TextColumn::make('vendor.company_name')
                    ->label('Supplier')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('display_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Product $record): string => $record->displayStatus()),
                TextColumn::make('update_badge')
                    ->label('Update')
                    ->badge()
                    ->state(fn (Product $record): ?string => $record->updateBadge())
                    ->placeholder('—'),
                TextColumn::make('moderation')
                    ->label('Moderation')
                    ->badge()
                    ->state(fn (Product $record): string => ($record->workingRevision ?? $record->liveRevision)?->moderation_status->getLabel() ?? 'Pending'),
                IconColumn::make('is_featured')->label('Featured')->boolean(),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(ProductStatus::class),
                SelectFilter::make('vendor_id')->label('Supplier')->relationship('vendor', 'company_name')->searchable(),
                Filter::make('pending_approval')
                    ->label('Pending approval')
                    ->query(fn (Builder $query): Builder => $query->whereHas(
                        'workingRevision',
                        fn (Builder $rev) => $rev->where('state', RevisionState::PendingApproval),
                    )),
            ])
            ->recordActions(self::lifecycleActions());
    }

    /** @return list<Action> */
    public static function lifecycleActions(?Closure $recordResolver = null, bool $includeReviewLink = true): array
    {
        $actions = [];
        if ($includeReviewLink) {
            $actions[] = Action::make('review')
                ->label('Review')
                ->authorize('view')
                ->url(fn (Product $record): string => static::getUrl('view', ['record' => $record]));
        }

        array_push(
            $actions,
            Action::make('preview')
                ->label('Preview')
                ->authorize('preview')
                ->visible(fn (Product $record): bool => ($record->workingRevision ?? $record->liveRevision) !== null)
                ->url(fn (Product $record): string => route('products.preview', $record->workingRevision ?? $record->liveRevision))
                ->openUrlInNewTab(),
            Action::make('approveAndPublish')
                ->label('Approve & publish')
                ->authorize('approve')
                ->requiresConfirmation()
                ->visible(fn (Product $record): bool => $record->workingRevision?->state === RevisionState::PendingApproval)
                ->action(function (Product $record, RevisionService $revisions): void {
                    $working = $record->workingRevision;
                    abort_unless($working instanceof ProductRevision, 404);
                    $revisions->approve(self::staff(), $working, publish: true);
                    $record->refresh();
                    Notification::make()->success()->title('Revision approved and published')->send();
                }),
            Action::make('approve')
                ->label('Approve')
                ->authorize('approve')
                ->requiresConfirmation()
                ->visible(fn (Product $record): bool => $record->workingRevision?->state === RevisionState::PendingApproval)
                ->action(function (Product $record, RevisionService $revisions): void {
                    $working = $record->workingRevision;
                    abort_unless($working instanceof ProductRevision, 404);
                    $revisions->approve(self::staff(), $working, publish: false);
                    $record->refresh();
                    Notification::make()->success()->title('Revision approved')->send();
                }),
            Action::make('reject')
                ->label('Reject')
                ->authorize('reject')
                ->visible(fn (Product $record): bool => $record->workingRevision?->state === RevisionState::PendingApproval)
                ->schema([Textarea::make('reason')->label('Rejection reason')->required()->maxLength(2000)])
                ->action(function (Product $record, array $data, RevisionService $revisions): void {
                    $working = $record->workingRevision;
                    abort_unless($working instanceof ProductRevision, 404);
                    $revisions->reject(self::staff(), $working, $data['reason']);
                    $record->refresh();
                    Notification::make()->success()->title('Revision rejected')->send();
                }),
            Action::make('deactivate')
                ->label('Deactivate')
                ->authorize('deactivate')
                ->visible(fn (Product $record): bool => $record->status === ProductStatus::Published)
                ->schema([Textarea::make('reason')->label('Reason')->required()->maxLength(500)])
                ->action(function (Product $record, array $data, RevisionService $revisions): void {
                    $revisions->setPublished(self::staff(), $record, false, $data['reason']);
                    $record->refresh();
                    Notification::make()->success()->title('Product deactivated')->send();
                }),
            Action::make('reactivate')
                ->label('Reactivate')
                ->authorize('deactivate')
                ->requiresConfirmation()
                ->visible(fn (Product $record): bool => $record->live_revision_id !== null && $record->status === ProductStatus::Inactive)
                ->action(function (Product $record, RevisionService $revisions): void {
                    $revisions->setPublished(self::staff(), $record, true);
                    $record->refresh();
                    Notification::make()->success()->title('Product reactivated')->send();
                }),
            Action::make('toggleFeatured')
                ->label(fn (Product $record): string => $record->is_featured ? 'Unfeature' : 'Feature')
                ->authorize('feature')
                ->requiresConfirmation()
                ->action(function (Product $record, RevisionService $revisions): void {
                    $updated = $revisions->toggleFeatured(self::staff(), $record);
                    $record->refresh();
                    Notification::make()->success()->title($updated->is_featured ? 'Product featured' : 'Removed from featured')->send();
                }),
            Action::make('duplicate')
                ->label('Duplicate')
                ->authorize('duplicate')
                ->requiresConfirmation()
                ->action(function (Product $record, ProductDuplicator $duplicator): void {
                    $copy = $duplicator->duplicate(self::staff(), $record);
                    Notification::make()->success()->title('Product duplicated')->send();
                    redirect(static::getUrl('view', ['record' => $copy]));
                }),
        );

        if ($recordResolver !== null) {
            foreach ($actions as $action) {
                $action->record($recordResolver);
            }
        }

        return $actions;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'view' => ReviewProduct::route('/{record}'),
        ];
    }

    private static function staff(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isStaff(), 403);

        return $user;
    }
}
