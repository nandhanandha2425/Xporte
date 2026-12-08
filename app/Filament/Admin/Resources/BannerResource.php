<?php

namespace App\Filament\Admin\Resources;

use App\Domain\Moderation\ApprovedImagePublisher;
use App\Domain\Moderation\QuarantineUploads;
use App\Filament\Admin\Resources\BannerResource\Pages\ListBanners;
use App\Models\Banner;
use App\Models\Media;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BannerResource extends Resource
{
    protected static ?string $model = Banner::class;

    protected static ?string $slug = 'banners';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->required()->maxLength(160),
            TextInput::make('subtitle')->maxLength(300),
            TextInput::make('link_url')->maxLength(500)->regex('~^/(?![/\\\\])[a-zA-Z0-9/_?&=%#.-]*$~'),
            TextInput::make('cta_label')->maxLength(60),
            TextInput::make('sort_order')->integer()->default(0),
            DateTimePicker::make('starts_at'),
            DateTimePicker::make('ends_at')->after('starts_at'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->searchable(),
            IconColumn::make('is_active')->boolean(),
            TextColumn::make('sort_order')->sortable(),
        ])->recordActions([
            EditAction::make(),
            Action::make('uploadImage')->authorize('update')->label('Upload image')->schema([
                Select::make('size')->options(['desktop' => 'Desktop', 'mobile' => 'Mobile'])->required(),
                FileUpload::make('image')->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->storeFiles(false)->maxSize(10240)->required(),
            ])->action(function (Banner $record, array $data, QuarantineUploads $uploads): void {
                Gate::authorize('update', $record);
                abort_unless($data['image'] instanceof UploadedFile, 422);
                $uploads->store($record, $data['image'], $data['size']);
            }),
            Action::make('publish')->authorize('update')->requiresConfirmation()
                ->action(function (Banner $record, ApprovedImagePublisher $publisher): void {
                    Gate::authorize('update', $record);
                    DB::transaction(function () use ($record, $publisher): void {
                        $banner = Banner::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                        $desktop = $banner->media()->where('collection_name', 'desktop')->latest('id')->first();
                        $mobile = $banner->media()->where('collection_name', 'mobile')->latest('id')->first();
                        if (! $desktop instanceof Media) {
                            throw ValidationException::withMessages(['image' => 'Upload a desktop image before publishing.']);
                        }
                        $banner->update([
                            'image_path' => $publisher->publish($desktop, 'banners'),
                            'mobile_image_path' => $mobile instanceof Media ? $publisher->publish($mobile, 'banners') : null,
                            'is_active' => true,
                        ]);
                    });
                }),
            Action::make('deactivate')->authorize('update')->visible(fn (Banner $record): bool => $record->is_active)
                ->action(function (Banner $record): void {
                    Gate::authorize('update', $record);
                    $record->update(['is_active' => false]);
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListBanners::route('/')];
    }
}
