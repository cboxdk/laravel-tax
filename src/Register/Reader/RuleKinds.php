<?php

declare(strict_types=1);

namespace Cbox\Tax\Register\Reader;

use Cbox\Tax\Contracts\TaxRegister;

/**
 * Every kind of rule the register publishes, and what this engine does with it.
 *
 * A RULE KIND NOBODY READS IS A SILENT HOLE. Idaho's minimum taxable sale was
 * published for months and charged anyway, because nothing listed the kinds the
 * engine reads against the kinds the register publishes. This does: a kind is either
 * applied, or reviewed and deliberately not applied with the reason beside it, and a
 * kind in neither list is named when a release is compiled and fails the check against
 * the live register.
 *
 * @internal Changes with the register's format. Applications ask the register through
 *           {@see TaxRegister}.
 */
class RuleKinds
{
    /** Kinds the engine applies to an answer. */
    public const array APPLIED = [
        'attribution',
        'declined_rate',
        'holiday',
        'margin_scheme',
        'marketplace_facilitator',
        'minimum_taxable_sale',
        'price_exemption',
        'purchaser_exemption',
        'remote_seller_election',
        'rounding',
        'small_business_exemption',
        'sourcing',
        'taxable_base',
        'threshold',
    ];

    /** Kinds reviewed and deliberately not applied, and why. */
    public const array REVIEWED = [
        'read_unstated' => 'A source was read for a category and its law does not answer it (schema 2.8). '
            .'Not a rate and never an answer: a lookup falls back exactly as without it. A host can show '
            .'it through UnstatedReadings, to tell "read, and the law is silent" from "not yet covered".',
        'deposit_not_operating' => 'The law requires a deposit that nobody charges yet (schema 2.11: Spain, '
            .'Greece, Italy, Luxembourg). Nothing to charge on the sale; a host can show it to explain why a '
            .'place with a deposit law charges none.',
        'self_collecting' => 'Who collects a local tax, not what it is: a filing question, not a price.',
    ];

    /**
     * The kinds in a list that this engine neither applies nor has set aside.
     *
     * @param  iterable<mixed>  $kinds
     * @return list<string>
     */
    public static function unknown(iterable $kinds): array
    {
        $unknown = [];

        foreach ($kinds as $kind) {
            if (is_string($kind) && ! in_array($kind, self::APPLIED, true) && ! array_key_exists($kind, self::REVIEWED)) {
                $unknown[$kind] = true;
            }
        }

        $names = array_keys($unknown);
        sort($names);

        return $names;
    }
}
