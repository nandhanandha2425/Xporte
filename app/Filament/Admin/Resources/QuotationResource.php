<?php

namespace App\Filament\Admin\Resources;

use App\Enums\QuotationStatus;
use App\Filament\Admin\Resources\QuotationResource\Pages\ListQuotations;
use App\Filament\Admin\Resources\QuotationResource\Pages\ViewQuotation;
use App\Models\Quotation;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class QuotationResource extends Resource
{
    protected static ?string $model = Quotation::class;

    protected static ?string $slug = 'quotations';

    protected static ?string $recordTitleAttribute = 'code';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('status', '<>', QuotationStatus::PendingVerification->value);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('code')->label('Quotation')->searchable(),
            TextColumn::make('status')->badge(),
            TextColumn::make('flagged_spam')->label('Review')->formatStateUsing(fn (bool $state): string => $state ? 'Possible spam' : '')->badge()->color('warning'),
            TextColumn::make('delivery_city')->label('Delivery city'),
            TextColumn::make('expected_by')->date()->sortable(),
            TextColumn::make('created_at')->label('Submitted')->dateTime()->sortable(),
        ])->filters([
            SelectFilter::make('status')->options(QuotationStatus::class),
            TernaryFilter::make('flagged_spam')->label('Possible spam'),
        ])->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuotations::route('/'),
            'view' => ViewQuotation::route('/{record}'),
        ];
    }
}
