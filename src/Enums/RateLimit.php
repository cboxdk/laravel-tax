<?php

declare(strict_types=1);

namespace Cbox\Tax\Enums;

/**
 * Why a rate is the best available answer rather than the exact one — and what
 * would make it exact.
 *
 * {@see Confidence} says HOW GOOD an answer is. That is enough to decide whether to
 * bill on it and not enough to do anything about it: a caller reading `Derived`
 * learns something is missing but not what, and a warning nobody can act on is a
 * warning everybody filters out.
 *
 * This is the actionable half. Every case names a specific gap and carries the one
 * step that closes it, so an operator reviewing a catalogue can sort by remedy and
 * fix a hundred products with one decision instead of investigating each.
 *
 * Absent (`null`) means the rate is exact for what was asked. That is the common
 * case and it stays cheap: no object, no allocation, nothing to check.
 */
enum RateLimit: string
{
    /**
     * The source rates this heading several ways at once and nothing settled which
     * applies — Hungarian foodstuffs are 5% and 18% simultaneously.
     */
    case HeadingAmbiguous = 'heading_ambiguous';

    /**
     * The state share was returned because nothing resolved the address below the
     * state line. Louisiana's 4.45% against a combined rate reaching 11.45%.
     */
    case NoLocalResolution = 'no_local_resolution';

    /**
     * The line's item code is not in your product catalogue, so it was priced from
     * the fallback class rather than a mapping anybody made.
     *
     * The quietest of these and the one worth surfacing loudest. An unmapped SKU
     * still produces an invoice, at the standard rate, which is right for most
     * products and wrong for exactly the ones a reduced rate exists for.
     */
    case ItemUnmapped = 'item_unmapped';

    /**
     * A band was published for this heading and could not be read. Rare, and it
     * means the published file disagrees with itself.
     */
    case BandUnreadable = 'band_unreadable';

    /**
     * The rate was found by walking UP to a broader classification than the one
     * supplied, because nothing was published at the code that was asked for.
     *
     * A broader code is an inference, never a published fact, and the register has
     * 95 live cases where a shorter code and a longer one beneath it carry different
     * rates in the same country. Austria taxes food at 10% under CN 04 and carves
     * CN 0401 10 out at 4.9%; answering the chapter rate for the subheading is
     * wrong by more than half.
     */
    case ClassificationInferred = 'classification_inferred';

    /**
     * The jurisdiction levies by a BRACKET SCHEDULE and this answer could not be read
     * off it, so it is the per-dollar figure the schedule works out to above one unit.
     *
     * Alabama, Idaho, Maryland and Pennsylvania each publish a table in cents rather
     * than a percentage: 11 to 17 cents is one cent of tax, 18 to 34 is two, and so
     * on, with a per-dollar rate above a dollar. The engine prices a sale by the table
     * where it can; this flag marks where it cannot — a tax-inclusive price, a local
     * share stacked on the state's table, an amount the published table has no row
     * for — and the figure is then within a cent of the table, not on it.
     */
    case BracketSchedule = 'bracket_schedule';

    /**
     * The rate carries conditions narrowing what it reaches, and nothing supplied
     * settled them.
     *
     * A category finds the neighbourhood; the conditions decide the house. The United
     * Kingdom zero-rates agricultural inputs — only seeds and live animals of a kind
     * used for food — and zero-rates food except confectionery. Asked about fertiliser
     * or sweets without saying more, the engine finds the zero rate and cannot tell
     * whether this product is one the condition reaches.
     *
     * Most conditions are published typed — as tariff codes, or as predicates over
     * named facts — and settle the moment the product is described: a commodity code
     * answers every one written in codes, and a fact such as `product.isConfectionery`
     * answers the rest. A condition published only as the statute's words cannot be
     * settled by anything the caller sends. Either way the figure is the best one
     * available, so it is returned and marked rather than withheld.
     *
     * A qualifying condition is flagged wherever it is met; an exclusion is flagged only
     * when the answer came from a broader category than the one asked about, because at
     * the exact category it is usually about something else — Ireland's zero rate on
     * books excludes newspapers.
     */
    case ConditionsUnevaluated = 'conditions_unevaluated';

    /**
     * A US SERVICE priced as taxable because the register publishes no rule for it
     * in this state — not because any rule says it is taxable.
     *
     * US states tax goods unless they exempt them and services only where they
     * enumerate them, so for a service "nothing published" leans the other way from
     * "taxable". Medical care, education, financial services and insurance are
     * published for no state at all yet; a doctor's visit in Kansas City was billed
     * at 9.125% and called authoritative. The figure is kept — it is the direction a
     * customer can be refunded from — and marked as the assumption it is.
     */
    case TaxabilityAssumed = 'taxability_assumed';

    /**
     * A service taxed where it is PERFORMED — a hotel stay, an event, a meal, building
     * work, a journey — priced in the supplier's own country because no performance
     * place was given. Usually right: a German hotel company's hotel is in Germany. A
     * chain with property abroad, an agency selling rooms elsewhere, is not.
     */
    case PerformanceLocationAssumed = 'performance_location_assumed';

    /**
     * Priced at the national rate for a country where the address could still lie in
     * a special territory — Spain (the Canaries, Ceuta, Melilla), Portugal (the
     * Azores, Madeira), Finland (Åland) — because neither a postcode nor a
     * subdivision placed it. A Canary Islands delivery is an export, not 21% VAT.
     */
    case TerritoryUnplaced = 'territory_unplaced';

    /**
     * The law names a different rate for part of this category, and the register
     * declined to file it because it could not say which supplies it covers.
     *
     * Burkina Faso taxes hotel stays at 10% — at APPROVED hotels, which is a fact
     * about the supplier the register has no way to type. Filed against the category
     * it would discount every unapproved hotel in the country, so it is recorded as
     * declined instead, and the category resolves to the standard rate. That rate is
     * right for most sellers and wrong for the ones the law meant, and without this
     * flag nothing told them apart.
     */
    case RateDeclined = 'rate_declined';

    /**
     * The place's law deems a marketplace liable for SOME facilitated sales, and this
     * reader has not evaluated which ones.
     *
     * Article 14a reaches an imported consignment worth at most EUR 150, or goods
     * already in the Community sold by a seller established outside it to a customer
     * who is not a taxable person — 26 member states publish it, each with its own
     * conditions. Treating that as a mandate over every facilitated sale hands the
     * tax to a platform the Directive does not reach; so the seller charges, and this
     * says why that figure may not be the one a platform files.
     */
    case MarketplaceLiabilityUnread = 'marketplace_liability_unread';

    /**
     * Priced from a bare five-digit ZIP that is split between local tax areas, so the
     * rate is one of that ZIP's answers and not necessarily this address's.
     *
     * A ZIP is a mail route, not a tax boundary. Washington's 98001 holds Federal Way
     * and Auburn at 10.4% and unincorporated King County at 10.3%, and from the five
     * digits the store can only return one of them. It used to return it as certain.
     */
    case PostcodeSpansLocalities = 'postcode_spans_localities';

    /**
     * Priced from a postal key in a ZIP that a district drawn over the postal layer
     * reaches, where the district sets a different rate — so the answer is right
     * outside the district and wrong inside it.
     *
     * Nebraska's Good Life Districts set the state's rate at 2.75% inside a boundary
     * no ZIP follows; a ZIP+4 in Elkhorn cannot say whether the address is in Avenue
     * One. Only a point can.
     */
    case DistrictNeedsPoint = 'district_needs_point';

    /**
     * Who accounts for the tax is not settled: a supplier not established in the member
     * state sells to a business there, and the state's rule (Art. 194) turns on facts
     * the supply does not state — whether the customer is registered for VAT in that
     * state, whether a service concerns immovable property, and the like. The answer is
     * the one given before the state's scope was read, and says so.
     */
    case AttributionUnsettled = 'attribution_unsettled';

    /**
     * The caller stated who is buying, and the register states nothing for that
     * purchaser in this place on the date. The answer is the ordinary one — never an
     * assumed exemption — and says so.
     */
    case PurchaserExemptionNotPublished = 'purchaser_exemption_not_published';

    /**
     * The place's rule for this purchaser turns on facts the supply does not state —
     * the organisation's status, what the purchase is for — or on a choice the place
     * has not published, such as whether a member state relieves at the till or by
     * refund. The ordinary answer, flagged with what would settle it.
     */
    case PurchaserExemptionUnsettled = 'purchaser_exemption_unsettled';

    /**
     * The place's rule relieves this purchaser only against a certificate, and the
     * seller has not said it holds one. Taxed as anyone would be until it does.
     */
    case ExemptionCertificateMissing = 'exemption_certificate_missing';

    /**
     * The seller collects under IOSS, which covers a consignment only up to EUR 150
     * of intrinsic value (Art. 369l), and the consignment is priced in a currency no
     * exchange rate for the tax date could bring to euro. The charge stands — it is
     * the seller's own registration, and a refund is recoverable where a sale nobody
     * taxed is not — and says the limit went unmeasured.
     */
    case ConsignmentValueUnmeasured = 'consignment_value_unmeasured';

    /**
     * A separate levy reaches this supply and is not in the figure, because it is not
     * a percentage of the price.
     *
     * Arizona's 911 excise is twenty cents per activated telephone account per month,
     * charged beside the transaction privilege tax on telecommunications. The rate
     * here is the state's own tax, right as far as it goes; the levy is a charge per
     * account the engine cannot put on a sale, and saying nothing would have the
     * figure read as the whole of it.
     */
    case SeparateLevyUnpriced = 'separate_levy_unpriced';

    /**
     * A margin-scheme sale under the per-period method (the Dutch
     * globalisatieregeling, the German Gesamtdifferenz, UK global accounting): the tax
     * is the period's sales less the period's purchases, so ONE SALE HAS NONE OF ITS
     * OWN. The line's tax is zero because no figure exists for it, not because none is
     * due, and the seller works it out on the return.
     */
    case MarginPerPeriod = 'margin_per_period';

    /**
     * A deposit on the container may be owed (Danish pant, German Pfand) and turns on a
     * fact nobody stated: the container's material, volume or reuse, or the beverage's
     * tariff code. None is charged rather than the wrong one.
     */
    case DepositUnsettled = 'deposit_unsettled';

    /**
     * The register files a deposit on this container that the engine does not put on
     * this sale: the seller charges no tax here (reverse charge, export, a supply
     * outside the scope), or the deposit is stated in another currency than the price.
     * Whether the deposit is owed on such a sale is not read yet.
     */
    case DepositUnpriced = 'deposit_unpriced';

    /**
     * The deposit is charged as the register publishes it, and the register does not
     * say whether the member state counts it in the taxable amount (VAT Directive art.
     * 92: Denmark and Germany do, Austria and Poland do not). The VAT inside it is not
     * split out on the charge.
     */
    case DepositVatUnstated = 'deposit_vat_unstated';

    /** The one step that turns this into an exact answer. */
    public function remedy(): string
    {
        return match ($this) {
            self::HeadingAmbiguous => 'Supply the line\'s CN code (goods) or CPA code (services) as commodityCode; '
                .'the source scopes each competing rate to codes, and most codes resolve to exactly one.',
            self::NoLocalResolution => 'Resolve the address below the state line: sync the boundary index for the '
                .'state this answer is for (`tax:data:sync`, with that state among `--state` if you limit them) so a '
                .'ZIP+4 expands into its authorities, or bind a LocalAuthorityResolver for a state the register '
                .'cannot resolve.',
            self::ItemUnmapped => 'Map the item code to a tax class in your ProductCatalogue. '
                .'TaxClass::search() finds the class from the words you already use for the product; '
                .'an empty result means nothing here expresses it, which is itself worth recording.',
            self::BandUnreadable => 'Nothing you can do in your application — the published dataset carries a band '
                .'that is not a rate. Report it against the dataset repository.',
            self::ClassificationInferred => 'Supply the code at the length the register publishes it. Codes run to '
                .'two, four, six and eight digits, and a chapter can disagree with a subheading beneath it — '
                .'so `04` is not a safe stand-in for `0401 10`.',
            self::ConditionsUnevaluated => 'Describe the product: its CN or HS code as `commodityCode` settles every '
                .'condition written in tariff terms, and the register\'s facts (`product.isConfectionery`, …) on '
                .'`facts` — or once, in the ProductCatalogue — settle the rest. CatalogueAudit lists what each '
                .'product needs in each market. A condition published only as the statute\'s words cannot be '
                .'settled by input; read it and decide.',
            self::TerritoryUnplaced => 'Pass the delivery postcode as `postalCode`, or a subdivision on the place: '
                .'it is what tells the mainland from the Canaries, the Azores, Madeira or Åland.',
            self::PerformanceLocationAssumed => 'Pass where the service is performed as `performedAt` — the hotel, the '
                .'venue, the site. It is taxed there, for a business customer as much as for a consumer.',
            self::TaxabilityAssumed => 'Check whether the state taxes this service: most do not tax medical care, '
                .'education, financial services or insurance. Where it does not, record that for the item — a '
                .'taxability source bound ahead of the register, or a buyer exemption — rather than billing the assumption.',
            self::RateDeclined => 'Check whether this supply is the one the law rates differently: the register '
                .'records the rate it declined for this category, with the statute\'s own words, as a `declined_rate` '
                .'rule on the jurisdiction. Where it applies to what you sell, put your own source in front via '
                .'ChainTaxRateSource.',
            self::MarketplaceLiabilityUnread => 'Decide who collects on this sale: read the place\'s '
                .'`marketplace_facilitator` rule, whose conditions carry the statute\'s own words, and where the '
                .'platform is the deemed supplier bill the sale as facilitated by it. Nothing the caller passes '
                .'settles it yet — the conditions are read but not evaluated.',
            self::PostcodeSpansLocalities => 'Pass the ZIP+4, or geocode the street address: this ZIP is split '
                .'between local tax areas and the five digits cannot say which one the address is in.',
            self::AttributionUnsettled => 'State the facts the reason names — on the query\'s `facts`, or once, in '
                .'the catalogue — and pass the customer\'s VAT number as `customerTaxId`: its prefix says which '
                .'member state issued it. The state\'s rule then decides whether the customer or the supplier '
                .'accounts for the tax.',
            self::DistrictNeedsPoint => 'Pass the geocoded point with the ZIP+4 (scheme `zip9+latlng`): a district '
                .'drawn over this ZIP sets a different rate inside its boundary, and a postal key cannot say '
                .'whether the address is inside it.',
            self::PurchaserExemptionNotPublished => 'Nothing you can do in your application: the register holds no '
                .'rule for this purchaser here. Where you know the place relieves it, record the exemption you '
                .'verified as a TaxExemption on the query; the engine will not assume one.',
            self::PurchaserExemptionUnsettled => 'State the facts the reason names on the query\'s `facts` — or once, '
                .'on the order — so the place\'s rule for this purchaser can decide. A choice the place has not '
                .'published, such as relief at the till or by refund, cannot be settled by input.',
            self::ExemptionCertificateMissing => 'Collect the certificate the reason names from the purchaser and keep '
                .'it, then state `evidence.holdsExemptionCertificate` as true. Until then the sale is taxed.',
            self::ConsignmentValueUnmeasured => 'Sync the ECB reference rates (`tax:fx:sync`), or bind an ExchangeRates '
                .'that knows this currency: the consignment is measured against IOSS\'s EUR 150 limit in euro, at the '
                .'rate for the tax date.',
            self::SeparateLevyUnpriced => 'Charge the levy yourself, outside this rate: the register files it beside '
                .'the jurisdiction\'s own tax as a per-unit amount (a `taxType` such as `excise` on '
                .'TaxRegister::rateRecords()), which is owed per account or unit, not per sale.',
            self::MarginPerPeriod => 'Nothing to send: under the per-period method the tax is computed on the '
                .'return, from the period\'s sales and purchases. For a figure per sale, elect the individual method '
                .'for the item, where the state lets the dealer choose.',
            self::DepositUnsettled => 'State the container on the query\'s `facts` — `packaging.material`, '
                .'`packaging.volumeCl` and `packaging.reuse` — and the beverage\'s commodity code, so the deposit '
                .'the place files can decide.',
            self::DepositUnpriced => 'Charge the deposit yourself where it is owed on this sale: the register files '
                .'it (a `deposit` row on TaxRegister::rateRecords()), and the engine does not decide it for a sale '
                .'on which the seller charges no tax, or in another currency.',
            self::DepositVatUnstated => 'Nothing you can do in your application: the register does not yet say how '
                .'the place taxes a deposit. The deposit is charged as published; book the VAT inside it by hand '
                .'until the register states it.',
            self::BracketSchedule => 'Price tax-exclusive where you can: the published table is then applied to '
                .'the sale exactly. A tax-inclusive price, or a local share stacked on the state\'s table, is '
                .'priced at the table\'s per-dollar rate — right for a price, within a cent for a return.',
        };
    }

    /**
     * Whether supplying better INPUT closes it.
     *
     * The distinction a review screen needs: an ambiguous heading and an unmapped
     * item are the caller's to fix by classifying the product, an unresolved
     * locality is the operator's to fix by configuration, and an unreadable band is
     * neither — it is ours.
     */
    public function callerCanClose(): bool
    {
        // ConditionsUnevaluated is closable now that conditions are read: a commodity
        // code or a fact settles every typed one. The few published only as prose are
        // not, and CatalogueAudit says which per product — an enum cannot.
        return in_array($this, [self::HeadingAmbiguous, self::ItemUnmapped, self::ClassificationInferred, self::PerformanceLocationAssumed, self::TerritoryUnplaced, self::ConditionsUnevaluated, self::PostcodeSpansLocalities, self::DistrictNeedsPoint, self::AttributionUnsettled, self::PurchaserExemptionUnsettled, self::ExemptionCertificateMissing, self::DepositUnsettled], true);
    }
}
