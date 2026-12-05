<?php

namespace App\Filament\Vendor\Pages\Auth;

use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Moderation\Scanners\YouTube;
use App\Enums\AccountType;
use App\Enums\BusinessType;
use App\Enums\UserStatus;
use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Jobs\RefreshYoutubeVideo;
use App\Models\Category;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\NoContactInfo;
use App\Support\Database\DatabaseContext;
use App\Support\Tax\IndianStates;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * 4-step supplier registration wizard (/vendor/register, docs/plan.md §8.1, §9.2):
 * Account -> Business -> Documents -> Review. Creates a Pending vendor + active Vendor user under System context.
 */
class Register extends BaseRegister
{
    public function getMaxContentWidth(): Width|string|null
    {
        return Width::ThreeExtraLarge;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Wizard::make([
                Step::make('Account')
                    ->schema([
                        $this->getNameFormComponent(),
                        $this->getEmailFormComponent(),
                        Grid::make(2)->schema([
                            $this->getPasswordFormComponent(),
                            $this->getPasswordConfirmationFormComponent(),
                        ]),
                    ]),
                Step::make('Business')
                    ->schema([
                        Section::make('Public storefront profile')
                            ->description('Customers see these details once approved. Do not include email addresses, phone numbers or links.')
                            ->schema([
                                TextInput::make('company_name')
                                    ->label('Company / brand name')
                                    ->required()
                                    ->maxLength(160)
                                    ->rule(new NoContactInfo),
                                Grid::make(2)->schema([
                                    Select::make('business_type')
                                        ->label('Business type')
                                        ->options(BusinessType::class)
                                        ->required(),
                                    TextInput::make('year_established')
                                        ->label('Year established')
                                        ->numeric()
                                        ->minValue(1900)
                                        ->maxValue((int) now()->year),
                                ]),
                                Select::make('category_ids')
                                    ->label('Product categories')
                                    ->multiple()
                                    ->searchable()
                                    ->options(fn (): array => Category::query()
                                        ->where('is_active', true)
                                        ->orderBy('name')
                                        ->pluck('name', 'id')
                                        ->all()),
                                Textarea::make('description')
                                    ->label('Company overview')
                                    ->rows(4)
                                    ->maxLength(4000)
                                    ->rule(new NoContactInfo),
                                TextInput::make('youtube_url')
                                    ->label('Company intro YouTube URL (optional)')
                                    ->maxLength(500),
                            ]),
                        Section::make('Private business & GST details')
                            ->description('Kept private for marketplace verification and order coordination. Never shown publicly.')
                            ->schema([
                                Grid::make(2)->schema([
                                    TextInput::make('owner_name')->label('Primary contact / owner name')->required()->maxLength(120),
                                    TextInput::make('business_email')->label('Business email')->email()->required()->maxLength(255),
                                    TextInput::make('mobile')->label('Mobile number')->tel()->required()->maxLength(20),
                                    TextInput::make('whatsapp')->label('WhatsApp number')->tel()->maxLength(20),
                                ]),
                                TextInput::make('address_line1')->label('Address line 1')->required()->maxLength(255),
                                TextInput::make('address_line2')->label('Address line 2')->maxLength(255),
                                Grid::make(3)->schema([
                                    TextInput::make('city')->required()->maxLength(80),
                                    Select::make('state_code')->label('State / UT')->options(IndianStates::options())->searchable()->required(),
                                    TextInput::make('pincode')->label('PIN code')->required()->maxLength(10),
                                ]),
                                TextInput::make('gstin')
                                    ->label('GSTIN (optional)')
                                    ->maxLength(15)
                                    ->rule('regex:/^[0-9]{2}[A-Za-z0-9]{13}$/'),
                            ]),
                    ]),
                Step::make('Documents')
                    ->schema([
                        FileUpload::make('logo')
                            ->label('Company logo (optional)')
                            ->image()
                            ->storeFiles(false)
                            ->maxSize(5120),
                        FileUpload::make('documents')
                            ->label('Business registration / KYC documents')
                            ->helperText('PDF, Office documents or images (up to 5 files, 10 MB each). Scanned before staff approval.')
                            ->multiple()
                            ->storeFiles(false)
                            ->maxFiles(5)
                            ->maxSize(10240),
                    ]),
                Step::make('Review')
                    ->schema([
                        Section::make('Application summary')->schema([
                            Grid::make(2)->schema([
                                Placeholder::make('review_account')->label('Account holder')
                                    ->content(fn (Get $get): string => trim((string) $get('name').' ('.(string) $get('email').')')),
                                Placeholder::make('review_company')->label('Company name')
                                    ->content(fn (Get $get): string => (string) ($get('company_name') ?: '—')),
                                Placeholder::make('review_location')->label('Location')
                                    ->content(function (Get $get): string {
                                        $state = IndianStates::options()[(string) $get('state_code')] ?? (string) $get('state_code');

                                        return trim((string) $get('city').($state !== '' ? ', '.$state : '').' '.(string) $get('pincode')) ?: '—';
                                    }),
                                Placeholder::make('review_gstin')->label('GSTIN')
                                    ->content(fn (Get $get): string => strtoupper(trim((string) $get('gstin'))) ?: 'Not provided'),
                            ]),
                        ]),
                        Checkbox::make('terms_accepted')
                            ->label('I confirm all business information is accurate and agree to marketplace supplier review.')
                            ->accepted()
                            ->dehydrated(false),
                    ]),
            ])
                ->submitAction($this->getRegisterFormAction()->label('Submit application'))
                ->alpineSubmitHandler('$wire.register()')
                ->contained(false),
        ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('register');
    }

    /** @return array<Action|ActionGroup> */
    protected function getFormActions(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(#[SensitiveParameter] array $data): Model
    {
        $videoId = null;
        if (filled($data['youtube_url'] ?? null)) {
            $videoId = app(YouTube::class)->videoId((string) $data['youtube_url']);
        }

        $stateCode = (string) ($data['state_code'] ?? '');
        if ($stateCode !== '' && ! in_array($stateCode, IndianStates::codes(), true)) {
            throw ValidationException::withMessages(['data.state_code' => 'Select a valid Indian state or UT.']);
        }

        try {
            return app(DatabaseContext::class)->asSystem(function () use ($data, $videoId, $stateCode): User {
                return DB::transaction(function () use ($data, $videoId, $stateCode): User {
                    $email = Str::lower(trim((string) $data['email']));
                    if (User::query()->where('email', $email)->exists()) {
                        throw ValidationException::withMessages(['data.email' => 'This email already has an account.']);
                    }

                    $companyName = trim((string) $data['company_name']);
                    $vendor = new Vendor([
                        'company_name' => $companyName,
                        'business_type' => $data['business_type'] ?? null,
                        'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                        'year_established' => filled($data['year_established'] ?? null) ? (int) $data['year_established'] : null,
                        'youtube_video_id' => $videoId,
                        'owner_name' => trim((string) $data['owner_name']),
                        'business_email' => strtolower(trim((string) $data['business_email'])),
                        'mobile' => trim((string) $data['mobile']),
                        'whatsapp' => filled($data['whatsapp'] ?? null) ? trim((string) $data['whatsapp']) : null,
                        'address_line1' => trim((string) $data['address_line1']),
                        'address_line2' => filled($data['address_line2'] ?? null) ? trim((string) $data['address_line2']) : null,
                        'city' => trim((string) $data['city']),
                        'state_code' => $stateCode ?: null,
                        'pincode' => trim((string) $data['pincode']),
                        'gstin' => filled($data['gstin'] ?? null) ? strtoupper(trim((string) $data['gstin'])) : null,
                        'country_code' => 'IN',
                    ]);
                    $vendor->forceFill([
                        'slug' => $this->uniqueVendorSlug($companyName),
                        'status' => VendorStatus::Pending,
                        'source' => VendorSource::SelfRegistered,
                        'submitted_at' => now(),
                        'lock_version' => 0,
                    ])->save();

                    $categoryIds = array_values(array_filter(array_map('intval', (array) ($data['category_ids'] ?? []))));
                    if ($categoryIds !== []) {
                        $vendor->categories()->sync($categoryIds);
                    }

                    $uploads = app(QuarantineUploads::class);
                    $logo = $data['logo'] ?? null;
                    if ($logo instanceof UploadedFile) {
                        $uploads->store($vendor, $logo, 'logo');
                    }
                    foreach ((array) ($data['documents'] ?? []) as $doc) {
                        if ($doc instanceof UploadedFile) {
                            $uploads->store($vendor, $doc, 'documents');
                        }
                    }

                    if ($videoId !== null) {
                        RefreshYoutubeVideo::dispatch($videoId)->afterCommit();
                    }

                    $user = new User([
                        'name' => trim((string) $data['name']),
                        'email' => $email,
                        'password' => $data['password'],
                    ]);
                    $user->forceFill([
                        'account_type' => AccountType::Vendor,
                        'status' => UserStatus::Active,
                        'vendor_id' => $vendor->id,
                    ])->save();

                    activity('vendor')->causedBy($user)->performedOn($vendor)->event('submitted')->log('Supplier registered and submitted application');

                    return $user;
                });
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! str_contains($exception->errorInfo[2] ?? '', 'users_email')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['data.email' => 'This email already has an account.']);
        }
    }

    private function uniqueVendorSlug(string $companyName): string
    {
        $base = rtrim(Str::limit(Str::slug($companyName), 110, ''), '-') ?: 'supplier';

        return $base.'-'.Str::lower(Str::random(16));
    }
}
