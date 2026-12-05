<?php

namespace App\Filament\Admin\Resources\ProductResource\Pages;

use App\Auth\Permissions;
use App\Domain\Products\RevisionDiff;
use App\Enums\ModerationStatus;
use App\Filament\Admin\Resources\ProductResource;
use App\Models\Media;
use App\Models\ModerationScan;
use App\Models\Product;
use App\Models\ProductRevision;
use App\Models\YoutubeVideo;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;

/**
 * Admin Product review page: displays RevisionDiff against the live revision, moderation findings,
 * private preview link, and approve/reject/deactivate/feature/duplicate controls (docs/plan.md §8.2, §9.1).
 */
class ReviewProduct extends ViewRecord
{
    protected static string $resource = ProductResource::class;

    public function mount(int|string $record): void
    {
        abort_unless(static::getResource()::canViewAny(), 403);

        parent::mount($record);
    }

    public function getTitle(): string|Htmlable
    {
        $product = $this->productRecord();
        $candidate = $product->workingRevision ?? $product->liveRevision;

        return $candidate->name ?? 'Review product';
    }

    public function content(Schema $schema): Schema
    {
        $product = $this->productRecord();
        $baseline = $product->liveRevision;
        $candidate = $product->workingRevision ?? $product->liveRevision;
        abort_unless($candidate instanceof ProductRevision, 404);

        $diffRows = app(RevisionDiff::class)->compare(
            $baseline?->id === $candidate->id ? null : $baseline,
            $candidate,
            Gate::allows(Permissions::PRICING_VIEW_MARGIN),
        );

        return $schema->components([
            Grid::make(4)->schema([
                Section::make('Supplier')->schema([Text::make(($product->vendor->company_name ?? 'Unavailable'))]),
                Section::make('Status')->schema([Text::make($product->displayStatus())]),
                Section::make('Live revision')->schema([Text::make($baseline ? 'Rev '.$baseline->number : 'None yet')]),
                Section::make('Candidate revision')->schema([Text::make('Rev '.$candidate->number.' · '.$candidate->state->getLabel())]),
            ]),
            Section::make('Revision comparison')
                ->schema([
                    View::make('filament.admin.products.revision-diff')->viewData([
                        'rows' => $diffRows,
                        'baselineLabel' => $baseline && $baseline->id !== $candidate->id ? 'Live (Rev '.$baseline->number.')' : 'Live',
                        'candidateLabel' => 'Candidate (Rev '.$candidate->number.')',
                        'moderationNotes' => $this->moderationNotes($candidate),
                    ]),
                ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return ProductResource::lifecycleActions(
            recordResolver: fn (): Product => $this->productRecord(),
            includeReviewLink: false,
        );
    }

    /** @return list<string> */
    private function moderationNotes(ProductRevision $candidate): array
    {
        $notes = [];
        if (! in_array($candidate->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)) {
            $scan = ModerationScan::query()
                ->where('scannable_type', $candidate->getMorphClass())
                ->where('scannable_id', $candidate->id)
                ->latest('id')
                ->first();

            $findings = is_array($scan?->findings) ? count($scan->findings) : 0;
            $notes[] = $findings > 0
                ? sprintf('Revision text moderation status is %s (%d flagged item(s)).', $candidate->moderation_status->getLabel(), $findings)
                : sprintf('Revision text moderation status is %s.', $candidate->moderation_status->getLabel());
        }

        $candidate->loadMissing('mediaLinks.media');
        foreach ($candidate->mediaLinks as $link) {
            $media = $link->media;
            if (! $media instanceof Media || $media->getCustomProperty('retired', false) === true) {
                continue;
            }
            if (! in_array($media->moderation_status, [ModerationStatus::Clean, ModerationStatus::Cleared], true)) {
                $notes[] = sprintf('File "%s" moderation status: %s.', $media->file_name, $media->moderation_status->getLabel());
            }
        }

        if ($candidate->youtube_video_id !== null) {
            $video = YoutubeVideo::query()->where('video_id', $candidate->youtube_video_id)->first();
            if (! $video instanceof YoutubeVideo || ! $video->isVisible()) {
                $notes[] = sprintf('YouTube video (%s) has not been approved in Moderation yet.', $candidate->youtube_video_id);
            }
        }

        return $notes;
    }

    private function productRecord(): Product
    {
        $record = $this->getRecord();
        abort_unless($record instanceof Product, 404);
        $record->loadMissing(['vendor', 'liveRevision', 'workingRevision']);

        return $record;
    }
}
