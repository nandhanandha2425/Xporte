<?php

namespace App\Filament\Admin\Widgets;

use App\Auth\Permissions;
use App\Enums\OfferStatus;
use App\Enums\QuotationStatus;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Models\ModerationScan;
use App\Models\Quotation;
use App\Models\QuotationFollowUp;
use App\Models\QuotationOffer;
use App\Models\QuotationVendorRequest;
use App\Models\Vendor;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Gate;

class OperationsOverview extends Widget
{
    protected string $view = 'filament.admin.operations-overview';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $groups = [];
        $attention = [];
        if (Gate::allows(Permissions::QUOTATIONS_VIEW)) {
            $funnel = Quotation::query()->where('status', '!=', QuotationStatus::PendingVerification)
                ->selectRaw('status, count(*) AS total')->groupBy('status')->pluck('total', 'status');
            $groups['Quotation funnel'] = [];
            foreach (QuotationStatus::cases() as $status) {
                if ($status !== QuotationStatus::PendingVerification) {
                    $groups['Quotation funnel'][$status->getLabel()] = (int) ($funnel[$status->value] ?? 0);
                }
            }

            $groups['Quotation deadlines'] = [
                'Overdue vendor responses' => QuotationVendorRequest::query()
                    ->whereIn('status', [VendorRequestStatus::Pending, VendorRequestStatus::Overdue])
                    ->where('respond_by', '<', now())->count(),
                'Offers expiring within three days' => QuotationOffer::query()->where('status', OfferStatus::Sent)
                    ->whereBetween('valid_until', [today(), today()->addDays(3)])->count(),
            ];
            $attention['Overdue responses'] = QuotationVendorRequest::query()
                ->whereIn('status', [VendorRequestStatus::Pending, VendorRequestStatus::Overdue])
                ->where('respond_by', '<', now())->orderBy('respond_by')->limit(5)->pluck('quotation_code')->all();
            $attention['Expiring offers'] = QuotationOffer::query()->where('status', OfferStatus::Sent)
                ->whereBetween('valid_until', [today(), today()->addDays(3)])
                ->orderBy('valid_until')->limit(5)->pluck('number')->all();
        }
        if (Gate::allows(Permissions::FOLLOW_UPS_MANAGE)) {
            $groups['Follow-ups'] = [
                'Overdue' => QuotationFollowUp::query()->whereNull('completed_at')->where('due_at', '<', now())->count(),
                'Due today' => QuotationFollowUp::query()->whereNull('completed_at')->whereBetween('due_at', [now(), today()->endOfDay()])->count(),
            ];
            $attention['Follow-ups due today or overdue'] = QuotationFollowUp::query()
                ->join('quotations', 'quotations.id', '=', 'quotation_follow_ups.quotation_id')
                ->whereNull('quotation_follow_ups.completed_at')
                ->where('quotations.status', '!=', QuotationStatus::PendingVerification)
                ->where('due_at', '<=', today()->endOfDay())->orderBy('due_at')->limit(5)->pluck('quotations.code')->all();
        }
        if (Gate::allows(Permissions::VENDORS_VIEW)) {
            $groups['Suppliers'] = ['Applications pending' => Vendor::query()->where('status', VendorStatus::Pending)->count()];
            $attention['Pending supplier applications'] = Vendor::query()->where('status', VendorStatus::Pending)
                ->orderBy('submitted_at')->limit(5)->pluck('company_name')->all();
        }
        if (Gate::allows(Permissions::MODERATION_VIEW)) {
            $groups['Moderation'] = ['Flagged scans' => ModerationScan::query()->where('outcome', 'flagged')->count()];
            $attention['Recent flagged scans'] = ModerationScan::query()->where('outcome', 'flagged')
                ->latest('id')->limit(5)->pluck('id')->map(fn (int $id): string => 'Scan #'.$id)->all();
        }
        if (Gate::allows(Permissions::SPAM_VIEW)) {
            $groups['Spam review'] = ['Possible spam' => Quotation::query()->where('status', '!=', QuotationStatus::PendingVerification)
                ->where('spam_score', '>', 0)->count()];
            $attention['Possible spam'] = Quotation::query()->where('status', '!=', QuotationStatus::PendingVerification)
                ->where('spam_score', '>', 0)->orderByDesc('spam_score')->limit(5)->pluck('code')->all();
        }

        return ['groups' => $groups, 'attention' => array_filter($attention)];
    }
}
