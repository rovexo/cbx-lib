<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Models;

use ConfigboxRecordNotification;
use ConfigboxStoreHelper;
use ConfigboxUserHelper;
use ConfigboxWriteNotification;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_keys;
use function sort;
use function strpos;
use function strrpos;
use function substr;

/**
 * @method ConfigboxRecordNotification|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordNotification[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteNotification getDataFromRequest()
 */
#[LegacyName('ConfigboxModelNotifications')]
class NotificationsModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'notifications';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'notification';
    }

    public function getTableName()
    {
        return '#__cbx_notifications';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'type' => 'id',
            'default' => 0,
            'label' => KText::_('ID'),
            'positionForm' => 100,
        ];

        $propDefs['name'] = [
            'name' => 'name',
            'tooltip' => KText::_('Internal name of the email notification.'),
            'type' => 'string',
            'label' => KText::_('Name'),
            'required' => 1,
            'canSortBy' => true,
            'positionList' => 1,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminnotifications',
            'positionForm' => 200,
            'apiTitle' => 'Name',
            'apiDescription' => 'Identifies the notification in the admin. Not sent to anyone.',
        ];

        $propDefs['statuscode'] = [
            'name' => 'statuscode', 'nullable' => false, 'dataType' => 'int',
            'label' => KText::_('Status Code'),
            'tooltip' => KText::_('The numeric status code of the order, which defines if the order is paid, saved etc.'),
            'type' => 'pseudojoin',
            'isPseudoJoin' => true,

            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Select Status'),

            'modelClass' => 'ConfigboxModelOrderrecord',
            'modelMethod' => 'getOrderStatuses',

            'required' => 1,
            'positionList' => 3,
            'canSortBy' => true,
            'listCellWidth' => '120px',
            'positionForm' => 300,
        ];

        $propDefs['emailcustomerstart'] = [
            'name' => 'emailcustomerstart',
            'type' => 'groupstart',
            'title' => KText::_('E-Mail to Customer'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 400,
        ];

        $propDefs['send_customer'] = [
            'name' => 'send_customer',
            'label' => KText::_('Send email'),
            'tooltip' => KText::_('Choose yes to send the the email notification to the customer.'),
            'type' => 'boolean',
            'default' => 1,
            'required' => 1,
            'positionForm' => 500,
            'apiTitle' => 'Send to customer',
            'apiDescription' => 'Whether the customer receives this notification.',
        ];

        $propDefs['subject'] = [
            'name' => 'subject',
            'label' => KText::_('Subject'),
            'tooltip' => KText::_('Email subject of the notification.'),
            'type' => 'translatable',
            'langType' => 32,
            'required' => 1,
            'positionForm' => 600,
            'appliesWhen' => [
                'send_customer' => '1',
            ],
            'apiTitle' => 'Customer subject',
            'apiDescription' => 'Subject line of the message sent to the customer.',
        ];

        $propDefs['body'] = [
            'name' => 'body',
            'label' => KText::_('Email HTML'),
            'tooltip' => KText::_('HTML version of the email notification for email readers that display HTML.'),
            'type' => 'translatable',
            'langType' => 39,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 1,
            'positionForm' => 700,
            'appliesWhen' => [
                'send_customer' => '1',
            ],
            'apiTitle' => 'Customer body',
            'apiDescription' => 'Body of the message sent to the customer. Accepts HTML and placeholders.',
        ];

        $propDefs['emailcustomerend'] = [
            'name' => 'emailcustomerend',
            'type' => 'groupend',
            'positionForm' => 800,
        ];

        $propDefs['emailmanagerstart'] = [
            'name' => 'emailmanagerstart',
            'type' => 'groupstart',
            'title' => KText::_('E-Mail to Shop Manager'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 900,
        ];

        $propDefs['send_manager'] = [
            'name' => 'send_manager',
            'label' => KText::_('Send email'),
            'tooltip' => KText::_('Choose yes to send the the email notification to the shop manager.'),
            'type' => 'boolean',
            'default' => 1,
            'positionForm' => 1000,
            'apiTitle' => 'Send to managers',
            'apiDescription' => 'Whether the store\'s managers receive a copy.',
        ];

        $propDefs['subjectmanager'] = [
            'name' => 'subjectmanager',
            'label' => KText::_('Subject'),
            'tooltip' => KText::_('Email subject of the notification.'),
            'type' => 'translatable',
            'langType' => 36,
            'required' => 0,
            'positionForm' => 1100,
            'appliesWhen' => [
                'send_manager' => '1',
            ],
            'apiTitle' => 'Manager subject',
            'apiDescription' => 'Subject line of the copy sent to the store\'s managers.',
        ];

        $propDefs['bodymanager'] = [
            'name' => 'bodymanager',
            'label' => KText::_('Email HTML'),
            'tooltip' => KText::_('HTML version of the email notification for email readers that support HTML.'),
            'type' => 'translatable',
            'langType' => 37,
            'options' => 'USE_HTMLEDITOR ALLOW_HTML',
            'required' => 1,
            'positionForm' => 1200,
            'appliesWhen' => [
                'send_manager' => '1',
            ],
            'apiTitle' => 'Manager body',
            'apiDescription' => 'Body of the copy sent to the store\'s managers.',
        ];

        $propDefs['emailmanagerend'] = [
            'name' => 'emailmanagerend',
            'type' => 'groupend',
            'positionForm' => 1300,
        ];

        // Fields that sat outside any group get one, so every field of the form lines up with the
        // grouped ones (a loose field and a grouped field are indented differently).
        $propDefs['general_start'] = [
            'name' => 'general_start',
            'type' => 'groupstart',
            'title' => KText::_('General'),
            'toggle' => true,
            'defaultState' => 'opened',
            'positionForm' => 150,
        ];

        $propDefs['general_end'] = [
            'name' => 'general_end',
            'type' => 'groupend',
            'positionForm' => 350,
        ];

        return $propDefs;

    }

    /**
     * @return list<string> What of the customer a mail can name
     */
    public function getUserInfoKeys()
    {

        $user = ConfigboxUserHelper::getUser();

        $userArray = (array)$user;

        unset($userArray['order_id'], $userArray['gender'], $userArray['is_temporary'], $userArray['salutation_id']);

        $keys = array_keys($userArray);

        // Prepend user custom field keys with customer_ so it won't clash with order custom fields
        foreach ($keys as &$key) {
            if (strpos($key, 'custom_') === 0) {
                $key = 'customer_'.$key;
            }
        }

        sort($keys);

        return $keys;

    }

    /**
     * @return list<string> What of the order a mail can name
     */
    public function getOrderInfoKeys()
    {
        return ['order_id','transaction_id','comment', 'order_custom_1', 'order_custom_2', 'order_custom_3', 'order_custom_4', 'order_custom_5', 'order_custom_6', 'order_custom_7', 'order_custom_8', 'order_custom_9', 'order_custom_10'];
    }

    /**
     * @return list<string> What of the store a mail can name
     */
    public function getStoreInfoKeys()
    {

        $keys = [];

        foreach (array_keys((array) ConfigboxStoreHelper::getStoreRecord()) as $key) {
            if ($key === 'toggle' || $key === 'shoplogo' || strpos($key, 'toggle-') === 0) {
                continue;
            }

            // A text in several languages is one key: without its language
            $keys[] = strrpos($key, '-') === false ? $key : substr($key, 0, (int) strrpos($key, '-'));
        }

        $keys = array_values(array_unique($keys));
        return $keys;
    }

}
