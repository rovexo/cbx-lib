<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Parcels;

use ConfigboxCalculation;
use ConfigboxQuestion;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\KeptNumber;
use Rovexo\CbxCore\Pricing\ProductPricing;

/**
 * The size of one piece as configured, in the store's length unit: the product's own size, changed by the chosen
 * answers (their numbers or calculations) and by the calculations of questions without answers.
 */
class ConfiguredSize
{
    public function __construct(protected ProductPricing $pricing, protected PieceSize $pieceSize)
    {
    }

    /**
     * @param object                  $product    The product's data: size_length, size_width, size_height
     * @param array<array-key, mixed> $selections The configuration, keyed by question id
     */
    public function getOfPiece(int $productId, object $product, array $selections): Size
    {
        $row = new Row(\get_object_vars($product));
        $own = new Size($row->float('size_length'), $row->float('size_width'), $row->float('size_height'));
        $pricing = $this->pricing->getOfProduct($productId);
        $byQuestion = \is_array($pricing['sizeByQuestion'] ?? null) ? $pricing['sizeByQuestion'] : [];
        $byAnswer = \is_array($pricing['sizeByAnswer'] ?? null) ? $pricing['sizeByAnswer'] : [];

        if ($byQuestion === [] && $byAnswer === []) {
            return $own;
        }

        $changes = [];
        foreach ($selections as $questionId => $selection) {
            if ($selection === '' || (!\is_int($selection) && !\is_string($selection))) {
                continue;
            }
            $entry = $byQuestion[$questionId] ?? null;
            $answerId = 0;
            if ($entry === null && isset($byAnswer[$selection]) && $this->isAnswerOf($selection, (int) $questionId)) {
                $entry = $byAnswer[$selection];
                $answerId = (int) $selection;
            }
            if (\is_array($entry)) {
                $changes[] = $this->toChange(new Row($entry), (int) $questionId, $answerId, $selections);
            }
        }

        return $this->pieceSize->combine($own, $changes);
    }

    /**
     * @param array<array-key, mixed> $selections
     */
    protected function toChange(Row $entry, int $questionId, int $answerId, array $selections): SizeChange
    {
        $sides = [];
        foreach (['length', 'width', 'height'] as $side) {
            $calculationId = $entry->int($side . '_calc');
            $sides[] = ($calculationId > 0)
                ? (float) KeptNumber::of($this->calculate($calculationId, $questionId, $answerId, $selections))
                : $entry->float($side);
        }

        return new SizeChange(new Size($sides[0], $sides[1], $sides[2]), $entry->string('mode'));
    }

    /**
     * @param array<array-key, mixed> $selections
     */
    protected function calculate(int $calculationId, int $questionId, int $answerId, array $selections): mixed
    {
        return ConfigboxCalculation::calculate($calculationId, $questionId, $answerId, $selections);
    }

    /**
     * A number typed into a question may be the id of some other question's answer.
     */
    protected function isAnswerOf(int|string $selection, int $questionId): bool
    {
        return !empty(ConfigboxQuestion::getQuestion($questionId)->answers[(int) $selection]);
    }
}
