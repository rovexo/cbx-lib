<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Models;

use ConfigboxCacheHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use stdClass;

#[LegacyName('ConfigboxModelOption')]
class OptionModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'option';

    /**
     * @param int|null $answerId null for any
     * @return stdClass|null
     */
    public function getAnswer($answerId = null)
    {
        $db = KenedoPlatform::getDb();
        $db->setQuery(
            'SELECT answer.*, answer.price AS basePriceStatic, answer.price_recurring AS basePriceRecurringStatic FROM `#__cbx_answers` AS answer'
            . ($answerId ? ' WHERE answer.id = ' . (int) $answerId : '')
        );
        $answer = $db->loadObject();

        if ($answer) {
            $answer->title = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 5, (int) $answer->id);
            $answer->description = ConfigboxCacheHelper::getTranslation('#__cbx_strings', 15, (int) $answer->id);
        }

        return $answer;
    }
}
