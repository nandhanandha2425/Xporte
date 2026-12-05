<?php

namespace App\Filament\Admin\Resources\MarkupRuleResource\Pages;

use App\Domain\Pricing\PriceCalculator;
use App\Filament\Admin\Resources\MarkupRuleResource;
use App\Jobs\RecalculateCatalogPrices;
use App\Models\MarkupRule;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Gate;

class ListMarkupRules extends ListRecords
{
    protected static string $resource = MarkupRuleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(MarkupRuleResource::normaliseTarget(...))
                ->after(fn () => RecalculateCatalogPrices::dispatch()->afterCommit()),
            Action::make('calculator')
                ->label('Test markup')
                ->authorize(fn (): bool => Gate::allows('viewAny', MarkupRule::class))
                ->schema([
                    TextInput::make('vendor_price')->label('Vendor unit price')->prefix('₹')->numeric()->minValue(0)->rule('decimal:0,2')->required(),
                    TextInput::make('percent')->suffix('%')->numeric()->minValue(0)->maxValue(1000)->rule('decimal:0,4')->required(),
                    TextInput::make('fixed')->label('Fixed markup')->prefix('₹')->numeric()->minValue(0)->rule('decimal:0,2')->required(),
                ])
                ->action(function (PriceCalculator $calculator, array $data): void {
                    $price = $calculator->unitPrice((string) $data['vendor_price'], (string) $data['percent'], (string) $data['fixed']);
                    Notification::make()->title('Customer unit price')->body('₹'.$price.' before GST')->success()->persistent()->send();
                }),
        ];
    }
}
