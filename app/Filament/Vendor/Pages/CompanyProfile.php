<?php

namespace App\Filament\Vendor\Pages;

use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Moderation\Scanners\YouTube;
use App\Domain\Vendors\VendorLifecycle;
use App\Enums\BusinessType;
use App\Enums\VendorStatus;
use App\Models\Category;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\NoContactInfo;
use App\Support\Tax\IndianStates;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/**
 * Approved supplier Company Profile page (/vendor/company, docs/plan.md §8.1, §9.2):
 * public fields wait in pending_changes for staff approval; private (P) contact fields apply immediately.
 */
/** @property-read Schema $form */
class CompanyProfile extends Page
{
    use RestrictsFileUploadsToSchemaComponents;

    protected static ?string $slug = 'company';

    protected static ?string $title = 'Company profile';

    protected static ?string $navigationLabel = 'Company profile';

    protected static ?int $navigationSort = 3;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && $user->isVendor()
            && $user->vendorStatus() === VendorStatus::Approved
            && $user->vendor_id !== null;
    }

    public function mount(): void
    {
        $this->fillProfile($this->vendorRecord());
    }

    private function fillProfile(Vendor $vendor): void
    {
        $public = array_replace([
            'company_name' => $vendor->company_name,
            'business_type' => $vendor->business_type?->value,
            'year_established' => $vendor->year_established,
            'description' => $vendor->description,
            'category_ids' => $vendor->categories()->orderBy('categories.id')->pluck('categories.id')->all(),
            'youtube_video_id' => $vendor->youtube_video_id,
        ], $vendor->pending_changes ?? []);
        $videoId = $public['youtube_video_id'];
        $this->form->fill([
            'company_name' => $public['company_name'],
            'business_type' => $public['business_type'],
            'year_established' => $public['year_established'],
            'description' => $public['description'],
            'category_ids' => $public['category_ids'],
            'youtube_url' => $videoId !== null ? 'https://www.youtube.com/watch?v='.$videoId : null,
            'owner_name' => $vendor->owner_name,
            'business_email' => $vendor->business_email,
            'mobile' => $vendor->mobile,
            'whatsapp' => $vendor->whatsapp,
            'address_line1' => $vendor->address_line1,
            'address_line2' => $vendor->address_line2,
            'city' => $vendor->city,
            'state_code' => $vendor->state_code,
            'pincode' => $vendor->pincode,
            'gstin' => $vendor->gstin,
            'logo' => null,
            'video' => null,
            'showroom_photos' => [],
            'documents' => [],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Public profile (reviewed before going live)')
                    ->description('Changes to public company details, categories, video and logo go live after marketplace review.')
                    ->schema([
                        TextInput::make('company_name')->required()->maxLength(160)->rule(new NoContactInfo),
                        Grid::make(2)->schema([
                            Select::make('business_type')->options(BusinessType::class)->required(),
                            TextInput::make('year_established')->numeric()->minValue(1900)->maxValue((int) now()->year),
                        ]),
                        Select::make('category_ids')
                            ->label('Product categories')
                            ->multiple()
                            ->searchable()
                            ->options(fn (): array => Category::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
                        Textarea::make('description')->rows(4)->maxLength(4000)->rule(new NoContactInfo),
                        TextInput::make('youtube_url')->label('Company video (YouTube URL)')->maxLength(500),
                    ]),
                Section::make('Private contact & tax details')
                    ->description('Saved immediately. Visible only to marketplace staff, never shown to customers.')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('owner_name')->required()->maxLength(120),
                            TextInput::make('business_email')->email()->required()->maxLength(255),
                            TextInput::make('mobile')->tel()->required()->maxLength(20),
                            TextInput::make('whatsapp')->tel()->maxLength(20),
                        ]),
                        TextInput::make('address_line1')->required()->maxLength(255),
                        TextInput::make('address_line2')->maxLength(255),
                        Grid::make(3)->schema([
                            TextInput::make('city')->required()->maxLength(80),
                            Select::make('state_code')->label('State / UT')->options(IndianStates::options())->searchable()->required()->rule(Rule::in(IndianStates::codes())),
                            TextInput::make('pincode')->required()->maxLength(10),
                        ]),
                        TextInput::make('gstin')->maxLength(15)->rule('regex:/^[0-9]{2}[A-Za-z0-9]{13}$/'),
                    ]),
                Section::make('Media & KYC documents')
                    ->description('Uploaded files go through security scanning before publishing or staff verification.')
                    ->schema([
                        FileUpload::make('logo')->label('Replace logo')->image()->storeFiles(false)->maxSize(5120),
                        FileUpload::make('video')
                            ->label('Upload a showroom video (or use the link above)')
                            ->helperText('MP4 or WebM, up to 50 MB. Our team watches the clip before it appears on your profile. Uploading here replaces the profile video.')
                            ->storeFiles(false)
                            ->acceptedFileTypes(['video/mp4', 'video/webm'])
                            ->maxSize(51200),
                        FileUpload::make('showroom_photos')
                            ->label('Showroom and factory photos')
                            ->helperText('Upload up to six JPEG, PNG or WebP photos, 5 MB each. Approved photos replace your current gallery.')
                            ->multiple()
                            ->storeFiles(false)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->maxFiles(VendorLifecycle::SHOWROOM_PHOTO_LIMIT)
                            ->maxSize(5120),
                        FileUpload::make('documents')->label('Add KYC / certificate documents')->multiple()->storeFiles(false)->maxFiles(5)->maxSize(10240),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        $vendor = $this->vendorRecord();
        $components = [];

        if ($vendor->pending_changes) {
            $components[] = Section::make('Pending review')
                ->schema([
                    Text::make('Your public profile changes are waiting for marketplace approval. You can update them below.'),
                ]);
        }

        $components[] = Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make([
                    Action::make('save')->label('Save company profile')->submit('save'),
                ]),
            ]);

        return $schema->components($components);
    }

    public function save(VendorLifecycle $vendors, QuarantineUploads $uploads, YouTube $youtube): void
    {
        $data = $this->form->getState();
        $user = auth()->user();
        $vendor = $this->vendorRecord();
        abort_unless($user instanceof User, 403);

        $categoryIds = array_values(array_unique(array_map('intval', (array) ($data['category_ids'] ?? []))));
        sort($categoryIds);
        $changes = [
            'company_name' => trim((string) $data['company_name']),
            'business_type' => $data['business_type'] instanceof BusinessType ? $data['business_type']->value : $data['business_type'],
            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
            'year_established' => filled($data['year_established'] ?? null) ? (int) $data['year_established'] : null,
            'category_ids' => $categoryIds,
            'youtube_video_id' => filled($data['youtube_url'] ?? null) ? $youtube->videoId((string) $data['youtube_url']) : null,
            'owner_name' => trim((string) $data['owner_name']),
            'business_email' => strtolower(trim((string) $data['business_email'])),
            'mobile' => trim((string) $data['mobile']),
            'whatsapp' => filled($data['whatsapp'] ?? null) ? trim((string) $data['whatsapp']) : null,
            'address_line1' => trim((string) $data['address_line1']),
            'address_line2' => filled($data['address_line2'] ?? null) ? trim((string) $data['address_line2']) : null,
            'city' => trim((string) $data['city']),
            'state_code' => $data['state_code'] ?: null,
            'pincode' => trim((string) $data['pincode']),
            'gstin' => filled($data['gstin'] ?? null) ? strtoupper(trim((string) $data['gstin'])) : null,
        ];

        $logo = $data['logo'] ?? null;
        $video = $data['video'] ?? null;
        $vendors->editCompany(
            $user,
            $vendor,
            $changes,
            $logo instanceof UploadedFile ? $logo : null,
            $video instanceof UploadedFile ? $video : null,
            array_values(array_filter((array) ($data['showroom_photos'] ?? []), fn (mixed $file): bool => $file instanceof UploadedFile)),
        );
        $vendor = $this->vendorRecord();

        foreach ((array) ($data['documents'] ?? []) as $file) {
            if ($file instanceof UploadedFile) {
                $uploads->store($vendor, $file, 'documents');
            }
        }

        $this->fillProfile($vendor);

        Notification::make()
            ->success()
            ->title($vendor->pending_changes ? 'Saved; public changes queued for review' : 'Company profile updated')
            ->send();
    }

    private function vendorRecord(): Vendor
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->vendor_id !== null, 403);

        return Vendor::query()->findOrFail($user->vendor_id);
    }
}
