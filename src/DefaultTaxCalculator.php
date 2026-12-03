<?php

declare(strict_types=1);

namespace Cbox\Tax;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Cbox\Geo\Contracts\JurisdictionRepository;
use Cbox\Geo\Enums\TaxRegime as GeoTaxRegime;
use Cbox\Geo\ValueObjects\Jurisdiction;
use Cbox\Geo\ValueObjects\SubdivisionCode;
use Cbox\Geo\ValueObjects\TaxProfile;
use Cbox\Tax\Catalogue\EmptyProductCatalogue;
use Cbox\Tax\Concerns\AppliesSmallBusinessExemption;
use Cbox\Tax\Concerns\AssessesMarginSales;
use Cbox\Tax\Concerns\AssessesOrders;
use Cbox\Tax\Contracts\DepositSource;
use Cbox\Tax\Contracts\EuTerritories;
use Cbox\Tax\Contracts\ExchangeRates;
use Cbox\Tax\Contracts\FlatChargeSource;
use Cbox\Tax\Contracts\MarginSchemes;
use Cbox\Tax\Contracts\MarketplaceRules;
use Cbox\Tax\Contracts\OrderFlatChargeSource;
use Cbox\Tax\Contracts\OrderTaxCalculator;
use Cbox\Tax\Contracts\ProductCatalogue;
use Cbox\Tax\Contracts\PurchaserExemptions;
use Cbox\Tax\Contracts\RegimeRegistry;
use Cbox\Tax\Contracts\SmallBusinessRules;
use Cbox\Tax\Contracts\TaxRateSource;
use Cbox\Tax\Enums\MarketplaceLiability;
use Cbox\Tax\Enums\Pricing;
use Cbox\Tax\Enums\PurchaserExemptionEffect;
use Cbox\Tax\Enums\PurchaserExemptionRoute;
use Cbox\Tax\Enums\PurchaserExemptionStatus;
use Cbox\Tax\Enums\RateLimit;
use Cbox\Tax\Enums\TaxClass;
use Cbox\Tax\Enums\TaxTreatment;
use Cbox\Tax\Exceptions\UnsupportedJurisdiction;
use Cbox\Tax\Regime\UsSalesTaxRegime;
use Cbox\Tax\Register\Reader\CategoryMap;
use Cbox\Tax\Register\Sources\RegisterRateSource;
use Cbox\Tax\ValueObjects\FlatCharge;
use Cbox\Tax\ValueObjects\InvoiceMention;
use Cbox\Tax\ValueObjects\OrderAssessment;
use Cbox\Tax\ValueObjects\PurchaserExemption;
use Cbox\Tax\ValueObjects\SupplyLine;
use Cbox\Tax\ValueObjects\TaxAssessment;
use Cbox\Tax\ValueObjects\TaxOrder;
use Cbox\Tax\ValueObjects\TaxQuery;
use Cbox\Tax\ValueObjects\TaxRate;

/**
 * The engine entry point. Reads the place of supply's tax profile (from geo),
 * selects the regime keyed by its `regimeModule`, and delegates. Deny-by-default:
 * an unmodelled jurisdiction or an unregistered regime is refused.
 *
 * A buyer exemption ({@see TaxQuery::$exemption}) is applied last, as a native
 * override of the regime's verdict: it exempts ONLY a would-be standard-taxed
 * supply, and only when the exemption is valid and covers the taxed jurisdiction.
 * Reverse-charge, not-registered, zero-rated and already-exempt outcomes are left
 * untouched — the regime's precedence wins, exactly as an app-layer decorator over
 * this calculator would behave, but now native.
 */
readonly class DefaultTaxCalculator implements OrderTaxCalculator
{
    use AppliesSmallBusinessExemption;
    use AssessesMarginSales;
    use AssessesOrders;

    public function __construct(
        private RegimeRegistry $registry,
        private TaxRateSource $rates,
        private ?FlatChargeSource $charges = null,
        private ?OrderFlatChargeSource $documentCharges = null,
        /**
         * Resolves your item codes to tax classes. Defaults to one that knows
         * nothing, so an app that never sets an item code behaves exactly as before.
         */
        private ProductCatalogue $catalogue = new EmptyProductCatalogue,
        /** Whether a place's law makes a marketplace liable; null honours no assertion outside the US. */
        private ?MarketplaceRules $marketplace = null,
        /** Resolves the seller's establishment, to recognise an EU-established seller. */
        private ?JurisdictionRepository $jurisdictions = null,
        /** States an invoice's tax in the place's own currency; null states nothing. */
        private ?ExchangeRates $exchangeRates = null,
        /** What a place's rule does for a stated purchaser; null answers every purchaser as anyone. */
        private ?PurchaserExemptions $purchasers = null,
        /** Each state's margin scheme; null refuses every margin election. */
        private ?MarginSchemes $margins = null,
        /** Each member state's small-business exemption; null refuses every claim. */
        private ?SmallBusinessRules $smallBusiness = null,
        /** Tells a territory outside the VAT area from its member state, for a margin sale's export. */
        private ?EuTerritories $territories = null,
        /** Puts the deposit a container carries on its line; null charges none. */
        private ?DepositSource $deposits = null,
    ) {}

    public function assess(TaxQuery $query): TaxAssessment
    {
        // Last, and deliberately so: a fixed charge usually turns on the OUTCOME —
        // Colorado's fee is due on a delivery that contains taxable goods — so the
        // source has to see whether tax was charged before it can answer.
        [$query, $unmapped] = $this->classify($query);

        return $this->flagUnmapped($this->applyDeposits($query, $this->applyCharges($query, $this->assessSupply($query))), $unmapped);
    }

    /**
     * Fill in the class and commodity code from the product catalogue, and report
     * whether the item code was one nothing has mapped.
     *
     * MOST SPECIFIC WINS, and the order is the whole contract: a class stated on the
     * query is an override for the line in hand and is never second-guessed; then
     * the catalogue, keyed by the item code; then whatever the query already
     * carried, which is the shipped default.
     *
     * A stated class is detected by it NOT being the default. That is a real
     * limitation and it is stated rather than hidden: a caller who explicitly passes
     * `TaxClass::GeneralGoods` for a line they mean to be general goods will still
     * have the catalogue consulted. The alternative — a nullable class — would make
     * every existing caller construct a query differently, and the outcome only
     * differs for an item whose mapping is also general goods.
     *
     * @return array{TaxQuery, bool}
     */
    private function classify(TaxQuery $query): array
    {
        if ($query->itemCode === null || $query->itemCode === '') {
            return [$query, false];
        }

        // A stated key is a stated category, as a stated class is.
        if ($query->category !== TaxClass::GeneralGoods || $query->categoryKey !== null) {
            return [$query, false];
        }

        $mapping = $this->catalogue->find($query->itemCode);

        if ($mapping === null) {
            // Still priced, still invoiced — and reported, so the SKU can be found
            // and mapped rather than taxed at the fallback in silence forever.
            return [$query, true];
        }

        // The line's own code still wins: a caller who knows this particular supply
        // is classified differently from the product in general has said so
        // deliberately.
        return [$query->classifiedAs($mapping->class, $query->commodityCode ?? $mapping->commodityCode, $mapping->categoryKey, $mapping->facts), false];
    }

    /**
     * Record on the rate that the class came from a fallback rather than a mapping.
     *
     * Only where nothing else already limits the answer. An assessment that is
     * already flagged ambiguous has a more specific story to tell, and overwriting
     * it with the coarser one would send a reviewer to the wrong remedy.
     */
    private function flagUnmapped(TaxAssessment $assessment, bool $unmapped): TaxAssessment
    {
        if (! $unmapped || $assessment->rate === null || $assessment->rate->limitedBy !== null) {
            return $assessment;
        }

        return $assessment->with(rate: new TaxRate(
            $assessment->rate->percentage,
            $assessment->rate->kind,
            $assessment->rate->source,
            $assessment->rate->confidence,
            $assessment->rate->components,
            RateLimit::ItemUnmapped,
            $assessment->rate->provenance,
            // The tax was computed on this share; the rate on the assessment must say so.
            taxableShare: $assessment->rate->taxableShare,
        ));
    }

    /**
     * A line of a document is assessed WITHOUT its per-supply flat charges.
     *
     * A flat charge is levied on a TRANSACTION, and a document is one transaction.
     * Run through the per-supply path a per-delivery fee was applied once per line,
     * so a two-line Colorado order paid $0.31 twice for a single delivery. The
     * document's own charges come from {@see OrderFlatChargeSource} instead, once.
     */
    protected function assessLine(TaxOrder $order, SupplyLine $line): TaxAssessment
    {
        // CLASSIFIED FIRST, then assessed. This used to call assessSupply()
        // directly, which suppressed the per-supply flat charges correctly and
        // skipped the product catalogue as a side effect — so a document could
        // never resolve a class from an item code, and an unmapped SKU on an
        // invoice raised no ItemUnmapped flag either. The review loop the catalogue
        // exists for reported nothing on exactly the path most invoices take.
        //
        // FanOutOrderCalculator, which wraps a host's own calculator, inherits
        // AssessesOrders::assessLine and DOES classify — so the shipped calculator
        // and the wrapper answered the same document differently, which the trait's
        // docblock says it exists to prevent.
        [$query, $unmapped] = $this->classify($order->queryFor($line));

        // A deposit is owed per item, so unlike a flat charge it goes on the line.
        return $this->flagUnmapped($this->applyDeposits($query, $this->assessSupply($query)), $unmapped);
    }

    /**
     * The tax verdict for one supply: regime, dates, exemption. Everything except
     * the flat charges, which differ between a standalone supply and a line of a
     * document — so this is the part the two paths genuinely share.
     */
    private function assessSupply(TaxQuery $query): TaxAssessment
    {
        return $this->applySmallBusinessExemption($query, $this->assessOrdinarily($query));
    }

    /** The supply under the margin scheme where the seller elected it, else under its regime. */
    private function assessOrdinarily(TaxQuery $query): TaxAssessment
    {
        if ($query->margin !== null) {
            return $this->withExchangeRate($query, $this->stampTaxPoint($query, $this->assessMarginSale($query, $query->margin)));
        }

        $northernIreland = $this->northernIrelandGoods($query);

        if ($northernIreland === null) {
            return $this->assessUnderRegime($query);
        }

        $assessment = $this->assessUnderRegime($northernIreland);

        return $assessment->with(reason: $assessment->reason.' Northern Ireland follows the EU\'s VAT rules for goods '
            .'(Article 8 of the Windsor Framework), at the UK\'s rates; only an XI VAT number makes the customer a business '
            .'there.');
    }

    /**
     * GOODS INTO NORTHERN IRELAND ARE NOT AN EXPORT FROM THE UNION. Under Article 8 of
     * the Windsor Framework the EU's VAT rules on goods apply there: from a seller
     * established in a member state, dispatched from inside the Union, they are an
     * intra-Community distance sale (Art. 33) or, to a buyer with an XI number, an
     * exempt intra-Community supply (Art. 138), and the destination's rate is the UK's.
     * Answered from the GB country code alone, they were zero-rated as an export.
     *
     * The query comes back placed in Northern Ireland as a member state; null for every
     * other supply, which keeps its own place. Services stay outside: the Framework
     * does not reach them.
     */
    private function northernIrelandGoods(TaxQuery $query): ?TaxQuery
    {
        $place = $query->place;
        $postcode = strtoupper(trim($query->postalCode ?? ''));

        if ($place->country->value !== 'GB'
            || ($place->subdivision?->value !== 'GB-NIR' && preg_match('/^BT\d/', $postcode) !== 1)
            || ! CategoryMap::isGoods($this->categoryKey($query))) {
            return null;
        }

        $from = $query->route->shipFrom;
        $home = $this->jurisdictions?->find($query->seller->establishment);

        if ($home === null || ! $home->taxProfile->isEuMember || ($from !== null && ! $from->taxProfile->isEuMember)) {
            return null;
        }

        $member = new Jurisdiction(
            $place->country,
            $place->countryName,
            $place->currency,
            new TaxProfile(GeoTaxRegime::Vat, 'eu-vat', isEuMember: true, isSubFederal: false, requiresRooftop: false),
            new SubdivisionCode('GB-NIR'),
            'Northern Ireland',
        );

        return $query->placedIn($member, $query->customerTaxIdValidated && str_starts_with(strtoupper(trim($query->customerTaxId ?? '')), 'XI'));
    }

    private function assessUnderRegime(TaxQuery $query): TaxAssessment
    {
        $module = $query->place->taxProfile->regimeModule;

        if ($module === null) {
            throw UnsupportedJurisdiction::for($query->place->country);
        }

        $regime = $this->registry->for($module);

        if ($regime === null) {
            throw UnsupportedJurisdiction::for($query->place->country);
        }

        // Freight priced under the state's delivery category waits on THAT category's
        // facts, not on the goods it was delivered with.
        $asked = $regime instanceof UsSalesTaxRegime ? ($regime->deliveryAsOwnSupply($query) ?? $query) : $query;

        return $this->withOpenConditions($asked, $this->withExchangeRate($query, $this->applyExemption($query, $this->applyPurchaser($query, $this->stampTaxPoint($query, $this->exportFromUnion($query, $this->gateCollection($query, $regime->assess($query, $this->rates))))))));
    }

    /**
     * @return list<FlatCharge>
     */
    protected function orderCharges(TaxOrder $order, OrderAssessment $assessment): array
    {
        return $this->documentCharges?->chargesFor($order, $assessment) ?? [];
    }

    /** The deposit the supply's container carries, from the bound source; see {@see DepositSource}. */
    private function applyDeposits(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        return $this->deposits?->withDeposits($query, $assessment) ?? $assessment;
    }

    /**
     * Attach the fixed charges a bound source says this supply attracts.
     *
     * No source bound, or none applicable, and the assessment is returned
     * untouched — which is what every caller got before charges existed.
     */
    private function applyCharges(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        $charges = $this->charges?->chargesFor($query, $assessment) ?? [];

        return $charges === [] ? $assessment : $assessment->with(charges: $charges);
    }

    /**
     * Record the date the assessment resolved against.
     *
     * Stamped here rather than in each regime so the five of them cannot drift, and
     * so a host binding its own regime gets it for free. A regime that already set
     * one keeps it — it knows something the calculator does not.
     */
    /**
     * AN INVOICE IN ANOTHER CURRENCY STILL STATES ITS TAX IN THE PLACE'S OWN. A Danish
     * sale invoiced in dollars owes Danish kroner, converted at the rate in force when
     * the tax became chargeable (Art. 91) — so the rate is looked up on the tax point,
     * for the currency of the place the tax is due in. The assessment carries the rate
     * and converts on demand; nothing is refused where no rate is known.
     *
     * Only where Art. 91 reaches: a place in the Union, and a tax the invoice states.
     * A US sale carried the ECB's rate as though Texas asked for one, and a reverse
     * charge, an exempt sale or one this seller does not collect carried a rate to
     * convert nothing with — which a host then printed as a figure to state.
     */
    private function withExchangeRate(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        $local = $assessment->placeOfSupply->currency;
        $invoiced = $assessment->tax->getCurrency()->getCurrencyCode();

        if ($this->exchangeRates === null || $local === '' || $local === $invoiced) {
            return $assessment;
        }

        if (! $assessment->placeOfSupply->taxProfile->isEuMember || $assessment->tax->isZero()) {
            return $assessment;
        }

        $rate = $this->exchangeRates->rate($invoiced, $local, $assessment->taxPoint ?? $query->on());

        return $rate === null ? $assessment : $assessment->with(exchangeRate: $rate);
    }

    private function stampTaxPoint(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        if ($assessment->taxPoint !== null && $assessment->reportedOn !== null) {
            return $assessment;
        }

        // Each date is filled only if the regime left it unset — a regime that set
        // one knows something the calculator does not.
        return $assessment->with(
            taxPoint: $assessment->taxPoint ?? $query->on(),
            reportedOn: $assessment->reportedOn ?? $query->reportingDate(),
        );
    }

    /**
     * WHO COLLECTS. A regime answers what tax falls on a supply and where; whether it
     * is THIS seller's to charge is a separate question, and outside the United States
     * nothing asked it. A Danish shop billed Norwegian VAT it held no number to remit
     * under, and a marketplace sale was taxed twice — by the platform the law made
     * liable, and by the seller.
     *
     * Asked of the place the regime actually settled on, so the EU's own answers pass
     * untouched: origin under the micro-business relief is the seller's own country,
     * and Art. 45 is the supplier's establishment.
     *
     *  - A consumer supply the caller says went through a marketplace, where the
     *    register says that place's law makes the platform liable on the date: the
     *    platform collects, and the seller charges nothing.
     *  - Otherwise, a seller neither established nor registered there does not
     *    collect. Inside the Union an OSS/IOSS registration covers every member
     *    state, and an EU-established seller stays on the rules its regime applies.
     *
     * The United States is left to its own regime, which gates on state registration,
     * marketplace law and nexus itself. A reverse charge is the customer's to account
     * for, and an export to a territory outside the tax area carries no rate: neither
     * is touched. A supply the RATE made zero-rated or exempt is: whether the seller
     * collects there comes before which kind of nothing it collects, and a seller that
     * files no return there has no zero-rated or exempt line on one either.
     */
    private function gateCollection(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        $place = $assessment->placeOfSupply;

        $rated = $assessment->treatment === TaxTreatment::Standard
            || ($assessment->rate !== null && in_array($assessment->treatment, [TaxTreatment::ZeroRated, TaxTreatment::Exempt], true));

        if (! $rated || $place->country->value === 'US') {
            return $assessment;
        }

        $consumer = ! ($query->isBusiness() && $query->customerTaxIdValidated);
        $liability = $query->marketplaceFacilitated && $consumer
            ? $this->marketplace?->liability($place->country, $query->on())
            : null;

        if ($liability === MarketplaceLiability::Conditioned) {
            // The law deems the platform liable on SOME facilitated sales and this
            // reader has not read which. The seller's charge stands — a seller who
            // charges where the platform owed can refund, and a sale nobody charged
            // is a liability discovered at audit — and the rate carries the caveat so
            // a marketplace can settle it rather than inherit it silently.
            return $assessment->with(rate: $assessment->rate?->qualifiedBy(RateLimit::MarketplaceLiabilityUnread));
        }

        if ($liability === MarketplaceLiability::PlatformOwes) {
            return new TaxAssessment(
                treatment: TaxTreatment::MarketplaceFacilitated,
                net: $query->amount,
                tax: Money::zero($query->amount->getCurrency()),
                gross: $query->amount,
                placeOfSupply: $place,
                rate: null,
                reason: sprintf('%s makes the marketplace liable to collect on a facilitated sale; the seller charges nothing.', $place->country->value),
            );
        }

        if ($this->registeredToCollect($query, $place)) {
            return $assessment;
        }

        if ($place->taxProfile->isEuMember && $query->seller->hasScheme('ioss', $query->on())) {
            return $this->underImportScheme($query, $assessment);
        }

        if ($place->taxProfile->isEuMember && $this->holdsOss($query)) {
            return $this->notRegistered($query, $place, sprintf(
                'The seller\'s OSS registration covers services and goods already inside the Union, not goods imported into '
                .'it, and it is neither established nor registered in %s: it collects nothing, and %s import VAT is due at '
                .'the border. An IOSS registration collects it at checkout on a consignment of up to EUR 150 (Art. 369l).',
                $place->country->value,
                $place->country->value,
            ));
        }

        return $this->notRegistered($query, $place, sprintf(
            'The seller is neither established nor registered in %s, so it collects nothing there: imported goods are '
            .'taxed at the border. Some supplies oblige a non-resident seller to register from the first sale — '
            .'digital services and low-value consignments in most places — and once registered, add it to the '
            .'seller\'s registrations to collect.',
            $place->country->value,
        ));
    }

    private function notRegistered(TaxQuery $query, Jurisdiction $place, string $reason): TaxAssessment
    {
        return new TaxAssessment(
            treatment: TaxTreatment::NotRegistered,
            net: $query->amount,
            tax: Money::zero($query->amount->getCurrency()),
            gross: $query->amount,
            placeOfSupply: $place,
            rate: null,
            reason: $reason,
        );
    }

    /**
     * IOSS COVERS A SMALL PARCEL, NOT A SALE. The Import One-Stop Shop collects the
     * customer's VAT at checkout on distance sales of goods imported into the Union in
     * a consignment of an intrinsic value of at most EUR 150, excise goods excepted
     * (Art. 369l of the VAT Directive). Read as a registration in every member state,
     * it charged German VAT on a EUR 400 parcel the customer then paid import VAT on
     * again at the border.
     *
     * Outside the scheme the seller collects nothing — the import is taxed at the
     * border — and the reason says which condition put it outside. Within it the
     * charge stands, and the reason says what it was measured on.
     */
    private function underImportScheme(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        $place = $assessment->placeOfSupply;
        $country = $place->country->value;
        $from = $query->route->shipFrom;

        $outside = match (true) {
            ! CategoryMap::isGoods($this->categoryKey($query)) => sprintf(
                'The seller\'s IOSS registration covers distance sales of imported goods only (Art. 369l of Council Directive '
                .'2006/112/EC), not services, and it is neither established nor registered in %s, so it collects nothing there. '
                .'A seller established outside the Union declares services to EU consumers under the non-Union scheme (Art. 358a).',
                $country,
            ),
            $this->isExcise($query) => sprintf(
                'IOSS does not cover goods subject to excise duty (Art. 369l of Council Directive 2006/112/EC): the seller '
                .'charges no VAT at checkout, and %s VAT is due on import at the border, with the duty.',
                $country,
            ),
            $from !== null && $from->taxProfile->isEuMember => sprintf(
                'IOSS covers goods imported into the Union (Art. 369l of Council Directive 2006/112/EC); these ship from %s, '
                .'inside it, and the seller is neither established nor registered in %s, so it collects nothing there.',
                $from->country->value,
                $country,
            ),
            default => null,
        };

        if ($outside !== null) {
            return $this->notRegistered($query, $place, $outside);
        }

        $value = $this->intrinsicValueInEuro($query, $assessment);

        if ($value === null) {
            return $assessment->with(
                reason: $assessment->reason.sprintf(
                    ' Collected under the seller\'s IOSS registration, which covers a consignment only up to EUR 150 of '
                    .'intrinsic value (Art. 369l): no %s→EUR rate for the tax date could measure this one.',
                    $query->amount->getCurrency()->getCurrencyCode(),
                ),
                limitedBy: RateLimit::ConsignmentValueUnmeasured,
            );
        }

        if ($value->isGreaterThan(self::IOSS_CONSIGNMENT_LIMIT_EUR)) {
            return $this->notRegistered($query, $place, sprintf(
                'IOSS covers a consignment only up to an intrinsic value of EUR 150 (Art. 369l of Council Directive '
                .'2006/112/EC), and this one\'s is EUR %s: the seller charges no VAT at checkout, and %s import VAT is '
                .'due at the border.',
                $value,
                $country,
            ));
        }

        return $assessment->with(reason: $assessment->reason.sprintf(
            ' Collected under the seller\'s IOSS registration: the consignment\'s intrinsic value, EUR %s, is within the '
            .'EUR 150 limit (Art. 369l of Council Directive 2006/112/EC).',
            $value,
        ));
    }

    /** Art. 369l's ceiling on a consignment's intrinsic value. */
    private const string IOSS_CONSIGNMENT_LIMIT_EUR = '150';

    /**
     * The consignment's intrinsic value in euro: the goods on the document, without
     * delivery and without VAT, converted at the rate for the tax date. Null where no
     * rate converts it.
     *
     * A tax-inclusive price is brought back to its net at this line's own rate — the
     * goods in one parcel almost always share one, and where they do not, the
     * difference is a fraction of a rate on the excess.
     */
    private function intrinsicValueInEuro(TaxQuery $query, TaxAssessment $assessment): ?BigDecimal
    {
        $value = ($query->consignmentValue ?? $query->amount)->abs();

        if ($query->pricing === Pricing::Inclusive && ! $query->amount->isZero()) {
            $value = Money::of(
                $value->getAmount()->multipliedBy($assessment->net->getAmount())->dividedBy($query->amount->getAmount(), $value->getCurrency()->getDefaultFractionDigits(), RoundingMode::HalfUp),
                $value->getCurrency(),
            );
        }

        $currency = $value->getCurrency()->getCurrencyCode();

        if ($currency === 'EUR') {
            return $value->getAmount()->toScale(2, RoundingMode::HalfUp);
        }

        return $this->exchangeRates?->rate($currency, 'EUR', $assessment->taxPoint ?? $query->on())?->convert($value)->getAmount()->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * Goods under excise duty — alcohol, tobacco, and energy products and electricity
     * (Directive (EU) 2020/262) — which IOSS does not cover. Read from the register key
     * where the caller named one, else from the class.
     */
    private function isExcise(TaxQuery $query): bool
    {
        if ($query->categoryKey === null) {
            return in_array($query->category, [TaxClass::Wine, TaxClass::FossilFuel, TaxClass::Gas, TaxClass::Electricity], true);
        }

        return array_any(
            ['goods.beverages.alcoholic', 'goods.tobacco', 'goods.energy.fossil_fuel', 'goods.energy.gas', 'goods.energy.electricity'],
            static fn (string $excise): bool => str_starts_with($query->categoryKey.'.', $excise.'.'),
        );
    }

    private function categoryKey(TaxQuery $query): string
    {
        return $query->categoryKey ?? CategoryMap::keyFor($query->category);
    }

    /**
     * GOODS LEAVING THE UNION ARE AN EXPORT FROM IT. Dispatched from a member state to
     * a customer outside the Union, a supply of goods is taxed where the dispatch
     * begins (Art. 32) and exempt there (Art. 146(1)(a), or (b) where the customer
     * collects them). It was answered as `NotRegistered` in the destination: the right
     * zero, filed nowhere — while the sale belongs on the seller's own return as an
     * export, and the invoice has to cite the exemption (Art. 226(11)).
     *
     * Only what the collection gate, or the US regime, left as not the seller's to
     * collect: a seller registered in the destination charges that country's tax on
     * its own terms. Goods only — a service's place of supply is its own question —
     * from a seller established in a member state, shipped from inside the Union. A
     * shop's US warehouse shipping to a US customer exports nothing.
     */
    private function exportFromUnion(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        if ($assessment->treatment !== TaxTreatment::NotRegistered
            || $query->place->taxProfile->isEuMember
            || ! CategoryMap::isGoods($this->categoryKey($query))) {
            return $assessment;
        }

        $from = $query->route->shipFrom;

        if ($from !== null && ! $from->taxProfile->isEuMember) {
            return $assessment;
        }

        $home = $this->jurisdictions?->find($query->seller->establishment);

        if ($home === null || ! $home->taxProfile->isEuMember) {
            return $assessment;
        }

        $origin = $from ?? $home;

        return new TaxAssessment(
            treatment: TaxTreatment::ZeroRated,
            net: $query->amount,
            tax: Money::zero($query->amount->getCurrency()),
            gross: $query->amount,
            placeOfSupply: $origin,
            rate: null,
            reason: sprintf(
                'EU VAT: goods dispatched from %1$s to a customer in %2$s, outside the European Union, are an exempt export '
                .'(Art. 146(1)(a) of Council Directive 2006/112/EC, or (b) where the customer collects them): no VAT is '
                .'charged, and the sale is declared in %1$s\'s VAT return as an export, with proof kept that the goods left '
                .'the Union. %2$s taxes them on import.',
                $origin->country->value,
                $query->place->country->value,
            ),
            mentions: [new InvoiceMention(
                code: 'export',
                text: 'Exempt export of goods',
                reference: 'Article 146(1) of Council Directive 2006/112/EC',
            )],
        );
    }

    private function registeredToCollect(TaxQuery $query, Jurisdiction $place): bool
    {
        if ($query->seller->isRegisteredIn($place->country, $query->on())) {
            return true;
        }

        if (! $place->taxProfile->isEuMember) {
            return false;
        }

        // An EU-established seller is on the Union's own rules, which its regime has
        // already applied: OSS, the micro-business relief, or destination when no OSS
        // status was stated. Without a repository to tell, it is given the same benefit.
        $home = $this->jurisdictions?->find($query->seller->establishment);

        if ($this->jurisdictions === null || ($home !== null && $home->taxProfile->isEuMember)) {
            return true;
        }

        // OSS collects across the Union from one number — on services (the non-Union
        // scheme) and on goods already inside the Union (the Union scheme). Not on goods
        // imported into it: that is IOSS, up to EUR 150, which the gate asks of the
        // consignment, or import VAT at the border. Read as covering everything, a
        // seller holding both charged checkout VAT on a parcel taxed again on import.
        return $this->holdsOss($query) && ! $this->importedGoods($query);
    }

    private function holdsOss(TaxQuery $query): bool
    {
        return $query->seller->oss?->registered === true || $query->seller->hasScheme('oss', $query->on());
    }

    /**
     * Goods from a seller established outside the Union that do not ship from inside
     * it — an unknown origin is the seller's own, outside.
     */
    private function importedGoods(TaxQuery $query): bool
    {
        $from = $query->route->shipFrom;

        return CategoryMap::isGoods($this->categoryKey($query)) && ($from === null || ! $from->taxProfile->isEuMember);
    }

    /**
     * Rewrite a would-be standard-taxed line to a native `Exempt` assessment when
     * the query carries a valid exemption that covers the place the supply was
     * taxed in. Deny-by-default: no exemption, a non-standard treatment, an
     * expired/not-yet-valid exemption, or one that does not cover the place of
     * supply all leave the regime's assessment unchanged.
     */
    private function applyExemption(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        $exemption = $query->exemption;

        if ($exemption === null || $assessment->treatment !== TaxTreatment::Standard) {
            return $assessment;
        }

        $place = $assessment->placeOfSupply;

        // Tested at the TAX POINT, not at calculation time: a certificate that has
        // since expired was still valid when the supply was made, and a credit note
        // issued today must not retroactively un-exempt it.
        if (! $exemption->appliesTo($place, $query->on())) {
            return $assessment;
        }

        $where = $place->subdivision !== null ? $place->subdivision->value : $place->country->value;

        return new TaxAssessment(
            treatment: TaxTreatment::Exempt,
            net: $assessment->net,
            tax: Money::zero($assessment->net->getCurrency(), $assessment->net->getContext()),
            gross: $assessment->net,
            placeOfSupply: $place,
            rate: null,
            reason: sprintf('Exempt: %s covers %s; standard tax overridden.', $exemption->describe(), $where),
            exemption: $exemption,
            taxPoint: $assessment->taxPoint,
            reportedOn: $assessment->reportedOn,
            // The certificate reference belongs ON the invoice: it is what a buyer's
            // exemption rests on, and what an auditor asks to see beside the zero.
            mentions: [new InvoiceMention(
                code: 'exempt_certificate',
                text: sprintf('Exempt — %s certificate %s', $exemption->type->label(), $exemption->reference),
            )],
        );
    }

    /**
     * WHO IS BUYING. A stated purchaser asks the place's own rule — a charity is
     * exempt in Texas and taxable in Alabama — and only a supply the seller would
     * otherwise charge is asked about: a reverse charge, a zero rate or a sale this
     * seller does not collect has nothing to relieve.
     *
     * Never an assumed exemption. A place that states nothing, a rule whose facts the
     * supply leaves open, or a certificate the seller has not said it holds leaves the
     * ordinary answer, flagged with why. A rule that relieves by refund taxes at the
     * till, as the place does. A purchaser who accounts for the tax itself — a direct
     * pay permit — is charged nothing by the seller, and the tax is still due.
     */
    private function applyPurchaser(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        $purchaser = $query->purchaser;

        if ($purchaser === null || $this->purchasers === null || $assessment->treatment !== TaxTreatment::Standard) {
            return $assessment;
        }

        $place = $assessment->placeOfSupply;
        $where = $place->subdivision !== null ? $place->subdivision->value : $place->country->value;
        $who = str_replace('_', ' ', $purchaser->value);

        if ($assessment->portions !== []) {
            return $assessment->with(
                reason: $assessment->reason.sprintf(' A %s purchaser was stated; a charge split across supplies is not relieved, and is taxed as anyone\'s.', $who),
                limitedBy: RateLimit::PurchaserExemptionUnsettled,
            );
        }

        $facts = $query->establishedFacts();
        $answer = $this->purchasers->for($place, $purchaser, $facts, $query->on());
        $cited = $answer->citation === null ? '' : ' ('.$answer->citation.')';

        if ($answer->status === PurchaserExemptionStatus::NotPublished) {
            return $assessment->with(
                reason: $assessment->reason.sprintf(' The register states nothing for a %s purchaser in %s; taxed as anyone would be.', $who, $where),
                limitedBy: RateLimit::PurchaserExemptionNotPublished,
            );
        }

        if ($answer->status === PurchaserExemptionStatus::DoesNotApply) {
            return $assessment->with(reason: $assessment->reason.sprintf(' %s relieves a %s purchaser only on supplies this is not%s; taxed.', $where, $who, $cited));
        }

        if ($answer->status === PurchaserExemptionStatus::Unsettled || $answer->route === PurchaserExemptionRoute::AtSourceOrRefund) {
            $open = [];
            $unread = [];

            // A fact already stated is not what is missing: Alabama's abatement asks
            // for the chapter AND a limb the register could not read, and naming the
            // chapter again would send the seller after an answer it already gave.
            foreach ($answer->unsettled as $condition) {
                $missing = array_values(array_filter($condition->facts, static fn (string $fact): bool => ! $facts->has($fact)));

                if ($missing === []) {
                    $unread[] = $condition->names ?? $condition->says;
                } else {
                    array_push($open, ...$missing);
                }
            }

            $why = match (true) {
                $open !== [] => ': state '.implode(', ', array_values(array_unique($open))),
                $unread !== [] => ' — it turns on what the register has not read: '.implode('; ', $unread),
                $answer->route === PurchaserExemptionRoute::AtSourceOrRefund => ' — the place chooses relief at the till or by refund, and has not said which',
                default => ' — its rule could not be read',
            };

            return $assessment->with(
                reason: $assessment->reason.sprintf(' Whether %s relieves a %s purchaser on this supply is not settled%s%s; taxed as anyone would be.', $where, $who, $cited, $why),
                limitedBy: RateLimit::PurchaserExemptionUnsettled,
                openFacts: array_values(array_unique([...$assessment->openFacts, ...$open])),
            );
        }

        $relieves = $answer->purchaserAccounts || $answer->effect !== PurchaserExemptionEffect::Taxable;

        if (! $relieves) {
            return $assessment->with(reason: $assessment->reason.sprintf(' %s grants a %s purchaser nothing%s; taxed.', $where, $who, $cited));
        }

        if ($answer->certificateRequired !== false && $facts->get('evidence.holdsExemptionCertificate') !== true) {
            return $assessment->with(
                reason: $assessment->reason.sprintf(
                    ' %s relieves a %s purchaser%s only against %s, which the seller has not said it holds; taxed until it does.',
                    $where,
                    $who,
                    $cited,
                    $answer->certificateForm === null ? 'an exemption certificate' : 'certificate '.$answer->certificateForm,
                ),
                limitedBy: RateLimit::ExemptionCertificateMissing,
                openFacts: array_values(array_unique([...$assessment->openFacts, 'evidence.holdsExemptionCertificate'])),
            );
        }

        if ($answer->route === PurchaserExemptionRoute::Refund) {
            return $assessment->with(reason: $assessment->reason.sprintf(' %s relieves a %s purchaser by refund%s: taxed at the till, reclaimed by the purchaser.', $where, $who, $cited));
        }

        return $this->relievedFor($query, $assessment, $answer, $who, $where, $cited);
    }

    /** The supply as the purchaser's rule leaves it: unchanged in place and amount, relieved of some or all of the tax. */
    private function relievedFor(TaxQuery $query, TaxAssessment $assessment, PurchaserExemption $answer, string $who, string $where, string $cited): TaxAssessment
    {
        $zero = Money::zero($assessment->net->getCurrency(), $assessment->net->getContext());
        $mentions = $answer->certificateForm === null ? [] : [new InvoiceMention(
            code: 'exempt_certificate',
            text: sprintf('Purchaser exemption — %s', $answer->certificateForm),
            reference: $answer->citation,
        )];

        // The purchaser accounts for what is due — a direct pay permit, Alabama's
        // unabated remainder. The tax is real; the seller charges none of it.
        if ($answer->purchaserAccounts) {
            return $this->relieved(
                $assessment,
                $mentions,
                TaxTreatment::ReverseCharge,
                $assessment->net,
                $zero,
                sprintf('A %s purchaser accounts for the tax in %s itself%s; the seller charges none.', $who, $where, $cited),
                [new InvoiceMention(code: 'purchaser_accounts', text: 'Tax to be accounted for by the purchaser', reference: $answer->citation)],
            );
        }

        if ($answer->effect === PurchaserExemptionEffect::Reduced && $answer->rate !== null) {
            $rate = $answer->rate;
            $currency = $assessment->net->getCurrency();

            if ($query->pricing === Pricing::Inclusive) {
                $gross = $query->amount;
                $net = Money::of($gross->getAmount()->multipliedBy(100)->dividedBy($rate->plus(100), 10, RoundingMode::HalfUp), $currency, $assessment->net->getContext(), RoundingMode::HalfUp);
                $tax = $gross->minus($net);
            } else {
                $net = $assessment->net;
                $tax = Money::of($net->getAmount()->multipliedBy($rate)->dividedBy(100, 10, RoundingMode::HalfUp), $currency, $net->getContext(), RoundingMode::HalfUp);
            }

            return $this->relieved(
                $assessment,
                $mentions,
                TaxTreatment::Standard,
                $net,
                $tax,
                sprintf('Taxed at %s%% for a %s purchaser in %s%s.', $rate->__toString(), $who, $where, $cited),
            );
        }

        $deducts = $answer->effect === PurchaserExemptionEffect::ExemptWithDeduction;

        return $this->relieved(
            $assessment,
            $mentions,
            $deducts ? TaxTreatment::ZeroRated : TaxTreatment::Exempt,
            $assessment->net,
            $zero,
            sprintf('%s for a %s purchaser in %s%s.', $deducts ? 'Zero-rated' : 'Exempt', $who, $where, $cited),
            // Art. 151 is an exemption on the invoice either way (Art. 226(11)); that
            // it keeps the deduction is the return's business, which the treatment says.
            [new InvoiceMention(code: 'exempt', text: 'Exempt', reference: $answer->citation)],
        );
    }

    /**
     * @param  list<InvoiceMention>  $certificate
     * @param  list<InvoiceMention>  $more
     */
    private function relieved(TaxAssessment $assessment, array $certificate, TaxTreatment $treatment, Money $net, Money $tax, string $reason, array $more = []): TaxAssessment
    {
        return new TaxAssessment(
            treatment: $treatment,
            net: $net,
            tax: $tax,
            gross: $net->plus($tax),
            placeOfSupply: $assessment->placeOfSupply,
            rate: null,
            reason: $reason,
            taxPoint: $assessment->taxPoint,
            reportedOn: $assessment->reportedOn,
            mentions: [...$more, ...$certificate],
        );
    }

    /**
     * The facts a rate's open conditions wait on, onto the assessment, so a form can
     * ask for them by name rather than a host parsing the reason. Asked of the
     * register's own rate source, which is the one that reads conditions; a host's
     * own source leaves the list as it was.
     */
    private function withOpenConditions(TaxQuery $query, TaxAssessment $assessment): TaxAssessment
    {
        if (! $this->rates instanceof RegisterRateSource || $assessment->rate?->limitedBy !== RateLimit::ConditionsUnevaluated) {
            return $assessment;
        }

        $facts = $query->establishedFacts();
        $open = [];

        foreach ($this->rates->withFacts($facts)->unsettledConditions($assessment->placeOfSupply, $query->categoryKey ?? CategoryMap::keyFor($query->category), $query->commodityCode, $query->on()) as $condition) {
            foreach ($condition->facts as $fact) {
                if (! $facts->has($fact)) {
                    $open[] = $fact;
                }
            }
        }

        return $open === [] ? $assessment : $assessment->with(openFacts: array_values(array_unique([...$assessment->openFacts, ...$open])));
    }
}
