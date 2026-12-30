<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Parcels;

/**
 * Weights and lengths in the units a store enters them in (free text in the settings: "kg", "lbs", "mm") and in the
 * two the parcels are counted in: kilograms and centimetres. A carrier's module converts from those.
 */
class Units
{
    /** @var array<string, float> Kilograms per unit */
    protected const WEIGHTS = [
        'kg' => 1.0, 'kgs' => 1.0, 'kilogram' => 1.0, 'kilograms' => 1.0, 'g' => 0.001, 'gram' => 0.001, 'grams' => 0.001,
        't' => 1000.0, 'lb' => 0.45359237, 'lbs' => 0.45359237, 'pound' => 0.45359237, 'pounds' => 0.45359237, 'oz' => 0.028349523125,
    ];

    /** @var array<string, float> Centimetres per unit */
    protected const LENGTHS = [
        'mm' => 0.1, 'cm' => 1.0, 'dm' => 10.0, 'm' => 100.0, 'in' => 2.54, 'inch' => 2.54, 'inches' => 2.54, '"' => 2.54,
        'ft' => 30.48, 'foot' => 30.48, 'feet' => 30.48, "'" => 30.48,
    ];

    public static function isWeight(string $unit): bool
    {
        return isset(self::WEIGHTS[self::clean($unit)]);
    }

    public static function isLength(string $unit): bool
    {
        return isset(self::LENGTHS[self::clean($unit)]);
    }

    /**
     * @throws UnknownUnit For a unit that is not known: a guess would send a carrier a wrong weight
     */
    public static function toKilograms(float $value, string $unit): float
    {
        return $value * (self::WEIGHTS[self::clean($unit)] ?? throw new UnknownUnit($unit));
    }

    /**
     * @throws UnknownUnit
     */
    public static function toCentimetres(float $value, string $unit): float
    {
        return $value * (self::LENGTHS[self::clean($unit)] ?? throw new UnknownUnit($unit));
    }

    /**
     * @throws UnknownUnit
     */
    public static function fromKilograms(float $kilograms, string $unit): float
    {
        return $kilograms / (self::WEIGHTS[self::clean($unit)] ?? throw new UnknownUnit($unit));
    }

    /**
     * @throws UnknownUnit
     */
    public static function fromCentimetres(float $centimetres, string $unit): float
    {
        return $centimetres / (self::LENGTHS[self::clean($unit)] ?? throw new UnknownUnit($unit));
    }

    public static function toPounds(float $kilograms): float
    {
        return $kilograms / self::WEIGHTS['lb'];
    }

    public static function toInches(float $centimetres): float
    {
        return $centimetres / self::LENGTHS['in'];
    }

    protected static function clean(string $unit): string
    {
        return \rtrim(\strtolower(\trim($unit)), '.');
    }
}
