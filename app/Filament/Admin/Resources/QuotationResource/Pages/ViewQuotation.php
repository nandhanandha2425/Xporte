<?php

namespace App\Filament\Admin\Resources\QuotationResource\Pages;

use App\Auth\Permissions;
use App\Domain\Quotations\QuotationAssignments;
use App\Domain\Quotations\QuotationSpamReview;
use App\Domain\Quotations\QuotationWorkflow;
use App\Enums\QuotationStatus;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Filament\Admin\Resources\QuotationResource;
use App\Filament\Admin\Resources\QuotationResource\Actions\OfferDeliveryActions;
use App\Filament\Admin\Resources\QuotationResource\Actions\OfferEditorAction;
use App\Filament\Admin\Resources\QuotationResource\Support\WorkspaceOperationsSections;
use App\Filament\Shared\Forms\SupplierResponseFields;
use App\Models\Quotation;
use App\Models\QuotationVendorRequest;
use App\Models\QuotationVendorRequestItem;
use App\Models\User;
use App\Models\Vendor;
use App\Settings\QuotationSettings;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Gate;

class ViewQuotation extends ViewRecord
{
    protected static string $resource = QuotationResource::class;

    public function mount(int|string $record): void
    {
        abort_unless(QuotationResource::canViewAny(), 403);

        parent::mount($record);
    }

    protected function hasInfolist(): bool
    {
        // This workspace renders an explicit schema. Avoid copying model attributes into browser state.
        return true;
    }

    public function content(Schema $schema): Schema
    {
        $quotation = $this->quotation();
        $requests = $quotation->vendorRequests()->with('vendor:id,company_name')->get();
        $mayViewPrices = Gate::allows(Permissions::PRICING_VIEW_MARGIN);
        if ($mayViewPrices) {
            $requests->load(['responses' => fn ($query) => $query->where('is_current', true), 'responses.lines.requestItem']);
        }

        $sections = [View::make('filament.quotations.workspace')->viewData([
            'quotation' => $quotation,
            'counts' => app(QuotationAssignments::class)->counts($quotation),
        ])];
        foreach ($requests as $request) {
            $actions = $this->requestActions($request);
            $sections[] = Section::make($request->vendor->company_name ?? 'Supplier')
                ->schema([
                    View::make('filament.quotations.assignment')->viewData([
                        'request' => $request,
                        'currency' => $quotation->currency,
                        'response' => $mayViewPrices ? $request->responses->first() : null,
                    ]),
                    Actions::make($actions),
                ]);
        }

        $sections[] = Section::make('Offers')
            ->schema([
                View::make('filament.quotations.offers')->viewData([
                    'offers' => $quotation->offers()->latest('revision')->get(),
                    'mayDownload' => Gate::allows('downloadPdf', $quotation),
                ]),
                Actions::make(OfferDeliveryActions::forQuotation($quotation)),
            ]);

        return $schema->components([...$sections, ...app(WorkspaceOperationsSections::class)->forQuotation($quotation)]);
    }

    protected function getHeaderActions(): array
    {
        return [
            OfferEditorAction::make($this->quotation()),
            Action::make('markAsSpam')->label('Mark as spam')->color('danger')
                ->authorize(fn (): bool => Gate::allows('markSpam', $this->quotation()))
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(function (array $data, QuotationSpamReview $review): void {
                    $review->mark($this->actor(), $this->quotation(), $data['reason']);
                    $this->saved('Sender added to the blocklist');
                }),
            Action::make('startReview')->label('Start review')
                ->authorize(fn (): bool => Gate::allows('update', $this->quotation()))
                ->visible(fn (): bool => $this->quotation()->status === QuotationStatus::New)
                ->action(function (QuotationWorkflow $workflow): void {
                    $workflow->transition($this->quotation(), QuotationStatus::UnderReview, $this->actor());
                    $this->saved('Quotation moved to review');
                }),
            Action::make('assignSuppliers')->label('Assign suppliers')
                ->authorize(fn (): bool => Gate::allows('assign', $this->quotation()))
                ->visible(fn (QuotationAssignments $assignments): bool => $assignments->canAssign($this->quotation()))
                ->schema([
                    Select::make('vendor_ids')->label('Suppliers')->multiple()->searchable()->required()->maxItems(25)
                        ->getSearchResultsUsing(fn (string $search): array => $this->supplierOptions($search))
                        ->getOptionLabelsUsing(fn (array $values): array => $this->supplierOptions(ids: array_values($values))),
                    Textarea::make('brief')->label('Sourcing brief')->required()->maxLength(6000)
                        ->helperText('Describe the requirements suppliers need to price. Keep names and personal details out of the brief.')
                        ->live(onBlur: true),
                    Placeholder::make('preview')->label('What suppliers will see')->content(
                        fn (Get $get, QuotationAssignments $assignments): string => $assignments->previewBrief($this->quotation(), (string) $get('brief')),
                    )->extraAttributes(['class' => 'whitespace-pre-wrap']),
                    DateTimePicker::make('respond_by')->label('Response deadline')->minDate(now())->seconds(false)->required()
                        ->default(fn (QuotationSettings $settings) => now()->addHours($settings->vendor_response_hours)),
                    Toggle::make('share_budget')->label('Share the buyer’s target budget')->visible(fn (): bool => filled($this->quotation()->target_budget)),
                ])
                ->action(function (array $data, QuotationAssignments $assignments): void {
                    $assignments->assign(
                        $this->actor(),
                        $this->quotation(),
                        array_values(array_map('intval', $data['vendor_ids'])),
                        $data['brief'],
                        CarbonImmutable::parse($data['respond_by']),
                        (bool) ($data['share_budget'] ?? false),
                    );
                    $this->saved('Supplier briefs assigned');
                }),
        ];
    }

    /** @return list<Action> */
    private function requestActions(QuotationVendorRequest $request): array
    {
        if (! in_array($request->status, [VendorRequestStatus::Pending, VendorRequestStatus::Overdue], true)) {
            return [];
        }

        return [
            Action::make('enterResponse'.$request->id)->label('Enter response')
                ->authorize(fn (): bool => Gate::allows('enterResponse', $this->quotation()))
                ->schema(fn (): array => SupplierResponseFields::forItems($request->items()->orderBy('sort_order')->get()->mapWithKeys(
                    fn (QuotationVendorRequestItem $item): array => [$item->id => $item->product_name.' · '.$item->quantity.' '.$item->unit],
                )->all()))
                ->action(function (array $data, QuotationAssignments $assignments) use ($request): void {
                    $assignments->respond($this->actor(), $request->id, $data, $data['request_key']);
                    $this->saved('Supplier response recorded');
                }),
            Action::make('extendDeadline'.$request->id)->label('Extend deadline')
                ->authorize(fn (): bool => Gate::allows('manageDeadlines', $this->quotation()))
                ->schema([
                    DateTimePicker::make('respond_by')->label('New response deadline')->minDate(now())->seconds(false)->required(),
                    Textarea::make('reason')->required()->maxLength(500),
                ])
                ->action(function (array $data, QuotationAssignments $assignments) use ($request): void {
                    $assignments->extendDeadline($this->actor(), $request->id, CarbonImmutable::parse($data['respond_by']), $data['reason']);
                    $this->saved('Supplier deadline extended');
                }),
            Action::make('withdrawRequest'.$request->id)->label('Withdraw')->color('danger')
                ->authorize(fn (): bool => Gate::allows('manageDeadlines', $this->quotation()))
                ->schema([Textarea::make('reason')->required()->maxLength(500)])
                ->action(function (array $data, QuotationAssignments $assignments) use ($request): void {
                    $assignments->withdraw($this->actor(), $request->id, $data['reason']);
                    $this->saved('Supplier brief withdrawn');
                }),
        ];
    }

    /** @param list<int|string>|null $ids
     * @return array<int, string>
     */
    private function supplierOptions(?string $search = null, ?array $ids = null): array
    {
        Gate::authorize('assign', $this->quotation());

        return Vendor::query()->where('status', VendorStatus::Approved)
            ->whereNotIn('id', $this->quotation()->vendorRequests()->select('vendor_id'))
            ->when($search !== null, fn ($query) => $query->where('company_name', 'ilike', '%'.$search.'%'))
            ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
            ->orderBy('company_name')->limit(50)->pluck('company_name', 'id')->all();
    }

    private function quotation(): Quotation
    {
        $record = $this->getRecord();
        abort_unless($record instanceof Quotation, 404);

        return $record;
    }

    private function actor(): User
    {
        $actor = auth()->user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function saved(string $title): void
    {
        $this->quotation()->refresh();
        Notification::make()->success()->title($title)->send();
    }
}
