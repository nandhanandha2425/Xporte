<?php

namespace App\Filament\Admin\Resources;

use App\Domain\Moderation\ReviewProductText;
use App\Domain\Moderation\ReviewUpload;
use App\Domain\Moderation\ReviewVideo;
use App\Enums\ModerationStatus;
use App\Enums\ReviewDecision;
use App\Enums\ScanStatus;
use App\Filament\Admin\Resources\ModerationScanResource\Pages\ListModerationScans;
use App\Models\Media;
use App\Models\ModerationScan;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class ModerationScanResource extends Resource
{
    protected static ?string $model = ModerationScan::class;

    protected static ?string $slug = 'moderation';

    protected static ?string $navigationLabel = 'Moderation queue';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('scanner')->label('Scan')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('outcome')->badge()->placeholder('Awaiting result'),
                TextColumn::make('created_at')->since()->label('Received'),
            ])
            ->filters([
                SelectFilter::make('status')->options(ScanStatus::class),
                SelectFilter::make('outcome')->options(['clean' => 'Clean', 'flagged' => 'Flagged', 'rejected' => 'Rejected']),
            ])
            ->recordActions([
                Action::make('evidence')
                    ->label('Evidence')
                    ->authorize('view')
                    ->modalHeading('Scan evidence')
                    ->modalContent(fn (ModerationScan $record) => view('filament.admin.moderation.evidence', ['scan' => $record]))
                    ->modalSubmitAction(false),
                Action::make('review')
                    ->authorize('review')
                    ->visible(function (ModerationScan $record): bool {
                        $media = $record->scannable;

                        return $media instanceof Media && $media->moderation_status === ModerationStatus::Flagged;
                    })
                    ->schema([
                        Select::make('decision')->options(['cleared' => 'Clear the file', 'rejected' => 'Reject the file'])->required(),
                        Textarea::make('reason')->required()->maxLength(1000),
                    ])
                    ->action(function (ModerationScan $record, array $data, ReviewUpload $review): void {
                        $reviewer = auth()->user();
                        abort_unless($reviewer instanceof User, 403);
                        Gate::authorize('review', $record);
                        $review->decide($reviewer, $record, ReviewDecision::from($data['decision']), $data['reason']);
                        Notification::make()->success()->title('Decision saved')->send();
                    }),
                Action::make('clearProductText')
                    ->label('Clear product text')
                    ->authorize('review')
                    ->visible(fn (ModerationScan $record): bool => $record->scanner === 'text' && $record->outcome === 'flagged')
                    ->schema([Textarea::make('reason')->required()->maxLength(1000)])
                    ->action(function (ModerationScan $record, array $data, ReviewProductText $review): void {
                        $reviewer = auth()->user();
                        abort_unless($reviewer instanceof User, 403);
                        Gate::authorize('review', $record);
                        $review->clear($reviewer, $record, $data['reason']);
                        Notification::make()->success()->title('Text clearance recorded')->send();
                    }),
                Action::make('reviewVideo')
                    ->label('Review video')
                    ->authorize('review')
                    ->visible(fn (ModerationScan $record): bool => $record->scanner === 'youtube' && $record->status === ScanStatus::Completed)
                    ->schema([
                        Select::make('decision')->options(['cleared' => 'Approve video', 'rejected' => 'Reject video'])->required(),
                        Toggle::make('confirmed')->label('I reviewed the video and confirmed it is public and contains no contact details.'),
                        Textarea::make('reason')->required()->maxLength(1000),
                    ])
                    ->action(function (ModerationScan $record, array $data, ReviewVideo $review): void {
                        $reviewer = auth()->user();
                        abort_unless($reviewer instanceof User, 403);
                        Gate::authorize('review', $record);
                        $review->decide($reviewer, $record, ReviewDecision::from($data['decision']), (bool) $data['confirmed'], $data['reason']);
                        Notification::make()->success()->title('Video decision saved')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListModerationScans::route('/')];
    }
}
