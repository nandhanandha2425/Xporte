<?php

use App\Auth\Roles;
use App\Domain\Quotations\OfferBuilder;
use App\Enums\MarkupScope;
use App\Enums\OfferStatus;
use App\Enums\TaxTreatment;
use App\Filament\Admin\Resources\QuotationResource\Pages\ViewQuotation;
use App\Models\MarkupRule;
use App\Models\User;
use App\Settings\TaxSettings;
use App\Support\Database\DatabaseContext;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

require_once __DIR__.'/../../Support/QuotationOfferFixtures.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    TaxSettings::fake([
        'registrations' => [['gstin' => '33ABCDE1234F1Z5', 'state_code' => '33', 'label' => 'Tamil Nadu']],
        'states' => ['33' => ['name' => 'Tamil Nadu', 'utgst' => false], '27' => ['name' => 'Maharashtra', 'utgst' => false]],
        'default_gst_rate' => '18',
        'place_of_supply_strategy' => 'bill_to_state',
        'prices_include_gst' => false,
    ]);
});

it('snapshots the selected response and pricing and prevents competing drafts', function (): void {
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    [$quotation, $responseLine] = quotationOfferSource();
    MarkupRule::query()->create(['scope' => MarkupScope::Vendor, 'vendor_id' => $responseLine->vendor_id, 'percent' => '10.0000', 'fixed_amount' => '4.00', 'is_active' => true]);
    $builder = app(OfferBuilder::class);
    $header = quotationOfferHeader();
    $lines = [['response_line_id' => $responseLine->id]];
    $charges = [['kind' => 'shipping', 'vendor_cost' => '15.00', 'customer_amount' => '25.00']];

    $draft = $builder->saveDraft($staff, $quotation, $header, $lines, $charges);

    expect($draft->number)->toBe($quotation->code.'-R1')
        ->and($draft->status)->toBe(OfferStatus::Draft)
        ->and($draft->tax_treatment)->toBe(TaxTreatment::IntraState)
        ->and($draft->place_of_supply_state_code)->toBe('33')
        ->and($draft->subtotal)->toBe('285.00')
        ->and($draft->cgst_amount)->toBe('25.65')
        ->and($draft->sgst_amount)->toBe('25.65')
        ->and($draft->round_off)->toBe('-0.30')
        ->and($draft->grand_total)->toBe('336.00')
        ->and($draft->total_vendor_cost)->toBe('215.00')
        ->and($draft->margin_amount)->toBe('70.00')
        ->and($draft->lines()->firstOrFail()->customer_unit_price)->toBe('26.00')
        ->and($draft->charges()->firstOrFail()->customer_id)->toBe($quotation->customer_id)
        ->and(fn () => $builder->saveDraft($staff, $quotation, $header, $lines, $charges))->toThrow(ConflictHttpException::class);

    $revised = $builder->saveDraft($staff, $quotation, [...$header, 'customer_notes' => 'Includes protective packaging.'], $lines, draft: $draft);
    expect($revised->id)->toBe($draft->id)
        ->and($revised->lock_version)->toBe($draft->lock_version + 1)
        ->and($revised->charges()->count())->toBe(0)
        ->and(fn () => $builder->saveDraft($staff, $quotation, $header, $lines, draft: $draft))->toThrow(ConflictHttpException::class)
        ->and($quotation->offers()->count())->toBe(1);
});

it('authorizes price and tax overrides and requires a recorded reason', function (): void {
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    $sales = User::factory()->staff(Roles::SALES)->create();
    [$quotation, $responseLine] = quotationOfferSource();
    $builder = app(OfferBuilder::class);
    $header = quotationOfferHeader();
    $lines = [['response_line_id' => $responseLine->id, 'customer_unit_price' => '21.00']];
    $overridden = [...$header, 'tax_treatment' => TaxTreatment::InterState->value, 'place_of_supply_state_code' => '27'];

    expect(fn () => $builder->saveDraft($sales, $quotation, $header, $lines))->toThrow(AuthorizationException::class)
        ->and(fn () => $builder->saveDraft($staff, $quotation, $header, $lines))->toThrow(ValidationException::class)
        ->and(fn () => $builder->saveDraft($sales, $quotation, $overridden, $lines))->toThrow(AuthorizationException::class)
        ->and(fn () => $builder->saveDraft($staff, $quotation, $overridden, $lines))->toThrow(ValidationException::class)
        ->and($quotation->offers()->count())->toBe(0);

    $draft = $builder->saveDraft($staff, $quotation, [
        ...$overridden,
        'tax_override_reason' => 'Reviewed the place-of-supply details with our accountant.',
    ], [[...$lines[0], 'override_reason' => 'Approved price for this sourcing request.']]);

    expect($draft->tax_overridden)->toBeTrue()
        ->and($draft->tax_override_reason)->toBe('Reviewed the place-of-supply details with our accountant.')
        ->and($draft->igst_amount)->toBe('37.80')
        ->and($draft->lines()->firstOrFail()->price_overridden)->toBeTrue();
});

it('rejects another quotation response and a response that expires before the offer', function (): void {
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    [$quotation, $responseLine] = quotationOfferSource();
    [, $otherResponseLine] = quotationOfferSource();
    $builder = app(OfferBuilder::class);

    expect(fn () => $builder->saveDraft($staff, $quotation, quotationOfferHeader(), [['response_line_id' => $otherResponseLine->id]]))
        ->toThrow(ValidationException::class)
        ->and(fn () => $builder->saveDraft($staff, $quotation, [...quotationOfferHeader(), 'valid_until' => today()->addDays(11)->toDateString()], [['response_line_id' => $responseLine->id]]))
        ->toThrow(ValidationException::class)
        ->and($quotation->offers()->count())->toBe(0);
});

it('saves a draft through the quotation workspace offer editor', function (): void {
    $staff = User::factory()->staff(Roles::ADMIN)->create();
    [$quotation, $responseLine] = quotationOfferSource();
    Filament::setCurrentPanel('admin');
    test()->actingAs($staff);
    app(DatabaseContext::class)->forUser($staff);

    $undo = Repeater::fake();

    try {
        Livewire::test(ViewQuotation::class, ['record' => $quotation->getRouteKey()])
            ->assertActionVisible('editOffer')
            ->mountAction('editOffer')
            ->fillForm([
                'quotation_version' => $quotation->lock_version,
                'header' => quotationOfferHeader(),
                'lines' => [['response_line_id' => $responseLine->id]],
                'charges' => [],
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Offer draft saved');
    } finally {
        $undo();
    }

    expect($quotation->offers()->sole()->grand_total)->toBe('236.00');
});
