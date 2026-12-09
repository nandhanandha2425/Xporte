<?php

namespace App\Filament\Vendor\Resources;

use App\Enums\VendorRequestStatus;
use App\Filament\Vendor\Resources\QuotationBriefResource\Pages\ListQuotationBriefs;
use App\Filament\Vendor\Resources\QuotationBriefResource\Pages\ViewQuotationBrief;
use App\Models\User;
use App\Models\VendorQuotationBrief;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class QuotationBriefResource extends Resource
{
    protected static ?string $model = VendorQuotationBrief::class;

    protected static ?string $slug = 'quotation-briefs';

    protected static ?string $navigationLabel = 'Quotations';

    protected static ?string $recordTitleAttribute = 'quotation_code';

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        return parent::getEloquentQuery()->where('vendor_id', $user instanceof User && $user->isVendor() ? $user->vendor_id : null);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('assigned_at', 'desc')->columns([
            TextColumn::make('quotation_code')->label('Quotation')->searchable(),
            TextColumn::make('status')->badge()->formatStateUsing(
                fn (VendorRequestStatus $state, VendorQuotationBrief $record): string => $state === VendorRequestStatus::Pending && $record->respond_by->isPast()
                    ? VendorRequestStatus::Overdue->getLabel() : $state->getLabel(),
            ),
            TextColumn::make('items_count')->label('Items'),
            TextColumn::make('delivery_city')->label('Delivery city'),
            TextColumn::make('respond_by')->label('Response deadline')->dateTime()->sortable(),
        ])->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuotationBriefs::route('/'),
            'view' => ViewQuotationBrief::route('/{record}'),
        ];
    }
}
