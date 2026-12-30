<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\QuotePricing;

use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\BackOffice\ManagerScope\ManagerIdentity;

/**
 * Which fields of a stored quote belong to whoever prices it, whichever way a change comes in (the quote's form, a
 * store's own code): what it costs, how it gets its prices, and that a quote waiting for prices waits no longer.
 *
 * The services that price and release (Commerce2QuoteService, StoreLinePrices) ask for the permission themselves and
 * write the rows directly. A quote made from a buyer's cart is stored with QuoteModel::storeMadeFromCart(), without these rules.
 *
 * A store replaces this class with `CbxCustom\Pricing\QuotePricing\QuoteFieldRules`.
 */
class QuoteFieldRules
{
    /** The status of a quote that waits for prices */
    protected const WAITING = 'requested';

    protected const AMOUNTS = [
        'total_net', 'total_tax', 'total_gross', 'total_discount', 'list_total_net', 'list_total_tax', 'list_total_gross', 'cart_discount',
    ];

    /** The form sends amounts with two decimals, the table keeps four: what rounding makes of it is no change */
    protected const ROUNDING = 0.00501;

    protected const PRICING = ['pricing_mode', 'requested_at', 'released_at', 'released_by_user_id', 'released_in_back_office'];

    public function __construct(
        protected AccessCheck $access,
        protected QuotePricingPermissions $permissions,
        protected ManagerIdentity $manager,
    ) {
    }

    /**
     * The first field of a change that whoever acts may not change.
     *
     * @param object $quote The #__cbx_quote row as it is stored
     * @param object $change The record to store
     * @return string '' when all of it may be stored
     */
    public function getRefusedField(object $quote, object $change): string
    {
        $field = $this->getPricingField(new Row(\get_object_vars($quote)), new Row(\get_object_vars($change)));

        return ($field === '' || $this->mayPrice($quote)) ? '' : $field;
    }

    /**
     * An empty value is no change: a form leaves out what it does not show, and storing skips it.
     */
    protected function getPricingField(Row $before, Row $change): string
    {
        $status = $change->string('status');

        if ($status !== '' && $status !== $before->string('status') && \in_array(self::WAITING, [$status, $before->string('status')], true)) {
            return 'status';
        }

        foreach (self::AMOUNTS as $field) {
            if ($change->string($field) !== '' && \abs($change->float($field) - $before->float($field)) > self::ROUNDING) {
                return $field;
            }
        }

        foreach (self::PRICING as $field) {
            $posted = $change->string($field);

            // '0' is "nobody" and "no", which a row says with an empty column too
            if ($posted !== '' && $posted !== $before->string($field) && !($posted === '0' && !$before->bool($field))) {
                return $field;
            }
        }

        return '';
    }

    protected function mayPrice(object $quote): bool
    {
        if ($this->permissions->mayPriceQuote($quote)) {
            return true;
        }

        // A key or the store's own code has no account to ask about. A regional sales manager prices their partners' only
        return !$this->manager->isRestricted() && $this->access->may(Permissions::QUOTES_PRICE);
    }
}
