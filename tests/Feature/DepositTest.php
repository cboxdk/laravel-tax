<?php

declare(strict_types=1);

use Brick\Money\Money;
use Cbox\Geo\Contracts\JurisdictionRepository;
use Cbox\Geo\ValueObjects\CountryCode;
use Cbox\Tax\Contracts\OrderTaxCalculator;
use Cbox\Tax\Contracts\TaxCalculator;
use Cbox\Tax\Enums\CustomerType;
use Cbox\Tax\Enums\Pricing;
use Cbox\Tax\Enums\RateLimit;
use Cbox\Tax\Exceptions\UnresolvedTaxRule;
use Cbox\Tax\Testing\FakeRegister;
use Cbox\Tax\ValueObjects\DecisionFacts;
use Cbox\Tax\ValueObjects\SellerRegistration;
use Cbox\Tax\ValueObjects\SellerRegistrations;
use Cbox\Tax\ValueObjects\SupplyLine;
use Cbox\Tax\ValueObjects\TaxAssessment;
use Cbox\Tax\ValueObjects\TaxOrder;
use Cbox\Tax\ValueObjects\TaxQuery;

/*
 * Deposits (register schema 2.10): Danish pant, an amount per container beside the
 * price. Filed the way the register reads the pantbekendtgørelse (BEK nr. 853 af
 * 28/09/2026 § 3, stk. 2): four classes of container on `goods.beverages`, stated
 * including VAT, which Denmark counts in the taxable amount.
 */

/** @param  array<string, mixed>  $extra */
function depositRow(string $amount, array $predicate, array $extra = []): array
{
    return [
        'taxType' => 'deposit', 'basis' => 'per_unit', 'percentage' => null,
        'perUnit' => ['amount' => $amount, 'currency' => 'DKK', 'per' => 'container'],
        'conditions' => [['kind' => 'applies_only_to', 'says' => 'class of container', 'predicate' => $predicate]],
        'vat' => 'included_at_line_rate',
        ...$extra,
    ];
}

/** @param  array<string, mixed>  $extra */
function installDanishDeposits(array $extra = []): void
{
    config()->set('tax.register.store', config('tax.register.store').'/deposits');

    $plastic = ['fact' => 'packaging.material', 'op' => 'eq', 'value' => 'plastic', 'says' => 'Plastemballage'];
    $small = ['fact' => 'packaging.volumeCl', 'op' => 'at_most', 'value' => '99', 'says' => 'ikke over 99 cl'];

    FakeRegister::at(config('tax.register.store'))
        ->category('goods')->category('goods.beverages', 'goods')
        ->named('eu:DK', 'Denmark')
        ->rate('eu:DK', '25', from: '1990-01-01')
        ->rate('eu:DK', '0', 'standard', 'goods.beverages', from: '2026-10-15', extra: depositRow('1.50', ['all' => [$plastic, $small]], $extra))
        ->rate('eu:DK', '0', 'standard', 'goods.beverages', from: '2026-10-15', extra: depositRow('1.00', ['all' => [['not' => $plastic], $small]], $extra))
        ->rate('eu:DK', '0', 'standard', 'goods.beverages', from: '2026-10-15', extra: depositRow('3.00', ['fact' => 'packaging.volumeCl', 'op' => 'exceeds', 'value' => '99', 'says' => 'over 99 cl'], $extra))
        ->install();
}

/** @param  array<string, string>  $container */
function drink(string $net, array $container, int $quantity = 1, ?string $key = 'goods.beverages'): TaxQuery
{
    return new TaxQuery(
        amount: Money::of($net, 'DKK'),
        pricing: Pricing::Exclusive,
        place: app(JurisdictionRepository::class)->find(new CountryCode('DK')),
        customer: CustomerType::Consumer,
        seller: new SellerRegistrations(new CountryCode('DK'), [new SellerRegistration(new CountryCode('DK'))]),
        suppliedAt: new DateTimeImmutable('2026-12-01'),
        categoryKey: $key,
        quantity: $quantity,
        facts: new DecisionFacts($container),
    );
}

/** @return array{0: ?string, 1: ?string} the deposit, and the VAT inside it */
function depositOn(TaxAssessment $assessment): array
{
    $charge = $assessment->charges[0] ?? null;

    return [$charge === null ? null : (string) $charge->amount->getAmount(), $charge?->includedTax === null ? null : (string) $charge->includedTax->getAmount()];
}

const CAN = ['packaging.material' => 'metal', 'packaging.volumeCl' => '33', 'packaging.reuse' => 'single_use'];
const PLASTIC = ['packaging.material' => 'plastic', 'packaging.volumeCl' => '50', 'packaging.reuse' => 'single_use'];

it('puts the deposit beside the price and leaves the VAT on the drink alone', function (): void {
    installDanishDeposits();

    // Six cans at 10 kr. net: 25% on the drinks, and 6 × 1.00 kr. pant, of which 1.20
    // is the VAT inside it (25/125). The deposit row never answers the category.
    $assessment = app(TaxCalculator::class)->assess(drink('60.00', CAN, 6));

    expect((string) $assessment->tax->getAmount())->toBe('15.00')
        ->and(depositOn($assessment))->toBe(['6.00', '1.20'])
        ->and($assessment->charges[0]->code)->toBe('dk_deposit')
        ->and($assessment->charges[0]->name)->toBe('Denmark deposit')
        ->and((string) $assessment->payable()->getAmount())->toBe('81.00')
        ->and($assessment->limitedBy)->toBeNull();
});

it('charges each container its own class', function (array $container, string $owed): void {
    installDanishDeposits();

    expect(depositOn(app(TaxCalculator::class)->assess(drink('10.00', $container)))[0])->toBe($owed);
})->with([
    'a 50 cl plastic bottle' => [PLASTIC, '1.50'],
    'a 33 cl can' => [CAN, '1.00'],
    'a 99 cl plastic bottle, on the bound' => [['packaging.material' => 'plastic', 'packaging.volumeCl' => '99'], '1.50'],
    'a 150 cl plastic bottle' => [['packaging.material' => 'plastic', 'packaging.volumeCl' => '150'], '3.00'],
]);

it('charges nothing and says so when the container is not stated', function (): void {
    installDanishDeposits();

    $assessment = app(TaxCalculator::class)->assess(drink('10.00', []));

    expect($assessment->charges)->toBe([])
        ->and($assessment->limitedBy)->toBe(RateLimit::DepositUnsettled)
        ->and(RateLimit::DepositUnsettled->callerCanClose())->toBeTrue();
});

it('charges the deposit unless the buyer declares the containers are not for end consumers here', function (): void {
    // Germany's Exporterklärung (VerpackDG § 46 Abs. 4 Nr. 1), filed as an exclusion on
    // subject evidence: a sale that does not state it owes the deposit.
    config()->set('tax.register.store', config('tax.register.store').'/deposits');
    FakeRegister::at(config('tax.register.store'))
        ->category('goods')->category('goods.beverages', 'goods')
        ->named('eu:DK', 'Denmark')
        ->rate('eu:DK', '25', from: '1990-01-01')
        ->rate('eu:DK', '0', 'standard', 'goods.beverages', from: '2026-10-15', extra: depositRow('3.00', ['fact' => 'packaging.volumeCl', 'op' => 'exceeds', 'value' => '99', 'says' => 'over 99 cl'], ['conditions' => [
            ['kind' => 'applies_only_to', 'says' => 'over 99 cl', 'predicate' => ['fact' => 'packaging.volumeCl', 'op' => 'exceeds', 'value' => '99', 'says' => 'over 99 cl']],
            ['kind' => 'excludes', 'says' => 'Exporterklärung', 'predicate' => ['not' => ['fact' => 'evidence.containersNotForFinalConsumersInTheState', 'op' => 'eq', 'value' => true, 'says' => 'Exporterklärung']]],
        ]]))
        ->install();
    $large = ['packaging.material' => 'plastic', 'packaging.volumeCl' => '150'];
    $calculator = app(TaxCalculator::class);

    expect(depositOn($calculator->assess(drink('10.00', $large)))[0])->toBe('3.00')
        ->and($calculator->assess(drink('10.00', $large))->limitedBy)->toBeNull()
        ->and($calculator->assess(drink('10.00', [...$large, 'evidence.containersNotForFinalConsumersInTheState' => true]))->charges)->toBe([]);
});

it('charges no deposit on goods that are not a beverage', function (): void {
    installDanishDeposits();

    $assessment = app(TaxCalculator::class)->assess(drink('10.00', CAN, key: 'goods'));

    expect($assessment->charges)->toBe([])->and($assessment->limitedBy)->toBeNull();
});

it('puts a deposit on each line of a document, not once on the document', function (): void {
    installDanishDeposits();

    $order = new TaxOrder(
        place: app(JurisdictionRepository::class)->find(new CountryCode('DK')),
        customer: CustomerType::Consumer,
        seller: new SellerRegistrations(new CountryCode('DK'), [new SellerRegistration(new CountryCode('DK'))]),
        pricing: Pricing::Exclusive,
        lines: [
            new SupplyLine('cans', Money::of('60.00', 'DKK'), categoryKey: 'goods.beverages', quantity: 6, facts: new DecisionFacts(CAN)),
            new SupplyLine('soda', Money::of('20.00', 'DKK'), categoryKey: 'goods.beverages', quantity: 2, facts: new DecisionFacts(PLASTIC)),
        ],
        suppliedAt: new DateTimeImmutable('2026-12-01'),
    );

    $document = app(OrderTaxCalculator::class)->assessOrder($order);

    expect(depositOn($document->forLine('cans')))->toBe(['6.00', '1.20'])
        ->and(depositOn($document->forLine('soda')))->toBe(['3.00', '0.60'])
        ->and($document->charges)->toBe([])
        ->and((string) $document->tax()->getAmount())->toBe('20.00')
        ->and((string) $document->payable()->getAmount())->toBe('109.00');
});

it('states the VAT inside a deposit at the row\'s own rate, not the line\'s', function (): void {
    // Finland's AVL 85 b § shape: 25,5 % on the container beside a line taxed at 25 %.
    // 6 × 1.00 = 6.00, of which 6 × 25.5/125.5 = 1.2191… is VAT; the line's rate would give 1.20.
    installDanishDeposits(['vat' => 'included_at_fixed_rate', 'vatPercentage' => '25.5']);

    $assessment = app(TaxCalculator::class)->assess(drink('60.00', CAN, 6));

    expect(depositOn($assessment))->toBe(['6.00', '1.22'])
        ->and((string) $assessment->tax->getAmount())->toBe('15.00')
        ->and($assessment->limitedBy)->toBeNull();
});

it('flags a fixed-rate deposit whose row names no percentage', function (): void {
    installDanishDeposits(['vat' => 'included_at_fixed_rate']);

    $assessment = app(TaxCalculator::class)->assess(drink('10.00', CAN));

    expect(depositOn($assessment))->toBe(['1.00', null])
        ->and($assessment->limitedBy)->toBe(RateLimit::DepositVatUnstated);
});

it('adds the line\'s VAT to a deposit the row states before VAT', function (): void {
    // in_base_at_line_rate: 6 × 1.00 kr. before VAT, 25 % on top = 7.50, of which 1.50 is VAT.
    // Read as included_at_line_rate it would be 6.00 with 1.20 inside.
    installDanishDeposits(['vat' => 'in_base_at_line_rate']);

    $assessment = app(TaxCalculator::class)->assess(drink('60.00', CAN, 6));

    expect(depositOn($assessment))->toBe(['7.50', '1.50'])
        ->and((string) $assessment->tax->getAmount())->toBe('15.00')
        ->and($assessment->limitedBy)->toBeNull()
        ->and(depositOn(app(TaxCalculator::class)->assess(drink('-60.00', CAN, 6))))->toBe(['-7.50', '-1.50']);
});

it('flags a deposit whose row names a VAT treatment this package does not know', function (): void {
    installDanishDeposits(['vat' => 'included_somehow']);

    $assessment = app(TaxCalculator::class)->assess(drink('10.00', CAN));

    expect(depositOn($assessment))->toBe(['1.00', null])
        ->and($assessment->limitedBy)->toBe(RateLimit::DepositVatUnstated);
});

it('pays the deposit back on a return', function (): void {
    installDanishDeposits();

    expect(depositOn(app(TaxCalculator::class)->assess(drink('-60.00', CAN, 6))))->toBe(['-6.00', '-1.20']);
});

it('charges the deposit as published and flags it where the register does not say how it is taxed', function (): void {
    installDanishDeposits(['vat' => null]);

    $assessment = app(TaxCalculator::class)->assess(drink('10.00', CAN));

    expect(depositOn($assessment))->toBe(['1.00', null])
        ->and($assessment->limitedBy)->toBe(RateLimit::DepositVatUnstated);
});

it('refuses a container two classes answer with different amounts', function (): void {
    // Both rows say "every container": the register answers the can twice.
    installDanishDeposits(['conditions' => []]);

    app(TaxCalculator::class)->assess(drink('10.00', CAN));
})->throws(UnresolvedTaxRule::class, 'more than one deposit');

/*
 * Register schema 2.11: the other charges filed per item on all goods. Every one of
 * them names `goods`, so read as the place's own tax any of them would be its VAT
 * rate on everything; they are read only for the item they name.
 */
function installSaleCharges(): void
{
    config()->set('tax.register.store', config('tax.register.store').'/sale-charges');

    $bag = ['fact' => 'packaging.isCarrierBag', 'op' => 'eq', 'value' => true, 'says' => 'carrier bag'];
    $battery = ['fact' => 'product.isSliBattery', 'op' => 'eq', 'value' => true, 'says' => 'car battery'];
    $perItem = static fn (string $type, string $amount, array $predicate, ?string $vat): array => [
        'taxType' => $type, 'basis' => 'per_unit', 'percentage' => null,
        'perUnit' => ['amount' => $amount, 'currency' => 'DKK', 'per' => 'item'],
        'conditions' => [['kind' => 'applies_only_to', 'says' => $type, 'predicate' => $predicate]],
        'vat' => $vat,
    ];

    FakeRegister::at(config('tax.register.store'))
        ->category('goods')->category('goods.beverages', 'goods')
        ->named('eu:DK', 'Denmark')
        ->rate('eu:DK', '25', from: '1990-01-01')
        ->rate('eu:DK', '0', 'standard', 'goods', from: '2021-01-01', extra: $perItem('minimum_price', '4.00', $bag, null))
        ->rate('eu:DK', '0', 'standard', 'goods', from: '2021-01-01', extra: $perItem('carrier_bag_levy', '0.20', $bag, 'outside_scope'))
        ->rate('eu:DK', '10', 'standard', 'goods', from: '2008-01-01', extra: [
            'taxType' => 'deposit', 'basis' => 'percentage', 'perUnit' => null,
            'conditions' => [
                ['kind' => 'applies_only_to', 'says' => 'car battery', 'predicate' => $battery],
                ['kind' => 'excludes', 'says' => 'old battery handed in', 'predicate' => ['not' => ['fact' => 'evidence.oldBatteryReturnedAtPurchase', 'op' => 'eq', 'value' => true, 'says' => 'old battery handed in']]],
                ['kind' => 'recipient_is', 'says' => 'final consumer', 'predicate' => ['not' => ['fact' => 'sale.buyerIsAnEntrepreneur', 'op' => 'eq', 'value' => true, 'says' => 'final consumer']]],
            ],
            'vat' => null,
        ])
        ->install();
}

it('leaves every other item alone: a levy or a floor filed on all goods is not their VAT rate', function (): void {
    installSaleCharges();

    // A plain item states none of the facts: it is not a bag and not a battery, so it is
    // charged 25 % and nothing else, and nothing is flagged as undecided.
    $assessment = app(TaxCalculator::class)->assess(drink('100.00', [], key: 'goods'));

    expect((string) $assessment->tax->getAmount())->toBe('25.00')
        ->and($assessment->charges)->toBe([])
        ->and($assessment->limitedBy)->toBeNull();
});

it('puts a carrier bag levy on each bag, and never the minimum price', function (): void {
    installSaleCharges();

    $assessment = app(TaxCalculator::class)->assess(drink('8.00', ['packaging.isCarrierBag' => true], 2, 'goods'));

    expect((string) $assessment->tax->getAmount())->toBe('2.00')
        ->and($assessment->charges)->toHaveCount(1)
        ->and($assessment->charges[0]->code)->toBe('dk_carrier_bag_levy')
        ->and($assessment->charges[0]->name)->toBe('Denmark carrier bag levy')
        ->and(depositOn($assessment))->toBe(['0.40', null])
        ->and($assessment->limitedBy)->toBeNull();
});

it('charges a deposit stated as a share of the price on the price as charged, to a consumer only', function (): void {
    installSaleCharges();
    $battery = ['product.isSliBattery' => true];

    // 10 % of 1,000.00 net + 250.00 VAT = 125.00; the row states no VAT treatment.
    $consumer = app(TaxCalculator::class)->assess(drink('1000.00', $battery, key: 'goods'));
    $handedIn = app(TaxCalculator::class)->assess(drink('1000.00', [...$battery, 'evidence.oldBatteryReturnedAtPurchase' => true], key: 'goods'));
    $business = app(TaxCalculator::class)->assess(new TaxQuery(
        amount: Money::of('1000.00', 'DKK'),
        pricing: Pricing::Exclusive,
        place: app(JurisdictionRepository::class)->find(new CountryCode('DK')),
        customer: CustomerType::Business,
        seller: new SellerRegistrations(new CountryCode('DK'), [new SellerRegistration(new CountryCode('DK'))]),
        suppliedAt: new DateTimeImmutable('2026-12-01'),
        categoryKey: 'goods',
        facts: new DecisionFacts($battery),
    ));

    expect(depositOn($consumer))->toBe(['125.00', null])
        ->and($consumer->charges[0]->code)->toBe('dk_deposit')
        ->and($consumer->limitedBy)->toBe(RateLimit::DepositVatUnstated)
        ->and((string) $consumer->tax->getAmount())->toBe('250.00')
        ->and($handedIn->charges)->toBe([])
        ->and($business->charges)->toBe([]);
});
