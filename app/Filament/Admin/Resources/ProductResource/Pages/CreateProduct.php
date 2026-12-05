<?php

namespace App\Filament\Admin\Resources\ProductResource\Pages;

use App\Domain\Moderation\QuarantineUploads;
use App\Domain\Products\RevisionService;
use App\Filament\Admin\Resources\ProductResource;
use App\Filament\Shared\Forms\ProductRevisionSchema;
use App\Models\User;
use App\Models\Vendor;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Database\Eloquent\Model;

/** Allows marketplace staff with products.create permission to add a product for an approved supplier. */
class CreateProduct extends CreateRecord
{
    use HasWizard;

    protected static string $resource = ProductResource::class;

    /** @return list<Step> */
    public function getSteps(): array
    {
        return ProductRevisionSchema::steps(withVendorSelect: true);
    }

    /** @param array<string, mixed> $data */
    protected function handleRecordCreation(array $data): Model
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->isStaff(), 403);
        $vendor = Vendor::query()->findOrFail((int) $data['vendor_id']);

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
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
