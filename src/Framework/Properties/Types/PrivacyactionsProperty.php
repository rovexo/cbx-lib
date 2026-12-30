<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;
use Rovexo\CbxCore\Framework\Properties\Types\PrivacyactionsProperty as KenedoPropertyPrivacyactions;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyPrivacyactions - the "Data protection" card (download all data, anonymise on a deletion request) as a
 * row of a record form. Form chrome only: it stores nothing and appears on no record.
 *
 * Settings:
 *   'subjectParam' => 'party_id' | 'customer_id'  what the record's id is (default party_id)
 *
 * The card itself is ConfigboxViewAdminprivacycard; this type only puts it on a form that is built from property
 * definitions (the Commerce customer screen). A store can put it on a form of its own the same way.
 */
#[LegacyName('KenedoPropertyPrivacyactions')]
class PrivacyactionsProperty extends KenedoProperty
{
    use HoldsNoValue;

    /**
     * The card is rendered inside the form's view, whose wrapper runs the init calls - so the card's own calls are
     * declared here (a nested view's wrapper is not processed on its own).
     * @return string[]
     */
    public function getJsInitCallsEach()
    {
        return ['configbox/adminPrivacy::initEach'];
    }

    /** Assembles no value. */
    public function getUnwritableReason()
    {
        return 'is the data protection card of the back office, not a value';
    }
}
