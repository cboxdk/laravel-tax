# Changelog

All notable changes to `cboxdk/laravel-tax` are documented here. The format is
based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html) (`0.x`:
minor bumps may carry additive features; patches are fixes and docs).

## [Unreleased]

## [0.25.2] - 2026-12-08

### Added

- `RateRecord` carries what a per-unit row charges: `amount`, `currency` and `per` (1.50 DKK
  per container for a Danish deposit), read from the row's `perUnit`. All three are null for a
  percentage or a bracket table, so a consumer comparing releases can tell a changed deposit
  from an unchanged one. Optional trailing parameters; nothing existing changes.

## [0.25.1] - 2026-12-07

### Fixed

- The rule kind `deposit_not_operating` (register schema 2.11) is reviewed and not applied: it says a
  deposit law exists that nobody charges yet, so a sync no longer names it as a rule the engine does
  not read.

## [0.25.0] - 2026-12-07

### Added

- Register schema 2.11 reviewed. A `carrier_bag_levy` row (Ireland's plastic bag levy)
  and a `single_use_plastic_levy` row (Poland's opłata on cups and food containers) go
  on the line as their own `FlatCharge` (`ie_carrier_bag_levy`,
  `pl_single_use_plastic_levy`), read like a deposit: per item, conditions first, VAT as
  the row's `vat` says.
- A `deposit` row stated as a percentage and no `perUnit` (Romania's 10 % on car
  batteries) is that share of the line's gross.
- Facts a sale does not state default for these reads: `packaging.isCarrierBag`,
  `packaging.isSingleUsePlastic`, `product.isSliBattery` and
  `evidence.oldBatteryReturnedAtPurchase` to false, `sale.buyerIsAnEntrepreneur` to
  whether the customer is a business.

### Fixed

- A `minimum_price`, `carrier_bag_levy` or `single_use_plastic_levy` row filed on
  `goods` is never read as the place's own tax. Read by 0.24, Denmark's 4 kr. floor on a
  carrier bag would have answered every item as a 0 % rate. A `minimum_price` row puts
  nothing on the sale.

## [0.24.0] - 2026-12-05

### Added

- `vat: in_base_at_line_rate` (register schema 2.10): the place counts the charge in
  the taxable amount and states it before VAT, so the line's VAT is added on top.
  The register files it on Belgium's and Denmark's packaging levies (WBTW art. 26,
  momsloven § 27, stk. 2, nr. 1), which stay in the price and add nothing to the sale;
  on a deposit row, 6 × 1,00 kr. at 25 % is charged as 7,50 with 1,50 VAT.

### Changed

- A deposit row whose `vat` names a treatment this package does not know is flagged
  `DepositVatUnstated` instead of being charged as if it held no VAT.

## [0.23.2] - 2026-12-05

### Added

- **Deposits** (register schema 2.10, now reviewed). The register's `deposit` rows —
  Danish pant, one row per class of container with an amount per container — go on
  the supply as a `FlatCharge` (`dk_deposit`), the amount times the quantity, on a
  single supply and on each line of a document. A return pays it back. The container
  is decided by the facts `packaging.material`, `packaging.volumeCl` and
  `packaging.reuse`, and the beverage's commodity code.
- `FlatCharge::$includedTax`: the VAT inside a deposit the place counts in the taxable
  amount at the line's rate (`vat: included_at_line_rate` on the row).
- `vat: included_at_fixed_rate` with `vatPercentage` on a deposit row: the VAT inside the
  deposit at the row's own rate, whatever the line's (Finland's AVL 85 b §: 25,5 %);
  stated only on a sale at the standard treatment. A fixed rate without a percentage is
  flagged `DepositVatUnstated`.
- Contract `DepositSource`, bound to `RegisterDeposits`.
- Limits `DepositUnsettled` (the container is not stated; nothing is charged),
  `DepositUnpriced` (a sale on which the seller charges no tax, or in another
  currency; nothing is charged) and `DepositVatUnstated` (charged as published, the
  VAT inside it not stated).

### Changed

- A `deposit` or `packaging_levy` row is never a category's answer, and never read as
  a percentage levy.

## [0.23.1] - 2026-11-27

### Fixed

- Canadian GST and provincial PST/QST are rounded independently before summing
  the tax, including tax-inclusive prices and credits. Invoice rounding groups
  each levy across its own taxable lines instead of rounding a combined rate.
  HST remains one levy; other countries retain their existing allocation rules.

## [0.23.0] - 2026-11-23

### Added

- **Margin scheme.** `TaxQuery::$margin` and `SupplyLine::$margin` take a `MarginSale`
  (purchase price, class of goods, method): the supply is taxed where the dispatch
  begins, on the margin with the tax inside it, at the rate the state's published rule
  names. It is outside the distance-selling rule and the intra-Community exemption,
  exempt on export from the Union and taxed on export from the United Kingdom. The new
  `TaxTreatment::MarginScheme` says the tax is owed and not stated on the invoice;
  `TaxAssessment::$margin` carries the purchase price and the margin. The per-period
  method returns no tax for one sale (`RateLimit::MarginPerPeriod`).
- **Small-business exemption.** `SellerRegistrations::$smallBusiness` takes the member
  states the seller holds the exemption in, with its turnover there. A supply taxed
  there is exempt, goods to a business in another member state included (Art. 139(1)),
  until the supply that passes the state's threshold.
- Contracts `MarginSchemes` and `SmallBusinessRules`, read from the register's
  `margin_scheme` rules (with `rate`, `export`, `invoice`, schema 2.8.4) and the new
  `small_business_exemption` kind (schema 2.9, now reviewed).
- Refusal reasons `MarginSchemeUnavailable`, `MarginSchemeIneligible` and
  `SmallBusinessExemptionUnavailable`.

### Changed

- `margin_scheme` moved from reviewed to applied in `RuleKinds`.
- `TaxTreatment` has a new case. A `match` over it without a default needs the arm.

## [0.22.10] - 2026-11-23

### Changed

- **Register downloads need a Cbox Tax key.** `TAX_REGISTER_TOKEN` is now a secret
  API key with the `register:read` scope, created in Cbox Tax under Developers → API
  keys. The register refuses its bulk documents without one. Each key gets its own
  marked copy, and the release document read with that key lists the hashes of
  that copy, so `tax:data:sync` and `tax:data:verify` check it as before. A refused
  or missing key now says where to create one.
- **The licence is counted in sellers.** The README, `config/tax.php` and the
  register guide describe the Cbox Tax terms 2.0: any lawful use, a platform or
  marketplace included, within the sellers the plan covers, reported monthly.
  `tax:data:sync` says the same, and a release that states no licence is
  recorded under that wording. Register schema 2.8.3 carries it in the data;
  2.8.3 is a patch, so this package reads it as it reads 2.8.2.
- `sbom.json` regenerated from the lock file (it still listed
  egulias/email-validator 4.0.4).

### Fixed

- **Territory reasons read as one sentence.** A territory outside the EU VAT area
  with no tax of its own (Heligoland, Livigno, Mount Athos) said "no VAT is levied
  applies there and is not computed by this engine". It now says "No VAT is levied
  there.", and French Guiana and Mayotte name the article that leaves them untaxed.
  Territories with their own tax name it: "Swiss VAT applies there and is not
  computed by this engine." Åland now names Finnish VAT, which applies there; it
  was described as VAT-free.

## [0.22.9] - 2026-11-22

### Fixed

- **Freight on exempt goods follows the goods in every US state.** An order of
  groceries or children's clothing with a shipping line refused in 40 states,
  either as "taxable delivery of exempt goods" (Streamlined states publishing the
  charge as included) or "no applicable delivery rule" (states publishing only a
  delivery category, Florida among them). The share delivering exempt goods now
  carries no tax; the share delivering taxable goods is assessed as before.
- **A bare Streamlined delivery exclusion reads its condition.** Iowa, Michigan,
  Nevada, Oklahoma, Utah and Wyoming refused every order with shipping, asking the
  host to confirm `exclusionConditionsMet`, which no API field carried. The matrix
  states the condition itself: the charge is separately stated. A delivery line is,
  unless `delivery.separatelyStated` says otherwise. Kansas's decision takes the
  same default and now asks only for `delivery.label` and
  `delivery.costIsTrueAndReasonable`.

## [0.22.8] - 2026-11-20

### Fixed

- **US nexus answers again in states that qualify another party's threshold.** Every
  threshold rule for a state was checked for unmodelled qualifications before the
  reader picked the remote seller's, so Oklahoma's marketplace-facilitator threshold
  (an election the register has not modelled) refused the whole state's nexus answer.
  The refusal now applies only to the rule a reader answers from: a qualified
  remote-seller threshold, or the EU distance-sales threshold, still refuses.

## [0.22.7] - 2026-11-19

### Fixed

- **Freight in a US state with no sales tax is no longer refused.** In Oregon,
  Delaware, Montana, New Hampshire and Alaska (where no local rate applies) the
  goods are at 0%, which made a shipping line "delivery of exempt goods", a rule
  those states have no reason to publish, so every order with shipping refused. It
  now carries no tax. Freight on exempt goods in a state that does tax still needs
  the state's rule.

## [0.22.6] - 2026-11-19

### Fixed

- **A US shipping line is priced in states that publish a rate for delivery
  instead of a Streamlined delivery rule.** Texas, New York, California, Florida
  and about 30 other states publish `services.delivery` with conditions, not a
  `transport_on_taxable_goods` component, and every order with shipping in them was
  refused with "No applicable delivery rule". Freight on taxable goods is now
  assessed as that category. The facts the order establishes are filled in beneath
  the caller's: the seller charges the delivery, on a line of its own, for taxable
  goods. Freight on exempt goods, and states that publish neither, still refuse.
- **A conditional US exemption reads its conditions.** A category whose rates are
  all exempt or zero, but on conditions, was exempt whatever the facts said:
  California freight stated as not separately stated came back exempt and
  authoritative. The rate now decides, with the conditions read against the facts.
  An open condition is reported as `conditions_unevaluated` with its facts in
  `openFacts`. A relief the buyer must prove, such as medical equipment on a
  prescription, charges the general rate until the evidence fact is stated.
- Freight priced under a delivery category lists that category's open facts, not
  the goods'.

## [0.22.5] - 2026-11-19

### Fixed

- **Goods into Northern Ireland are no longer an export.** Under Article 8 of the
  Windsor Framework the EU's VAT rules on goods apply there, so goods from a seller
  established in a member state, dispatched from inside the Union, to a `GB` address
  with a `BT` postcode (or the subdivision `GB-NIR`) are now assessed as an
  intra-Community supply at the UK's rates: destination VAT (20% standard) or, below
  the EUR 10,000 threshold, the seller's own VAT; to a business with a validated
  `XI` number, an exempt intra-Community supply (Art. 138). A `GB` number does not
  make it one. They were zero-rated as an export from the Union. Services, Great
  Britain and goods shipped from outside the Union are unchanged.
- `ViesValidator` checks `XI` numbers.

## [0.22.4] - 2026-11-18

### Changed

- **Guadeloupe, Martinique and Réunion are charged France's TVA at their own rates
  when the seller is registered in France.** A digital service to a consumer there is
  taxed whoever sells it (CGI art. 259 D) at 8.5% / 2.1% (art. 296), and OSS does not
  reach the departments (art. 296 quater). A seller with a French registration now
  charges the department band, read from the register (`eu:FR:GUADELOUPE` and so on),
  reported under France. A seller without one gets `not_registered` with 0 tax and a
  reason saying it owes that VAT. Goods sent into a department stay zero-rated: import
  VAT and octroi de mer are due at the border. A service to a business there from a
  seller outside France is reverse-charged (art. 283-2). French Guiana and Mayotte
  stay at no VAT. Requires laravel-geo ^0.6.3, which puts the departments' country
  codes (GP, MQ, RE, GF, YT) on the EU VAT engine; before, those codes were refused
  as unmodelled.

## [0.22.3] - 2026-11-17

### Fixed

- **A delivery to France's overseas territories sent as `FR` is no longer charged
  French VAT.** A postcode in Guadeloupe (971), Martinique (972), French Guiana
  (973), Réunion (974), Mayotte (976) or Saint-Martin (97150) is outside the EU VAT
  area under Art. 6(1)(c) of the VAT Directive, and Saint-Barthélemy, Saint-Pierre-
  et-Miquelon and the Pacific collectivities are outside the EU. They are now
  zero-rated as exports, like the Canary Islands, and the reason names the territory.
  A country-level `FR` address with a 97100 postcode was charged 20%. The territories'
  ISO 3166-2 codes (`FR-971`, `FR-GP`, `FR-NC`...) are placed the same way.
- **A country-wide exemption certificate covers an address that names its
  subdivision in a national-VAT country.** A certificate for `ES` did not exempt a
  sale to `ES-M`; only sub-federal places (US states, Canadian provinces) need a
  certificate for the subdivision.

## [0.22.2] - 2026-11-17

### Changed

- **The register is licensed commercially by Cbox, not under PolyForm Internal
  Use.** The licence covers your own business and the companies in its group,
  including commercially. Running a marketplace, a SaaS or another platform where
  other businesses are the sellers needs a licence for that purpose, and the data
  may not be redistributed. `tax:data:sync`, `tax:data:status` and the docs say so.
  See [the register](docs/getting-started/the-register.md#licence).

### Fixed

- **An installed release keeps the licence it was published under.** The compiler
  wrote PolyForm Internal Use into every `manifest.json`, whatever the release said.
  It now copies the release's own `license` block, so a release from before register
  schema 2.8.1 keeps its PolyForm terms. A release that states none gets the Cbox
  terms.

## [0.22.1] - 2026-11-15

### Fixed

- **Harmonised provinces' point-of-sale rebates.** Ontario, Nova Scotia, New
  Brunswick, Newfoundland and Labrador and Prince Edward Island file rebated supplies
  (printed books, children's clothing, Ontario's prepared food) as `combined` rows of
  their own at the federal 5%. The engine read a categorised `combined` row only in a
  US state, so a book in Toronto came back at 13%. It now reads a harmonised
  province's own total for the category, flagged `conditions_unevaluated` while its
  conditions are open, and leaves the harmonised rate standing where the facts refuse
  the row.
- **A price cap governs the exemption it was written for.** The cap was matched up the
  asked key's ladder, so Rhode Island's $250 clothing cap reached diapers, which the
  state exempts on a row of their own, and diapers came back at 7%. It is now matched
  on the category of the row that answered, as the register's own resolver matches it.

## [0.22.0] - 2026-11-14

### Added

- **Separate levies (register schema 2.8).** Some states charge a second tax beside
  their sales tax on the same supply: South Carolina's 5% admissions tax, Virginia's
  5% communications tax, the Texas and Hawaii hotel taxes, Arizona's 911 excise. The
  register files each as a rate row of its own `taxType` (`admissions`,
  `communications`, `lodging`, `excise`). The engine resolves the category in the
  jurisdiction's own tax as before, then adds each levy that names the category as
  its own line. An admission in South Carolina is now 0% sales tax plus 5% admissions
  tax. See [a separate levy](docs/core-concepts/rate-breakdown.md#a-separate-levy-beside-the-tax).
- `taxType` on `RateComponent`, `BreakdownLine`, `AuthorityTotal` and `RateRecord`, as
  trailing optional arguments. It is set on a levy and `null` on the authority's own
  tax.
- `RateLimit::SeparateLevyUnpriced`, for a levy that is not a percentage of the price
  (Arizona's 20 cents per account per month).
- **`read_unstated` records.** The new `UnstatedReadings` contract (bound to
  `RegisterUnstatedReadings`) returns where the register read a place's law for a
  category and found it silent, so a host can tell that from "not yet covered". It
  never changes a rate.
- **Two remote-seller obligation shapes.** The date kind
  `return_due_after_following_filing_period` (Hawaii) and the trigger
  `measurement_window_end` (Connecticut). `ThresholdObligation::$annualReturnMonth` is a
  new trailing optional argument.

### Changed

- A separate-levy row is never a category's answer. Before, such a row made the
  category ambiguous (South Carolina admissions resolved to the 6% general rate,
  flagged), or answered instead of the sales tax, or was dropped. A levy has no
  fallback, so where no row of it names the category it does not apply.
- A levy whose rows disagree at one category, or a levy beside a rate on a share of
  the price or a bracket table, throws `UnresolvedTaxRule`.
- Taxability ignores levy rows when deciding whether the jurisdiction's own tax
  exempts a category. Where it exempts the category and a levy applies, the supply is
  taxable, so the levy is priced and the assessment is `Standard`.
- An order's `taxByAuthority()` and the return aggregator keep a levy apart from the
  same authority's own tax.
- A threshold obligation must be one the schema names: a known action, trigger and
  date kind, with exactly the figures that kind carries, in range. Anything else now
  throws `UnresolvedTaxRule`. Before, an incomplete obligation was dropped and an
  unknown kind was passed through without its figures.

- A category the state's own tax exempts takes no general local share at an address:
  untyped local components and `combined` local rates are left out, and only a local
  row that names the category applies. This was already the rule for a state's own
  statewide local share. A South Carolina admission in Charleston is now 5.00 on
  100.00 (admissions tax only), not the city's rate plus the levy.
- A levy added to a state-level answer whose components are empty leaves them empty,
  so the rate keeps no breakdown (and `taxByAuthority()` stays `null`) rather than
  reporting a state line that omits the localities.
- **Arizona telecom.** The 911 excise row (20 cents per account per month) used to
  answer `services.telecom` and throw `UnresolvedTaxRate`. It is now left out of the
  answer: telecom prices at the 5.6% transaction privilege tax, flagged
  `SeparateLevyUnpriced`.
- **Remote-seller elections.** Under an elected rate (Alabama SSUT, the Texas single
  local rate), a supply that a separate levy names throws `UnresolvedTaxRule`,
  whatever the levy's conditions say. The election covers the sales tax only. A Texas
  room priced under the single local rate came out at 8% sales tax with no hotel tax,
  where 6% hotel tax is due.

## [0.21.0] - 2026-11-13

### Added

- **A share of the price (register schema 2.8).** Some states tax only part of the
  price: Texas taxes data processing, SaaS and hosting on 80% of it, and Arizona
  prime contracting on 65%. The register publishes these as a `taxable_base` rule on
  the `supplied_item`, with a `proportion` and the new `localTaxes` field. A
  resolved rate now carries the share in `TaxRate::$taxableShare` beside the
  statutory percentage, and the tax is computed on it. Texas SaaS in Austin at
  8.25% on $100.00 is $6.60: $5.00 state, $1.60 local. See
  [a share of the price](docs/core-concepts/rate-breakdown.md#a-share-of-the-price).
- `TaxRate::effectivePercentage()`, `taxablePartOf()` and `withTaxableShare()`, and
  a trailing optional `taxableShare` constructor argument.
- `RegisterUsFacts::taxableShare()`, so a remote seller's elected figure keeps the
  share too.

### Changed

- The reader accepts schema 2.8.x. 2.9 and later still refuse, and an unknown field
  on a `taxable_base` rule still refuses.
- `localTaxes: same_share` applies the share to the state and every local tax.
  `localTaxes: unstated` applies it only where the rate is the state's tax alone;
  with any local tax in the stack the rate throws `UnresolvedTaxRule`, because the
  local base is not published. An elected remote-seller figure always includes a
  local part, so it refuses an `unstated` share.
- Breakdown lines on a share report that share of the net as `taxableAmount`.
  Tax-inclusive prices, invoice rounding and returns all use the effective
  percentage, and invoice rounding groups a rate on a share apart from the same
  rate on the whole price.
- A delivery charge on goods taxed on a share refuses, like any taxable delivery of
  partially exempt goods.

### Known gap

- Share rules published without `localTaxes` (Georgia, Kansas, Minnesota and Utah,
  bundled software maintenance) are still not applied, so those supplies are taxed
  on the whole price, as before.

## [0.20.0] - 2026-11-13

### Added

- **One redirect to a trusted origin for register downloads.** The register can now
  send a document to object storage (a short-lived signed URL, such as Cloudflare R2)
  instead of sending the bytes itself. A sync follows that redirect only if all of
  these hold: the target origin is listed in the new `tax.register.redirect_origins`
  (`TAX_REGISTER_REDIRECT_ORIGINS`), it uses https, it is the only redirect, and the
  register published a sha256 for the document. The redirected request does not carry
  the integration token. The bytes are hashed (a section before it is decoded), and if
  the hash differs from the published one the sync stops and nothing is installed. The
  list is empty by default, so every redirect is refused as before. See
  [the register](docs/getting-started/the-register.md#downloads-handed-to-object-storage).
- **Published hashes are read from the release.** On schema 2.7.9 and later, the
  release carries `sha256.regions.{region}` and `sha256.sections.{section}`.
  `tax:data:sync` passes them with each region download and with the `regimes`,
  `categories`, `mappings`, `sources`, `rules` and `standard-rates` sections.
  Boundary files use the `hash` from the boundary listing. Older releases, `coverage`
  and `facts` have no hash and are never taken over a redirect.
- `SectionFetcher::download()`, `json()` and `jsonIfPublished()` take an optional
  published sha256, and the constructor takes `redirectOrigins`. All are trailing
  optional arguments, so existing calls still work.
- `RateSourceUnavailable::refusedRedirect()` and `::integrityMismatch()`.

### Changed

- A refused redirect now names the origin it pointed to and the setting that would
  allow it. It used to say only `HTTP 302`. It is still refused, and still throws
  `RateSourceUnavailable`.
- A document the register serves itself is not checked against its published hash,
  as before. Only a redirected one is.

## [0.19.0] - 2026-11-12

### Added

- **The dataset is a contract.** Everything that reads the register (the rate source,
  nexus, delivery, rounding, sourcing, marketplace rules, purchaser exemptions, the
  boundary resolver, the geocoder, the catalogue audit and `TaxRegister`) now asks
  for `Contracts\RegisterData` instead of the concrete file reader. A host that
  keeps the register somewhere else, a database for one, binds its own
  implementation and the engine reads that. The file store is still the default
  binding and nothing changes for an application that binds nothing. See
  [Your own dataset](docs/extension-points/datasets.md).
- `Register\Reader\DocumentDataset`: an abstract dataset that answers every question
  derivable from a release's small sections, so an implementation only says where
  the release, the sections, the rows and the boundary files are.
- `RegisterData::at()`, `document()`, `shards()`, `codesIn()` and `boundaryPath()`,
  implemented by the file store.
- `Register\Compile\BoundaryCompiler`: the step that turns one published boundary
  artifact into the files the resolver reads, usable on artifacts already on disk.
  `tax:data:sync` runs the same code.
- `RegisterBoundaries::over($dataset)`: the boundary resolver over any dataset.
- `Testing\DatasetConformance`, a trait with one assertion every dataset must pass,
  and `Testing\DatasetComparison`, which walks two datasets and reports every place
  they answer differently, grouped by cause.

### Changed

- `Register\Reader\RegisterDataset` (the file store) now extends `DocumentDataset`
  and implements `RegisterData`. Its constructor, its public methods and its
  container binding are unchanged, so `new RegisterDataset($layout, $pointer)` and
  `app(RegisterDataset::class)` keep working.
- `InstalledRegister` takes the dataset alone. Code passing the store layout and
  pointer positionally still works; code passing them by name must drop them.
- `RegisterBoundaries` accepts a null layout when it is given a dataset (use
  `RegisterBoundaries::over()`); the existing constructor form is unchanged.
- `tax:data:sync`, `status`, `verify`, `activate` and `prune` manage the file store
  and print one line saying so when another dataset is bound, since what they do
  then does not change what a calculation reads.

## [0.18.2] - 2026-11-12

### Fixed

- **An EU seller's goods shipped out of the Union are an export.** Goods dispatched
  from a member state to a customer outside the Union (the UK, Norway, Switzerland,
  the United States) came back `NotRegistered` in the destination: no tax, which was
  right, but nothing put the sale on the seller's own return or the exemption on the
  invoice. They now come back `ZeroRated` in the seller's member state (or the one
  the goods ship from) as an exempt export under Art. 146(1)(a)/(b), with an `export`
  invoice mention citing Article 146(1). This applies only where the seller is not
  registered in the destination, only to goods, and only when they ship from inside
  the Union. It is not an intra-EU consumer sale and does not count toward the
  €10,000 threshold. Services are unchanged.
- **IOSS stops at a €150 consignment.** An `ioss` registration was read as a
  registration in every member state, so a non-EU seller charged German VAT on a
  €400 parcel that the customer then paid import VAT on again at the border. IOSS now
  covers only goods imported in a consignment of an intrinsic value of at most €150,
  excise goods excepted (Art. 369l). Above that, or for excise goods, services, or
  goods shipped from inside the Union, the answer is `NotRegistered` and the reason
  names the condition. Within it, the reason states the consignment's value in euro.
  The consignment is the document's goods lines without delivery, measured net of VAT
  and converted to euro at the `ExchangeRates` rate for the tax date.
- **OSS does not carry an imported parcel either.** For a seller established outside
  the Union, an `oss` registration (or `OssStatus::$registered`) now covers services
  and goods shipping from inside the Union, not goods imported into it. A seller
  holding both OSS and IOSS was still charged on the €400 parcel.

### Added

- `TaxOrder::consignmentValue()`, and an optional `consignmentValue` on `TaxQuery`
  (filled by `TaxOrder`).
- `RateLimit::ConsignmentValueUnmeasured` (`consignment_value_unmeasured`): an IOSS
  charge whose consignment could not be converted to euro for want of a rate. The
  charge stands and is flagged.

## [0.18.1] - 2026-11-09

### Changed

- **Every outbound call has a short, explicit timeout.** The VIES, HMRC and ABN
  validators used the HTTP client's 30-second default, and they run on the pricing
  path when a tax ID is not cached. They now connect within 3 seconds and finish
  within 6 (`tax.vat_id.connect_timeout`, `tax.vat_id.timeout`). Geocodio defaults
  to 3 and 5 instead of 30 (`tax.geocodio.*`). The register and ECB syncs, which run
  from the console, gain `connect_timeout` keys (default 5) and a configurable
  `timeout` (`tax.register.timeout`, 120; `tax.exchange_rates.timeout`, 60). A
  missing or non-positive value falls back to the default, so an older published
  config keeps working.

### Added

- **A registry that is down is not asked again straight away.** After a timeout,
  a failed connection, a 5xx or a 429, the validator answers inconclusive for that
  registry and country for `tax.vat_id.unavailable_backoff` seconds (default 60, `0`
  disables) without a network call, so an outage costs one timeout per country
  rather than one per request. It is held in the cache store named by
  `tax.vat_id.backoff_store`. Valid and invalid answers are unchanged, and the
  backoff never trips on an answer. See
  [Tax-ID validation](docs/extension-points/vat-id-validation.md#timeouts-and-registry-outages).

## [0.18.0] - 2026-11-07

### Upgrade

Configure tax.register.token on the server before register fetch/compile. Requests without a token fail closed. Local compiled tax calculation remains offline. Do not expose integration credentials to clients.

### Changed

- Register downloads now require the server-side `TAX_REGISTER_TOKEN`. Missing credentials fail closed; downloads refuse redirects and artifact URLs outside the configured origin. Install the matching Cadastre integration credential before syncing a register.

## [0.17.8] - 2026-11-01

### Added

- **What a category already says is read.** The register publishes, per category,
  the facts choosing it asserts — candy is confectionery, prepared food is in a form
  ready to eat, a book is a book — and the engine now fills them beneath the caller's
  facts on every register lookup, nearest category first; a stated fact outranks
  them. A food zero rate that excludes confectionery answered 0 for candy because
  nobody had said candy is confectionery. On release 366 this moves Monaco and New
  Caledonia candy to the standard rate, settles ebook rates in Monaco and Åland, and
  clears or adds a flag on a dozen more.

### Fixed

- **Invoice rounding worked only in the US.** `RoundingScope::Invoice` reached the
  US regime and no other, so a plan at 49.00 less 4.90 and 44.10 of discount came to
  -0.01 of Danish VAT on a sale of nothing. The EU, national, Canadian, Indian and
  Malaysian regimes now honour it: half-up at the money's precision, once per rate
  over the document. Line rounding stays the default and its figures do not change.
- **A row standing on presumption lost to one waiting on a qualifying fact.**
  Massachusetts exempts candy unless sold as a meal and taxes it only as a meal; with
  nothing said, both rows were open and the disagreement charged the general rate on a
  bag of sweets. An open exclusion is presumed to be about another sale, so where
  exactly one figure among a category's own rows stands on that presumption, it is the
  answer; rows open on qualifying conditions on both sides still answer the general
  rate, flagged. Rows scoped to a tariff code take no part without a code. On release
  366 this moves six answers: Kentucky medical services to 0, Vietnamese books to 5%,
  Tajik education to 5%, and three Hawaii answers lose a needless flag.
- **A relief's local half was added to the general rate.** Virginia files prepared
  food twice on the same open facts — exempt from the state share with a 1% local
  share in its place if it is SNAP food from a grocery, at the general rate if it is a
  meal. Told nothing, the state answers with its general rate, which already carries
  the local share, and the grocery 1% was added on top: 6.3% on a hot meal. A local
  share filed for a category on a condition nobody has settled now stands only beside
  a band answer that is itself a relief.

## [0.17.7] - 2026-10-04

### Added

- **`TaxAssessment::$openFacts`**: the facts an answer waits on, by the register's
  names, so a form can ask for them instead of a host parsing the reason. Filled for
  a rate whose conditions are open (`ConditionsUnevaluated`), a purchaser rule
  (`PurchaserExemptionUnsettled`), a certificate not yet held
  (`evidence.holdsExemptionCertificate`) and an unsettled reverse charge
  (`AttributionUnsettled`). Only what is still missing; a stated fact is not listed.
- **`RateKind::Increased`**, for a band above the standard rate. The register files
  29 of them — Maine's 8% on prepared food, Connecticut's 7.35% on meals, India's
  40% — and the engine called every one `Reduced`. A host matching on `RateKind`
  without a default arm needs one more.

### Fixed

- **A provincial relief on the buyer was never held back in Canada.** A province
  files no band of its own, only its share (British Columbia's 7% PST), so a relief
  held on the buyer found no general rate and kept the exemption: residential gas in
  BC came out at the 5% GST alone. The share is now the general answer, flagged. On
  release 360 six answers move: residential energy in Manitoba and Saskatchewan, and
  the provincial prescription-drug relief in BC, Manitoba and Quebec, until the
  prescription is shown.
- **One buyer-side branch held back a relief the seller could claim.** A relief is
  held back on the buyer only when every way its conditions could still hold needs a
  buyer fact. Luxembourg exempts medical care by a doctor (the seller's to state) or
  paramedical care on a prescription (the buyer's), and the prescription branch held
  back the doctor's exemption. `all` needs each part, so one buyer-side part still
  holds it; `any` needs one, so a seller-side part is enough. A limb the register
  could not read decides nothing either way. On release 360 this moves 55 answers,
  all down to a relief with a path on the seller's side; none goes up.
  `UnsettledCondition::$awaitsBuyer` carries the reading.
- **A Union-wide marketplace rule was invisible.** `marketplace_facilitator` was read
  member state by member state, so Article 14a held once at the Union (`eu`) reached
  no EU sale. The member's own rule is read first, then the regime's.
- **A local rate's conditions were ignored.** Where a locality files more than one
  rate on a condition — Illinois' Metro East districts publish a higher combined rate
  for a retailer liable for the district tax and a lower one for a retailer who is
  not — the engine took whichever row came first. A false condition now removes a
  local row; rows that still disagree answer the higher, flagged
  `ConditionsUnevaluated`, never the lower — and what would settle it is on
  `openFacts` and in a catalogue audit with the rest. No answer in release 360 moves.
- **Several rows granting one relief were read as the first one.** Maryland exempts
  residential electricity three ways at one rung, and only the first row's
  conditions were asked, so whether the relief was held back depended on the order
  the register listed them. The relief now stands if any agreeing row can — one that
  holds, else one open only on the seller's side — and is held back only when every
  one waits on the buyer.
- **A purchaser rule asked the caller whether a supply was goods or a service.** The
  register's EU purchaser rules (Germany's UStG § 4 Nr. 7, France's CGI 262-00 bis)
  ask `supply.isGoods` and `supply.isService`, which the line's category already
  answers, and the engine left them unknown unless stated. They are now filled from
  the category beneath the caller's facts, for purchaser rules and rate conditions
  alike; a stated fact wins. No rate in release 345 moves.

## [0.17.6] - 2026-10-03

### Changed

- **A relief that turns on the buyer applies only once it is shown.** A rate whose
  open condition asks who is buying, what for, or what evidence the seller holds
  (`recipient.…`, `use.…`, `evidence.…`) no longer applies on an unknown: the general
  rate does, flagged `ConditionsUnevaluated` with the facts that would settle it — the
  way Avalara and Stripe treat an exemption by entity or use. The United Kingdom's
  zero rate on mobility aids for a disabled person's own use now charges 20% until
  that is stated. Conditions that describe the product keep the rate, flagged, as
  before: the category is the seller's claim about what it sells. Against release
  343 this moves 100 of 60 242 category answers and no grocery, book or exempt EU
  service.

### Fixed

- **North Carolina telecommunications priced at 4.75% instead of 7%.** A total a US
  state files for a category (`combined`, at `services.telecom`) replaces its own
  share and every local one; it was read as a local share and skipped.
- **Virginia prepared food priced at 6.3% instead of 5.3%.** A local share filed for a
  broader category — the 1% statewide grocery share at `goods.food` — was climbed
  into from a subcategory the register taxes at the general rate, and added on top of
  a general rate that already carries the local one. The same shape put a city's
  reduced food rate on prepared food in a stacked address.
- **A rate limit ended a sync part-way.** The register allows 120 requests a minute
  per address, shared by every sync from it — several servers deploying at once, a
  deploy and its scheduler. A 429 threw and left that sync unfinished. A 429 or 503 is
  now waited out as `Retry-After` asks, up to a minute a time and four tries a request.

## [0.17.5] - 2026-10-03

### Added

- **`RateRecord::$atGeneralRate`**: true where the source said only that the category
  is taxable and the register copied in the jurisdiction's general rate (schema 2.6.8).
- **A testing seam for the geocoder.** `InteractsWithTax::fakeGeocodio($answer)` binds
  the real Geocodio adapter, built from `tax.geocodio.*`, against a faked API that
  answers with a response body or an HTTP status — for a test that sets the key after
  boot, when the provider has already declined to bind one.
  `GeocodioGeocoder::configured($app, $key)` builds the same adapter without
  reaching for the register's internals.
- **`NexusThreshold::$note`**, the register maintainer's note on the threshold.
- **Exemptions by purchaser.** `TaxQuery::$purchaser` and `TaxOrder::$purchaser` state
  who is buying (`PurchaserType`: the Streamlined certificate's reasons and the four
  Art. 151 purchasers), and the place's own `purchaser_exemption` rule decides: exempt,
  zero-rated with deduction, taxed at a reduced rate, or charged nothing because the
  purchaser accounts for the tax. A certificate the rule requires is read from
  `evidence.holdsExemptionCertificate`. A place that states nothing, a rule whose facts
  are missing or a certificate not held leaves the ordinary answer, flagged
  `PurchaserExemptionNotPublished`, `PurchaserExemptionUnsettled` or
  `ExemptionCertificateMissing`. Never an assumed exemption. Reads register schema
  2.7.
- **`TaxOrder::$facts`**: facts about the whole document, stated once and given to
  every line; a line's own fact wins.

### Fixed

- **A fact name with a digit was refused.** `DecisionFacts` rejected names such as
  `recipient.federalIncomeTaxExemptUnderIrc501c`, so a host could not state a fact
  the register asks for.
- **`NexusThreshold::$says` was the register's note, not the law's words.** v0.17.4
  filled it from the provenance note, which quotes the source and then explains how
  the register read it ("The register has no field for that measure …") — a host
  showing it as the law showed internal commentary to its customers. `says` now
  carries only a verbatim quotation the register publishes apart from its note, and
  is null until it does; the note moves to `note`.

## [0.17.4] - 2026-10-03

### Added

- **`NexusThreshold` carries what the threshold measures, in words.** `measuredOver`,
  `counts`, `basis`, `says` (the law's sentence) and `source` (the register's source
  key) — a host showing a threshold no longer reads the register directly for them.
- **Geocodio timeouts are configurable.** `tax.geocodio.timeout` and
  `tax.geocodio.connect_timeout` (`GEOCODIO_TIMEOUT`, `GEOCODIO_CONNECT_TIMEOUT`)
  bound each request, so a checkout no longer waits on the HTTP client's 30-second
  default — and a host no longer rebinds the geocoder to set them.

### Fixed

- **A US sale carried the ECB's rate as an Art. 91 conversion.** The exchange rate was
  attached wherever the invoice and the place differed in currency, so a Danish
  seller's kroner invoice to Texas — not registered there, no tax — answered
  `taxInLocalCurrency()` with USD 0.00, and a host printed "state the tax in USD at the
  ECB rate". The rate is now attached only inside the Union and only where the
  invoice states tax; a reverse charge, an exempt or zero-rated sale, or one the
  seller does not collect carries none, and an order converts around those lines.

## [0.17.3] - 2026-10-03

### Fixed

- **A Texas lookup decoded the whole state's polygons, past a 128 MB memory limit.**
  Every lookup read and decoded the state's polygon layer — 8.4 MB of GeoJSON for
  Texas, some 236 MB as PHP arrays, 98 ms — including a ZIP-only lookup that never uses
  it. A ZIP lookup now reads no polygons at all (7 MB, 8 ms on release 339). A sync
  splits each polygon layer by feature with an index of bounding boxes, and a point
  lookup decodes only the features whose box holds the point (13 MB, 9 ms in Austin).
  **Re-run `php artisan tax:data:sync` after upgrading**: a store compiled before
  this has no index, and its point lookups still read the whole file.

## [0.17.2] - 2026-10-03

### Fixed

- **An address in a state with no sales tax was flagged.** Oregon asked with a ZIP —
  and Delaware, Montana, New Hampshire — went down the address path, found no
  boundary file to resolve and came back `NoLocalResolution`, a remedy nobody could
  act on, on every sale there. A state with no local authorities has nothing below the
  line to resolve, with an address or without. The remedy text no longer names Kansas
  as if it were the state asked about.

### Added

- `RegisterCategory` carries the register's `description`, `regions` and `cites`.

## [0.17.1] - 2026-10-03

### Fixed

- **A threshold obligation's fixed date was dropped.** `next_calendar_date` names a
  month and a day — North Macedonia's "by 15 January" — and only a count was read, so
  a host got the kind with no date. `ThresholdObligation` now carries `month` and
  `day` — which Pennsylvania's "1 April of the year after" (schema 2.6.7) needs too.

## [0.17.0] - 2026-09-28

### Added — who accounts for the tax, by the member state's own rule

- **A supplier not established in a member state, selling to a business there, is
  answered by that state's rule (Art. 194).** The engine reverse-charged every such
  supply, citing Art. 196. The register now publishes each state's rule with
  conditions, and they differ: Germany reverses work deliveries and services by
  foreign businesses but not plain deliveries of goods, so those are the supplier's to
  charge — or `NotRegistered` without a German number. A reverse charge cites the
  state's provision (`§ 13b UStG`). `AttributionRules` is the contract.
- **What the query establishes, the engine states:** goods or service, whether a
  service falls under the general rule for a business (Art. 44), whether the supplier
  is registered in the state, and — new, `customerTaxId` on `TaxQuery` and
  `TaxOrder` — whether the customer's validated VAT number was issued there. A number
  from another state leaves that unknown, never "no".
- **An unsettled answer says so.** Where the facts do not settle the rule, the answer
  is the reverse charge as before, flagged on the assessment itself:
  `TaxAssessment::$limitedBy` is `AttributionUnsettled`, which
  `OrderAssessment::needsReview()` and `limits()` now read beside every rate's.

### Fixed

- **Goods that never leave the state were called an intra-Community supply.**
  Shipped from a German warehouse to a German business, they are a domestic supply,
  and the invoice no longer says "Exempt intra-Community supply (Art. 138)". An
  unknown origin keeps the cross-border reading.

## [0.16.0] - 2026-09-28

### Fixed — rule kinds nobody read

- **Every kind of rule the register publishes is now accounted for.** The engine read
  nine of the thirteen kinds it publishes and ignored four without saying so. It now
  keeps the list: a kind is applied, or set aside with the reason written down, and
  `tax:data:sync` names any kind in neither list. A check against the live register
  fails on one.
- **A sale too small to tax is not taxed.** Colorado (17¢), Idaho (11¢) and Maryland
  (19¢) publish a `minimum_taxable_sale`, and it was charged anyway. It is read on the
  sale: `TaxOrder` gives each line's query the order's total as
  `TaxQuery::$saleAmount`, so two 10-cent items are one taxable 20-cent sale.
  `UsTaxFacts` gains `minimumTaxableSale()` — an implementation of your own needs it.
- **A local tax written as its own table is read on its own.** Pennsylvania's 1% local
  tax is ten cents on each exact $10 (61 Pa. Code § 60.16), computed apart from the
  state's table and added. A table's whole unit can now be more than a dollar
  (`every`), and where every share of a stack has a table the total is the tables
  added (`CombinedTaxTable`) — exact, not flagged. `TaxRate::$schedule` is a `TaxTable`.
- **Set aside, with reasons:** the EU margin scheme (it needs the purchase price and
  the seller's election), who collects a local tax (filing, not price), and Art. 194
  (the published rules do not say which supplies they cover).

### Added — tax in the place's own currency

- **An invoice in another currency states its tax in the place's own.** A Danish sale
  invoiced in euros owes kroner, converted at the rate in force at the tax point
  (Art. 91). The assessment carries that rate (`TaxAssessment::$exchangeRate`, an
  `ExchangeRate` naming its source and date) and converts on demand
  (`taxInLocalCurrency()`); an order converts its total once
  (`OrderAssessment::taxInLocalCurrency()`), so rounded lines cannot drift from it.
- **`ExchangeRates`** is the contract behind it. The shipped `EcbExchangeRates` reads
  the European Central Bank's reference rates from local disk, fetched by
  `php artisan tax:fx:sync`; nothing is fetched while pricing. Where no rate is known
  for the date, nothing is converted and nothing refused.

### Fixed — a state that writes its tax as a table is priced by the table

- **Alabama, Idaho, Maryland and Pennsylvania were priced by percentage.** Each
  publishes its tax as a table in cents, and Maryland's statute states the tax as the
  table: on $1.34 it is 9 cents, where 6% rounded is 8. The engine priced all four at
  the table's per-dollar figure and flagged it everywhere. The rate now carries the
  table (`TaxRate::$schedule`, a `BracketSchedule`), and a tax-exclusive sale is priced
  by it — exact, authoritative, no flag.
- **The table is read on the sale, not the line.** An order's lines priced by one table
  are summed, the table read once, and the tax shared back by amount: two $0.40 lines
  are one $0.80 sale at 5 cents, not 3 and 3.
- **Where it cannot be read, it still says so.** A tax-inclusive price, a local share
  stacked on the state's table (Allegheny, Philadelphia), or an amount the published
  table has no row for is priced at the per-dollar figure and flagged
  `BracketSchedule`, as before.

### Added — the register's public face

- **`TaxRegister`** is what an application may ask the installed register directly:
  the release the engine prices with (`RegisterRelease`), its category vocabulary
  (`RegisterCategory`) and `assertCategoryPublished()`, what a US state needs to be
  resolved (`LocalResolution`), the EU's distance-sales threshold
  (`DistanceSalesThreshold`, both periods, as published), and the rate records a
  release files for a place (`RateRecord`) — for the installed release or an older one
  still on disk, so a host can show what changed between two.
- **What the version number promises** is written down in
  [Public API](docs/core-concepts/public-api.md). The register's reader, store and
  compiler are marked `@internal`: an application that read `RegisterDataset` directly
  moves to `TaxRegister`, which does not change with the store's format.

### Documentation

- Most products need no category: general goods at the standard rate is the default
  and carries no flag. A product the law rates differently needs its category, and
  nothing in the engine notices when it is missing.

## [0.15.1] - 2026-09-25

### Changed

- **No class is sealed.** Forty-eight classes were `final` by habit, with nothing to
  say which were meant to be — the register adapters among them, so a host could
  neither subclass one to change a method nor mock it. Unsealing breaks no caller, and
  an architecture test now fails the build if a class is sealed again.
  `RegisterRateSource::withFacts()` declares `self`, as its contract does: it builds a
  `RegisterRateSource`, which a subclass would not be.

### Development

- **Rector** runs in `composer qa` as a dry run (`composer refactor` applies it): the
  PHP 8.4, dead-code, code-quality and type-declaration sets, with the rules that would
  trade the code's reading order or remove a deliberate guard skipped and the reason
  written beside each.
- **PHPStan level 10**, written as a number, now also covers `bin/` and `config/`. The
  licence and SBOM scripts read `composer.lock` typed at the JSON boundary; the SBOM
  they write is byte-identical.
- **The reference corpus names its cases when one fails.** Each assertion was given a
  label as a second argument to `expect()`, which takes one — so a failure never said
  which case, release or source it was. The label is on the matcher now.

## [0.15.0] - 2026-09-25

The register is the only data source. An application on 0.14 or earlier cannot
sync any release published since 18 September; read
[Upgrading from 0.9](docs/getting-started/upgrading.md) before deploying — several
numbers move with no change on your side.

### Added — register schema 2 and category keys

- **Schema 2.0–2.6 is read.** Every release since 18 September was refused, and the
  refusal said "re-run". Rates, jurisdictions, regions and boundary format 3 are
  unchanged in schema 2; its additions are each handled on purpose, below. An
  unsupported schema now says what to do: pin a supported release, or upgrade.
- **Published decisions are evaluated.** Schema 2 states a conditional rule as a
  tree over named facts. A three-valued interpreter reads the whole published
  grammar and nothing else: an absent fact is unknown, never false, and anything
  outside the grammar refuses. Kansas publishes its delivery rules this way — the
  bare `included` flag is gone — so without it every Kansas delivery refused. Facts
  arrive on `DeliveryCharge::$facts` under the register's names; a satisfied
  decision needs no `exclusionConditionsMet`, and an unknown one refuses and names
  every fact it needs. `DeliveryRules::included()` is now `treatment()`.
- **Threshold operators** reach the nexus hint — "more than $500,000" against
  "$500,000 or more". `obligations`, `measurementRules` and
  `unresolvedQualifications` are reviewed and not applied: they no longer stop a
  compile, and a rule carrying one refuses when read.
- **Ask by the register's own category key.** `TaxQuery::$categoryKey` and
  `SupplyLine::$categoryKey` take a key such as `services.education` or
  `goods.medical_equipment.prosthetic`. The register publishes 182 categories and
  `TaxClass` reaches 47; 103 of the rest carry live rates — education in 77
  jurisdictions, insurance in 67, restaurant service in 36. A key the installed
  release does not publish is refused with `UnknownCategory`, naming what is
  nearby. `category` still governs place of supply, derived from the key when left
  at the default. `CategoryKeyedRateSource` and `CategoryKeyedTaxability` are
  optional capabilities; the chain and the cache pass keys through.

### Fixed — conditions on a rate are read, at every category

- **A qualifying condition was ignored at the category asked about.** The United
  Kingdom zero-rates agricultural inputs only for seeds and food animals; fertiliser
  filed there came back 0%, authoritative, because conditions were read only when the
  engine climbed to a broader category. In release 274, 1,625 of 5,955
  category-scoped rates carry such a condition. No figure changes for a caller who
  supplies nothing new — those answers are now `Derived` with
  `RateLimit::ConditionsUnevaluated`, as they always should have been. An exclusion at
  the exact category is still left unflagged: Ireland's zero rate on books excludes
  newspapers, and a book is not a newspaper.
- **Conditions are evaluated.** The register's typed predicates are read in full —
  boolean, enum and numeric facts, `prefix_in` on tariff codes, `all`, `any`, `not`
  and `unsettled` — three-valued, so an absent fact is unknown and never false. A
  true predicate means the rate applies **for every kind of condition**: the register
  writes an exclusion already negated (`not(product.isConfectionery)`), and the kind
  only describes the clause. All true, the rate applies; any false removes it and the
  ladder carries on to the rate that does apply. A first reading that dropped the rate
  when an `excludes` was true inverted 549 conditions on 387 rates — the UK zero rate
  on sweets and 20% on bread — and never left the branch. A bare code list on an
  exclusion states no direction and is not read.
- **A commodity code settles conditions written in codes.** `classification.cnCode`
  and `classification.hsCode` are derived from the line's code, so a product
  classified once for customs answers them in every market.

### Added — what the register says about resolving below the state line

- **`absence`: a point outside every polygon can be "no local tax".** Where the
  register lists no code its artifacts leave unplaced that is in force on the supply
  date, a point in no polygon is the state rate, authoritative. The list is dated —
  a Texas district starting 1 October blocks the claim from that day, not before — so
  an installed store cannot go stale against a new quarter, and a backfill reads the
  claim as it stood. A ZIP missing from a postal file is never read this way.
- **`resolution`: county-name resolution comes from the data.** A state the register
  says needs only the county is resolved by name; one it says needs an address is not.
  The Geocodio geocoder reads the same field from the installed store to decide
  whether to attach a county or look further, as it already did for geometry.
  `UsLocalStructure::countyResolvedStates()` is kept only for releases that predate
  the field.
- `FakeRegister::usLocal()` publishes both in tests, and a reinstall now starts from a
  clean version directory instead of keeping the previous register's optional files.

### Fixed — release 293, checked by county

- **A county named as its charter names it was not found.** From release 293 Hawaii
  publishes "City and County of Honolulu" and "County of Maui"; a geocoder says
  "Honolulu County". The unit word was stripped only after the name, so Honolulu fell
  to the state share, flagged, and "Hawaii County" also matched the state itself and
  refused as ambiguous. The unit word is now stripped on either side, and the state is
  never a candidate county. All four Hawaii counties resolve to 4.5 %.
- **A stack called itself authoritative when its state share was not.** Pennsylvania's
  state share is a bracket table's per-dollar figure, marked derived; Allegheny's 7 %
  stacked on it came back authoritative while still carrying the bracket flag. A
  stacked total, and a state with no local share, now carry the state share's
  confidence. A combined local rate is unaffected — it is the whole rate on its own.
- The geocoding guide listed its states by hand, and Texas was missing from the
  point row. It now says the path comes from the installed register, and shows
  what release 293 publishes.

### Added — districts drawn over the postal layer

- **Nebraska's Good Life Districts are priced.** They set the state's own rate inside
  boundaries no ZIP follows — 2.75% in Avenue One in Omaha, where the state's is
  5.5% — and the postal files never name them, so an address there priced at 7%
  where 4.25% is due. From release 302 the register draws them in a separate
  overlay (`<state>.overlay.json`, never the state's polygon layer), each naming what
  it `replaces`, its dates and the ZIPs it reaches. `tax:data:sync` installs it.
- **A new locality scheme, `zip9+latlng`** (`LocalityScheme::Zip9AndPoint`), carries
  the ZIP+4 and the point together: the ZIP+4 answers the city and county, the point
  says whether the address is inside a district. The Geocodio geocoder sends it for any
  state whose store holds an overlay.
- **`RateLimit::DistrictNeedsPoint`** flags an answer from a postal key alone in a ZIP
  a district reaches — only where the district would change the figure, so the four
  districts at the state's own rate raise nothing. `ReportsDistrictOverlays` is the
  optional resolver capability behind it, next to `ReportsSplitPostcodes`.

### Fixed — a county name that is also a city's

- **"Richmond County" was priced as Richmond City.** Virginia has four names that
  are both a county and an independent city — Fairfax, Franklin, Richmond, Roanoke —
  and the county-name match stripped the unit word from both sides before comparing.
  On release 301, Richmond County and Franklin County, in no regional area, came to
  6%, authoritative, where 5.3% is due. A named unit now matches only the same unit.

### Added — county names with no local levy

- **`unpriced` is read.** From release 303 the `/boundaries` listing names, per
  county-resolved state, the county-equivalents drawn and priced at nothing local.
  A county name found there is a real place with no levy: the state share,
  authoritative. Matched on the legal name ("Roanoke city"); a bare name that fits two
  places stays unresolved. `RegisterDataset::usLocalUnpriced()` reads it, and
  `FakeRegister::usLocal()` publishes it.

### Fixed — a district that sets the state's own rate

- **A sub-state code filed as `standard` was added on top of the state share.**
  Nebraska's Good Life Districts are the state's rate inside the district: 2.75% in
  Avenue One in Omaha, in place of 5.5%, with the city's 1.5% still due. Summed, an
  address there came to 9.75%, authoritative, where 4.25% is due. Such a code now
  stands in the state's place in the breakdown; two in one set refuse to stack. No
  release routes an address to one yet — Nebraska's postal files do not name them —
  so this lands before the data that would have shown it.

### Fixed — exempt is not zero-rated

- **Every exempt supply was reported as zero-rated.** The register files the two as
  different kinds — Ireland zero-rates books and exempts financial services; 516 EU
  rows are exempt and 222 zero — and the engine folded both into `RateKind::Zero`,
  so the treatment was `ZeroRated` either way. Both are 0% to a price; to a return
  they are opposite facts. Zero-rating keeps the seller's right to deduct the input
  tax behind the sale, exemption removes it, and they go in different boxes. The
  kind is now carried as `RateKind::Exempt` and the treatment is `Exempt`.
- **Outside the EU a 0% rate was a standard-rated supply.** Canada, India, Malaysia
  and the US reported every rate as `Standard`, so an exempt medical service in
  Ontario came back standard-rated at 0%. Every regime now reads the treatment off
  the rate: `Exempt`, `ZeroRated` or `Standard`.
- **An exempt EU invoice says so.** Art. 226(11) requires it. The register names no
  article per rate, and the Directive accepts "any other reference indicating that
  the supply is exempt", so the mention (`exempt`, "Exempt from VAT") carries no
  citation rather than one guessed from the category.
- **A seller not registered in the country collected zero-rated and exempt supplies
  anyway.** The collection gate only looked at standard-rated supplies, so a
  zero-rated sale by a seller with no number there went on its return. It now
  answers `NotRegistered` for any supply the rate decided; a reverse charge and a
  territory export are untouched.

### Changed

- `RateKind` gained `Exempt`, and `RateKind::isNil()` answers "charges nothing" for
  both. A `match` over `RateKind` without a default needs the new case.

### Fixed — release 297, Illinois by address

- **A split ZIP with no answer of its own sent the seller to sync.** Illinois files
  single ZIP+4 add-ons, not ranges, so a bare ZIP split between tax areas (Riverside
  60546, Altamont 62411) resolves to nothing. The state share went out flagged
  `NoLocalResolution`, whose remedy is to sync the boundary index — already installed.
  It is now flagged `PostcodeSpansLocalities`: pass the ZIP+4.
- **A combined rate's breakdown named its lines from the code.** The local line took
  the code's own segment — a place in California (`ALAMEDA`), an IDOR location number
  in Illinois (`016-0001-1`) — and the state line had no name. Both now carry the
  register's name ("Chicago", "Illinois"), falling back to the segment only where the
  release publishes none.

### Fixed — Texas by point, and the state share a polygon leaves out

- **`cboxdk/tax-resolver ^1.1`.** Texas ships as a polygon layer in geometry format 3,
  where a combined area `replaces` the city, district or county it combines; 1.0
  refused the format, which left Texas at the state rate. Summing every polygon over
  a point in Bee Cave gave 5.5% of locals where 2% is due.
- **A point answer includes the state.** A polygon layer lists the locals and not
  the state, and Texas files its locals as components — so a point answered from
  polygons alone summed the locals and left the 6.25% state share out: an Austin
  address at 2.5%, authoritative, where 8.75% is due. It never showed in California
  or New Mexico, whose local records are all-in combined totals. Caught before the
  bump shipped; the tests fail on the old adapter.
- **An unreadable polygon file defers instead of stopping every sale.** A `replaces`
  that is not a list of codes is refused by the resolver; that refusal escaped into
  pricing. The state share is returned, flagged, as for any file it cannot read.
- `FakeRegister::geometry()` publishes a polygon layer in tests.

### Fixed — a split delivery is filed by its portions

- **The return aggregator filed a shared delivery charge as one line.** Freight
  split between supplies taxed differently carries the first portion's place, a
  treatment of Standard if any part is taxed, and no single breakdown. Filed whole,
  the zero-rated share went into the standard box, a share taxed in another place
  went into the first, and the missing breakdown made the jurisdiction's whole
  authority split unknown. Each portion is filed now; invoice rounding already
  rebuilds the charge from them, so they add up exactly. `TaxAssessment::$portions`
  and `$placeOfSupply` say to book a split charge by its portions. Pointed out by the
  cbox-tax integration, which books its ledger that way.

### Fixed — a split ZIP was priced as one of its answers, marked certain

- **`RateLimit::PostcodeSpansLocalities`.** A bare five-digit ZIP is looked up at
  add-on 0000, and the store returns whichever authority set that falls in. Where
  the ZIP is split, that is one of its answers and not necessarily the address's:
  Washington's 98001 came back 10.5%, authoritative, where its addresses are 10.4%
  and 10.3%. Such an answer is now `Derived` and flagged, with the ZIP+4 or the
  street as the remedy. A ZIP with one authority set is not flagged. Found by the
  cbox-tax integration against release 283 and confirmed on 287.
- **`RegisterBoundaries::zipIsUniform()`** tells a host whether the five digits
  decide a ZIP, so it can skip geocoding where they do. `ReportsSplitPostcodes` is the
  optional capability a host's own resolver can implement to raise the same flag.

### Fixed — the address gap no longer hides the product gap

- **A US answer at the state line kept only the address flag.** In a state with
  local taxes, a state-level answer is flagged `NoLocalResolution` — and that flag
  replaced whatever the rate already carried. An unsettled condition, an ambiguous
  heading, a bracket schedule or a declined rate then pointed the seller at its
  geocoding when what was open was the product. The rate's own gap is kept, as it is
  everywhere else; the confidence was and stays `Derived`. Found checking Hawaii's
  financial exemption in release 287.

### Added — whose words a condition quotes

- **`UnsettledCondition::$source`.** Schema 2.6.2 marks a condition that quotes a
  document other than its rate's own — Hawaii's 4% service rate is narrowed by the
  financial-institution exemption in another section. The quote reaches sellers
  through `CatalogueAudit`, so it now carries its source; null means the rate's own.

### Added — the register's questions

- **The fact vocabulary is compiled with the release.** `tax:data:sync` fetches
  `/facts` — about a thousand facts, each with the question a person answers, its
  subject and where it is asked — and `RegisterDataset::fact()` reads it.
  `CatalogueFinding::productQuestions()` gives a product form the register's own
  wording for exactly the facts that belong on a product; facts about the buyer, the
  use or the sale stay off it. A release that predates the vocabulary compiles
  without it. `FakeRegister::fact()` publishes one in tests.

### Fixed — downloads abandoned for being large

- **A street index could fail to download at random.** A fixed two-minute timeout
  cut off any file served slower than 260 KB/s, and the register's store serves them
  anywhere from 12 KB/s to a few MB/s — Arkansas's 31 MB index failed that way. A
  download is now abandoned only when it stalls: under a kilobyte a second for a full
  minute.

### Fixed — release 280, checked as a consumer

- **`latest` follows the newest release this package can read.** A sync asked for
  `latest` used to refuse outright when the register had moved to a schema the
  package had not been reviewed against, and the installed data froze until somebody
  upgraded. It now installs the newest readable release and warns, naming what it
  skipped; `--check` compares against the same release. A release asked for by name,
  or pinned, still refuses.
- **Kansas delivery infers purpose and direct mail.** From release 280 Kansas's rule
  asks whether a delivery charge is delivery to the customer and whether the goods are
  direct mail, and every Kansas order with shipping refused. A delivery line on a
  customer's own invoice is delivery to that customer, and a sale delivered to one
  place is not mail to a list; both are defaults a host can override.
- **An exclusion the seller answered in part is flagged at the exact category.**
  The UK's zero rate on food excludes "confectionery, not including cakes"; told a
  product is confectionery and nothing about cakes, the answer was 0%, authoritative.
- The reference corpus passes against both its pinned schema-1 release and 280, and
  the register's conformance deck runs again now that it is published.

### Added — describing a product once

- **`TaxQuery::$facts`, `SupplyLine::$facts`**, and `ProductTaxMapping` gains
  `categoryKey` and `facts`, so a product's whole tax description lives in the
  catalogue. A query's own facts win over the catalogue's.
- **`FactAwareRateSource`**, an optional capability the register source,
  `ChainTaxRateSource` and `CachingTaxRateSource` implement; the cache keys on the
  facts, so two products in one category cannot share an answer.
- **`CatalogueAudit`** reports which products need more description in which market,
  and whether their commodity code or a named fact would supply it — run once when a
  market opens rather than discovered on every checkout.
- `RateLimit::ConditionsUnevaluated` is now closable by the caller.

### Fixed — an intra-Community supply is not a reverse charge

- **`TaxTreatment::IntraCommunitySupply`.** Goods sold to a validated business in
  another Member State were reported as `ReverseCharge`, which is a different
  provision: Art. 138 exempts the dispatch and the customer accounts for the
  acquisition, while Arts. 194–199 move the liability for the tax on this supply.
  They cite differently on the invoice, sit in different boxes on a return, and are
  separate columns on the EC Sales List. `TaxAssessment::isReverseCharge()` answers
  true for both, so host code asking the invoice-side question is unaffected;
  `isIntraCommunitySupply()` tells them apart. The conformance vector that pinned
  the old label now pins the distinction and says why.
- **A return line splits by treatment.** `ReturnLine::$byTreatment` and
  `forTreatment()` carry what the line is made of — charged, exempt under Art. 138,
  reverse-charged, marketplace-remitted. Every one of those but the first is a zero,
  so a single total could not be taken apart afterwards, and no filing could be built
  from the aggregator at all.
- **The register's conformance deck is skipped, loudly, when a release ships
  without one.** Release 2026.09.22-274 publishes none, and the test follows
  `latest`, so it failed with a raw HTTP 404 that said nothing about whether the two
  readers agree.

### Added — what the data does and does not guarantee

- **The register's data is in beta, and the docs now say so plainly.** A new
  [beta status page](docs/coverage/data-status.md) states what the engine guarantees
  (it never invents a number, it flags what it is unsure of, a pinned release is
  reproducible), what it does not (`Authoritative` means the published data answered,
  not that the figure is right in law; nothing here is tax advice; both licences are
  as-is), and what stays with the host — act on `needsReview()`, check the countries
  you actually sell in, and store the release version with each invoice so a
  correction can be traced to the orders it touched. The README carries the short
  version.
- Refreshed the register's own figures against release 261 and removed the "80
  jurisdictions" count that had outlived three releases.

### Changed — dependencies

- **`brick/money` accepts `^0.15`.** The constraint was `^0.14`, which cannot install
  the current release, and a 0.x caret does not reach the next minor. The whole suite
  passes on 0.15.1 with `brick/math` 1.0.
- **Laravel 12 stays unsupported, and [requirements](docs/requirements.md) now says
  why correctly.** It claimed the `brick/math` cap appeared in Laravel 12.64; every
  Laravel 12 release has carried it, from v12.0.0. An application on Laravel 12
  cannot install a current `brick/money` with or without this package, so widening
  `illuminate/*` would only move the failure from install time to somebody's
  production deploy.

### Added — documentation

- **The README leads with the work, not the architecture.** Install, sync, ask — three
  steps and a real result — then what comes back, what it refuses, and where the logic
  ends and the data begins. Stale claims went with it: rate sources no longer "compose
  static · remote", and the jurisdiction count is the register's, not a number from
  the design notes.
- **A cookbook**: a webshop checkout (a basket with shipping, and what to store so the
  invoice can be explained a year later), a marketplace sale, and a backfill.
- **The docs landing page and quickstart carry the mental model** — the engine owns
  the logic, the register owns the data, and three answers are kept apart — plus the
  sync step the quickstart never mentioned and the flags worth reading before an
  invoice goes out. Every documented example was executed against release 261.

- **Seller registrations have a page.** How an entity states where it is established
  and registered, under which scheme and for which period, and what each signal
  decides — the collection gate, US nexus, a Canadian province's PST, a state's
  flat-rate election, and why a backfill needs the validity window. None of it was
  documented, and no example anywhere showed a `SellerRegistration` being built.
- **An upgrade guide from 0.9.** The removed data sources and their replacements,
  every changed contract signature, and the numbers that move with no change on the
  host's side.
- Corrected: the marketplace page said the EU's Art. 14a rule zeroed the seller's
  charge, which is the opposite of what the engine now does; the nexus page
  conflated an operator with a combinator and omitted `measuredBy`/`obligations`;
  the delivery page did not say a US delivery rule needs the state permit first.

### Fixed — a one-stop scheme stated as a registration

- **An `oss` or `ioss` registration is read.** `SellerRegistration` has always
  named the scheme vocabulary, and nothing read it: a seller holding an IOSS number
  but no `OssStatus` was `NotRegistered` on every EU sale. Either statement now
  counts, on the supply's date.

### Fixed — nexus thresholds and marketplace mandates

- **Twelve states had no nexus answer at all.** Arizona, California, Colorado, Iowa,
  Michigan, Minnesota, North Carolina, North Dakota, Oklahoma, Tennessee, Vermont
  and Wisconsin publish what counts toward the remote-seller figure, and when
  crossing it obliges collection, beside the number. Both fields were refused, so
  the whole threshold refused with them. They are now carried on `NexusThreshold`
  in the state's own words — `measuredBy` and `obligations` — for the host to apply,
  since only it knows its marketplace sales, its affiliates and the day it crossed.
  Arizona's is the reason it matters: remitting starts on the first day of the month
  beginning at least 30 days after the crossing, not at the crossing.
  `unresolvedQualifications` still refuses.
- **A marketplace mandate that reaches only some sales no longer moves the tax.**
  Schema 2.6 types the conditions that were prose: 26 member states publish
  Article 14a, which reaches an imported consignment worth at most EUR 150, or goods
  within the Community sold by a seller established outside it to a customer who is
  not a taxable person. Read as a mandate over everything, it hands the tax to a
  platform the Directive does not reach and nobody collects. The seller's charge now
  stands, flagged `RateLimit::MarketplaceLiabilityUnread`. `MarketplaceRules` answers
  with `MarketplaceLiability` — platform, seller, or conditioned — in place of a
  boolean.

### Fixed — Canadian provinces

- **A province's tax is combined with the federal rate.** The register files Canada
  like the United States, a federal rate on `ca:CA` plus a provincial share, and the
  first one to answer won. Alberta came out at 0% (its one row says it adds no
  provincial tax), British Columbia, Saskatchewan, Manitoba and Quebec at the
  federal 5% without their PST or QST, and an Ontario doctor at the full 13% HST on
  a federally exempt supply. A PST is now added to the federal rate with each side
  answering for the category on its own, an HST replaces it but follows a federal
  exemption or zero-rating, and a province with no share adds nothing. A PST rate
  breaks down into its federal and provincial components.
- **PST needs a provincial registration.** GST and HST are one federal registration;
  a PST is the province's. A seller registered only federally charges the federal
  share, and states a PST permit as a `SellerRegistration` in that subdivision.

### Added — declined rates

- **`RateLimit::RateDeclined`.** Schema 2.5 records rates the law names and the
  register could not scope — Burkina Faso's 10% for approved hotels, 142 in all. A
  rate for a category with one declined at or above it is now `Derived` and says so,
  instead of the standard rate standing as authoritative. One declined without a
  category, or below the rung asked about, is not flagged.

### Fixed — memory and assumed answers

- **The postal layer is sharded by ZIP.** It was decoded whole on every address
  lookup: 107 MB for one Wisconsin address and 97 MB for Tennessee, past a default
  PHP request. Now 11 MB and 7 MB, with identical rates. An empty postal table
  published as `[]` (Michigan) reads as empty.
- **An assumed US service taxability is no longer authoritative.** No state
  publishes a rule for medical care, education, financial services or insurance
  yet, and a doctor's visit in Kansas City billed 9.125% as authoritative. US
  states tax services only where they enumerate them, so the rate is now `Derived`
  and flagged `RateLimit::TaxabilityAssumed`. The figure is unchanged.
- A price cap filed at a parent category reaches keys beneath it.

### Fixed — conditional-rule compatibility

- Compilation and offline store reads now reject unreviewed schemas — beyond
  `1.34.x` when written, and beyond `2.4.x` now. Unknown fields on consumed rules refuse instead of
  leaving an unconditional scalar answer. Upgrading the reader is required before
  adopting a newer schema; this does not implement the proposed predicate contract.
- Compound remote-seller thresholds and proportional delivery bases refuse when
  their semantics cannot be represented by the current public adapters.
- Corrected cadastre feedback: `crossing` describes the effect of crossing, existing
  versioned schemas and blocking overlap checks are acknowledged, and Madeira/Azores
  rates are already migrated. Added a proposed consumer contract with input/output
  cases and older-reader rejection requirements. No upstream date overrides added.

### Fixed — dated rules, rounding and delivery

- Sourcing and nexus adapters now select inclusive effective windows on the supply
  date. Their contracts accept optional `?DateTimeImmutable $at = null`; custom
  implementations must update their signatures. Existing one-argument calls mean today.
- Nexus decodes the published AND/OR vocabulary, rejects ambiguous operators and
  overlapping rules, and avoids floating-point conversion of dollar thresholds.
- Added pluggable `RoundingRules` and `DeliveryRules` adapters. The US regime applies
  published rounding method, precision and scope. Invoice rounding reconciles exact
  tax per rate group, including delivery portions, credits and mixed pricing, before
  allocating line tax back to authorities. Seller-elected scope is explicit input.
- US delivery uses dated transport/handling rules. Exclusions require confirmed
  conditions through `DeliveryCharge`; missing rules/facts and unsupported delivery
  rate classifications now raise a structured refusal. EU delivery retains its
  product-rate treatment. Delivery preserves dates, money contexts and component
  assessments and uses the document path without per-supply flat-charge calls.
- Identified mixed intrastate sourcing now refuses instead of silently using
  destination for every authority layer. Rate refinements preserve provenance.
- Added offline rule regressions and a live pinned-release regression covering
  sourcing, nexus, invoice rounding and conditional delivery. Remaining publication
  requests are tracked in `conformance/cadastre-feedback.md`.

### Fixed — independently checked calculation results

- Delivery charges now preserve inclusive pricing, including line overrides and
  refunds. Previously, their assessment added VAT to an already inclusive charge.
- Added optional `ApportionmentBasis::GrossValue` for delivery allocated by gross
  selling prices, reproducing the Finnish Tax Administration's mixed-cart example.
  The default remains `NetValue`.
- Added 41 dated reference cases against a real compiled release: the 27 EU
  standard VAT rates, UK VAT, reduced/zero rates, a historical Finnish rate change,
  reverse charge, inclusive/refund arithmetic, three US local-rate cases sourced
  from tax authorities and the Finnish delivery example. `composer test:reference`
  runs them; they also run in the full QA gate.

### Fixed — register deployment and upgrade cleanup

- `tax.register.version` now pins pricing and the default sync target. An absent
  pinned release refuses instead of silently using the active version. Status
  distinguishes the active release from the one used for pricing.
- Sync honours configured regions, states, street indexes, boundaries and retention;
  explicit CLI options take precedence. Non-US syncs skip US boundary downloads.
  Sync now prunes according to `tax.register.keep` (default 2), always preserving
  the active release and configured pin. `activate previous` selects an older
  release, and release counters are sorted numerically.
- `tax:data:verify [release]` is implemented: it checks the local compiled manifest,
  file sizes and SHA-256 hashes offline and fails on missing or corrupt content.
- Removed retired dataset configuration and the unused `register.enabled` switch.
  Geocoder rooftop resolution now uses `tax.geocodio.rooftop` / `GEOCODIO_ROOFTOP`;
  `TAX_US_DATASET_ROOFTOP` remains an environment fallback during upgrades.
- Installation, coverage and extension docs now describe the register sources,
  the changed taxability fallback, the engine's 52-country regime coverage and
  the public category API. Live e2e tests are documented as part of the QA gate
  and clean up their temporary register stores.

### Changed — the register is the only data source

`laravel-tax` now reads one published register, **[data.cboxtax.com](https://data.cboxtax.com)**,
covering 80 jurisdictions across eleven regimes where the retired datasets reached
two. It is **not fetched while pricing**: `php artisan tax:data:sync` compiles a
release into a local store, and the engine reads that store without a network call.

**Add `tax:data:sync` to your deploy.** Until it has run the engine refuses rather
than guessing, and the refusal names the command. No rate data ships inside the
package — it is MIT and the register is PolyForm Internal Use, and bundling one
inside the other would mislabel it.

Two things made the local store non-negotiable. The register publishes several times
a day, so a rate fetched per request can move under a half-priced order; and the US
region is 48.8 MB of JSON that `json_decode` turns into 315 MB of PHP arrays, which
blows the *default* memory limit. Records are sharded and offset-indexed instead, so
pricing a Danish invoice touches 12 KB.

### Removed

- `UsTaxDataset`, `EuTaxDataset` and their rate, taxability, nexus and sourcing
  adapters; `TedbSoapRateSource`, `ArcGisRateSource`, `RemoteRateSource`,
  `StaticTaxRateSource`, `StaticProductTaxability`, `StaticNexusThresholds`.
- Config `tax.us_tax_data`, `tax.eu_tax_data` and `tax.tedb`, replaced by
  `tax.register`.
- `resources/rates.json`, the hand-maintained overlay of ~50 national rates, with its
  watcher and monthly workflow. The register watches those pages now, per source,
  with quotation verdicts.

### Added

- `tax:data:sync`, `tax:data:status`, `tax:data:activate`, `tax:data:verify` and
  `tax:data:prune`. `activate` is the rollback and costs one `rename`; `status`
  answers offline on purpose.
- **`cboxdk/tax-resolver` `^1.0`** — the shared address-to-jurisdiction resolver. The
  register runs the SAME code over its own artifacts at build time and cuts a
  conformance deck from the result, so two readers of one format cannot drift apart
  unnoticed. `RegisterConformanceTest` runs that deck.
- `Testing\FakeRegister` — build a register in three lines, for hosts testing their
  own tax logic without a network call.
- `Contracts\UsTaxFacts`, so the US regime depends on the four facts it asks for
  rather than on a concrete dataset class.
- `Enums\LocalityScheme` and `Territories\UsLocalStructure`, so the geocoder no
  longer imports a rate source to name a scheme it emits.
- `RateLimit::ClassificationInferred`, raised when a rate was found by shortening a
  commodity code. The register has 95 live cases where a chapter and a subheading
  beneath it carry different rates.

### Fixed

- **Containment, not a null end date.** 4 863 live rates end `2078-12-31` — the
  Streamlined matrix's way of writing "no end" — and reading `until === null` as
  "current" dropped every one of them, Oklahoma's own state rate among them.
- **Only what the customer bears.** A digital services tax is a levy on the
  supplier's turnover; summed into a cart it overcharged the customer and
  under-declared the liability in one step.
- **The commodity scheme is part of the key.** `32` is a CPA division and a CN
  chapter, and a code now refines the category that was asked about rather than
  answering from another one.
- **One authority code is not a stack.** Pricing by a named authority paired it with
  the state and stopped: `sst-fips:36000` billed Kansas City 8.125% and stamped it
  `Authoritative`, where the same address by ZIP+4 bills 9.125% — Wyandotte County's
  1% was simply absent. The boundary file's `sets` table now completes the stack
  where the authority occurs in exactly one of them (82–98% of authorities, by
  state), and defers where it occurs in several, because a city split across two
  counties has no single right answer to give.
- **A local share the state levies everywhere.** Virginia's 1% on groceries is filed
  under the bare `us:VA` — there is no city or county to file it against — and the
  stacker read the state member of a resolved set as the standard band and nothing
  else, dropping it silently, and only on food.
- **Local rates are matched up the category ladder.** An ordinance files at the rung
  it names and an invoice sells at a leaf below it: 11 322 live local records sit on
  `goods.food` while a basket is `goods.food.basic`. Exact-equality matching reached
  none of them and fell through to the city's full general rate, over-charging
  wherever a reduced local food rate exists.
- **A sync no longer uninstalls the version it is replacing.** The swap deleted the
  destination before renaming into it — harmless for a new version, and for a
  re-sync of the LIVE one it meant an interruption left the pointer aimed at a
  directory that no longer existed. The installed version is now moved aside and
  deleted only once the new one has landed.
- **A section the register renames reports itself.** The scan for a top-level key
  never released the bytes it had already passed, so a missing key grew the buffer to
  the size of the whole document and turned a clear "no such section" into an
  out-of-memory fatal on the 48.8 MB US region. Peak while seeking dropped from
  11.5 MB to 4 MB as a side effect.
- **A US state was the answer for twenty-five countries.** Gabon priced at
  Georgia's rate, Israel at Illinois', Canada at California's, each stamped
  `Authoritative`. Country candidates were matched on a code's trailing ISO alone
  and the register lists all fifty-four states as members of the `us` regime; which
  one won came down to the order regimes happened to appear in, so the EU escaped
  and every regime after `us` did not. Candidates are now filtered on the
  register's own `level`, and a `state` is never the answer to what a country
  charges.
- **Eight jurisdictions had no rate at all.** A transaction privilege tax, a general
  excise tax and a gross receipts tax are all legally the seller's and all are
  passed on — it is why a Honolulu receipt shows 4.712%. Reading `borneBy` without
  `mayBePassedOn` discarded them, leaving Arizona, Hawaii, New Mexico, Guam, the US
  Virgin Islands, Malaysia, Aruba and Curaçao unpriceable. A levy the seller may
  NOT pass on — a digital services tax — is still excluded.
- **A category-scoped row could stand in for the headline band.** Arizona files a
  per-unit standard rate on telecommunications ahead of its 5.6% band; the band is
  the row carrying no category, and that is now what the lookup requires.
- **An untyped statewide share no longer reaches a category the jurisdiction
  zero-rates.** Brazil files a 0.1% IBS component with no category beside
  zero-rated rows for basic food, books and newspapers; adding it billed 0.1% on a
  loaf of bread the statute exempts. A share carrying no category follows the
  category it is added to. Virginia's 1%, filed AT `goods.food` next to the state's
  own exemption on that category, still applies — naming the category is the
  register saying the locality levies there whatever the state does.
- **A price-capped exemption is not a rate of zero.** A $200 Massachusetts coat
  billed $0.00. The register files a capped exemption twice — a `goods.clothing` row
  at 0% exempt, and a `price_exemption` rule capping it at $175 with the excess
  taxable — and the rate source read the row alone. Every live `price_exemption`
  rule sits behind an exempt row, so clothing over the threshold was billed nothing
  in Massachusetts, New York and Rhode Island alike. The excess is now taxed at the
  standard rate, which is the state's own worked example: $1.56 on that coat.
- **A state with no sales tax prices at zero instead of refusing.** Delaware,
  Montana, New Hampshire and Oregon each publish one untyped row at 0% exempt and
  nothing else. The headline-rate lookup accepted a `standard` band or a `combined`
  total, found neither, and refused — `UnresolvedTaxRate` on every line sold into
  those four states.
- **The statewide local share reaches states that actually have one.** It was
  applied inside the stacking loop, which only runs where a boundary file resolves
  an authority set — and Virginia, the one state it was written for, publishes no
  boundary file. It now applies to the finished rate on every path.
- **A string VALUE equal to a section name no longer derails the scan.** Confirming a
  key also consumed the comma before it, so `{"description":"rates", …}` ate the next
  key's opening quote and the reader declared the real `rates` section missing.

### Added

- **Rate conditions are read, and an answer that one narrows says so.** Schema
  1.34.0 publishes `conditions` on a rate — 1,722 of them — as the statute's own
  words plus a short label, never a link to a category. Where the rate was found on
  the rung that was asked for, an exclusion is about something else and nothing
  changes: Ireland zero-rates books and excludes newspapers, and a book is still 0%
  `Authoritative`. Where the rate was reached by CLIMBING to a broader rung, the
  exclusion may be about exactly what was asked — the UK zero-rates food and
  excludes confectionery — so the figure comes back `Derived` and flagged
  `RateLimit::ConditionsUnevaluated`. 25 answers in this release. The figure is not
  changed: refusing would break the cases where the exclusion is about something
  else, and no caller input settles it.
- **Bracket schedules price at their own per-dollar rate.** Alabama, Idaho,
  Maryland and Pennsylvania publish a table in cents rather than a percentage, and
  the engine refused outright — pricing nothing in four states. The figure comes
  from the schedule's own `above.perWholeUnit` ($0.06 per dollar is six per cent),
  returned `Derived` and flagged `RateLimit::BracketSchedule`, which says plainly
  that it is exact for a price and up to a cent out against the published table. A
  per-unit amount with no per-dollar equivalent still refuses.

### Behaviour worth knowing before you upgrade

- **An undetermined (state, category) pair now resolves to taxable.** The retired
  dataset carried an explicit marker where its sources disagreed and the engine
  refused on it; the register's taxability lives in sworn Streamlined answers keyed
  by classification, with no per-category verdict for that marker to be. Taxable is
  the over-charge direction and therefore recoverable, but it is a real difference.
  A jurisdiction the register does not carry still refuses.
- **A bare US state rate is `Derived` and flagged** `NoLocalResolution`, unless the
  state has no local authority to miss.
- **Pricing by a single authority code can now defer.** Where the boundary file shows
  that authority in more than one distinct stack, the engine prices the state share
  and flags it rather than returning a confident total that is short by a county or a
  district. Kansas City is one of these: it occurs in 24 distinct sets. Supply a
  ZIP+4 or an address to get the full stack.
- **`LocalAuthorityResolver::authoritiesFor()` documents `$at` honestly.** The
  register's boundary artifacts carry no effective dates, so the shipped resolver
  answers from the snapshot its release holds; rates are still resolved on the supply
  date. For a boundary that actually moved, install and activate the release that was
  current then.

## [0.14.1] - 2026-08-20

Never tagged: these documentation changes ship in 0.15.0.

### Documentation

- **The territory docs caught up with the code.** `eu-territories.md` still said
  only the standard rate is substituted and called Madeira's reduced rate 5% —
  the engine substitutes every level (dated: 5% before 2024-10-01, 4% since),
  and the section now says so, with the Ofício Circulado n.º 25045 citation
  beside the figures.
- **A superseded measurement corrected.** The `StaticEuTerritories` docblock
  claimed TEDB carries no Madeira or Azores rows at all. It carries half: the
  territorial standard rates under its `REGION` heading — what it lacks is the
  reduced and intermediate levels, which are the ones the overlay exists for.
- **New decision record: seller-scoped territories.** The Greek islands' 30%
  reduction (art. 26 of the VAT Code as amended by ν. 5246/2025, AADE
  Ε.2113/2025 — including the 2026 population-based expansion) and Austria's
  Jungholz/Mittelberg 19% (§ 10 Abs. 4 UStG 1994) follow the **seller's
  establishment**, so for the cross-border supplies the territory map prices,
  the national rate is already correct and the right entry is no entry. The
  docblock and `eu-territories.md` now point at the record instead of implying
  Corsica and the islands are pending work.

## [0.14.0] - 2026-08-20

### Added

- **Remote-seller flat-rate elections** — the engine prices under Alabama's
  Simplified Sellers Use Tax (flat 8%, Ala. Code § 40-23-193) and Texas'
  Single Local Use Tax Rate (the elected 1.75% in lieu of local use taxes,
  the 6.25% state rate riding on top, Tex. Tax Code § 151.0595), closing two
  of the twelve no-rooftop states for the sellers those programs exist for.

  **The election rides on the registration it modifies.** An accepted SSUT
  application and a filed Form 01-799 are registration facts, so the host
  asserts one as a registration scheme — `UsSalesTaxRegime::REMOTE_ELECTION_SCHEME`
  on the seller's state registration — and the registration's validity window
  doubles as the election's. Asserting the scheme asserts the program's
  eligibility terms are met; that is the seller's fact, never inferred. A
  seller without the scheme prices exactly as before.

  **The gates above the rate still speak first**: marketplace liability,
  nexus, taxability and holidays are all asked before the election, which
  replaces rate resolution only. A supply shipped from inside the destination
  state takes the ordinary path (in-state presence is what these programs
  exclude), and a category the state prices specially refuses rather than
  flattens.

  **An asserted election nothing can price refuses loudly**
  (`UnresolvedTaxRate::underElection`): a state with no scheme, a dataset too
  old to carry the additive `elections` section, or a lapsed Texas
  determination — the figure is republished in the Texas Register by each
  Jan 1, and the dataset's window expires with the calendar year on purpose.
  Pricing as if unelected would charge rates the election replaced; assuming
  last year's figure would charge one nobody published.

- `UsTaxDataset::remoteSellerElection()` reads the dataset's additive
  `elections` section (null-tolerant: an older mirror simply has none), and
  `SellerRegistrations::holdsSubdivisionScheme()` answers the seller side.

### Fixed

- Docs: the Colorado section of the US coverage page described a "free
  address-level GIS service" one adapter away. Verified 2026-08-20: the
  public lookup is a vendor-operated app behind a terms gate, and the API
  contract is published only on the logged-in SUTS key-issuing screen — the
  page now says what actually gates the adapter.

### Notes

- **Backward compatible.** No signatures changed; the scheme constant, the
  reader and the registration lookup are additions, and a query that does not
  assert an election is untouched. Full suite green (552 tests).

## [0.13.0] - 2026-08-17

### Changed — one breaking, narrowly

- **`Refusal` gains a required `reason(): RefusalReason`.** It shipped as a marker in
  0.12 and that was half the job: a caller catching one got prose and nothing to
  switch on. The interface is one release old and implemented only by exceptions in
  this package, so nothing outside can have implemented it yet — but it is an
  interface change and belongs here rather than under *Added*.

### Added

- **`RefusalReason`** — why there is no answer, and what would produce one.
  `RateUnavailable`, `TaxabilityUndetermined`, `TaxabilityConditional`,
  `JurisdictionUnsupported`, `ThresholdCurrencyUnknown`, each carrying `remedy()` and
  `callerCanClose()`.

  It is deliberately **not** a reuse of `RateLimit`. That one rides on a rate that was
  produced and says what stopped it being exact; this rides on a refusal, where no
  number came back at all, and two of its cases are not about rates — a conditional
  taxability is about a fact the caller withheld, an unsupported jurisdiction about
  the edge of what this engine claims to know.

  **`callerCanClose()` is the half that matters.** Three of the five the caller cannot
  fix by sending anything, and telling them to retry would be a lie they would act on:
  a shop would loop on a jurisdiction we do not model instead of falling back to its
  own rate and flagging the line. A test holds each remedy's wording to that flag.

- `UnresolvedProductTaxability` carries its reason **per instance**. Its two factories
  are not the same thing to a caller — one is a disagreement between sources that no
  request settles, the other a question answered by sending the line amount — and a
  class-level answer would have to lie about one of them.

### Why this existed

Nothing recovered a refusal's meaning before it. An HTTP layer wanting to tell a shop
what to do about a 422 tried searching the exception message for a `RateLimit` value,
and it never once matched, because the messages name no enum. A lookup that always
falls through is worse than none: it reads as though the codes are wired up.

## [0.12.0] - 2026-08-17

Additive throughout. New constructor parameters are appended last and default to
today's behaviour, so nothing that compiles against 0.11 stops compiling.

### Added

- **Delivery charges take the rates of what they deliver.** Article 78(b) makes
  transport charged by the supplier part of the taxable amount of the supply it
  accompanies, so postage on a cart of books is charged at the books' rate. Mark the
  line with `SupplyLine::$isDeliveryCharge` — a flag rather than a `TaxClass`, because
  a class would mean looking up a rate for "delivery" and there is no such rate.
- **`ApportionmentBasis`, on the document.** On a mixed cart the directive fixes the
  principle and is silent on the split, and so are the member states: HMRC permits
  "any fair and reasonable apportionment, which doesn't have to be based on price",
  and Denmark's act names no rule at all. Hardcoding one would impose a choice
  belonging to the taxpayer — a heavy zero-rated item shipped with a light
  standard-rated one makes weight defensible where value over-allocates. `NetValue` is
  the documented default and the basis used is written into the reason, because "fair
  and reasonable" requires it to be stated.
- **Every exception declares which of four things it is.** `Refusal` (we will not
  guess), `Transient` (upstream is down), `Malformed` (send something different), or
  no marker at all, which means a defect. Markers extend `Throwable` and sit alongside
  whatever each exception already extended, so existing catches are untouched. A test
  fails when a new exception carries none, several, or claims a category while listed
  as a defect.
- **A published conformance corpus.** `conformance/` holds the determinations this
  engine is held to as plain JSON with no PHP in it, plus a dependency-free runner
  that exercises an HTTP implementation. It exists because one engine reached three
  ways — package, API, embedded integration — drifts apart quietly, and because in a
  category where no vendor discloses how an answer is reached, the cheapest way to be
  argued with is to publish the cases you hold yourself to.

### Fixed

- **An order whose lines all reach the same rate lost a minor unit.** Apportioning a
  delivery charge per line rounded the tax once per line: three lines at 5.5% sharing
  a 10.00 charge became 3.33, 3.33 and 3.34, each taxed to 0.18, totalling 0.54 where
  10.00 at 5.5% is 0.55. Shares are taken per rate now, so a single-rate cart rounds
  once — and that is also how the split reads on an invoice.
- **An order that is nothing but delivery is refused** rather than apportioned across
  an empty set, which produced a confident zero.

### Notes

Two vectors in the first corpus were wrong before the engine was, and both the same
way — a foreign intuition applied to EU VAT. Hungary was assumed to reduce groceries;
it charges the full 27%. An empty registration list was read as "charge nothing",
which is US thinking: there no nexus means you must not collect, while in the EU a
distance seller collects through OSS and relief must be affirmatively asserted.
Neither was a defect here. Both would have shipped as confident wrong answers without
a corpus to state them out loud.

## [0.11.0] - 2026-08-15

### Added

- **Marketplace facilitator.** Every US state with a sales tax makes a qualifying
  marketplace liable to collect on its third-party sellers' supplies. Pass
  `marketplaceFacilitated` and the engine returns `MarketplaceFacilitated` — nothing
  charged, kept apart from `Exempt` and `NotRegistered` because all three are a zero
  and mean opposite things on a return. Checked on the supply's date, so a backdated
  Missouri sale from 2022 is still the seller's.
- **Sales tax holidays.** Fifteen states' 2026 back-to-school windows, applied from
  the supply's date. The cap is all-or-nothing and its inclusivity is per statute —
  Texas exempts clothing "less than $100", Florida "$100 or less".
- **`ProductCatalogue`.** Map your SKUs to tax classes once and send `itemCode` per
  line. An unmapped SKU is reported (`RateLimit::ItemUnmapped`) rather than quietly
  priced from the fallback.
- **`RateLimit`.** What limited an answer and the one step that closes it.
  `Confidence` says how much to trust a figure; this says what to do about it.
- **`RateProvenance`.** Which published data answered a rate — dataset, version,
  the dated window, the section hash — so an assessment can be found again after
  that data is corrected.
- **`LocalAuthorityResolver`.** The seam a state portal or commercial adapter plugs
  into for the states the shipped dataset cannot resolve below the state line.
- **CN/CPA commodity codes.** `EuTaxDatasetRateSource` implements
  `CommodityRateSource`: a heading the publisher could not settle is answered by the
  supply's own classification code, which the source scopes each competing rate to.
- **County resolution for Florida, Pennsylvania, Hawaii and Virginia.** No boundary
  file and no opt-in — the county is the only authority that can tax there.
  Address-exact coverage goes from 26 states to 30.

### Fixed

- The document plane lost `postalCode`, `marketplaceFacilitated` and `itemCode` in
  `TaxOrder::queryFor()`, so a Tenerife invoice was charged mainland Spanish VAT and
  a marketplace order double-charged. A test now reflects over `TaxQuery`'s
  constructor and fails if any parameter stops being passed.
- `assessLine()` skipped classification, so the product catalogue was unreachable
  from a document and an unmapped SKU raised no flag there.
- The boundary index — the file deciding *which* authorities apply — reached the
  engine without being verified against its manifest.


### Fixed — correctness and fail-safe direction

These came out of a platform review and each one is a case where the engine
answered confidently instead of refusing. **Several are behaviour changes**: code
that previously got a number back may now get an exception. That is the point —
every one of them was returning the wrong number.

- **UK VAT IDs were validated fail-OPEN.** `HmrcVatValidator` treated *any* 2xx
  JSON response as a conclusive VALID — an empty object, an error envelope, a
  captive portal serving JSON. That permitted reverse charge, so a UK B2B supply
  was zero-rated against a number nobody had checked, with an audit trail claiming
  otherwise. A conclusive valid now requires HMRC to echo the requested number in
  `target.vatNumber` alongside a registered `target.name`; anything less is
  inconclusive and tax is charged.
- **Undetermined US taxability silently became taxable.** `StaticProductTaxability`
  threw only for `DigitalService` and returned `true` for everything else, so **84
  of the 95 (state, category) pairs the dataset deliberately leaves undetermined**
  — because its sources disagree — were charged full tax. Every US category except
  `Standard` now refuses. `Standard` keeps its default because general merchandise
  is taxable in every sales-tax state; that rule states the law rather than
  guessing at it.
- **Conditional taxability charged the full rate.** Massachusetts exempts clothing
  below $175, New York below $110, Rhode Island below $250. The dataset carries all
  three; `TaxabilityTreatment::isTaxable()` collapsed `Conditional` to `true` and
  the conditions were discarded, over-charging every exempt garment in those states.
  A conditional rule now refuses until the seam can carry the line amount.
- **Alaska was charged at an affirmative 0%.** Its baseline is `stateRate: 0` with
  `noSalesTax: false` — no *state* tax, but boroughs and cities levy their own
  (Juneau 5%, Wrangell 7%, and no statutory cap on how high a borough may go).
  That produced a real 0% `Standard` assessment: a confident "no tax due" on a
  supply that is taxed. A zero state share under real local taxes now refuses.
- **Commodity codes were dropped by the default wiring.** `ResolvesRates` decides
  whether to pass the code by testing the *outermost* source, and the provider
  composes a `ChainTaxRateSource` whenever the US dataset is enabled — the default.
  Both `ChainTaxRateSource` and `CachingTaxRateSource` advertised only
  `TaxRateSource`, so every commodity-aware source beneath them was unreachable
  through the calculator while their own tests passed. Both now implement
  `CommodityRateSource` and forward.
- **The rate cache was rooftop-blind.** `CachingTaxRateSource`'s key carried
  country/subdivision and category only, so every rooftop address in a state
  collapsed onto one entry — a Los Angeles rate served for a San Francisco address.
  The key now covers the locality, the commodity code, and a namespace for the
  composition. Not exploitable in the shipped wiring, which only wraps a
  country-level source; a trap for anyone composing it as documented.
- **A sourced rate outside 0–100% was accepted.** `new TaxRate('-25')` produced
  −25.00 in tax. A malformed feed, or a fraction/percent unit mismatch after a
  schema change, silently credited or over-collected. `TaxRate` now raises
  `ImplausibleTaxRate`.

### Fixed — a dependency was fabricating subdivision codes

`cboxdk/laravel-geo` read the addressing library's `getCode()` — the POSTAL/display
abbreviation — where it meant `getId()`, the ISO 3166-2 code. It failed in two
directions at once. Most values were rejected by the format check and silently
skipped, so `subdivisions('ES')` returned **0 of Spain's 52**. But a display name
that happened to be short and alphanumeric slipped THROUGH as a plausible
invention: Japan's "Mie" became `JP-MIE` and India's "Goa" became `IN-GOA`. Neither
is an ISO code — they are `JP-24` and `IN-GA` — and nothing anywhere said so.

Fixed in laravel-geo with tests over ES/MX/JP/IN, plus a property test that every
code the repository lists is one `find()` resolves. Canada, the only country the
old test covered, is the worst possible choice: its postal and ISO codes are
identical, so reading the wrong field passed anyway.

### Fixed — a reduced category is a reduced STATE share

Missouri's 1.225% grocery rate and Tennessee's 4% are **state shares**; both states'
own guidance says local sales taxes still apply to food. The engine returned the
reduced figure as the whole rate, so a Missouri grocery basket was charged 1.225%
against a real rate that reaches 8%+.

It now stacks — and stacks the right local number. The dataset carries
`foodDrugRate` per locality alongside the general rate precisely because they
differ: a Tennessee city may levy 2.75% generally and 2.25% on food, and some
exempt food locally altogether. Reading the general rate there would have replaced
one wrong answer with another.

Without a rooftop locality the reduced share is returned at `Confidence::Derived`
rather than `Authoritative` — it is the same partial answer the general state rate
is, and it now says so.

Verified against the published dataset: 2,550 Missouri and 483 Tennessee localities
carry a food rate. **Utah does not** — all 210 carry zero, so the engine returns
1.75% where Utah's real grocery rate is a flat 3.0%. That is a gap in the DATA, not
the code, and it is tracked against `us-tax-data`.

### Security — the dataset is verified, not just fetched

The publisher's `manifest.json` carries a sha256 per section and the schema version
the files were built to, and the ETL's own docs tell consumers to check both.
Neither was checked. Two holes, no alarm on either:

- a schemaVersion bump that re-scaled `stateRate` from a fraction to a percentage
  would have been multiplied by 100 again here — **725% tax at `Authoritative`
  confidence**, reaching every deployment on the next cache expiry with nobody
  releasing anything;
- the default `location` is a **mutable branch head on a third-party host**, so one
  bad push lands everywhere within one TTL.

Verification is now required over http(s) and optional for a local directory. That
line is deliberate: over the network you did not choose the bytes; on your own disk
you did. A remote source with no manifest, a schema this reader was not written
for, or a section whose bytes do not match now **deny**.

### Fixed — EU place of supply: Art. 45 is the rule, destination is the carve-out

The engine taxed every B2C supply at the customer's location. That is right for
goods (Art. 33(a)) and for telecoms/broadcasting/electronic services (Art. 58), and
wrong for services in general: **Art. 45 places a service to a non-taxable person
where the SUPPLIER is established.**

A German consultancy invoicing a French consumer €100 was charged FR 20%. It owes
DE 19%, and owes no OSS obligation for that supply at all.

`TaxCategory::placeOfSupplyRule()` now classifies each class, and `EuVatRegime`
applies it. Goods and electronically-supplied services are unchanged. Deliberately
limited to the intra-EU case — a supplier established outside the Community
supplying general services to an EU consumer stays on destination, because Art. 45
would put that supply outside EU VAT entirely while Art. 59a lets a Member State
pull it back on effective-use-and-enjoyment grounds, which is a per-state option
this engine does not model.

`ServicesRepair` and `ServicesPersonalCare` are classified `WhereProvided` (Art. 54,
taxed where the work is done). The engine does not carry a performance location, so
it still uses the customer's location as a proxy — for a consumer having a device
repaired the two nearly always coincide, and the classification records that it is
a proxy rather than the rule.

**Art. 59c relief is now gated to the supplies it covers.** It disapplies Art. 33(a)
and Art. 58 and only those — it is relief for intra-Community distance sales of
goods and for TBE services, not a general small-seller exemption. Granting it to,
say, admission to an event charged origin VAT on a supply taxed where the event is.

### Breaking — the disabled-dataset path

`tax.us_tax_data.enabled=false` is now a narrow escape hatch rather than an
equivalent mode. Rates still fall back to the static snapshot and nexus to the
shipped table, but taxability does not: only `Standard` and your own overrides
resolve, and every other US category raises `UnresolvedProductTaxability`. The docs
previously implied the static tables covered taxability; they never did beyond
`digital_service`, and the old behaviour was to answer `true` regardless.

Mirror the dataset to a local directory and point `location` at it rather than
disabling it. Fabricating 25 categories × 51 states of determinations we have no
source for is the one thing this package will not do.

### Changed — honesty

- **The dataset's licence is now disclosed where it is used.** This package is MIT;
  `cboxdk/us-tax-dataset`, which it fetches **by default**, is PolyForm Internal
  Use 1.0.0. Computing tax on your own sales is the intended use and fine; offering
  a rate lookup, an API, or a product feature that gives your customers the rates
  is distribution and needs a separate licence. The optional, disabled-by-default
  EU feed documented its MIT licence four times while the enabled-by-default US one
  documented nothing — that asymmetry is what made this worth fixing first.
- **"Primary-sourced" was half true, and the false half is the number most callers
  get.** The local rate records genuinely are primary — the SST Governing Board's
  own files for 24 states, plus each state's revenue department. The **51
  state-level rates are not**: they come from a single Tax Foundation compilation,
  which is the same footing the EU feed is on and is now described the same way.
  That is the figure returned in the 16 states with no rooftop path.
- The SaaS taxability map's two sources are now labelled as what they are: vendor
  guidance, not tax authorities, with no statutory citations and no obligation to
  stay current. Requiring both to agree is the only cross-check there is, which is
  why a disagreement ships as a refusal.
- The rooftop coverage gap is **sixteen** states, not the "six" the docs claimed
  before listing eight. Recomputed against the published dataset: 37 states levy
  local tax, 26 have a rooftop path. AL·AZ·CO·FL·HI·ID·IL·LA·MO·MS·NY·PA·SC·TX·VA
  resolve to the state share at `Confidence::Derived`; AK now refuses. **NY and IL
  were undisclosed and both matter for SaaS.**
- The README no longer claims the US regime does "sourcing logic". `SourcingRules`
  is bound and backed by a dataset section, but no regime consults it — it is data
  for a host to consume, and it now says so.
- The README's Art. 45 claim is now true rather than removed — see the place-of-
  supply fix above. It briefly said Art. 44/58 only, which was the honest
  description of the code at that moment.

### Added — fixed charges that are not a percentage of anything

`FlatCharge`, the `FlatChargeSource` seam, and `TaxAssessment::$charges` /
`payable()`.

`TaxRate` is a percentage and refuses to be anything else — the constructor
rejects a value outside 0–100 and components must sum to it exactly. Those
invariants are right, and they made a real class of charge inexpressible:
Colorado's Retail Delivery Fee is **$0.31 per order** from 1 July 2026 and
Minnesota's is $0.50. A caller could only fake one as a rate derived from that
order's total, which changes per order and fails the reconciliation check anyway.

`gross` deliberately stays `net + tax` — the invariant holds throughout the engine
and several things depend on it — so a charge sits beside it and `payable()` is
what the buyer owes once billed-on charges are added. A charge marked
`passedToBuyer: false` is one the seller must absorb, and it is excluded from what
the buyer pays; reporting one without saying so would put it on a customer's
invoice.

The source is handed the ASSESSMENT as well as the query, because applicability
turns on the outcome: Colorado's fee is due on a delivery containing taxable goods.

**The package ships no charges**, for the same reason it ships no reduced-rate
bands: no authoritative compilation of these sits behind it, and inventing one
would be worse than the gap. What was missing was not the data but the ability to
express it.

Note what is deliberately NOT here: a non-pass-through flag on rate-based tax.
Gross-receipts taxes work that way, but nothing in the dataset carries them, and a
field nothing populates is the mistake `SourcingRules` already demonstrated.
`FlatCharge::$passedToBuyer` covers the case where we have something to attach it
to.

### Added — two dates, because one cannot do both jobs

`TaxQuery::$reportedOn` decides which RETURN PERIOD a supply falls into;
`suppliedAt` still decides the rate. They are usually the same date and are not
always: goods supplied on 30 December and invoiced on 3 January are rated at
December's rate while national tax-point rules may put them in either period.
Conflating them silently misfiles every invoice that straddles a period end.

`ReturnAggregator::aggregate()` now takes an optional `ReturnPeriod`, and
`ReturnPeriod::quarter()`, `::month()` and `::year()` build the windows an
authority actually files on — with **inclusive** bounds, because a quarter that
ends on 31 December has to contain the supplies made on 31 December.

An assessment carrying no reporting date is EXCLUDED from a period rather than
assumed into it: a supply that cannot say which period it belongs to must not land
on a return someone signs. Aggregating without a period keeps the previous
behaviour.

### Added — where a supply came FROM

`SupplyRoute` on `TaxQuery` and `TaxOrder` carries `shipFrom`, `orderAcceptance`
and `billTo`. `place` remains the destination; these are the roles it never had.

**This is what finally connects `SourcingRules`.** It shipped bound, backed by a
whole dataset section, and read by nothing — not from neglect, but because nine US
states source an in-state sale at the SELLER's location and `TaxQuery` had no field
to source from. A Houston seller shipping to an unincorporated Harris County
address was charged the buyer's 6.25% where Texas wants the seller's 8.25%: a 2%
error in the seller's own home state, the one they are most likely to be audited
in.

Three things must hold before origin sourcing applies, and any missing one falls
back to destination rather than guessing: a bound `SourcingRules` that knows the
state's rule, a rule of `Origin` (not `Mixed` — California splits by jurisdiction
layer in ways one place cannot express), and a supplied origin in the SAME state,
because interstate is destination-sourced everywhere without exception.

Supplying no route keeps the previous behaviour exactly.

### Added — invoice mentions

`TaxAssessment::$mentions` carries the legal statements the **invoice** must
bear, as `{code, text, reference}` rather than prose.

This is not formatting. Art. 226(11a) of the VAT Directive requires the words
**"Reverse charge"** on the invoice, and the CJEU held in *Luxury Trust Automobil*
(C-247/21) that a missing mention **cannot be corrected retroactively** — the
supply stays defective. Until now the only output was `reason`, an English
explanation written for an audit trail, and a caller printing that produced an
invoice that could never be fixed.

The EU regime emits the mandatory wording with its citation; the shared
destination regime emits nothing unless a regime supplies its own, because a
Directive citation on a UK or Norwegian invoice would be a defect a reader would
trust. A certificate-driven exemption names the certificate it rests on.

### Added — documents

- **A document is now a first-class thing.** `TaxOrder` carries the context every
  line shares plus `SupplyLine[]`; `OrderTaxCalculator::assessOrder()` returns an
  `OrderAssessment` with each line's verdict tied to the id the caller sent. A real
  SaaS invoice is a subscription, metered usage and one-off services — three
  categories on one document, settled once. Three separate `assess()` calls round
  three times and produce three assessments nothing ties together.
- **The order plane adds no tax logic.** `TaxOrder::queryFor()` is the single place
  a line becomes a `TaxQuery`, so every regime, gate and refusal applies exactly as
  it does for one supply, and a document cannot reach an outcome a single supply
  could not. A line that refuses fails the whole document: half a tax-assessed
  invoice is not a useful artefact.
- **Totals are summed from the rounded lines, never recomputed.** Rounding the sum
  instead produces a total that does not equal the invoice rows beneath it.
- `SupplyLine::$pricing` overrides the document's, because a subscription quoted
  VAT-inclusive beside usage quoted exclusive is an ordinary invoice.
- `OrderAssessment::taxByAuthority()` rolls a document up per taxing authority for
  remittance, and returns **null** rather than a partial roll-up when any taxed
  line could not be decomposed — a partial one looks like the document's split
  while silently omitting lines, and looks reasonable doing it.
- A `TaxOrder` must have at least one line, one currency, and unique non-empty line
  ids. The id is how tax gets back onto an invoice row; two lines sharing one means
  the totals count both while a lookup finds only the first.
- Deliberately absent: `quantity` and per-line `discount`. The mature APIs carry
  quantity because they support quantity-based taxes (per-litre duty, per-unit
  fees); this engine has none, so it would be a field nothing reads. Discount
  allocation is commercial logic — which lines a promotion touches, how a
  whole-order discount splits, what rounds where — and an engine that took it would
  be making those calls silently, with money.

### Added

- **Per-authority rate breakdown.** A stacked US rooftop rate now keeps the
  authorities it was summed from (`TaxRate::$components`), and an assessment
  carries a `TaxBreakdown` splitting its tax across them — the state share, each
  county/city/special-district share — so a seller can remit per jurisdiction
  instead of only knowing the combined figure.
- The shares are **allocated from the tax actually charged**, not recomputed per
  authority, so `breakdown->total()` equals `assessment->tax` exactly. Applying
  each rate to the net independently rounds every share on its own: on a $1.00
  supply in Kansas City that yields 0.07 + 0.01 + 0.02 = $0.10 against a $0.09
  tax — a cent that was never collected, in a return that no longer reconciles.
  The remainder goes to the largest fractional shares (Hamilton), so list order
  never decides who is owed it and a 0% authority never receives one.
- `TaxRate` enforces that components sum to the rate
  (`RateComponentsDoNotReconcile`). A slightly-wrong split is worse than none: it
  has the shape of an authoritative one, so it gets remitted on and the shortfall
  surfaces at audit. A source that cannot decompose a rate emits none, and a null
  breakdown means **unknown**, never "one authority takes it all".
- `InteractsWithTax::assertBreakdownReconciles()` for consumers, dogfooded by this
  package's own suite.

### Fixed

- A **combined-basis** state (California) whose boundary index answers "no local
  authority applies here" no longer reports the bare state share as an
  authoritative all-in rooftop rate. A combined record *is* the all-in rate, so
  the absence of one leaves nothing all-in to report; it now falls back to the
  state rate at `Derived` confidence. Component-basis states are unaffected —
  Indiana levies no local tax, and its state share genuinely is the whole rate.

### Notes

Every line's `taxableAmount` is the supply's full net, because the engine applies
one taxable base across the stack. That is correct for the states modelled today
but would not be for a state that exempts a category at state level while its
localities still tax it (Illinois and Missouri do this for groceries). That needs
a per-level taxability seam, so a per-level base is deliberately not claimed yet.

## [0.9.1] - 2026-08-06

### Added

- **A watch on the authority pages behind the shipped rates.** `bin/watch-rates.php`
  hashes the readable text of each authority's rate page and compares it to a
  committed baseline; a monthly workflow opens an issue when one moves. **13
  jurisdictions** are watched (GB, IE, NO, CH, NZ, SG, JP, MY, TR, SA, AE, PH, TH),
  each URL verified to serve real content first.
- It never parses a rate out of a page. A changed page means *verify*, and a human
  updates the dated window — reading a percentage out of prose would be a guess that
  fails silently, which is the failure this exists to catch.

### Notes

Two things had to be got right or the alarm would be worthless:

- **Noise.** The UAE's page carries a visitor counter, so two fetches a second apart
  differed and every run would have reported a change. Bare integers of six digits or
  more are stripped — safely past any tax rate, since the longest shipped is
  `14.975` — so counters and build ids go while rates stay.
- **Transients.** Malaysia's site serves occasional variants that no normalisation
  catches. A page that looks changed is fetched a second time and only reported if
  the change confirms; an unconfirmed one keeps its old baseline rather than
  silently adopting the variant.

An alarm that cries wolf trains you to ignore it, and so does one that is
permanently red — India's page serves cURL but rejects PHP's stream wrapper, so it
was dropped back to the unwatched set rather than shipped as a monthly failure.
Australia and Canada block automated fetching outright.

## [0.9.0] - 2026-08-06

### Fixed

- **Historical queries returned today's rate.** `TaxRateSource::rateFor()` has always
  accepted an `$at`, and `StaticTaxRateSource` accepted it and never read it. Asking
  for Türkiye's rate on 2023-01-01 answered 20% when 18% applied until 10 July that
  year — so reissuing an old invoice, or raising a credit note against one, priced it
  at the wrong rate with no indication anything was off.

### Changed

- **Rates are dated windows, not a flat map.** They move from a hardcoded array into
  `resources/rates.json`, one or more `{from, to, rate}` windows per jurisdiction with
  the authority named. A query resolves the window covering its date.
- Prior windows are carried where this package's own coverage docs already record a
  dated, primary-source-verified change: **Türkiye** 18% → 20% (10 Jul 2023),
  **Saudi Arabia** 5% → 15% (Jul 2020), **Bahrain** 5% → 10% (Jan 2022) and
  **Malaysia** 6% → 8% (1 Mar 2024). Absence of a prior window is not a claim that a
  rate never moved — only that no dated change is recorded for it, which the overlay
  says out loud.
- `StaticTaxRateSource::defaults()` still returns a flat map, now derived from the
  windows in effect today, and a caller-supplied map still works — it becomes one
  open window per jurisdiction.

### Notes

- Groundwork rather than a feature: the 50 shipped rates still have no live source,
  because none exists. Verified during planning that the OECD's SDMX API carries no
  VAT/GST *rate* dataflow — across all 4,603 dataflows the only matches are national
  accounts. Dating the rates is what makes the next step possible: an overlay that
  can express a change is a thing a monitor can update.

## [0.8.2] - 2026-08-05

### Fixed

- **`ArcGisRateSource` shipped undocumented.** v0.8.0 added a public rate source and
  bound it automatically, but `extension-points/rate-sources.md` — the page someone
  reads to learn which sources exist — never mentioned it. It now has its own
  section: the two services, what a point returns, the verified figures, and the
  three things it deliberately does not do (no category rates, no stacking, needs
  coordinates).
- **`extension-points/geocoding.md` described only half the behaviour.** It said the
  adapter attaches a ZIP+4, which stopped being the whole truth in v0.8.0: a
  `Jurisdiction` carries one locality, so the adapter attaches a **point** for
  California and New Mexico and a **ZIP+4** for the Streamlined states. The page now
  shows which states get which, and why.

## [0.8.1] - 2026-08-05

### Fixed

- **Docs still said the boundary indexes were unpublished.** They shipped earlier the
  same day — all 24 Streamlined states, 5.4 MB gzipped, refreshed quarterly and
  verifiable against `boundaries/manifest.json` — but `README.md`,
  `coverage/supported.md` and `coverage/us-tax-dataset.md` all still told readers the
  lookup 404s and the state rate applies. Corrected to what is true: rooftop is live
  for **26 states**, and the honest remaining gap is the seven states plus Texas that
  publish nothing usable.

## [0.8.0] - 2026-08-05

### Added

- **`ArcGisRateSource` — rooftop for California and New Mexico, by polygon.** Neither
  state publishes a boundary file, but both publish an official, unauthenticated
  ArcGIS service of polygons carrying the jurisdiction and its rate. A point query
  resolves an address directly, which is **finer** than a ZIP+4: real geography
  rather than a postal proxy for it.
- Verified against both services: Los Angeles City Hall **9.75%**, San Francisco
  **8.625%**, Albuquerque **7.625%**, Santa Fe **8.1875%**. California publishes the
  rate as a fraction and New Mexico as a percentage; both are normalised.
- New Mexico's is the service the compiled dataset **already reads** for rates — it
  had simply never been queried with geometry.
- Because a jurisdiction carries exactly one locality, `GeocodioGeocoder` now emits a
  **point** (`latlng`) for those two states and a **ZIP+4** (`zip9`) everywhere else.
  The list of polygon states lives in one place, with the source that uses it.

### Notes

- Live query per point, cached — the posture of the TEDB source rather than the
  shipped boundary indexes. Misses are cached too, so an address in the sea does not
  re-query on every assessment.
- Rooftop now reaches **26 states**. Six have no path from anything published:
  Arizona, Colorado, Louisiana, Missouri, Illinois, Alabama, Alaska — and Texas,
  which does produce an SST-formatted address dataset but behind an audited account
  portal labelling the data sensitive, so no publicly redistributable index can be
  derived from it.

## [0.7.1] - 2026-08-05

### Notes

- **Documented why the package requires Laravel 13 only.** A library should install
  on the current *and* previous major, and this one does not. Investigated properly:
  `brick/money ^0.14` — the exact-money library every amount and rate calculation
  runs through — requires `brick/math ~0.15` or newer, while `laravel/framework`
  12.64 caps it at `^0.11|^0.12|^0.13|^0.14`. The ranges are disjoint. Supporting
  Laravel 12 would mean pinning `brick/money` back to `^0.11`, three minors and a
  different rounding surface, in a tax engine where the money library's behaviour
  *is* the calculation.
- Nothing in this package's own graph causes it: `illuminate/support`,
  `illuminate/contracts` and `illuminate/http` never require `brick/math`. The cap
  lives in the full framework package, and only from 12.64 onward. `requirements.md`
  records this so the gap reads as a decision rather than an oversight, and the
  constraint widens the moment a Laravel 12 patch relaxes it.

## [0.7.0] - 2026-08-05

### Added

- **Commodity codes close the splits a category cannot.** `TaxQuery` takes an
  optional `commodityCode` — a **CN code** for goods or a **CPA code** for services.
  This is not an invented taxonomy: TEDB scopes its own rates by exactly these, and
  92% of its reduced and exempt entries carry them, most at full 8-digit depth. The
  Commission publishes the Combined Nomenclature free and machine-readable.
- `Contracts\CommodityRateSource` — a **separate** contract, not a fourth parameter
  on `TaxRateSource`, so a source that cannot use codes keeps working untouched.
  `TedbSoapRateSource` implements it; `ChainTaxRateSource` and
  `CachingTaxRateSource` are unaffected.
- Measured across the nineteen splits left open in v0.6.0, disjoint CN scopes
  resolve **seven outright** — AT/BE/HU groceries, IT medical devices, IT/PL
  pharmaceuticals, PL books — and narrow the rest to a handful of overlapping codes.
  Verified live: Polish beef `0201` resolves 5% where the category alone gives 23%;
  Hungarian yoghurt `0403` gives 5% against 27%; Austrian fresh fish `0302` gives
  10% against 20%.

Four rules keep it safe:

- The code **refines, never restricts** — absent or unrecognised, the category alone
  decides exactly as before.
- A code TEDB itself lists at **several rates** within a category is dropped; it is
  no more decisive than the category.
- Spacing is irrelevant (`0504 00 00`, `05040000`, `0504.00.00`).
- A code is tried at successively shallower depths (8 → 6 → 4 → 2), since a state may
  scope a rate to a whole heading rather than one subheading.

### Notes

- Additive throughout. `commodityCode` defaults to null, the `TaxRateSource`
  contract is unchanged, and every regime routes the code through a shared trait so
  the five of them cannot drift.

## [0.6.0] - 2026-08-05

### Added

- **Determinations for the EU categories TEDB splits.** Where TEDB carries a mapped
  category at several rates, the band was refused and the standard rate applied —
  Irish books were charged 23% where the true rate is 0%. Thirteen of those splits
  are only apparent: the competing rate belongs to a *different product class*, and
  TEDB's own scope note says which. Ireland's 9% "foodstuffs" rate is restaurant,
  canteen and takeaway food; its 13.5% "medical equipment" rate is *repairs* to
  equipment; France's 10% pharmaceutical rate is the non-reimbursed one. Those are
  now resolved, each with the note it rests on recorded beside it.
- Covers `grocery`, `books`, `newspapers`, `magazines`, `medical_devices` and
  `prescription_drugs` in IE; `prescription_drugs` in FR, HR, BE and EL; and
  `books`/`newspapers`/`magazines` in BE.

Two properties keep them honest:

- A determination is consulted **only when TEDB is ambiguous**. A member state
  reporting one rate is never overridden.
- It is applied only while the rate it names is **still one TEDB returns**. If a
  state changes its split, the determination stops matching and the band is refused
  rather than shipped stale — it self-invalidates instead of quietly going wrong.

### Notes

- **What stays open, and why it is not curatable.** Nineteen splits remain, because
  the category genuinely spans several rates by product type: Hungary rates meat,
  fish, milk and eggs at 5% and dairy desserts, flavoured milk and cereals at 18% —
  both are groceries. `grocery` in AT/BE/EL/HU/IT/PL/PT/SK, `prepared_food` in SK,
  `medical_devices` in CY/EL/IT, `prescription_drugs` in IT/MT/PL, `newspapers` in
  HR, `books` and `magazines` in PL. They resolve to the standard rate. Closing them
  needs a finer product category — CN-code granularity — not more curation.

## [0.5.4] - 2026-08-05

### Fixed

- **A transient geocoding failure aborted the assessment.** Geocodio answers
  `403 Invalid API key` intermittently on a valid key — observed twice in roughly
  ten calls. Before rooftop that cost a state-level rate; with rooftop enabled an
  unresolved address raises `JurisdictionNotResolved` and the whole assessment
  fails. `GeocodioGeocoder` now retries once (250 ms apart) before believing a
  failure. A genuinely invalid key costs one extra request; deny-by-default is
  unchanged once the retry is exhausted.

## [0.5.3] - 2026-08-05

### Fixed

- **"No local authority applies" was reported as a fallback.** Where the boundary
  index positively answers that no local authority covers an address — as it does
  everywhere in Indiana, Kentucky, Michigan, New Jersey and Rhode Island, which levy
  no local sales tax — the resulting rate equals the state share but is a *complete*
  all-in answer. It was returned at `Confidence::Derived`, the same signal as "we
  only know the state share and locals may be missing". It is now `Authoritative`,
  and an index that carries nothing for the address stays `Derived`.

### Notes

- **Rooftop is live.** The indexes are published, and the chain resolves end to end
  against the public mirror: Kansas City `9.125%`, Seattle `10.55%`, Indianapolis
  `7%` — the first two authoritative sums over several authorities, the third an
  authoritative statement that none apply.

## [0.5.2] - 2026-08-05

### Changed

- **Boundary indexes are read gzipped.** `boundaries/US-XX.json.gz` is tried first
  and inflated, falling back to the plain file where a local build wrote one. The
  indexes are published compressed — 5.4 MB across the 24 SST states instead of
  20 MB — because they are rewritten every quarter and the uncompressed form would
  dominate the mirror's history.
- Adds **`ext-zlib`** to `require`, stated in `requirements.md`.

## [0.5.1] - 2026-08-05

### Fixed

- **A partial rooftop match under-charged.** Where the boundary index named an
  authority the rate records do not carry, the sum was taken over the rest and still
  labelled `Confidence::Authoritative` — short by that authority's share, and
  confident about it. Every resolved code must now produce a record; a partial match
  falls back to the state rate at `Confidence::Derived`. Found while wiring the real
  Kansas index, where `66101-3413` resolves to Wyandotte County **and** Edwardsville.

### Changed

- Reads the boundary index's compact encoding: a `sets` table of distinct authority
  combinations, `zip` spans as `[from, to, setIndex]`, and `ranges` as
  `[zipFrom, zipTo, from, to, setIndex]` for rows spanning several ZIP5s. The
  dictionary encoding and span merging cut the published indexes from 60 MB to
  20 MB raw (5.4 MB gzipped) across all 24 SST states.
- `ranges` matter for correctness, not just size: Indiana, Kentucky, Michigan, New
  Jersey and Rhode Island state their whole territory in one or two ZIP-spanning
  rows carrying no local authorities — the correct answer for states that levy none.

## [0.5.0] - 2026-08-05

### Changed

- **`UsTaxDatasetRateSource` now sums every applicable local record**, where it
  previously stacked exactly one. That was right where only a city record applies
  at an address (Seattle) and 100 bp low where a county applies alongside it
  (Kansas City): 6.5% state + 1.0% county + 1.625% city = the 9.125% Kansas City
  levies. Which records apply comes from the dataset's boundary index, so there is
  no per-state rule — the same code path produces both answers.
- **`GeocodioGeocoder` attaches a ZIP+4 locality** (scheme `zip9`, e.g.
  `66101-3064`) from Geocodio's `zip4` append, replacing the county FIPS it took
  from the `census` append. The county FIPS could never resolve: it names one
  authority where several may apply, and Geocodio's is state-prefixed where the
  dataset's codes are not. A ZIP+4 is a postal key that the boundary index expands
  into the authorities that actually apply.
- Geocodio returns `zip9` as a list; where an address spans several add-ons no
  locality is attached rather than one being picked. ZIP5 alone is never used — 54%
  of Washington's ZIP5s and 91% of Kansas' span more than one jurisdiction set.

### Added

- `UsTaxDataset::localJurisdictions()` reads a state's `boundaries/US-XX.json`
  index lazily and cached, alongside the existing sections.

### Notes

- **The boundary indexes are not published yet.** `us-tax-data` compiles them
  (`bin/compile-boundaries.php`, proven for Kansas and Washington) but does not yet
  ship them, so the lookup 404s and the state rate applies — unchanged behaviour in
  practice. This side is complete and tested against the real compiled Kansas index;
  it activates when they land.
- Once shipped, rooftop covers the **24 SST member states**. Texas, California,
  Arizona, Colorado, Louisiana, Missouri, New Mexico, Illinois, Alabama and Alaska
  publish no boundary files at all.
- A caller supplying its own `LocalityCode` in a state's native key shape still
  resolves that single authority, as before.

## [0.4.1] - 2026-08-05

### Fixed

- **`ext-dom` was used but not required.** `TedbSoapRateSource` parses the
  Commission's SOAP responses with `DOMDocument`/`DOMXPath`; `composer.json` did not
  declare the extension, so an install without it would have fatalled at runtime
  instead of failing at install time. Declared, and stated in `requirements.md`.

### Changed

- Docs now present the **live TEDB service as the EU default** rather than a
  footnote: `README.md`, `coverage/supported.md` and `coverage/eu-vat-feed.md`
  point at it, and the `eu-vat-feed` page says plainly that the community
  compilation is a good default while TEDB is the tax authority's own database.
- `TedbRateSource`'s docblock no longer tells operators to "point this at a real
  TEDB export". It now says there is no such file to download and describes what
  the adapter is genuinely for — pinning a snapshot you generated and reviewed —
  pointing at `TedbSoapRateSource` for reading TEDB itself.
- The EU confidence note in `coverage/supported.md` names the real caveat: reduced
  bands resolve for some member states and split across sub-scopes in others, where
  the standard rate applies.

## [0.4.0] - 2026-08-05

### Added

- **`TedbSoapRateSource` — the EU Commission's TEDB, called live.** Enable with
  `tax.tedb.live` (env `TAX_TEDB_LIVE`); no API key and no registration are needed.
  Responses are cached per member state for `tax.tedb.ttl` seconds, so it costs one
  request per country per TTL rather than one per assessment.
- It resolves the **standard rate for all 27 member states**, plus reduced/zero
  bands for `grocery`, `prepared_food`, `books`, `newspapers`, `magazines`,
  `medical_devices` and `prescription_drugs` — **only where TEDB resolves that
  category to a single rate for that country**. Where a state carries a category at
  several rates at once (French pharmaceuticals sit at 2.1%, 5.5% and 10%; Irish
  books are zero-rated in print but 9% electronically), the band is refused and the
  standard rate applies. Over-charging is recoverable; silently applying the wrong
  reduced rate is not.
- Where a member state splits a category itself, its own split wins: Poland's
  separate 8% newspaper rate survives, while Sweden — which files newspapers under
  the broader "books, newspapers and periodicals" heading — resolves from there.
- Verified live against seven member states, and against a captured
  `VatRetrievalService` response committed as a fixture.

### Fixed

- **`TedbRateSource` documented a file that cannot be obtained.** The config and
  docs told operators to "point the config URL at an EU Commission TEDB export".
  The Commission publishes no such export — the SOAP service and the web UI are the
  only ways to get TEDB data — so the adapter could not be used without the operator
  first building an ETL of their own. It remains, now honestly described as the way
  to pin a snapshot **you generate**, with the live source as the documented default.

### Notes

- Additive. Both TEDB paths stay opt-in and the static snapshot remains the
  zero-config default, so no existing behaviour changes.

## [0.3.4] - 2026-08-05

### Changed

- **`GeocodioGeocoder` now targets Geocodio API v2**, the current version. The
  default `baseUrl`, the `tax.geocodio.base_url` config default and the provider's
  fallback all move from `https://api.geocod.io/v1.7` to `https://api.geocod.io/v2`.
- Of v2's breaking changes, two touch this adapter: the response no longer carries a
  top-level `input` key beside `results`, and `address_components.state` is now
  `state_province`. **v2 does not emit the old `state` key at all** (verified against
  the live API), so an adapter reading only `state` would have denied every lookup
  against a v2 URL. Both spellings are now read, so passing a v1.x `baseUrl` keeps
  resolving.
- Two further v2 changes do not affect the adapter: `zip` became `postal_code`
  (never read), and Canadian results echo the full postal code where the FSA matches
  rather than returning the FSA alone. The `census` field append is unchanged.

### Upgrade note

If you published `config/tax.php` before this release it still pins
`https://api.geocod.io/v1.7`. That keeps working, but update it (or set
`GEOCODIO_BASE_URL`) to move to v2.

## [0.3.3] - 2026-08-05

### Fixed

- **The rooftop explanation named the wrong obstacle.** v0.3.2 said a county and a
  city record are indistinguishable because the dataset marks both `level: "local"`,
  so the rate source cannot tell whether they stack. Tracing it to the SST **boundary
  file** showed the mechanism is different: local records are always components of a
  sum, and what varies is *which* records a state assigns to an address — inside
  Seattle no county record applies (state + city = 10.55%), inside Kansas City both
  do (state + county + city = 9.125%). The conclusion is unchanged — a trustworthy
  rooftop rate needs boundary data — but the reason is now stated correctly in
  `coverage/us-tax-dataset.md`, `coverage/supported.md`, `README.md`, the
  `config/tax.php` `rooftop` comment and the `UsTaxDatasetRateSource` /
  `GeocodioGeocoder` docblocks.
- Dataset **v0.4.3** types every SST local record by its taxing authority
  (`county`, `city`, `special_district`) where they were previously all `local`, so
  the claim that they are byte-for-byte indistinguishable no longer holds either.
  The docs now note what `level` does and does not tell a consumer.

### Notes

- **Documentation only.** No runtime behaviour changed; the code edits are docblocks
  and a config comment. Full suite green.

## [0.3.2] - 2026-08-05

### Fixed

- **Rooftop resolution was documented as working; it is inert.** The docs claimed the
  rooftop plumbing was "wired end-to-end, so enabling rooftop resolution is a data
  question, not a code one". Probing Geocodio against the compiled dataset disproved
  it on three counts, now documented in `coverage/us-tax-dataset.md`:
  1. Geocodio returns a **state-prefixed** `county_fips` (`53033`) while the dataset
     keys counties without the prefix (`033`), so the lookup never matches and the
     state rate applies.
  2. Only ~19 states key locals by census FIPS; the rest use their own shapes
     (`2109064` TX, `AJ` AZ, `06:OAKLAND` CA, `048-0002-8` IL, `county:Adams` CO),
     so no single identifier reaches every state.
  3. Whether a county and a city record **stack** differs per state — Kansas City
     is 6.5% + 1.0% county + 1.625% city, while Seattle's place record is already
     the total local rate — and the dataset marks both `level: "local"`, so the rate
     source cannot tell them apart. Stacking one record is right for Washington and
     100 bp low for Kansas.
  `README.md`, `coverage/supported.md`, the `config/tax.php` `rooftop` comment and the
  `GeocodioGeocoder` / `UsTaxDatasetRateSource` docblocks now say this plainly.
- **`extension-points/geocoding.md` claimed "Geocodio's own tax append is not used".**
  Geocodio publishes no sales-tax or taxing-jurisdiction append; the page now
  documents what the `census` append actually returns.
- **`requirements.md` pinned `cboxdk/laravel-geo` at `^0.1`**; `composer.json` requires
  `^0.5`.
- `docs/index.md` omitted the Coverage section from its own table of contents.

### Notes

- **Documentation only.** No runtime behaviour changed; the code edits are docblocks
  and a config comment. Full suite green.

## [0.3.1] - 2026-08-04

### Fixed

- **Docs described the pre-dataset world.** `coverage/supported.md` still titled the
  US regime "LOGIC ONLY, not production-ready" and listed local (rooftop) rates as
  "❌ only illustrative state base rates" — directly contradicting
  `coverage/us-tax-dataset.md` in the same folder, which documents the compiled
  us-tax-data dataset as bound **by default** for rates, taxability, nexus and
  sourcing. The US sections now state the real position: dataset-backed across all
  51 jurisdictions, with the remaining limitation being **precision, not coverage**
  (jurisdictions resolve to the state; rooftop stacking is experimental and opt-in).
- The same stale claim was corrected in `README.md`, `core-concepts/regimes.md` and
  `coverage/us-saas-taxability.md` (which asserted the shipped rate source refuses
  `US:*:digital_service` — true only when the dataset is disabled).
- **Schema version was one behind.** `coverage/us-tax-dataset.md` and the
  `config/tax.php` block both said the dataset is schemaVersion 3; the loader
  (`UsTaxData\UsTaxDataset`) reads schemaVersion 4.
- `coverage/_index.md` did not link `us-tax-dataset.md` at all, leaving the
  authoritative US source page unreachable from the coverage index; the SaaS and
  nexus pages are now labelled as the fallbacks they became.

### Notes

- **Documentation only.** No runtime behaviour changed — the sole non-docs edit is a
  comment in `config/tax.php`. Full suite green.

## [0.3.0] - 2026-08-04

### Added

- **Curated rate & baseline notes from the US dataset.** `UsTaxDataset` now exposes
  `rateNote(string $state): ?string` and `baselineNote(string $state): ?string` — the
  human-readable caveats the compiled us-tax-data dataset carries per state (what the
  rate records include, what is not modeled, a point-in-time snapshot, or why a
  "no general sales tax" state still levies a gross-receipts tax). Previously only the
  intrastate **sourcing** note was reachable; the rate and baseline notes (the
  "see state note" / "see baseline note" caveats in the dataset's coverage matrix) were
  loaded but not surfaced.
- `UsTaxDataset` is now bound in the container (nullable, deny-by-default), so a consumer
  can resolve it and read this dataset metadata directly. It resolves to `null` when the
  US dataset is disabled or unconfigured, exactly as the rate/taxability/nexus/sourcing
  adapters already fall back.

### Security

- Bumped `guzzlehttp/guzzle` to `7.15.2` (CVE-2026-69245 noncanonical cookie domain keeps
  subdomain scope; CVE-2026-69246 noncanonical host bypasses host-based checks).

### Notes

- **Backward compatible.** The new accessors and binding are additive; every existing
  query and assessment is unchanged and the full suite stays green.

## [0.2.1] - 2026-08-03

### Changed

- Ship the MIT licence text with the package.

## [0.2.0] - 2026-07-20

### Added

- **First-class buyer tax exemptions.** A `TaxQuery` now accepts an optional
  `exemption` — a `TaxExemption` value object carrying the legal basis
  (`ExemptionType`: resale / nonprofit / government / other), an opaque certificate
  reference, the jurisdiction(s) covered (country- and subdivision-level), and an
  optional validity window.
- The calculator applies the exemption **deny-by-default over the regime's
  verdict**: a valid exemption that covers the taxed jurisdiction rewrites a
  would-be `Standard` line to a native `Exempt` assessment (net kept, tax 0,
  gross = net), with the driving `TaxExemption` recorded on
  `TaxAssessment::$exemption` and named in `reason`. Reverse-charge,
  not-registered, zero-rated and already-exempt outcomes are left untouched. An
  exemption for a different jurisdiction, or an expired/not-yet-valid one, does not
  exempt.
- Coverage is matched at the taxing jurisdiction's granularity: a sub-federal place
  (US state, CA province) requires a matching subdivision; a national place
  requires a matching country.
- Dogfooded testing surface: `InteractsWithTax::taxExemption()` builds an exemption
  from ISO code strings and `assertExempt()` asserts an exempt outcome.
- Docs: `core-concepts/exemptions.md`, plus updates to the architecture, regimes
  and testing references.

### Notes

- **Backward compatible.** `exemption` defaults to `null`; every existing query and
  assessment is unchanged, and the full pre-existing suite stays green.
