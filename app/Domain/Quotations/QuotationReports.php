<?php

namespace App\Domain\Quotations;

use App\Auth\Permissions;
use App\Enums\OfferingType;
use App\Enums\OfferStatus;
use App\Enums\ProductStatus;
use App\Enums\QuotationStatus;
use App\Enums\RevisionState;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Models\User;
use App\Support\Database\SearchDialect;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class QuotationReports
{
    /**
     * @return array{
     *     funnel: list<array{stage: string, count: int}>,
     *     conversion: array{quoted: int, accepted: int, rate: string},
     *     suppliers: list<array{name: string, assigned: int, responded: int, on_time: int, response_rate: string, on_time_rate: string}>,
     *     products: list<array{category: string, type: string, count: int}>,
     *     margin: ?array{subtotal: string, cost: string, amount: string},
     * }
     */
    public function snapshot(User $staff): array
    {
        abort_unless($staff->isActive() && $staff->isStaff(), 403);
        $gate = Gate::forUser($staff);
        $gate->authorize(Permissions::REPORTS_VIEW);
        $sentOffers = DB::table('quotation_offers')->whereNotNull('sent_at');
        $quoted = (clone $sentOffers)->distinct()->count('quotation_id');
        $accepted = DB::table('quotations')->join('quotation_offers', 'quotation_offers.id', '=', 'quotations.accepted_offer_id')
            ->where('quotation_offers.status', OfferStatus::Accepted)->whereNotNull('quotation_offers.sent_at');
        $acceptedCount = (clone $accepted)->count();
        $margin = $gate->allows(Permissions::PRICING_VIEW_MARGIN)
            ? $accepted->selectRaw(SearchDialect::decimal('coalesce(sum(subtotal), 0)').' as subtotal')
                ->selectRaw(SearchDialect::decimal('coalesce(sum(total_vendor_cost), 0)').' as cost')
                ->selectRaw(SearchDialect::decimal('coalesce(sum(margin_amount), 0)').' as amount')->first()
            : null;

        return [
            'funnel' => $this->funnel(),
            'conversion' => ['quoted' => $quoted, 'accepted' => $acceptedCount, 'rate' => $this->percent($acceptedCount, $quoted)],
            'suppliers' => $this->suppliers(),
            'products' => $this->products(),
            'margin' => $margin === null ? null : ['subtotal' => (string) $margin->subtotal, 'cost' => (string) $margin->cost, 'amount' => (string) $margin->amount],
        ];
    }

    /** @return list<array{stage: string, count: int}> */
    private function funnel(): array
    {
        $stages = DB::table('quotation_status_history')->select('quotation_id', 'to_status as status')
            ->union(DB::table('quotations')->select('id as quotation_id', 'status'));
        $counts = DB::query()->fromSub($stages, 'stages')->select('status')->selectRaw('count(*) as total')->groupBy('status')->pluck('total', 'status');

        return array_map(fn (QuotationStatus $status): array => [
            'stage' => $status->getLabel(), 'count' => (int) $counts->get($status->value, 0),
        ], QuotationStatus::cases());
    }

    /** @return list<array{name: string, assigned: int, responded: int, on_time: int, response_rate: string, on_time_rate: string}> */
    private function suppliers(): array
    {
        return array_values(DB::table('quotation_vendor_requests as briefs')
            ->join('vendors', 'vendors.id', '=', 'briefs.vendor_id')->where('briefs.status', '!=', VendorRequestStatus::Withdrawn)
            ->select('vendors.company_name')
            ->selectRaw('count(*) as assigned')
            ->selectRaw(SearchDialect::countWhere('briefs.responded_at is not null').' as responded')
            ->selectRaw(SearchDialect::countWhere('briefs.responded_at is not null and not briefs.responded_late').' as on_time')
            ->groupBy('vendors.id', 'vendors.company_name')->orderBy('vendors.company_name')->orderBy('vendors.id')
            ->get()->map(fn (object $vendor): array => [
                'name' => (string) $vendor->company_name,
                'assigned' => (int) $vendor->assigned,
                'responded' => (int) $vendor->responded,
                'on_time' => (int) $vendor->on_time,
                'response_rate' => $this->percent((int) $vendor->responded, (int) $vendor->assigned),
                'on_time_rate' => $this->percent((int) $vendor->on_time, (int) $vendor->responded),
            ])->all());
    }

    /** @return list<array{category: string, type: string, count: int}> */
    private function products(): array
    {
        return array_values(DB::table('products')
            ->join('vendors', 'vendors.id', '=', 'products.vendor_id')
            ->join('product_revisions as revisions', 'revisions.id', '=', 'products.live_revision_id')
            ->join('product_offerings as offerings', 'offerings.revision_id', '=', 'revisions.id')
            ->leftJoin('categories', 'categories.id', '=', 'revisions.category_id')
            ->where('products.status', ProductStatus::Published)->where('vendors.status', VendorStatus::Approved)
            ->where('revisions.state', RevisionState::Approved)
            ->select('categories.name', 'offerings.offering_type')->selectRaw('count(distinct products.id) as total')
            ->groupBy('categories.id', 'categories.name', 'offerings.offering_type')->orderBy('categories.name')->orderBy('offerings.offering_type')
            ->get()->map(fn (object $group): array => [
                'category' => (string) ($group->name ?? 'Uncategorised'),
                'type' => OfferingType::from((string) $group->offering_type)->getLabel(),
                'count' => (int) $group->total,
            ])->all());
    }

    private function percent(int $numerator, int $denominator): string
    {
        return $denominator === 0 ? '—' : number_format(100 * $numerator / $denominator, 1).'%';
    }
}
