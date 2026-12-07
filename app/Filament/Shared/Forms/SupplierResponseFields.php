<?php

namespace App\Filament\Shared\Forms;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Str;

final class SupplierResponseFields
{
    /** @param array<int, string> $items
     * @return list<Component>
     */
    public static function forItems(array $items): array
    {
        return [
            Hidden::make('request_key')->default(fn (): string => Str::uuid()->toString()),
            DatePicker::make('valid_until')->label('Valid through')->minDate(today())->required(),
            TextInput::make('moq')->label('Minimum quantity')->integer()->minValue(1),
            TextInput::make('lead_time_min_days')->label('Minimum lead time (days)')->integer()->minValue(0),
            TextInput::make('lead_time_max_days')->label('Maximum lead time (days)')->integer()->minValue(0),
            TextInput::make('shipping_cost')->label('Shipping cost')->numeric()->minValue(0),
            Repeater::make('lines')->label('Quoted items')->schema([
                Select::make('request_item_id')->label('Item')->options($items)
                    ->disableOptionsWhenSelectedInSiblingRepeaterItems()->required()->searchable(),
                TextInput::make('unit_price')->label('Your unit price')->numeric()->minValue(0)->required(),
                TextInput::make('moq')->label('Item minimum quantity')->integer()->minValue(1),
                TextInput::make('lead_time_days')->label('Item lead time (days)')->integer()->minValue(0),
                Repeater::make('price_tiers')->label('Volume prices')->schema([
                    TextInput::make('min_qty')->label('Minimum quantity')->integer()->minValue(1)->required(),
                    TextInput::make('max_qty')->label('Maximum quantity')->integer()->minValue(1),
                    TextInput::make('unit_price')->label('Unit price')->numeric()->minValue(0)->required(),
                ])->columns(3)->defaultItems(0)->maxItems(20)->columnSpanFull(),
                Textarea::make('notes')->label('Item notes')->maxLength(3000)->columnSpanFull(),
            ])->columns(2)->minItems(1)->maxItems(count($items))->columnSpanFull(),
            Textarea::make('delivery_terms')->maxLength(3000),
            Textarea::make('payment_terms')->maxLength(3000),
            Textarea::make('notes')->label('Notes for the marketplace team')->maxLength(6000),
        ];
    }
}
