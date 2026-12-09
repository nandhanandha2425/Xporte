<?php

namespace App\Filament\Vendor\Resources\ProductResource\Pages;

use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Products\RevisionService;
use App\Filament\Shared\Forms\ProductRevisionSchema;
use App\Filament\Vendor\Resources\ProductResource;
use App\Models\User;
use App\Models\Vendor;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Database\Eloquent\Model;

/** 6-step supplier Add Product wizard (docs/plan.md §9.2). */
class CreateProduct extends CreateRecord
{
    use HasWizard;

    protected static string $resource = ProductResource::class;

    /** @return list<Step> */
    public function getSteps(): array
    {
        return ProductRevisionSchema::steps(withVendorSelect: false);
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->vendor_id !== null, 403);
        $vendor = Vendor::query()->findOrFail($user->vendor_id);

        return ProductRevisionSchema::createProductFromForm(
            $user,
            $vendor,
            $data,
            app(RevisionService::class),
            app(QuarantineUploads::class),
        );
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
