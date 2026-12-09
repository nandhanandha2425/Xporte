<?php

namespace App\Filament\Vendor\Resources\ProductResource\Pages;

use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Products\ProductDuplicator;
use App\Domain\Products\RevisionService;
use App\Enums\ProductStatus;
use App\Enums\RevisionState;
use App\Filament\Shared\Forms\ProductRevisionSchema;
use App\Filament\Vendor\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductRevision;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/**
 * Edits a product's working revision (never mutating the live revision, docs/plan.md §8.2).
 */
class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    public function form(Schema $schema): Schema
    {
        $product = $this->productRecord();
        $working = $product->workingRevision;
        $lockedPending = $working?->state === RevisionState::PendingApproval;

        $components = [];
        if ($lockedPending) {
            $components[] = Section::make('Pending marketplace review')
                ->schema([Text::make('This revision is currently under review and locked against edits. Withdraw it if you need to make changes.')]);
        } elseif ($working?->state === RevisionState::Rejected && filled($working->review_notes)) {
            $components[] = Section::make('Changes requested by reviewer')
                ->schema([Text::make((string) $working->review_notes)]);
        }

        foreach (ProductRevisionSchema::editComponents() as $component) {
            $components[] = $lockedPending ? $component->disabled() : $component;
        }

        return $schema->components($components);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed> */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $user = $this->actor();
        $product = $this->productRecord();
        $working = $product->workingRevision;

        if (! $working instanceof ProductRevision || $working->state !== RevisionState::PendingApproval) {
            $working = app(RevisionService::class)->openWorkingRevision($user, $product);
        }

        return ProductRevisionSchema::fromRevision($working);
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        abort_unless($record instanceof Product, 404);
        $working = app(RevisionService::class)->openWorkingRevision($this->actor(), $record);

        return ProductRevisionSchema::saveRevisionFromForm(
            $this->actor(),
            $record,
            $working,
            $data,
            app(RevisionService::class),
            app(QuarantineUploads::class),
        );
    }

    protected function getFormActions(): array
    {
        if ($this->isLockedPending()) {
            return [];
        }

        return [
            $this->getSaveFormAction()->label('Save draft'),
            $this->getCancelFormAction(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Preview')
                ->authorize(fn (): bool => $this->actor()->can('preview', $this->productRecord()))
                ->visible(fn (): bool => $this->previewRevision() !== null)
                ->url(fn (): string => ($rev = $this->previewRevision()) !== null ? route('products.preview', $rev) : '#')
                ->openUrlInNewTab(),
            Action::make('submit')
                ->label('Submit for review')
                ->authorize(fn (): bool => $this->actor()->can('update', $this->productRecord()))
                ->requiresConfirmation()
                ->visible(fn (): bool => in_array($this->productRecord()->workingRevision?->state, [RevisionState::Draft, RevisionState::Rejected], true))
                ->action(function (RevisionService $revisions): void {
                    $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
                    $working = $this->productRecord()->refresh()->load('workingRevision')->workingRevision;
                    abort_unless($working instanceof ProductRevision, 404);
                    $revisions->submit($this->actor(), $working);
                    Notification::make()->success()->title('Submitted for approval')->send();
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),
            Action::make('withdraw')
                ->label('Withdraw submission')
                ->authorize(fn (): bool => $this->actor()->can('update', $this->productRecord()))
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->productRecord()->workingRevision?->state === RevisionState::PendingApproval)
                ->action(function (RevisionService $revisions): void {
                    $working = $this->productRecord()->workingRevision;
                    abort_unless($working instanceof ProductRevision, 404);
                    $revisions->withdraw($this->actor(), $working);
                    Notification::make()->success()->title('Submission withdrawn')->send();
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),
            Action::make('publish')
                ->label('Publish')
                ->authorize(fn (): bool => $this->actor()->can('update', $this->productRecord()))
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->productRecord()->live_revision_id !== null && in_array($this->productRecord()->status, [ProductStatus::Draft, ProductStatus::Inactive], true))
                ->action(function (RevisionService $revisions): void {
                    $revisions->setPublished($this->actor(), $this->productRecord(), true);
                    Notification::make()->success()->title('Product published')->send();
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),
            Action::make('unpublish')
                ->label('Unpublish')
                ->authorize(fn (): bool => $this->actor()->can('update', $this->productRecord()))
                ->requiresConfirmation()
                ->visible(fn (): bool => $this->productRecord()->status === ProductStatus::Published)
                ->action(function (RevisionService $revisions): void {
                    $revisions->setPublished($this->actor(), $this->productRecord(), false, 'Unpublished by supplier');
                    Notification::make()->success()->title('Product unpublished')->send();
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $this->getRecord()]));
                }),
            Action::make('duplicate')
                ->label('Duplicate')
                ->authorize(fn (): bool => $this->actor()->can('duplicate', $this->productRecord()))
                ->requiresConfirmation()
                ->action(function (ProductDuplicator $duplicator): void {
                    $copy = $duplicator->duplicate($this->actor(), $this->productRecord());
                    Notification::make()->success()->title('Duplicated into a new draft')->send();
                    $this->redirect(static::getResource()::getUrl('edit', ['record' => $copy]));
                }),
        ];
    }

    private function previewRevision(): ?ProductRevision
    {
        $product = $this->productRecord();

        return $product->workingRevision ?? $product->liveRevision;
    }

    private function isLockedPending(): bool
    {
        return $this->productRecord()->workingRevision?->state === RevisionState::PendingApproval;
    }

    private function productRecord(): Product
    {
        $record = $this->getRecord();
        abort_unless($record instanceof Product, 404);
        $record->loadMissing(['workingRevision', 'liveRevision']);

        return $record;
    }

    private function actor(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
