<?php

namespace App\Filament\Admin\Resources;

use App\Domain\Accounts\RevealContact;
use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Moderation\Scanners\YouTube;
use App\Domain\Vendors\VendorLifecycle;
use App\Enums\BusinessType;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Filament\Admin\Resources\VendorResource\Pages\ListVendors;
use App\Models\Category;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\NoContactInfo;
use App\Support\Database\SearchDialect;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Http\UploadedFile;

class VendorResource extends Resource
{
    protected static ?string $model = Vendor::class;

    protected static ?string $slug = 'vendors';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('company_name')->required()->maxLength(160)->rule(new NoContactInfo),
            Select::make('business_type')->options(BusinessType::class)->required(),
            Textarea::make('description')->maxLength(4000)->rule(new NoContactInfo)->columnSpanFull(),
            TextInput::make('owner_name')->maxLength(120),
            TextInput::make('business_email')->email()->required()->maxLength(255),
            TextInput::make('mobile')->tel()->maxLength(20),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('company_name')->searchable()->sortable(),
            TextColumn::make('status')->badge(),
            TextColumn::make('business_type')->placeholder('Unspecified'),
            TextColumn::make('submitted_at')->dateTime()->sortable(),
        ])->filters([
            SelectFilter::make('status')->options(VendorStatus::class),
        ])->recordActions([
            Action::make('reveal')
                ->label('Reveal contact')
                ->authorize('viewContact')
                ->modalHeading('Supplier contact details')
                ->modalSubmitAction(false)
                ->modalContent(fn (Vendor $record) => view('filament.admin.contact', [
                    'details' => app(RevealContact::class)->vendor(self::staff(), $record),
                ])),
            Action::make('approve')
                ->authorize('approve')
                ->visible(fn (Vendor $record): bool => $record->status === VendorStatus::Pending)
                ->schema([Toggle::make('verified')->label('Add verified supplier badge')->visible(fn (Vendor $record): bool => self::staff()->can('verify', $record))])
                ->action(function (Vendor $record, array $data, VendorLifecycle $vendors): void {
                    $vendors->approve(self::staff(), $record, (bool) ($data['verified'] ?? false));
                    Notification::make()->success()->title('Supplier approved')->send();
                }),
            Action::make('uploadDocument')
                ->label('Upload document')
                ->authorize('update')
                ->schema([FileUpload::make('document')->storeFiles(false)->maxSize(10240)->required()])
                ->action(function (Vendor $record, array $data, QuarantineUploads $uploads): void {
                    $file = $data['document'];
                    abort_unless($file instanceof UploadedFile, 422);
                    $uploads->store($record, $file, 'documents');
                    Notification::make()->success()->title('Document queued for scanning')->send();
                }),
            Action::make('checkVideo')
                ->label('Check video')
                ->authorize('update')
                ->visible(fn (Vendor $record): bool => $record->status !== VendorStatus::Suspended)
                ->schema([TextInput::make('url')->label('YouTube URL')->required()->maxLength(500)])
                ->action(function (Vendor $record, array $data, YouTube $youtube, VendorLifecycle $vendors): void {
                    $vendors->queueVideo(self::staff(), $record, $youtube->videoId($data['url']));
                    Notification::make()->success()->title('Video queued for review')->send();
                }),
            Action::make('retireDocument')
                ->label('Retire document')
                ->authorize('update')
                ->schema([
                    Select::make('document')->options(fn (Vendor $record) => $record->media()
                        ->where('collection_name', 'documents')->where('moderation_status', '!=', 'pending')
                        ->whereRaw(SearchDialect::jsonNotEquals('custom_properties', 'retired', 'true'))
                        ->orderByDesc('id')->get()->mapWithKeys(fn ($media): array => [
                            $media->id => 'Document #'.$media->id.' · '.$media->created_at?->format('j M Y'),
                        ]))->required(),
                    Textarea::make('reason')->required()->maxLength(500),
                ])
                ->action(fn (Vendor $record, array $data, VendorLifecycle $vendors) => $vendors->retireDocument(
                    self::staff(), $record, (int) $data['document'], $data['reason'],
                )),
            Action::make('reject')
                ->authorize('reject')
                ->visible(fn (Vendor $record): bool => $record->status === VendorStatus::Pending)
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(fn (Vendor $record, array $data, VendorLifecycle $vendors) => $vendors->reject(self::staff(), $record, $data['reason'])),
            Action::make('suspend')
                ->authorize('suspend')
                ->visible(fn (Vendor $record): bool => $record->status === VendorStatus::Approved)
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(fn (Vendor $record, array $data, VendorLifecycle $vendors) => $vendors->suspend(self::staff(), $record, $data['reason'])),
            Action::make('invite')
                ->label('Send invitation')
                ->authorize('invite')
                ->visible(fn (Vendor $record): bool => $record->source === VendorSource::AdminCreated && $record->status !== VendorStatus::Suspended)
                ->requiresConfirmation()
                ->action(function (Vendor $record, VendorLifecycle $vendors): void {
                    $vendors->invite(self::staff(), $record);
                    Notification::make()->success()->title('Invitation emailed')->send();
                }),
            Action::make('reviewCompany')
                ->label('Review company changes')
                ->authorize('reviewChanges')
                ->visible(fn (Vendor $record): bool => (bool) $record->pending_changes)
                ->modalContent(fn (Vendor $record) => view('filament.admin.contact', ['details' => self::pendingCompanyDetails($record)]))
                ->schema([Select::make('decision')->options(['approve' => 'Approve', 'reject' => 'Reject'])->required()])
                ->action(fn (Vendor $record, array $data, VendorLifecycle $vendors) => $vendors->reviewCompany(self::staff(), $record, $data['decision'] === 'approve')),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListVendors::route('/')];
    }

    /** @return array<string, mixed> */
    private static function pendingCompanyDetails(Vendor $vendor): array
    {
        $pending = $vendor->pending_changes ?? [];
        $details = array_intersect_key($pending, array_flip(['company_name', 'business_type', 'year_established', 'description']));
        foreach ($details as $field => $value) {
            if ($value === null) {
                $details[$field] = 'Remove current value';
            }
        }
        if (isset($details['business_type'])) {
            $details['business_type'] = BusinessType::tryFrom($details['business_type'])?->getLabel() ?? $details['business_type'];
        }
        if (isset($pending['category_ids'])) {
            $details['product_categories'] = Category::query()->whereIn('id', $pending['category_ids'])->orderBy('name')
                ->pluck('name')->implode(', ') ?: 'Remove all categories';
        }
        if (array_key_exists('youtube_video_id', $pending)) {
            $details['company_video'] = $pending['youtube_video_id'] !== null
                ? 'https://www.youtube.com/watch?v='.$pending['youtube_video_id']
                : 'Remove current video';
        }
        if (isset($pending['logo_media_id'])) {
            $details['company_logo'] = 'Replacement submitted';
        }
        if (isset($pending['showroom_photo_ids'])) {
            $details['showroom_photos'] = count($pending['showroom_photo_ids']).' photos submitted. Review them in Moderation before approval.';
        }

        return $details;
    }

    private static function staff(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isStaff(), 403);

        return $user;
    }
}
