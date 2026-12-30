<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Parcels;

/**
 * The size of one configured piece: the product's own size changed by the choices made.
 *
 * The order of the questions does not matter: everything that adds is added to the product's size first, then the
 * largest "at least" of each side is applied. A side never gets smaller than 0.
 */
class PieceSize
{
    /**
     * @param list<SizeChange> $changes
     */
    public function combine(Size $product, array $changes): Size
    {
        $sides = [$product->length, $product->width, $product->height];
        $atLeast = [0.0, 0.0, 0.0];

        foreach ($changes as $change) {
            foreach ([$change->size->length, $change->size->width, $change->size->height] as $i => $value) {
                if ($change->mode === SizeChange::AT_LEAST) {
                    $atLeast[$i] = \max($atLeast[$i], $value);
                } else {
                    $sides[$i] += $value;
                }
            }
        }

        return new Size(\max(0.0, $sides[0], $atLeast[0]), \max(0.0, $sides[1], $atLeast[1]), \max(0.0, $sides[2], $atLeast[2]));
    }
}
