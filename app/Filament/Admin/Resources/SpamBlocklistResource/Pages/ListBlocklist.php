<?php

namespace App\Filament\Admin\Resources\SpamBlocklistResource\Pages;

use App\Domain\Security\BlocklistValue;
use App\Enums\BlocklistKind;
use App\Filament\Admin\Resources\SpamBlocklistResource;
use App\Models\SpamBlocklistEntry;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBlocklist extends ListRecords
{
    protected static string $resource = SpamBlocklistResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->using(function (array $data, BlocklistValue $values): SpamBlocklistEntry {
                $kind = BlocklistKind::from($data['kind']);

                return SpamBlocklistEntry::query()->updateOrCreate(
                    ['kind' => $kind, 'value' => $values->normalise($kind, $data['value'])],
                    ['reason' => $data['reason'], 'expires_at' => $data['expires_at'] ?? null, 'created_by' => auth()->id()],
                );
            }),
        ];
    }
}
