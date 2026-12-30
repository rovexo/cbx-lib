<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Models;

use ConfigboxApiTokenHelper;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerceHelper;
use ConfigboxRecordRegionalSalesManager;
use ConfigboxWriteRegionalSalesManager;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Models\RegionalSalesManagersModel as ConfigboxModelRegionalSalesManagers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function filter_var;
use function trim;

/**
 * ConfigboxModelRegionalSalesManagers — the people at the store who look after sales partners.
 *
 * A sales partner names one (`regional_sales_manager_id` on the partner). The manager is who the
 * partner turns to, and who the map and the partner's record name as responsible; the welcome e-mail
 * can introduce them ({manager_name}, {manager_email}, {manager_phone}).
 *
 * `display_name` is "First Last", written on every store - it is what lists, the partner's dropdown
 * and the map show.
 *
 * @method ConfigboxRecordRegionalSalesManager|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordRegionalSalesManager[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteRegionalSalesManager getDataFromRequest()
 */
#[LegacyName('ConfigboxModelRegionalSalesManagers')]
class RegionalSalesManagersModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'regionalsalesmanagers';

    public function getEntityName()
    {
        return 'regional-sales-manager';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_CUSTOMERS;
    }

    public function getTableName()
    {
        return '#__cbx_regional_sales_manager';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
            'positionList' => 10, 'canSortBy' => true, 'positionForm' => 100,
        ];

        $propDefs['display_name'] = [
            'name' => 'display_name',
            'label' => KText::_('Name'),
            'type' => 'string', 'default' => '', 'required' => 0, 'invisible' => true,
            'positionList' => 20, 'canSortBy' => true, 'addSearchBox' => true,
            'makeEditLink' => true, 'component' => 'com_configbox', 'controller' => 'regionalsalesmanagers',
            'apiTitle' => 'Name',
            'apiDescription' => 'First and last name together. Written by the system from the two name fields. Read-only.',
        ];

        $propDefs['first_name'] = [
            'name' => 'first_name',
            'label' => KText::_('COMMERCE2_LABEL_FIRST_NAME', 'First name'),
            'type' => 'string', 'default' => '', 'required' => 1,
            'positionForm' => 200,
            'apiTitle' => 'First name',
            'apiDescription' => 'The manager\'s first name.',
        ];

        $propDefs['last_name'] = [
            'name' => 'last_name',
            'label' => KText::_('COMMERCE2_LABEL_LAST_NAME', 'Last name'),
            'type' => 'string', 'default' => '', 'required' => 1,
            'positionForm' => 300,
            'apiTitle' => 'Last name',
            'apiDescription' => 'The manager\'s last name.',
        ];

        $propDefs['email'] = [
            'name' => 'email', 'nullable' => true,
            'label' => KText::_('Email'),
            'tooltip' => KText::_('COMMERCE2_MANAGER_TOOLTIP_EMAIL', 'Sales partners see this address as the one to write to. New applications are still announced to the addresses in Settings, under Sales partners.'),
            'type' => 'string', 'default' => null, 'required' => 0,
            'positionList' => 30,
            'positionForm' => 400,
            'apiTitle' => 'E-mail',
            'apiDescription' => 'The manager\'s e-mail address, shown to the partners they look after.',
        ];

        $propDefs['phone'] = [
            'name' => 'phone', 'nullable' => true,
            'label' => KText::_('COMMERCE2_PARTNER_FIELD_PHONE', 'Phone'),
            'type' => 'phone', 'countryField' => 'store', 'maxLength' => 60, 'default' => null, 'required' => 0,
            'positionList' => 40,
            'positionForm' => 500,
            'apiTitle' => 'Phone',
            'apiDescription' => 'The manager\'s phone number.',
        ];

        $propDefs['platform_user_id'] = [
            'name' => 'platform_user_id', 'nullable' => true,
            'label' => KText::_('COMMERCE2_MANAGER_LABEL_USER', 'Back-office user'),
            'tooltip' => KText::_('COMMERCE2_MANAGER_TOOLTIP_USER', 'The user this person signs in to the administration with. Once linked, they see only the sales partners they look after - with those partners\' customers, quotes, orders and account requests - and none of the store\'s settings. An administrator with full rights keeps seeing everything. Leave empty for a contact person who does not sign in.'),
            'type' => 'backofficeuser', 'unique' => true,
            'defaultlabel' => KText::_('COMMERCE2_MANAGER_USER_NONE', 'Does not sign in'),
            'default' => null, 'required' => 0,
            'positionList' => 45,
            'positionForm' => 550,
            'apiTitle' => 'Back-office user',
            'apiDescription' => 'ID of the host\'s back-office user who is this manager (Joomla user, WordPress user, Magento admin user - not a storefront customer). While set, that user sees only this manager\'s sales partners in the back office, unless they hold the host\'s highest privilege. Empty for a contact who does not sign in. A user can be linked to one manager.',
        ];

        $propDefs['notes'] = [
            'name' => 'notes', 'nullable' => true,
            'label' => KText::_('COMMERCE2_MANAGER_LABEL_NOTES', 'Notes'),
            'tooltip' => KText::_('COMMERCE2_MANAGER_TOOLTIP_NOTES', 'For the back office only - for example the region or the kind of partners this person looks after.'),
            'type' => 'string', 'options' => 'USE_TEXTAREA', 'rows' => 3, 'default' => null, 'required' => 0,
            'positionForm' => 600,
            'apiTitle' => 'Notes',
            'apiDescription' => 'Internal notes about the manager. Never shown to partners.',
        ];

        $propDefs['published'] = [
            'name' => 'published', 'dataType' => 'tinyint(1)',
            'label' => KText::_('Active'),
            'tooltip' => KText::_('COMMERCE2_MANAGER_TOOLTIP_ACTIVE', 'Switch off for somebody who no longer looks after partners. They stay on the partners they have until you choose somebody else there, but are no longer offered for new ones.'),
            'type' => 'boolean', 'default' => 1,
            'positionList' => 50,
            'positionForm' => 700,
            'apiTitle' => 'Active',
            'apiDescription' => 'Whether the manager can be chosen for a sales partner.',
        ];

        $propDefs['created_at'] = [
            'name' => 'created_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Created at', 'apiDescription' => 'When the record was created (UTC).',
        ];

        $propDefs['updated_at'] = [
            'name' => 'updated_at', 'nullable' => true, 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
            'apiTitle' => 'Updated at', 'apiDescription' => 'When the record was last changed (UTC).',
        ];

        $propDefs['sales_partners'] = [
            'name' => 'sales_partners',
            'label' => KText::_('COMMERCE2_MANAGER_LABEL_PARTNERS', 'Sales partners looked after'),
            'tooltip' => KText::_('COMMERCE2_MANAGER_TOOLTIP_PARTNERS', 'The sales partners this person looks after. Who looks after a partner is chosen on the company - open one from here to change it.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewCompanies',
            'viewFilters' => [
                ['filterName' => 'company.regional_sales_manager_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'regional_sales_manager_id',
            'parentKeyField' => 'id',
            'positionForm' => 800,
            'apiTitle' => 'Sales partners',
            'apiDescription' => 'The sales partners this manager looks after (see company, `regional_sales_manager_id`).',
        ];

        // Every field sits in a group (the back office's form rule): headings, labels and controls
        // then share one left edge, and a look that boxes its fields has a heading to hang them on.
        $propDefs['general_start'] = [
            'name' => 'general_start', 'type' => 'groupstart', 'title' => KText::_('General'),
            'toggle' => true, 'defaultState' => 'opened', 'positionForm' => 50,
        ];
        $propDefs['general_end'] = ['name' => 'general_end', 'type' => 'groupend', 'positionForm' => 750];

        return $propDefs;
    }

    public function getListingTasks()
    {
        return [
            ['title' => KText::_('COMMERCE2_MANAGER_TASK_ADD', 'Add a regional sales manager'), 'task' => 'add', 'primary' => true],
            ['title' => KText::_('Remove'), 'task' => 'remove'],
        ];
    }

    public function getDefaultListSort()
    {
        return ['display_name', 'ASC'];
    }

    public function prepareForStorage($data)
    {

        ConfigboxCommerceHelper::stampTimestamps($data);

        $first = isset($data->first_name) ? trim((string) $data->first_name) : '';
        $last = isset($data->last_name) ? trim((string) $data->last_name) : '';

        $data->first_name = $first;
        $data->last_name = $last;
        $data->display_name = trim($first.' '.$last);

        foreach (['email', 'phone', 'notes'] as $field) {
            if (isset($data->$field) && trim((string) $data->$field) === '') {
                $data->$field = null;
            }
        }

        return parent::prepareForStorage($data);
    }

    /**
     * Who sees which sales partners follows the link that was just stored.
     *
     * @param int  $id
     * @param bool $wasInsert
     * @return bool
     */
    public function afterStore($id, $wasInsert)
    {
        ConfigboxCommerce2ManagerScope::flushCache();
        return parent::afterStore($id, $wasInsert);
    }

    public function validateData($data, $context = '')
    {

        parent::validateData($data, $context);

        if (isset($data->email) && trim((string) $data->email) !== '' && filter_var(trim((string) $data->email), FILTER_VALIDATE_EMAIL) === false) {
            throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.'));
        }

        return true;
    }

    /**
     * The managers a partner can be given: the active ones, and the one it has even when that one is
     * no longer active.
     *
     * @param int $keepId
     * @return string[] id => name
     */
    public static function getChoices($keepId = 0)
    {

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT `id`, `display_name` FROM `#__cbx_regional_sales_manager` WHERE (`published` = 1 OR `id` = '.(int) $keepId.') AND '.ConfigboxCommerce2ManagerScope::getManagerCondition('`id`').' ORDER BY `display_name`');

        $choices = [];

        foreach ((array) $db->loadObjectList() as $row) {
            $choices[(int) $row->id] = (string) $row->display_name;
        }

        return $choices;
    }

}
