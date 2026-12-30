<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * One service of a carrier and its price for the whole request.
 */
class CarrierRate
{
    /** What everybody pays */
    public const BASIS_LIST = 'list';

    /** What the account's owner pays */
    public const BASIS_NEGOTIATED = 'negotiated';

    /**
     * @param string   $service  The carrier's code of the service
     * @param string   $title    Its name for buyers
     * @param string   $carrier  Who carries it: of a module that sells several carriers' services not the module's name
     * @param float    $net      Before tax
     * @param string   $currency ISO 4217, the carrier's
     * @param float    $tax      The tax the carrier adds, 0 where it names none
     * @param int|null $days     Days in transit, null where the carrier names none
     */
    public function __construct(
        public readonly string $service,
        public readonly string $title,
        public readonly string $carrier,
        public readonly float $net,
        public readonly string $currency,
        public readonly float $tax = 0.0,
        public readonly ?int $days = null,
        public readonly string $basis = self::BASIS_LIST
    ) {
    }

    /**
     * The rates of a request from those of its parcels: only services every parcel can go with, prices added up, as
     * slow as the slowest.
     *
     * @param list<array{count: int, rates: list<CarrierRate>}> $groups
     * @return list<CarrierRate>
     */
    public static function addUp(array $groups): array
    {
        $sums = null;

        foreach ($groups as $group) {
            $next = [];
            foreach ($group['rates'] as $rate) {
                $key = $rate->service . '|' . $rate->currency;
                $before = $sums[$key] ?? null;
                if ($sums !== null && $before === null) {
                    continue;
                }
                $days = ($rate->days === null || ($before !== null && $before->days === null)) ? null : \max($rate->days, $before->days ?? 0);
                $next[$key] = new self(
                    $rate->service,
                    $rate->title,
                    $rate->carrier,
                    \round(($before->net ?? 0.0) + $rate->net * $group['count'], 4),
                    $rate->currency,
                    \round(($before->tax ?? 0.0) + $rate->tax * $group['count'], 4),
                    $days,
                    $rate->basis
                );
            }
            $sums = $next;
        }

        return \array_values($sums ?? []);
    }
}
