<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxApprovalRecipients;
use ConfigboxBackOfficeAccounts;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Types\AccountProperty as KenedoPropertyAccount;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function defined;
use function is_numeric;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyAccount - ONE user account of the site, picked with a search over all of them (the
 * remote Tom Select of the account lists, adminpicker&task=accounts). For a setting that names one
 * person: the recommendations' supervisor, who reviews what goes to the software vendor.
 *
 * The value lives where the definition's 'loadValue' / 'storeValue' put it (a settings store); this
 * class only renders the picker and reads the request: '' or 0 is "nobody" and stored as '0'.
 *
 * Settings:
 *   'defaultlabel' => '…'   what "nobody" says
 *   'backOfficeHint' => true  the person works in the back office: the picker offers its users
 *                             (ConfigboxBackOfficeAccounts), and an account that cannot open it is marked
 */
#[LegacyName('KenedoPropertyAccount')]
class AccountProperty extends KenedoProperty
{
    /**
     * @param int  $userId
     * @param bool $worksInBackOffice
     * @return (object{name: string, blocked: bool}&\stdClass)|null
     */
    public static function getPickedAccount($userId, $worksInBackOffice)
    {
        /** @var (object{name: string, blocked: bool}&\stdClass)|null $account */
        $account = $worksInBackOffice ? ConfigboxBackOfficeAccounts::getAccount($userId) : ConfigboxApprovalRecipients::getAccount($userId);

        return $account;
    }

    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            'type' => ['number', 'string'],
            'description' => 'A platform user id - any account of the site; 0 or empty for nobody.',
        ];
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $value = KRequest::getVar($this->propertyName, null);

        if ($value === null) {
            $data->{$this->propertyName} = null;
            return;
        }

        $data->{$this->propertyName} = (is_numeric($value) && (int) $value > 0) ? (string) (int) $value : '0';
    }

    /**
     * @param object $data
     * @return bool
     * @throws KenedoValidationException for an account that does not exist or is blocked
     */
    public function check($data)
    {
        $value = isset($data->{$this->propertyName}) ? $data->{$this->propertyName} : null;

        if ($value === null || (int) $value === 0) {
            return true;
        }

        $account = self::getPickedAccount((int) $value, (bool) $this->getPropertyDefinition('backOfficeHint'));

        if (!$account || $account->blocked) {
            throw KenedoValidationException::forProperty($this, KText::_('ACCOUNT_PICK_UNKNOWN', 'That account does not exist or is blocked. Pick another one.'));
        }

        return true;
    }
}
