<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Dispatch;

use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * What labels are printed on: a setting of each account that makes labels.
 */
class LabelPaper
{
    public const FIELD = 'label_paper';

    /** 10 x 15 cm, a page per label, for label printers */
    public const LABEL = 'label';

    /** A4, for other printers */
    public const SHEET = 'a4';

    /**
     * @return array<string, mixed> For CarrierModule::getConfigFields()
     */
    public static function getField(): array
    {
        return [
            'name' => self::FIELD, 'type' => 'select', 'default' => self::LABEL,
            'label' => KText::_('CBX_LABEL_PAPER', 'Paper for labels'),
            'choices' => [
                self::LABEL => KText::_('CBX_LABEL_PAPER_LABEL', 'Label printer, 10 × 15 cm'),
                self::SHEET => KText::_('CBX_LABEL_PAPER_SHEET', 'Sheets, A4'),
            ],
        ];
    }
}
