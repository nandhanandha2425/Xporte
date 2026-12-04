<?php

namespace App\Filament\Admin\Resources\VendorResource\Pages;

use App\Enums\VendorSource;
use App\Enums\VendorStatus;
use App\Filament\Admin\Resources\VendorResource;
use App\Models\Vendor;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Str;

class ListVendors extends ListRecords
{
    protected static string $resource = VendorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Add supplier')->using(function (array $data): Vendor {
                $vendor = new Vendor($data);
                $vendor->forceFill([
                    'slug' => Str::slug(Str::limit($vendor->company_name, 100, '')).'-'.Str::lower(Str::random(10)),
                    'source' => VendorSource::AdminCreated,
                    'status' => VendorStatus::Pending,
                    'submitted_at' => now(),
                ])->save();

                return $vendor;
            }),
        ];
    }
}
