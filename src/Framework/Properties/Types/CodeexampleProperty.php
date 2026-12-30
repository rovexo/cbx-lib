<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxConfigurationCodeGeneratorRegistry;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The example code on the product form: what the chosen generator makes of the product's default answers, with the
 * settings as they are typed (configbox/adminConfigurationCode, task adminproducts.previewConfigurationCode). A generator
 * that is no pure calculation makes its example only at the press of the button. A form row, nothing is stored.
 */
#[LegacyName('KenedoPropertyCodeexample')]
class CodeexampleProperty extends KenedoProperty
{
    use HoldsNoValue;

    public function getJsInitCallsOnce()
    {
        return ['configbox/adminConfigurationCode::initOnce'];
    }

    public function getJsInitCallsEach()
    {
        return ['configbox/adminConfigurationCode::initEach'];
    }

    /**
     * @return string[] Keys of the generators whose example is made on its own as the settings are typed
     */
    public function getInstantGenerators()
    {
        $keys = [];
        foreach (ConfigboxConfigurationCodeGeneratorRegistry::getGenerators() as $key => $generator) {
            if ($generator->isRepeatable()) {
                $keys[] = $key;
            }
        }
        return $keys;
    }
}
