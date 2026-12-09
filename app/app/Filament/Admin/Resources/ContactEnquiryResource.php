<?php

namespace App\Filament\Admin\Resources;

use App\Enums\EnquiryStatus;
use App\Filament\Admin\Resources\ContactEnquiryResource\Pages\ListContactEnquiries;
use App\Models\ContactEnquiry;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class ContactEnquiryResource extends Resource
{
    protected static ?string $model = ContactEnquiry::class;

    protected static ?string $slug = 'contact-enquiries';

    protected static ?string $navigationLabel = 'Contact inbox';

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            TextColumn::make('subject')->searchable()->limit(80),
            TextColumn::make('status')->badge(),
            TextColumn::make('created_at')->dateTime(),
        ])->filters([SelectFilter::make('status')->options(EnquiryStatus::class)])->recordActions([
            Action::make('read')->authorize('view')->modalHeading('Contact enquiry')->modalSubmitAction(false)
                ->modalContent(fn (ContactEnquiry $record) => view('filament.admin.contact', [
                    'details' => $record->only(['name', 'email', 'phone', 'company', 'subject', 'message']),
                ])),
            Action::make('updateStatus')->authorize('update')->label('Update status')
                ->schema([Select::make('status')->options(EnquiryStatus::class)->required()])
                ->action(function (ContactEnquiry $record, array $data): void {
                    Gate::authorize('update', $record);
                    $record->forceFill(['status' => $data['status'], 'handled_by' => auth()->id(), 'handled_at' => now()])->save();
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListContactEnquiries::route('/')];
    }
}
