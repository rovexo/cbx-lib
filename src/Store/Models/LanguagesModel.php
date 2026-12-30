<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Languages as KenedoLanguageHelper;

use function in_array;
use function substr;

#[LegacyName('ConfigboxModelLanguages')]
class LanguagesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'languages';

    /**
     * Used in Entity Config to get all active platform languages
     * @return object[]
     */
    public function getActiveLanguages()
    {
        return KenedoLanguageHelper::getActiveLanguages();
    }

    /**
     * The languages the settings offer: the website's, and those active here that the website does not name at the
     * moment (its language plugin is off). Left out, the next save of the settings would switch them off.
     *
     * @return object[]
     */
    public function getAllLanguages()
    {

        $languages = KenedoPlatform::p()->getLanguages();
        $offered = \array_column($languages, 'tag');

        foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
            if (!in_array($tag, $offered, true)) {
                $languages[$tag] = (object) ['tag' => $tag, 'label' => KenedoLanguageHelper::getLabel($tag), 'urlCode' => substr($tag, 0, 2)];
            }
        }

        return $languages;
    }

}
