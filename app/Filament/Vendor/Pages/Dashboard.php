<?php

namespace App\Filament\Vendor\Pages;

use App\Domain\Vendors\VendorLifecycle;
use App\Enums\AnnouncementAudience;
use App\Enums\BusinessType;
use App\Enums\ProductStatus;
use App\Enums\RevisionState;
use App\Enums\VendorStatus;
use App\Models\Announcement;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\NoContactInfo;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\UploadedFile;

class Dashboard extends BaseDashboard
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isVendor();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->vendorRecord()?->status === VendorStatus::Approved ? parent::getTitle() : 'Application status';
    }

    protected function getHeaderActions(): array
    {
        $vendor = $this->vendorRecord();

        if ($vendor instanceof Vendor && in_array($vendor->status, [VendorStatus::Draft, VendorStatus::Rejected], true)) {
            return [$this->resubmitAction($vendor)];
        }

        return [];
    }

    public function content(Schema $schema): Schema
    {
        $vendor = $this->vendorRecord();
        $status = $vendor?->status;

        if ($status !== VendorStatus::Approved) {
            return $this->applicationStatusSchema($schema, $vendor, $status);
        }

        return $this->approvedOverviewSchema($schema, $vendor);
    }

    protected function applicationStatusSchema(Schema $schema, ?Vendor $vendor, ?VendorStatus $status): Schema
    {
        $message = match ($status) {
            VendorStatus::Draft => 'Your supplier application has been saved as a draft. Complete any missing details and submit it for review.',
            VendorStatus::Pending => 'We are reviewing your supplier application. Product and inventory tools unlock once your account is approved.',
            VendorStatus::Rejected => 'Your supplier application was returned with changes requested below. Update your profile or documents and resubmit.',
            default => 'Contact the marketplace for help with your application.',
        };

        $components = [
            Section::make($status?->getLabel() ?? 'Status unavailable')
                ->schema(array_values(array_filter([
                    Text::make($message),
                    $status === VendorStatus::Rejected && filled($vendor?->rejection_reason)
                        ? Text::make('Reason from reviewer: '.$vendor->rejection_reason)
                        : null,
                    $vendor instanceof Vendor
                        ? Text::make('Company: '.$vendor->company_name.($vendor->submitted_at ? ' · Submitted '.$vendor->submitted_at->format('j M Y, H:i') : ''))
                        : null,
                ]))),
        ];

        return $schema->components($components);
    }

    protected function approvedOverviewSchema(Schema $schema, Vendor $vendor): Schema
    {
        $totalProducts = Product::query()->where('vendor_id', $vendor->id)->count();
        $publishedCount = Product::query()->where('vendor_id', $vendor->id)->where('status', ProductStatus::Published)->count();
        $pendingReviews = Product::query()
            ->where('vendor_id', $vendor->id)
            ->whereHas('workingRevision', fn ($query) => $query->where('state', RevisionState::PendingApproval))
            ->count();

        $announcements = Announcement::query()
            ->where('is_active', true)
            ->whereIn('audience', [AnnouncementAudience::Vendors, AnnouncementAudience::All])
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $components = [
            Grid::make(3)->schema([
                Section::make('Total products')->schema([Text::make((string) $totalProducts)]),
                Section::make('Published products')->schema([Text::make((string) $publishedCount)]),
                Section::make('Pending review')->schema([Text::make((string) $pendingReviews)]),
            ]),
        ];

        if ($vendor->pending_changes) {
            $components[] = Section::make('Company profile changes pending approval')
                ->schema([Text::make('Your updated public company details are waiting for marketplace review.')]);
        }

        if ($announcements->isNotEmpty()) {
            $components[] = Section::make('Marketplace announcements')
                ->schema($announcements->map(
                    fn (Announcement $item): Text => Text::make($item->title.': '.$item->body)
                )->all());
        }

        $components[] = Actions::make([
            Action::make('addProduct')
                ->label('Add product')
                ->url(url('/vendor/products/create')),
            Action::make('manageCompany')
                ->label('Company profile')
                ->color('gray')
                ->url(CompanyProfile::getUrl()),
        ]);

        return $schema->components($components);
    }

    private function resubmitAction(Vendor $vendor): Action
    {
        return Action::make('resubmitApplication')
            ->label($vendor->status === VendorStatus::Rejected ? 'Update & resubmit application' : 'Submit application')
            ->authorize(fn (): bool => in_array($this->vendorRecord()?->status, [VendorStatus::Draft, VendorStatus::Rejected], true))
            ->fillForm(fn (): array => [
                'company_name' => $vendor->company_name,
                'business_type' => $vendor->business_type?->value,
                'description' => $vendor->description,
                'owner_name' => $vendor->owner_name,
                'business_email' => $vendor->business_email,
                'mobile' => $vendor->mobile,
            ])
            ->schema([
                TextInput::make('company_name')->required()->maxLength(160)->rule(new NoContactInfo),
                Select::make('business_type')->options(BusinessType::class)->required(),
                Textarea::make('description')->rows(3)->maxLength(4000)->rule(new NoContactInfo),
                TextInput::make('owner_name')->required()->maxLength(120),
                TextInput::make('business_email')->email()->required()->maxLength(255),
                TextInput::make('mobile')->tel()->required()->maxLength(20),
                FileUpload::make('documents')->label('Additional or replacement KYC documents')->multiple()->storeFiles(false)->maxFiles(5)->maxSize(10240),
            ])
            ->action(function (array $data, VendorLifecycle $vendors): void {
                $user = auth()->user();
                $freshVendor = $this->vendorRecord();
                abort_unless($user instanceof User && $freshVendor instanceof Vendor, 403);

                $vendors->submit($user, $freshVendor, [
                    'company_name' => trim((string) $data['company_name']),
                    'business_type' => $data['business_type'],
                    'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                    'owner_name' => trim((string) $data['owner_name']),
                    'business_email' => strtolower(trim((string) $data['business_email'])),
                    'mobile' => trim((string) $data['mobile']),
                ], array_values(array_filter((array) ($data['documents'] ?? []), fn ($file): bool => $file instanceof UploadedFile)));
                Notification::make()->success()->title('Application submitted for review')->send();
                $this->redirect(static::getUrl());
            });
    }

    private function vendorRecord(): ?Vendor
    {
        $user = auth()->user();
        if (! $user instanceof User || $user->vendor_id === null) {
            return null;
        }

        return Vendor::query()->find($user->vendor_id);
    }
}
