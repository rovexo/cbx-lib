<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;
use Rovexo\CbxCore\Framework\Properties\Types\AssistantappsProperty as KenedoPropertyAssistantapps;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyAssistantapps - the administrators' own Claude apps, with Pause and Disconnect, as a row of the settings
 * form. Form chrome only: it stores nothing and appears on no record.
 *
 * The list itself is the part `list` of ConfigboxViewAdminassistantapp.
 */
#[LegacyName('KenedoPropertyAssistantapps')]
class AssistantappsProperty extends KenedoProperty
{
    use HoldsNoValue;

    /** @return string[] */
    public function getJsInitCallsEach()
    {
        return ['configbox/assistantapppanel::initListEach'];
    }

    /** @return string[] */
    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/assistantapp.css'];
    }

    /** Assembles no value. */
    public function getUnwritableReason()
    {
        return 'is the list of connected apps in the settings, not a value';
    }
}
