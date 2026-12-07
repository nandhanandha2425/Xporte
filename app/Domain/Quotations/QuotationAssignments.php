<?php

namespace App\Domain\Quotations;

use App\Domain\Moderation\ContactInfoDetector;
use App\Enums\AccountType;
use App\Enums\QuotationStatus;
use App\Enums\UserStatus;
use App\Enums\VendorRequestStatus;
use App\Enums\VendorStatus;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\QuotationResponse;
use App\Models\QuotationVendorRequest;
use App\Models\User;
use App\Notifications\QuotationReminder;
use App\Support\Database\DatabaseContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Normalizer;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class QuotationAssignments
{
    private const array ASSIGNABLE = [
        QuotationStatus::UnderReview,
        QuotationStatus::AssignedToVendor,
        QuotationStatus::VendorResponded,
        QuotationStatus::Negotiation,
    ];

    private const array RESPONDABLE = [
        QuotationStatus::AssignedToVendor,
        QuotationStatus::VendorResponded,
        QuotationStatus::QuoteSent,
        QuotationStatus::Negotiation,
        QuotationStatus::Expired,
    ];

    private const array OPEN_REQUEST = [VendorRequestStatus::Pending, VendorRequestStatus::Overdue];

    public function __construct(
        private readonly DatabaseContext $context,
        private readonly OfferingEligibility $eligibility,
        private readonly QuotationWorkflow $workflow,
        private readonly QuotationIdempotency $idempotency,
        private readonly ContactInfoDetector $detector,
    ) {}

    public function canAssign(Quotation $quotation): bool
    {
        return in_array($quotation->status, self::ASSIGNABLE, true);
    }

    /**
     * @param  list<int>  $vendorIds
     * @return list<QuotationVendorRequest>
     */
    public function assign(
        User $actor,
        Quotation $quotation,
        array $vendorIds,
        string $brief,
        CarbonInterface $respondBy,
        bool $shareBudget = false,
    ): array {
        Gate::forUser($actor)->authorize('assign', $quotation);

        return $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $quotation, $vendorIds, $brief, $respondBy, $shareBudget): array {
            $locked = Quotation::query()->whereKey($quotation->id)->lockForUpdate()->firstOrFail();
            Gate::forUser(User::query()->findOrFail($actor->id))->authorize('assign', $locked);
            if ($locked->lock_version !== ($quotation->lock_version ?? 0)) {
                throw new ConflictHttpException('This quotation changed. Reload it before assigning suppliers.');
            }
            if (! $this->canAssign($locked) || $locked->code === null) {
                throw ValidationException::withMessages(['vendor_ids' => 'This quotation is unavailable for supplier assignment.']);
            }

            Validator::make([
                'vendor_ids' => $vendorIds,
                'brief' => $brief,
                'respond_by' => $respondBy->toDateTimeString(),
            ], [
                'vendor_ids' => ['required', 'array', 'max:25'],
                'vendor_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
                'brief' => ['required', 'string', 'max:6000'],
                'respond_by' => ['required', 'date', 'after:now'],
            ])->validate();

            $safeBrief = $this->previewBrief($locked, $brief);
            if (trim(str_replace('[Contact details removed]', '', $safeBrief)) === '') {
                throw ValidationException::withMessages(['brief' => 'Enter sourcing instructions without customer contact details.']);
            }
            if ($locked->vendorRequests()->whereIn('vendor_id', $vendorIds)->exists()) {
                throw ValidationException::withMessages(['vendor_ids' => 'A selected supplier already has a brief for this quotation.']);
            }

            $items = $locked->items()->orderBy('sort_order')->orderBy('id')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['vendor_ids' => 'Add a quotation item before assigning suppliers.']);
            }

            $products = Product::query()->whereIn('id', $items->pluck('product_id')->filter()->unique()->values())
                ->orderBy('id')->sharedLock()->get()->keyBy('id');
            $assignedVendors = $vendorIds;
            sort($assignedVendors);
            foreach ($assignedVendors as $vendorId) {
                $this->eligibility->forAssignment($vendorId);
            }

            foreach ($items as $item) {
                if ($item->product_id === null) {
                    continue;
                }
                $product = $products->get($item->product_id);
                if ($product === null || $item->offering_type === null) {
                    throw ValidationException::withMessages(['vendor_ids' => 'A selected product no longer has a valid sourcing option.']);
                }
                if (in_array($product->vendor_id, $vendorIds, true)) {
                    $this->eligibility->forSubmission($product->slug, $item->offering_type, $item->quantity, $locked->expected_by);
                }
            }

            $requests = [];
            foreach ($vendorIds as $vendorId) {
                $request = $locked->vendorRequests()->create([
                    'vendor_id' => $vendorId,
                    'quotation_code' => $locked->code,
                    'brief' => $safeBrief,
                    'delivery_city' => $this->safeInline($locked, $locked->delivery_city),
                    'delivery_state_code' => $locked->delivery_state_code,
                    'delivery_country_code' => $locked->delivery_country_code,
                    'expected_by' => $locked->expected_by,
                    'share_budget' => $shareBudget && $locked->target_budget !== null,
                    'shared_budget' => $shareBudget ? $locked->target_budget : null,
                    'currency' => $locked->currency,
                    'respond_by' => $respondBy,
                    'assigned_by' => $actor->id,
                    'assigned_at' => now(),
                ]);
                foreach ($items as $item) {
                    $product = $item->product_id === null ? null : $products->get($item->product_id);
                    $request->items()->create($this->itemSnapshot($locked, $item, $vendorId, $product));
                }
                activity('quotation')->causedBy($actor)->performedOn($request)->event('assigned')->log('Assigned supplier brief');
                $this->notifyAssignment($request);
                $requests[] = $request->refresh();
            }

            if ($this->workflow->allows($locked->status, QuotationStatus::AssignedToVendor)) {
                $this->workflow->transition($locked, QuotationStatus::AssignedToVendor, $actor);
            }

            return $requests;
        }));
    }

    /** @param list<string> $additionalPrivateValues */
    public function previewBrief(Quotation $quotation, string $brief, array $additionalPrivateValues = []): string
    {
        $brief = Normalizer::normalize($brief, Normalizer::FORM_KC) ?: $brief;
        $brief = (string) preg_replace('/\p{Cf}+/u', '', $brief);
        $brief = (string) preg_replace('/\R/u', "\n", $brief);
        $privateValues = array_map(
            fn (string $field): string => (string) $quotation->getAttribute($field),
            [...Quotation::CONTACT_FIELDS, 'delivery_pincode'],
        );
        foreach ([...$privateValues, ...$additionalPrivateValues] as $value) {
            $literal = trim($value);
            if ($literal === '') {
                continue;
            }
            $literal = Normalizer::normalize($literal, Normalizer::FORM_KC) ?: $literal;
            $words = preg_split('/\s+/u', $literal) ?: [];
            $pattern = implode('[\p{Z}\s]+', array_map(fn (string $word): string => preg_quote($word, '/'), $words));
            $brief = (string) preg_replace('/(?<![\p{L}\p{N}])'.$pattern.'(?![\p{L}\p{N}])/iu', '[Contact details removed]', $brief);
        }

        // The detector recognizes obfuscated contacts. Its normalized matches may differ from the source.
        $lines = array_map(
            fn (string $line): string => $this->detector->detect($line) === [] ? $line : '[Contact details removed]',
            explode("\n", $brief),
        );
        $safe = trim(implode("\n", $lines));

        return $this->detector->detect((string) preg_replace('/\R/u', ' ', $safe)) === []
            ? $safe
            : '[Contact details removed]';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function respond(User $actor, int $requestId, array $input, string $idempotencyKey): QuotationResponse
    {
        $this->authorizeRequest($actor, $requestId);
        $data = $this->responseData($input, $idempotencyKey);

        $result = $this->idempotency->run(
            'user:'.$actor->id,
            'vendor-response',
            $idempotencyKey,
            hash('sha256', json_encode([$requestId, $data], JSON_THROW_ON_ERROR)),
            function () use ($actor, $requestId, $data): array {
                [$quotation, $request] = $this->lockRequest($requestId);
                $actor = $this->authorizeRequest($actor, $requestId, $quotation, $request);
                $this->requireOpen($quotation, $request);
                $items = $request->items()->orderBy('id')->get()->keyBy('id');
                $lineIds = array_column($data['lines'], 'request_item_id');
                if (count(array_diff($lineIds, $items->keys()->all())) > 0) {
                    throw ValidationException::withMessages(['lines' => 'Select only items in this supplier brief.']);
                }

                $products = Product::query()->whereIn('id', $items->pluck('product_id')->filter()->unique()->values())
                    ->orderBy('id')->sharedLock()->get()->keyBy('id');
                $validUntil = CarbonImmutable::parse($data['valid_until']);
                $this->eligibility->forResponse($request, $validUntil, $data['moq']);
                foreach ($data['lines'] as $line) {
                    $item = $items->get($line['request_item_id']);
                    if ($item === null) {
                        throw ValidationException::withMessages(['lines' => 'Select only items in this supplier brief.']);
                    }
                    if ($item->product_id !== null && $item->offering_type !== null) {
                        $product = $products->get($item->product_id);
                        if ($product === null) {
                            throw ValidationException::withMessages(['lines' => 'A quoted product is no longer available.']);
                        }
                        $this->eligibility->forSubmission($product->slug, $item->offering_type, $item->quantity, $quotation->expected_by);
                    }
                    $this->eligibility->forResponseLine($item, $line['moq'], $data['moq']);
                }

                $submittedAt = now();
                $isLate = $request->respond_by->lte($submittedAt);
                $response = new QuotationResponse;
                $response->forceFill([
                    ...collect($data)->except('lines')->all(),
                    'request_id' => $request->id,
                    'vendor_id' => $request->vendor_id,
                    'version' => 1,
                    'is_current' => true,
                    'entered_by_admin' => $actor->isStaff(),
                    'entered_by' => $actor->id,
                    'is_late' => $isLate,
                    'submitted_at' => $submittedAt,
                ])->save();

                foreach ($data['lines'] as $line) {
                    $response->lines()->create([...$line, 'vendor_id' => $request->vendor_id]);
                }
                $request->forceFill([
                    'status' => VendorRequestStatus::Responded,
                    'responded_at' => $submittedAt,
                    'responded_late' => $isLate,
                    'lock_version' => $request->lock_version + 1,
                ])->save();

                if ($quotation->status === QuotationStatus::AssignedToVendor) {
                    $this->workflow->transition($quotation, QuotationStatus::VendorResponded, $actor);
                }
                activity('quotation')->causedBy($actor)->performedOn($request)->event('responded')->log('Received a supplier response');
                $this->notifyStaff($quotation, $request, 'A supplier submitted a response');

                return ['response_id' => $response->id];
            },
        );

        return QuotationResponse::query()->where('request_id', $requestId)->findOrFail((int) $result['response_id']);
    }

    public function decline(User $actor, int $requestId, ?string $reason = null): void
    {
        $this->authorizeRequest($actor, $requestId);
        Validator::make(['reason' => $reason], ['reason' => ['nullable', 'string', 'max:500']])->validate();

        $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $requestId, $reason): void {
            [$quotation, $request] = $this->lockRequest($requestId);
            $actor = $this->authorizeRequest($actor, $requestId, $quotation, $request);
            if ($request->status === VendorRequestStatus::Declined) {
                return;
            }
            $this->requireOpen($quotation, $request);
            $this->eligibility->forAssignment($request->vendor_id);
            $request->forceFill([
                'status' => VendorRequestStatus::Declined,
                'decline_reason' => $reason,
                'declined_at' => now(),
                'lock_version' => $request->lock_version + 1,
            ])->save();
            activity('quotation')->causedBy($actor)->performedOn($request)->event('declined')->log('Declined a supplier brief');
            $this->notifyStaff($quotation, $request, 'A supplier declined a brief');
        }));
    }

    public function extendDeadline(User $actor, int $requestId, CarbonInterface $respondBy, string $reason): void
    {
        abort_unless($actor->isStaff() && $actor->isActive(), 403);
        Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:500']])->validate();
        $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $requestId, $respondBy, $reason): void {
            [$quotation, $request] = $this->lockRequest($requestId);
            $actor = User::query()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('manageDeadlines', $quotation);
            $this->requireOpen($quotation, $request);
            if ($respondBy->lte(now()) || $respondBy->lte($request->respond_by)) {
                throw ValidationException::withMessages(['respond_by' => 'Choose a deadline later than the current one.']);
            }
            $request->forceFill([
                'status' => VendorRequestStatus::Pending,
                'respond_by' => $respondBy,
                'reminded_at' => null,
                'overdue_notified_at' => null,
                'extended_count' => $request->extended_count + 1,
                'lock_version' => $request->lock_version + 1,
            ])->save();
            activity('quotation')->causedBy($actor)->performedOn($request)->withProperties(['reason' => trim($reason)])
                ->event('deadline_extended')->log('Extended a supplier deadline');
        }));
    }

    public function withdraw(User $actor, int $requestId, string $reason): void
    {
        abort_unless($actor->isStaff() && $actor->isActive(), 403);
        Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'max:500']])->validate();
        $this->context->asSystem(fn () => DB::transaction(function () use ($actor, $requestId, $reason): void {
            [$quotation, $request] = $this->lockRequest($requestId);
            $actor = User::query()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('manageDeadlines', $quotation);
            $this->requireOpen($quotation, $request);
            $request->forceFill([
                'status' => VendorRequestStatus::Withdrawn,
                'withdraw_reason' => trim($reason),
                'withdrawn_at' => now(),
                'lock_version' => $request->lock_version + 1,
            ])->save();
            activity('quotation')->causedBy($actor)->performedOn($request)->withProperties(['reason' => trim($reason)])
                ->event('withdrawn')->log('Withdrew a supplier brief');
        }));
    }

    /** @return array{assigned: int, responded: int, pending: int, overdue: int, declined: int, withdrawn: int} */
    public function counts(Quotation $quotation): array
    {
        $counts = ['assigned' => 0, 'responded' => 0, 'pending' => 0, 'overdue' => 0, 'declined' => 0, 'withdrawn' => 0];
        $now = now();
        foreach ($quotation->vendorRequests()->get(['status', 'respond_by']) as $request) {
            $counts['assigned']++;
            match ($request->status) {
                VendorRequestStatus::Responded => $counts['responded']++,
                VendorRequestStatus::Pending => $request->respond_by->lte($now) ? $counts['overdue']++ : $counts['pending']++,
                VendorRequestStatus::Overdue => $counts['overdue']++,
                VendorRequestStatus::Declined => $counts['declined']++,
                VendorRequestStatus::Withdrawn => $counts['withdrawn']++,
            };
        }

        return $counts;
    }

    /** @return array{Quotation, QuotationVendorRequest} */
    private function lockRequest(int $requestId): array
    {
        $reference = QuotationVendorRequest::query()->findOrFail($requestId);
        $quotation = Quotation::query()->whereKey($reference->quotation_id)->lockForUpdate()->firstOrFail();
        $request = $quotation->vendorRequests()->whereKey($requestId)->lockForUpdate()->firstOrFail();

        return [$quotation, $request];
    }

    private function authorizeRequest(User $actor, int $requestId, ?Quotation $quotation = null, ?QuotationVendorRequest $request = null): User
    {
        abort_unless(($actor->isVendor() || $actor->isStaff()) && $actor->isActive(), 403);

        return $this->context->asSystem(function () use ($actor, $requestId, $quotation, $request): User {
            $actor = User::query()->findOrFail($actor->id);
            abort_unless($actor->isActive(), 403);
            if ($actor->isVendor()) {
                abort_unless($actor->vendor_id !== null && $actor->vendorStatus() === VendorStatus::Approved, 403);
                $request ??= QuotationVendorRequest::query()->where('vendor_id', $actor->vendor_id)->findOrFail($requestId);
                abort_unless($actor->vendor_id === $request->vendor_id, 404);

                return $actor;
            }

            abort_unless($actor->isStaff(), 403);
            $request ??= QuotationVendorRequest::query()->findOrFail($requestId);
            $quotation ??= $request->quotation()->firstOrFail();
            Gate::forUser($actor)->authorize('enterResponse', $quotation);

            return $actor;
        });
    }

    private function requireOpen(Quotation $quotation, QuotationVendorRequest $request): void
    {
        if (! in_array($quotation->status, self::RESPONDABLE, true) || ! in_array($request->status, self::OPEN_REQUEST, true)) {
            throw ValidationException::withMessages(['request' => 'This supplier brief is no longer open.']);
        }
    }

    private function notifyAssignment(QuotationVendorRequest $request): void
    {
        User::query()->where('account_type', AccountType::Vendor)->where('status', UserStatus::Active)
            ->where('vendor_id', $request->vendor_id)->eachById(fn (User $user) => $user->notify(new QuotationReminder(
                'New sourcing brief',
                'The marketplace sent you a brief for '.$request->quotation_code.'. Open the brief to see the requirements and response deadline.',
                route('filament.vendor.resources.quotation-briefs.view', $request->id),
            )));
    }

    private function notifyStaff(Quotation $quotation, QuotationVendorRequest $request, string $title): void
    {
        $staff = User::query()->where('account_type', AccountType::Staff)->where('status', UserStatus::Active)
            ->find($quotation->owner_id ?? $request->assigned_by);
        $staff?->notify(new QuotationReminder(
            $title,
            $title.' for '.$quotation->code.'.',
            route('filament.admin.resources.quotations.view', $quotation->id),
        ));
    }

    /** @return array<string, int|string|null> */
    private function itemSnapshot(Quotation $quotation, QuotationItem $item, int $vendorId, ?Product $product): array
    {
        return [
            'vendor_id' => $vendorId,
            'quotation_item_id' => $item->id,
            'product_id' => $product?->vendor_id === $vendorId ? $product->id : null,
            'product_name' => $this->safeInline($quotation, $item->product_name) ?? 'Requested item',
            'offering_type' => $item->offering_type?->value,
            'quantity' => $item->quantity,
            'unit' => $this->safeInline($quotation, $item->unit) ?? 'units',
            'sort_order' => $item->sort_order,
        ];
    }

    private function safeInline(Quotation $quotation, ?string $value): ?string
    {
        $safe = $this->previewBrief($quotation, (string) $value);

        return $safe === '' || str_contains($safe, '[Contact details removed]') ? null : $safe;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{valid_until: string, moq: ?int, lead_time_min_days: ?int, lead_time_max_days: ?int, shipping_cost: ?string, payment_terms: ?string, delivery_terms: ?string, notes: ?string, lines: list<array{request_item_id: int, unit_price: string, price_tiers: list<array{min_qty: int, max_qty: ?int, unit_price: string}>, moq: ?int, lead_time_days: ?int, notes: ?string}>}
     */
    private function responseData(array $input, string $idempotencyKey): array
    {
        $price = ['numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'];
        $data = Validator::make([...$input, 'request_key' => $idempotencyKey], [
            'request_key' => ['required', 'uuid'],
            'valid_until' => ['required', 'date_format:Y-m-d'],
            'moq' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'lead_time_min_days' => ['nullable', 'integer', 'min:0', 'max:32767'],
            'lead_time_max_days' => ['nullable', 'integer', 'min:0', 'max:32767', 'gte:lead_time_min_days'],
            'shipping_cost' => ['nullable', ...$price],
            'payment_terms' => ['nullable', 'string', 'max:3000'],
            'delivery_terms' => ['nullable', 'string', 'max:3000'],
            'notes' => ['nullable', 'string', 'max:6000'],
            'lines' => ['required', 'array', 'max:100'],
            'lines.*.request_item_id' => ['required', 'integer', 'distinct', 'min:1'],
            'lines.*.unit_price' => ['required', ...$price],
            'lines.*.moq' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'lines.*.lead_time_days' => ['nullable', 'integer', 'min:0', 'max:32767'],
            'lines.*.notes' => ['nullable', 'string', 'max:3000'],
            'lines.*.price_tiers' => ['nullable', 'array', 'max:20'],
            'lines.*.price_tiers.*.min_qty' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'lines.*.price_tiers.*.max_qty' => ['nullable', 'integer', 'max:2147483647', 'gte:lines.*.price_tiers.*.min_qty'],
            'lines.*.price_tiers.*.unit_price' => ['required', ...$price],
        ])->validate();

        $lines = [];
        foreach ($data['lines'] as $line) {
            $tiers = [];
            foreach ($line['price_tiers'] ?? [] as $tier) {
                $tiers[] = [
                    'min_qty' => (int) $tier['min_qty'],
                    'max_qty' => isset($tier['max_qty']) ? (int) $tier['max_qty'] : null,
                    'unit_price' => $this->price($tier['unit_price']),
                ];
            }
            usort($tiers, fn (array $left, array $right): int => $left['min_qty'] <=> $right['min_qty']);
            $last = max((int) ($data['moq'] ?? 1), (int) ($line['moq'] ?? 1)) - 1;
            foreach ($tiers as $tier) {
                if ($last === null || $tier['min_qty'] <= $last) {
                    throw ValidationException::withMessages(['lines' => 'Price tiers must start at or above the minimum quantity and cannot overlap.']);
                }
                $last = $tier['max_qty'];
            }
            $lines[] = [
                'request_item_id' => (int) $line['request_item_id'],
                'unit_price' => $this->price($line['unit_price']),
                'price_tiers' => $tiers,
                'moq' => isset($line['moq']) ? (int) $line['moq'] : null,
                'lead_time_days' => isset($line['lead_time_days']) ? (int) $line['lead_time_days'] : null,
                'notes' => $line['notes'] ?? null,
            ];
        }
        usort($lines, fn (array $left, array $right): int => $left['request_item_id'] <=> $right['request_item_id']);

        return [
            'valid_until' => $data['valid_until'],
            'moq' => isset($data['moq']) ? (int) $data['moq'] : null,
            'lead_time_min_days' => isset($data['lead_time_min_days']) ? (int) $data['lead_time_min_days'] : null,
            'lead_time_max_days' => isset($data['lead_time_max_days']) ? (int) $data['lead_time_max_days'] : null,
            'shipping_cost' => isset($data['shipping_cost']) ? $this->price($data['shipping_cost']) : null,
            'payment_terms' => $data['payment_terms'] ?? null,
            'delivery_terms' => $data['delivery_terms'] ?? null,
            'notes' => $data['notes'] ?? null,
            'lines' => $lines,
        ];
    }

    private function price(mixed $value): string
    {
        [$whole, $cents] = array_pad(explode('.', (string) $value, 2), 2, '');
        $whole = ltrim($whole, '+0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($cents, 2, '0');
    }
}
