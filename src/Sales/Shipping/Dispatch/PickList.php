<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

/**
 * What to fetch for several orders: equal things added up, different configurations apart.
 */
class PickList
{
    /**
     * @param list<DispatchOrder> $orders
     * @return list<array{line: DispatchLine, pieces: int, orders: array<string, int>}> By title; orders: number => pieces
     */
    public function getItems(array $orders): array
    {
        $items = [];
        foreach ($orders as $order) {
            foreach ($order->getPiecesToPack() as $lineId => $pieces) {
                $line = $order->lines[$lineId];
                $key = $line->getItemKey();
                $items[$key] ??= ['line' => $line, 'pieces' => 0, 'orders' => []];
                $items[$key]['pieces'] += $pieces;
                $items[$key]['orders'][$order->getNumber()] = ($items[$key]['orders'][$order->getNumber()] ?? 0) + $pieces;
            }
        }
        \usort($items, static fn (array $a, array $b): int => \strnatcasecmp($a['line']->title . $a['line']->getReference(), $b['line']->title . $b['line']->getReference()));

        return $items;
    }
}
