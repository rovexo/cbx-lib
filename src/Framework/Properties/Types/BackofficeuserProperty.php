<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxCommerce2ManagerScope;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeepsRecordId;
use Rovexo\CbxCore\Framework\Properties\Types\AccountProperty as KenedoPropertyAccount;
use Rovexo\CbxCore\Framework\Properties\Types\BackofficeuserProperty as KenedoPropertyBackofficeuser;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_key_exists;
use function defined;
use function preg_match;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyBackofficeuser — a reference to one of the host's BACK-OFFICE users: the people who
 * may sign in to the administration and open ConfigBox there. Joomla user, WordPress user, Magento
 * admin user (not a Magento customer).
 *
 * The choices come from the platform (InterfaceKenedoPlatform::getBackOfficeUsers()), so the field
 * works the same on every host - and offers nothing on a host that does not list its back-office
 * users yet. The set is the site's, not the product's: it is not published as an enum.
 *
 * Settings:
 *   'unique'       => true   the same user cannot be chosen on two records (refused with a message)
 *   'defaultlabel' => '…'    what the empty choice says
 */
#[LegacyName('KenedoPropertyBackofficeuser')]
class BackofficeuserProperty extends KenedoProperty
{
    use KeepsRecordId;

    /**
     * The chosen user has to be one the host offers, and - with `unique` - not chosen on another record.
     *
     * @param object $data
     * @return bool
     * @throws KenedoValidationException
     */
    public function check($data)
    {
        if (!parent::check($data)) {
            return false;
        }

        $value = isset($data->{$this->propertyName}) ? (int) $data->{$this->propertyName} : 0;

        if ($value === 0) {
            return true;
        }

        $tableName = $this->model->getTableName();
        $key = $this->model->getTableKey();
        $id = isset($data->$key) ? (int) $data->$key : 0;
        $column = $this->getTableColumnName();
        $db = KenedoPlatform::getDb();

        // The value the record already has stays valid - the user may have lost their back-office
        // access since, and saving the record for another reason must not be refused for it.
        $db->setQuery('SELECT `'.$column.'` FROM `'.$tableName.'` WHERE `'.$key.'` = '.$id);
        $stored = (int) $db->loadResult();

        if ($value !== $stored && !array_key_exists($value, ConfigboxCommerce2ManagerScope::getBackOfficeUserChoices())) {
            throw KenedoValidationException::forProperty($this, KText::_('BACKOFFICE_USER_NOT_OFFERED', 'Choose one of the listed users. Only users who may sign in to the administration and open ConfigBox are offered.'));
        }

        if ($this->getPropertyDefinition('unique')) {
            $db->setQuery('SELECT COUNT(*) FROM `'.$tableName.'` WHERE `'.$column.'` = '.$value.' AND `'.$key.'` != '.$id);

            if ((int) $db->loadResult() > 0) {
                throw KenedoValidationException::forProperty($this, KText::_('BACKOFFICE_USER_TAKEN', 'This user is already linked to another record. A user can be linked once.'));
            }
        }

        return true;
    }

    /**
     * In a list: the user's name.
     *
     * @param object $record
     * @return string
     */
    public function getOutputValueFromRecordData($record)
    {
        $value = isset($record->{$this->propertyName}) ? (int) $record->{$this->propertyName} : 0;

        if ($value === 0) {
            return '';
        }

        $choices = ConfigboxCommerce2ManagerScope::getBackOfficeUserChoices();

        if (isset($choices[$value])) {
            return $choices[$value];
        }

        // Somebody who acted for the store on the website (a pricer, an approver) is no back-office user,
        // but an account all the same: their name.
        $account = KenedoPropertyAccount::getPickedAccount($value, false);

        return $account ? $account->name : KText::sprintf('JOIN_STORED_VALUE_NOT_IN_CHOICES', $value);
    }

    /**
     * In a list: the name only, the login (user name or e-mail) as its tooltip - lists stay narrow.
     *
     * @param object $record
     * @return string HTML
     */
    public function getCellContentInListingTable($record)
    {
        $label = (string) $this->getOutputValueFromRecordData($record);

        if (preg_match('/^(.+) \(([^()]+)\)$/', $label, $match)) {
            $content = '<span title="'.hsc($match[2]).'">'.hsc($match[1]).'</span>';
        } else {
            $content = hsc($label);
        }

        if ($this->getPropertyDefinition('makeEditLink')) {
            $content = $this->wrapWithEditLink($content, $record);
        }

        return $content;
    }

    /** @return bool */
    public function getDefaultNullable()
    {
        return true;
    }
}
