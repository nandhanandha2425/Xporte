<?php

namespace App\Filament\Vendor\Pages;

use App\Enums\VendorStatus;
use App\Models\User;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isVendor();
    }

    public function getTitle(): string|Htmlable
    {
        return $this->status() === VendorStatus::Approved ? parent::getTitle() : 'Application status';
    }

    public function content(Schema $schema): Schema
    {
        $status = $this->status();
        if ($status === VendorStatus::Approved) {
            return parent::content($schema);
        }

        return $schema->components([
            Section::make($status?->getLabel() ?? 'Status unavailable')
                ->schema([Text::make(match ($status) {
                    VendorStatus::Draft => 'Your application has been saved as a draft.',
                    VendorStatus::Pending => 'We are reviewing your application.',
                    VendorStatus::Rejected => 'Your application needs changes before it can be approved.',
                    default => 'Contact the marketplace for help with your application.',
                })]),
        ]);
    }

    private function status(): ?VendorStatus
    {
        $user = auth()->user();

        return $user instanceof User ? $user->vendorStatus() : null;
    }
}
