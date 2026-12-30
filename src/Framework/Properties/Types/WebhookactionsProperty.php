<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * The webhook form's "Send the test event" button and the delivery record's "Try again" button:
 * layout rows that post the form's id as a kenedo form task (configbox/adminWebhooks registers the
 * handlers). No column, nothing to store.
 */
#[LegacyName('KenedoPropertyWebhookactions')]
class WebhookactionsProperty extends KenedoProperty
{
    use HoldsNoValue;

    /**
     * @return bool
     */
    public function usesWrapper()
    {
        return true;
    }
}
