<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Api\Models;

use ConfigboxApiTokenHelper;
use ConfigboxBackOfficeAccounts;
use ConfigboxCustomerApiKeys;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Api\Controllers\Admin\ApiTokensController as ConfigboxControllerAdminapitokens;
use Rovexo\CbxCore\Api\Keys\KeyHolder;
use Rovexo\CbxCore\Api\Keys\KeyRights;
use Rovexo\CbxCore\Api\Keys\KeyWords;
use Rovexo\CbxCore\Api\Keys\ServerKey;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use stdClass;

use function array_filter;
use function array_map;
use function explode;
use function gmdate;
use function sprintf;
use function trim;

/**
 * Admin CRUD over #__cbx_api_tokens - the bearer tokens the HTTP API authenticates with.
 *
 * The table and its life cycle belong to ConfigboxApiTokenHelper (mint, verify, revoke); this model
 * exists so the standard Kenedo admin screens can LIST and EDIT tokens. Two operations deliberately
 * do NOT run through the generic pipeline:
 *
 * - CREATE goes through ConfigboxApiTokenHelper::mint() (see ConfigboxControllerAdminapitokens::store()).
 *   A generic INSERT would write a row with an empty token_hash - a token that shows as active and
 *   that no presented credential can ever match. validateData() refuses inserts outright.
 * - The secret is not a property. Only its SHA-256 is stored (column token_hash), and that column
 *   stays out of the definitions so it is never selected, rendered, posted or serialized into the
 *   form's data-record JSON.
 *
 * @see ConfigboxApiTokenHelper   minting, verification, revocation - and the scope vocabulary
 * @see ConfigboxControllerAdminapitokens
 */
#[LegacyName('ConfigboxModelApiTokens')]
class ApiTokensModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'apitokens';

    /** KSession key carrying a freshly minted token from the store POST to the next rendered view. */
    public const FLASH_KEY_MINTED_TOKEN = 'apitokens.mintedToken';

    /** @var bool Set by validateData() when a save turns the Revoked box on. */
    protected $revokedInThisSave = false;

    /**
     * Deliberately unnamed: getEntityName() is the opt-in switch for BOTH type generation and the
     * public entity API (the /cbx-api/v1/ registry and the MCP tools derive from the same list).
     * A credential store must not auto-publish itself through the API it guards.
     *
     * @return string
     */
    public function getEntityName()
    {
        return '';
    }

    /**
     * Belt and braces next to the empty entity name: even if this model ever gets an entity name
     * (say, for type generation), no API operation may run against it.
     *
     * @return string[]
     */
    public function getApiOperations()
    {
        return [];
    }

    /**
     * @return string Table used for storage
     */
    public function getTableName()
    {
        return '#__cbx_api_tokens';
    }

    /**
     * @return string Name of the table's primary key
     */
    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] =  [
            'name' => 'id',
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['name'] =  [
            'name' => 'name',
            'label' => KText::_('KEY_WHAT_FOR', 'What is it for?'),
            'type' => 'string',
            'required' => 1,
            'canSortBy' => true,
            'positionForm' => 200,
            'apiTitle' => 'Name',
            'apiDescription' => 'Free text naming the token holder, used to tell tokens apart when revoking.',
        ];

        // The stored kind of key (KeyHolder), 'customer' for one a customer or sales partner issued in their
        // own area (ConfigboxCustomerApiKeys), '' for one the store made for a customer. The list says it in words in the
        // Kind column (key_kind below). Not in the form, so a save posts nothing for it.
        $propDefs['kind'] =  [
            'name' => 'kind',
            'label' => KText::_('API_TOKEN_KIND', 'Made by'),
            'type' => 'dropdown',
            'choices' => [
                '' => KText::_('API_TOKEN_KIND_STAFF', 'Back office'),
                ConfigboxCustomerApiKeys::KIND => KText::_('API_TOKEN_KIND_CUSTOMER', 'Customer'),
                KeyHolder::PERSONAL => KText::_('KEYS_KIND_PERSONAL', 'Personal key'),
                KeyHolder::STORE => KText::_('API_KEYS_KIND_STORE', 'Store key'),
                KeyHolder::SERVER => KText::_('KEYS_KIND_SERVER', 'Server key'),
            ],
            'default' => '',
            'apiTitle' => 'Made by',
            'apiDescription' => '`personal` for a key of a member of staff, `store` for one of the store, `server` for the one the command line works with, empty for a key the store made for a customer, `customer` for a key a customer or sales partner issued in their own area. A customer key works on /cbx-api/v1/my and the MCP endpoint only.',
        ];

        $propDefs['cb_user_id'] =  [
            'name' => 'cb_user_id',
            'label' => KText::_('API_TOKEN_HOLDER', 'Acts as'),
            'type' => 'join',
            'propNameKey' => 'id',
            'propNameDisplay' => 'billing_email',
            'joinAdditionalProps' => [
                ['propertyName' => 'billing_email', 'selectAliasOverride' => 'holder_email'],
            ],
            'modelClass' => 'ConfigboxModelCustomers',
            'modelMethod' => 'getFilterSelectData',
            'apiTitle' => 'Acts as',
            'apiDescription' => 'The customer account the key acts as, or empty for a key that is not bound to a customer.',
        ];

        // Who to ask about a key of the store. A personal key's owner is its own contact.
        $propDefs['contact_account_id'] =  [
            'name' => 'contact_account_id',
            'label' => KText::_('KEY_CONTACT', 'Contact person'),
            'type' => 'backofficeuser',
            'positionForm' => 250,
            'helpText' => KText::_('KEY_CONTACT_HELP', 'Who to ask about this key. The key keeps working when they leave.'),
            'apiTitle' => 'Contact person',
            'apiDescription' => 'The back-office account to ask about a key of the store; empty for the other kinds.',
        ];

        $propDefs['expires'] =  [
            'name' => 'expires',
            'label' => KText::_('KEY_ENDS', 'Ends'),
            'type' => 'keyend',
            'canSortBy' => true,
            'positionList' => 60,
            'positionForm' => 270,
            'apiTitle' => 'Expires',
            'apiDescription' => 'UTC datetime after which the key stops working, or empty for no end. A personal key lives for one year at most.',
        ];

        // Written by StaffKeys only (validateData() keeps the stored value): nobody gives a key more than they hold.
        $propDefs['scopes'] =  [
            'name' => 'scopes',
            'label' => KText::_('KEY_WHAT_MAY_IT_DO', 'What may it do?'),
            'type' => 'apitokenscopes',
            'default' => '',
            'positionForm' => 300,
            'apiTitle' => 'Permissions',
            'apiDescription' => 'Comma-separated list of the permissions written in the key, each `<area>:<level>` such as catalog:manage or orders:view, or a right of its own such as quotes:price. Manage covers view within its area; nothing carries across areas.',
        ];

        $propDefs['revoked'] =  [
            'name' => 'revoked',
            'label' => KText::_('Revoked'),
            'tooltip' => KText::_('Revoking is permanent - a revoked key cannot be re-enabled. Create a new one instead.'),
            'type' => 'boolean',
            'default' => 0,
            'apiTitle' => 'Revoked',
            'apiDescription' => 'Whether the token was revoked. Revocation is one-way; kept as a flag so the audit trail survives.',
        ];

        // The two timestamps are list-only: ConfigboxViewAdminapitoken drops them from the form
        // (the date-only form control would truncate their time part on every save).
        $propDefs['created'] =  [
            'name' => 'created',
            'label' => KText::_('Created'),
            'type' => 'datetime',
            'canSortBy' => true,
            'apiTitle' => 'Created',
            'apiDescription' => 'UTC datetime the token was minted.',
        ];

        $propDefs['last_used'] =  [
            'name' => 'last_used',
            'label' => KText::_('Last used'),
            'type' => 'datetime',
            'positionList' => 65,
            'canSortBy' => true,
            'apiTitle' => 'Last used',
            'apiDescription' => 'UTC datetime the token last authenticated a request, or empty if never used.',
        ];

        // -----------------------------------------------------------------------------------------
        // The overview: facts that follow from a key (KenedoPropertyApitokenfacet) - whose it is, what
        // kind, who made it, whether it still works. Listed and filtered, never stored or edited.
        // -----------------------------------------------------------------------------------------

        $joins = self::getFacetJoins();

        $propDefs['search'] =  [
            'name' => 'search',
            'label' => KText::_('API_KEYS_SEARCH', 'Name or owner'),
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'addSearchBox' => true,
            'searchSql' => [
                '`apitokens`.`name`',
                '`tok_owner`.`billing_email`',
                "CONCAT(COALESCE(`tok_owner`.`billing_first_name`, ''), ' ', COALESCE(`tok_owner`.`billing_last_name`, ''))",
                '`tok_owner`.`billing_company_name`',
                '`tok_company`.`company_name`',
                '`tok_access`.`name`',
            ],
            // Which rows the overview is about: every key - the store's, the customers' and the API
            // keys of system accesses. Not the hourly access tokens AI agents and systems fetch
            // through OAuth: those are sign-ins of a connection, ended under Agent activity or
            // System accesses, and would bury the keys under dozens of rows per connection.
            'listWhere' => "`apitokens`.`client_id` = '' OR `tok_access`.`id` IS NOT NULL",
            'apiTitle' => 'Search',
            'apiDescription' => 'List filter only: matches the key name, the owner\'s name, e-mail and company, and the system access name.',
        ];

        $propDefs['key_kind'] =  [
            'name' => 'key_kind',
            'label' => KText::_('KEYS_COL_KEY', 'Key'),
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'facetSql' => "CASE WHEN `tok_access`.`id` IS NOT NULL THEN 'system' WHEN `apitokens`.`kind` IN ('".KeyHolder::PERSONAL."', '".KeyHolder::STORE."', '".KeyHolder::SERVER."') THEN `apitokens`.`kind` WHEN `apitokens`.`kind` = '".ConfigboxCustomerApiKeys::KIND."' THEN 'customer' WHEN `apitokens`.`cb_user_id` > 0 THEN 'store_customer' ELSE 'store' END",
            'choices' => self::getKindChoices(),
            'filterChoicesCallback' => ['ConfigboxModelApiTokens', 'getKindFilterChoices'],
            'listValue' => ['ConfigboxModelApiTokens', 'renderKindCell'],
            'positionList' => 20,
            'addDropdownFilter' => true,
            'apiTitle' => 'Kind',
            'apiDescription' => 'store, store_customer (a store key acting as one customer), customer (made in the customer or partner area) or system (the API key of a system access).',
        ];

        $propDefs['owner_type'] =  [
            'name' => 'owner_type',
            'label' => KText::_('KEYS_COL_BELONGS_TO', 'Belongs to'),
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'facetSql' => "CASE WHEN `apitokens`.`kind` = '".KeyHolder::PERSONAL."' THEN 'person' WHEN `apitokens`.`cb_user_id` = 0 THEN 'store' WHEN `tok_company`.`company_type` = 'sales_partner' THEN 'partner' WHEN `tok_company`.`id` IS NOT NULL THEN 'company' ELSE 'customer' END",
            'facetSelects' => [
                'owner_first_name'   => '`tok_owner`.`billing_first_name`',
                'owner_last_name'    => '`tok_owner`.`billing_last_name`',
                'owner_email'        => '`tok_owner`.`billing_email`',
                'owner_company_id'   => '`tok_company`.`id`',
                'owner_company_name' => '`tok_company`.`company_name`',
                'access_id'          => '`tok_access`.`id`',
                'access_name'        => '`tok_access`.`name`',
                'level'              => '`apitokens`.`level`',
                'owner_account_id'   => '`apitokens`.`owner_account_id`',
                'holds_everything'   => '`apitokens`.`holds_everything`',
            ],
            'choices' => self::getOwnerTypeChoices(),
            'listValue' => ['ConfigboxModelApiTokens', 'renderOwnerCell'],
            'positionList' => 30,
            'addDropdownFilter' => true,
            'apiTitle' => 'Owner',
            'apiDescription' => 'Whose key it is: store, customer (a customer without a company), company (a direct-customer company\'s person) or partner (a sales partner\'s person).',
        ];

        $propDefs['owner_company'] =  [
            'name' => 'owner_company',
            'label' => KText::_('API_KEYS_FILTER_COMPANY', 'Company or partner'),
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'facetSql' => '`tok_company`.`id`',
            'filterChoicesCallback' => ['ConfigboxModelApiTokens', 'getCompanyFilterChoices'],
            'addDropdownFilter' => true,
            'apiTitle' => 'Company or partner',
            'apiDescription' => 'List filter only: the id of the company or sales partner the key\'s owner belongs to.',
        ];

        // Which of the lists a key is in (ApiTokensView::getKeyGroup()): the staff's, the server's or the customers'
        $propDefs['key_group'] =  [
            'name' => 'key_group',
            'label' => '',
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'facetSql' => "CASE WHEN `apitokens`.`kind` IN ('".KeyHolder::PERSONAL."', '".KeyHolder::STORE."') OR (`apitokens`.`kind` = '' AND `apitokens`.`cb_user_id` = 0) THEN 'staff' WHEN `apitokens`.`kind` = '".KeyHolder::SERVER."' THEN 'server' ELSE 'customers' END",
            'apiTitle' => 'List',
            'apiDescription' => 'List filter only: staff, server or customers.',
        ];

        // The key the commands run with, apart from those made for single jobs
        $propDefs['is_server_key'] =  [
            'name' => 'is_server_key',
            'label' => '',
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'facetSql' => 'IF(`apitokens`.`id` = '.(int) (Cbx::get(ServerKey::class)->find()?->int('id') ?? 0).", 'yes', 'no')",
            'apiTitle' => 'Server key in use',
            'apiDescription' => 'List filter only: yes for the key the commands of this server run with.',
        ];

        $propDefs['key_owner_account'] =  [
            'name' => 'key_owner_account',
            'label' => '',
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'facetSql' => '`apitokens`.`owner_account_id`',
            'apiTitle' => 'Owner account',
            'apiDescription' => 'List filter only: the back-office account a personal key works for.',
        ];

        $propDefs['may_do'] =  [
            'name' => 'may_do',
            'label' => KText::_('KEYS_COL_MAY_DO', 'May do'),
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'listValue' => ['ConfigboxModelApiTokens', 'renderMayDoCell'],
            'positionList' => 40,
            'apiTitle' => 'May do',
            'apiDescription' => 'List only: what the key may do, in words.',
        ];

        $propDefs['made_by'] =  [
            'name' => 'made_by',
            'label' => KText::_('API_KEYS_COL_MADE_BY', 'Made by'),
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'facetSelects' => [
                'made_via'            => '`apitokens`.`created_via`',
                'made_by_user_id'     => '`apitokens`.`created_by_user_id`',
                'maker_id'            => '`tok_maker`.`id`',
                'maker_first_name'    => '`tok_maker`.`billing_first_name`',
                'maker_last_name'     => '`tok_maker`.`billing_last_name`',
                'maker_email'         => '`tok_maker`.`billing_email`',
                'revoked_by'          => '`apitokens`.`revoked_by`',
                'revoked_by_user_id'  => '`apitokens`.`revoked_by_user_id`',
                'revoked_at'          => '`apitokens`.`revoked_at`',
                'revoke_reason'       => '`apitokens`.`revoke_reason`',
            ],
            'listValue' => ['ConfigboxModelApiTokens', 'renderMadeByCell'],
            'positionList' => 50,
            'apiTitle' => 'Made by',
            'apiDescription' => 'Who made the key: the customer or company administrator, the person who set up the system access, the back-office user, or the command line. Not recorded for back-office and command-line keys made before 3.8.255.',
        ];

        $propDefs['status'] =  [
            'name' => 'status',
            'label' => KText::_('API_KEYS_COL_STATUS', 'Status'),
            'type' => 'apitokenfacet',
            'facetJoins' => $joins,
            'facetSql' => "CASE WHEN `apitokens`.`revoked` = 1 THEN 'revoked' WHEN `apitokens`.`expires` IS NOT NULL AND `apitokens`.`expires` < UTC_TIMESTAMP() THEN 'expired' ELSE 'active' END",
            'choices' => self::getStatusChoices(),
            'listValue' => ['ConfigboxModelApiTokens', 'renderStatusCell'],
            'positionList' => 70,
            'addDropdownFilter' => true,
            'apiTitle' => 'Status',
            'apiDescription' => 'active, expired or revoked.',
        ];

        $propDefs['row_actions'] =  [
            'name' => 'row_actions',
            'label' => KText::_('API_KEYS_COL_ACTION', 'Action'),
            'type' => 'apitokenfacet',
            'listValue' => ['ConfigboxModelApiTokens', 'renderActionCell'],
            'positionList' => 80,
            'apiTitle' => 'Action',
            'apiDescription' => 'List only: the Revoke button of an active key.',
        ];

        return $propDefs;

    }

    /**
     * Add and Revoke only: the row of a key that ended says who ended it, so none is removed. Copy is absent: a copied row would carry the original's
     * hash or an empty one - either way not a working token, since each secret exists once, at
     * mint time. The controller refuses the task too, for callers that skip the toolbar.
     *
     * @return list<array<string, mixed>>
     */
    public function getListingTasks()
    {
        $tasks = [
            ['title' => KText::_('API_KEYS_REVOKE_SELECTED', 'Revoke'), 'task' => 'revokeKeys'],
            ['title' => KText::_('KEYS_NEW_STORE_KEY', 'New store key'), 'task' => 'add', 'primary' => true],
        ];
        return $tasks;
    }

    /**
     * A new key is created, an existing one saved.
     *
     * @return list<array<string, mixed>>
     */
    public function getDetailsTasks()
    {
        $isNew = (KRequest::getInt('id', 0) === 0);
        return [
            ['title' => $isNew ? KText::_('KEY_CREATE', 'Create key') : KText::_('Save'), 'task' => 'store', 'primary' => true],
            ['title' => KText::_('Cancel'), 'task' => 'cancel'],
        ];
    }

    /**
     * Newest key first.
     *
     * @return array{string, string}
     */
    public function getDefaultListSort()
    {
        return ['id', 'DESC'];
    }

    /**
     * Refuses what the generic store pipeline must not do to a credential row, then validates
     * normally. Runs for EVERY surface that reaches the pipeline, not just the admin form.
     *
     * @param stdClass $data
     * @param string $context
     * @return true
     * @throws KenedoValidationException
     */
    public function validateData($data, $context = '')
    {

        // Inserts do not happen here - see the class docblock.
        if (empty($data->{$this->getTableKey()})) {
            throw new KenedoValidationException(KText::_('API keys are created, not inserted - use the Add button (or the command cbx:key:create), which creates the secret along with the record.'));
        }

        // Revocation is one-way. verify() refuses revoked tokens forever; letting the flag flip
        // back would turn "revoked" into "paused", which is not the promise the audit trail makes.
        $existing = $this->getRecord($data->{$this->getTableKey()});

        // Revoked through the form's box: afterStore() records who did it.
        $this->revokedInThisSave = ($existing && (int) $existing->revoked === 0 && !empty($data->revoked));

        if ($existing && (int) $existing->revoked === 1 && empty($data->revoked)) {
            throw new KenedoValidationException(
                KText::_('This key is revoked, and revoking is permanent. Create a new key instead.'),
                [['field' => 'revoked', 'label' => KText::_('Revoked'), 'message' => KText::_('Revocation cannot be undone.')]]
            );
        }

        // Who made the key and who it acts as are listed, never edited: the form does not post them,
        // and the store pipeline would write an absent field as its default (unbinding the key, or
        // turning a customer key into a back-office one). They always keep the stored values.
        if ($existing) {
            $data->kind = (string) $existing->kind;
            $data->cb_user_id = (int) $existing->cb_user_id;
            // StaffKeys changes what a key may do, and asks whoever changes it for each right
            $data->scopes = (string) $existing->scopes;
            $data->revoked = (int) $existing->revoked === 1 ? 1 : (int) !empty($data->revoked);
        }

        return parent::validateData($data, $context);

    }

    /**
     * The store wrote revoked = 1 through the form: record that the store did it, and who.
     *
     * @param int  $id
     * @param bool $wasInsert
     * @return bool
     */
    public function afterStore($id, $wasInsert)
    {

        if ($this->revokedInThisSave) {
            $this->revokedInThisSave = false;
            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery('UPDATE `#__cbx_api_tokens` SET `revoked_at` = :now, `revoked_by` = :by, `revoked_by_user_id` = :user WHERE `id` = :id AND `revoked` = 1 AND `revoked_at` IS NULL', [
                'now'  => gmdate('Y-m-d H:i:s'),
                'by'   => ConfigboxApiTokenHelper::REVOKED_BY_STORE,
                'user' => (int) ConfigboxBackOfficeAccounts::getCurrentUserId(),
                'id'   => (int) $id,
            ]);
            $db->query();
        }

        return parent::afterStore($id, $wasInsert);
    }

    // ---------------------------------------------------------------------------------------------
    // The overview's facts
    // ---------------------------------------------------------------------------------------------

    /**
     * The joins every fact of the overview reads from, in order (tok_company reads tok_owner,
     * tok_maker reads tok_access). One set for all facets: the same alias is one join.
     *
     *   tok_owner    the customer account the key acts as
     *   tok_company  the company or sales partner that person works at - a partner first, when
     *                somebody works at both; the company whose own party the person is, too
     *   tok_access   the system access whose API key this is
     *   tok_maker    the customer account that made it: who set up the system access, or who issued
     *                the customer key (the owner, or their company's administrator)
     *
     * @return string[] alias => LEFT JOIN ...
     */
    public static function getFacetJoins()
    {
        return [
            'tok_owner' => 'LEFT JOIN `#__cbx_users` AS `tok_owner` ON `tok_owner`.`id` = `apitokens`.`cb_user_id`',
            'tok_company' => "LEFT JOIN `#__cbx_company` AS `tok_company` ON `tok_company`.`id` = (
				SELECT c.`id`
				FROM `#__cbx_party` AS p
				LEFT JOIN `#__cbx_party_relationship` AS r ON r.`from_party_id` = p.`id` AND r.`relation` = 'works_at'
					AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
				JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id` OR c.`party_id` = p.`id`
				WHERE `tok_owner`.`platform_user_id` <> 0 AND p.`platform_user_id` = `tok_owner`.`platform_user_id`
				ORDER BY (c.`company_type` = 'sales_partner') DESC, r.`is_primary` DESC, c.`id`
				LIMIT 1)",
            'tok_access' => 'LEFT JOIN `#__cbx_machine_access` AS `tok_access` ON `tok_access`.`api_key_token_id` = `apitokens`.`id`',
            'tok_maker' => 'LEFT JOIN `#__cbx_users` AS `tok_maker` ON `tok_maker`.`id` = IF(`tok_access`.`id` IS NOT NULL, `tok_access`.`owner_cb_user_id`, `apitokens`.`issued_by_user_id`)',
        ];
    }

    /** @return string[] */
    public static function getKindChoices()
    {
        return [
            'personal'       => KText::_('KEYS_KIND_PERSONAL', 'Personal key'),
            'store'          => KText::_('API_KEYS_KIND_STORE', 'Store key'),
            'server'         => KText::_('KEYS_KIND_SERVER', 'Server key'),
            'store_customer' => KText::_('API_KEYS_KIND_STORE_CUSTOMER', 'Store key acting as a customer'),
            'customer'       => KText::_('API_KEYS_KIND_CUSTOMER', 'Customer key'),
            'system'         => KText::_('API_KEYS_KIND_SYSTEM', 'System access key'),
        ];
    }

    /** @return string[] The kinds the list that is open can hold */
    public static function getKindFilterChoices()
    {
        $isCustomers = (strtolower(KRequest::getKeyword('controller', '')) === 'admincustomerkeys');
        return array_intersect_key(self::getKindChoices(), array_flip($isCustomers ? ['store_customer', 'customer', 'system'] : ['personal', 'store']));
    }

    /** @return string[] */
    public static function getOwnerTypeChoices()
    {
        return [
            'person'   => KText::_('KEYS_OWNER_PERSON', 'A member of staff'),
            'store'    => KText::_('API_KEYS_OWNER_STORE', 'The store'),
            'customer' => KText::_('API_KEYS_OWNER_CUSTOMER', 'Customer without a company'),
            'company'  => KText::_('API_KEYS_OWNER_COMPANY', 'Company'),
            'partner'  => KText::_('API_KEYS_OWNER_PARTNER', 'Sales partner'),
        ];
    }

    /** @return string[] */
    public static function getStatusChoices()
    {
        return [
            'active'  => KText::_('API_KEYS_STATUS_ACTIVE', 'Active'),
            'expired' => KText::_('API_KEYS_STATUS_EXPIRED', 'Expired'),
            'revoked' => KText::_('API_KEYS_STATUS_REVOKED', 'Revoked'),
        ];
    }

    /**
     * The Company or partner filter: the companies and sales partners whose people hold a key.
     *
     * @return string[] company id => "Name (Sales partner)"
     */
    public static function getCompanyFilterChoices()
    {

        $joins = self::getFacetJoins();
        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT DISTINCT `tok_company`.`id`, `tok_company`.`company_name`, `tok_company`.`company_type`
			FROM `#__cbx_api_tokens` AS `apitokens`
			'.$joins['tok_owner'].'
			'.$joins['tok_company'].'
			WHERE `apitokens`.`cb_user_id` > 0 AND `tok_company`.`id` IS NOT NULL
			ORDER BY `tok_company`.`company_name`');

        $types = self::getOwnerTypeChoices();
        $choices = [];

        foreach ((array) $db->loadObjectList() as $row) {
            $type = ((string) $row->company_type === 'sales_partner') ? $types['partner'] : $types['company'];
            $choices[(int) $row->id] = (string) $row->company_name.' ('.$type.')';
        }

        return $choices;
    }

    /**
     * The secret's visible part: the key's prefix and id ("cbx_123_..."). The secret itself exists once,
     * at mint time - only its hash is stored.
     *
     * @param stdClass $record
     * @return string
     */
    public static function getKeyPrefix($record)
    {
        return ConfigboxApiTokenHelper::PREFIX.'_'.(int) $record->id.'_…';
    }

    /**
     * The name, under it the kind and the visible part of the key. The name leads to the key where whoever looks may
     * change it: the store's keys and the server's, and one's own.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function renderKindCell($record)
    {

        $choices = self::getKindChoices();
        $label = isset($choices[$record->key_kind]) ? $choices[$record->key_kind] : (string) $record->key_kind;
        $name = '<span class="cb-api-key-name">'.hsc($record->name).'</span>';
        $controller = self::getEditController($record);

        if ($controller !== '') {
            $url = KLink::getRoute('index.php?option=com_configbox&controller='.$controller.'&task=edit&id='.(int) $record->id, false);
            $name = '<a class="cb-api-key-name" href="'.hsc($url).'">'.hsc($record->name).'</a>';
        }

        return '<div>'.$name.'</div>'
            .'<div class="small text-body-secondary cb-api-key-kind">'.hsc($label).' · <code class="cb-api-key-prefix">'.hsc(self::getKeyPrefix($record)).'</code></div>';
    }

    /**
     * @param stdClass $record
     * @return string The controller of the form whoever is signed in may change the key in, '' for none
     */
    public static function getEditController($record)
    {

        if ((string) $record->status !== 'active') {
            return '';
        }

        switch ((string) $record->key_kind) {
            case KeyHolder::PERSONAL:
                return ((int) $record->owner_account_id === (int) ConfigboxBackOfficeAccounts::getCurrentUserId()) ? 'adminmykeys' : '';
            case KeyHolder::STORE:
                return Cbx::get(AccessCheck::class)->may('connections:manage') ? 'adminapitokens' : '';
            case KeyHolder::SERVER:
                return Cbx::get(AccessCheck::class)->may('connections:manage') ? 'adminserverkeys' : '';
        }

        return '';
    }

    /**
     * What the key may do, in words, with the rights that deserve a second look as badges.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function renderMayDoCell($record)
    {

        // A customer picked a preset, by its name
        if ((string) $record->key_kind === 'customer') {
            $presets = ConfigboxCustomerApiKeys::getPresets((string) $record->owner_type === 'partner');
            if (isset($presets[$record->level]) && (string) $record->level !== ConfigboxCustomerApiKeys::PRESET_CUSTOM) {
                return '<div class="cb-api-key-scopes">'.hsc((string) $presets[$record->level]['label']).'</div>';
            }
        }

        $words = Cbx::get(KeyWords::class);
        $held = array_values(array_filter(array_map('trim', explode(',', (string) $record->scopes))));
        $isPersonal = ((string) $record->key_kind === KeyHolder::PERSONAL);
        $html = '';

        if ($isPersonal && (string) $record->status === 'active' && !Cbx::get(KeyRights::class)->mayHavePersonalKeys((int) $record->owner_account_id)) {
            $html .= '<span class="badge text-bg-secondary cb-api-key-stopped">'.hsc(KText::_('KEYS_STOPPED_OWNER', 'Stopped: its owner may not use CBX with a key now')).'</span>';
        }

        $html .= '<div class="cb-api-key-scopes" title="'.hsc(implode(', ', $held)).'">'.hsc($words->describe((int) $record->holds_everything === 1, $held, $isPersonal)).'</div>';

        if ((int) $record->holds_everything !== 1) {
            foreach ($words->getMarks($held) as $mark) {
                $html .= '<span class="badge text-bg-warning me-1 cb-api-key-mark">'.hsc($mark).'</span>';
            }
        }

        return $html;
    }

    /**
     * Whose a key of the store's people is.
     *
     * @param stdClass $record
     * @return string HTML
     */
    protected static function renderStaffOwner($record)
    {

        if ((string) $record->key_kind === KeyHolder::PERSONAL) {
            return '<span class="cb-api-key-owner">'.hsc(ConfigboxBackOfficeAccounts::getFullName((int) $record->owner_account_id)).'</span>';
        }

        if ((string) $record->key_kind === KeyHolder::SERVER) {
            return '<span class="cb-api-key-owner text-body-secondary">'.hsc(KText::_('KEYS_OWNER_SERVER', 'This server')).'</span>';
        }

        $contact = (int) $record->contact_account_id;

        if ($contact !== 0 && Cbx::get(AccessCheck::class)->mayAccountOpen($contact)) {
            return '<span class="cb-api-key-owner">'.hsc(sprintf(KText::_('KEYS_CONTACT', 'Contact: %s'), ConfigboxBackOfficeAccounts::getFullName($contact))).'</span>';
        }

        $html = '<span class="badge text-bg-warning cb-api-key-no-contact">'.hsc(($contact !== 0) ? KText::_('KEYS_CONTACT_LEFT', 'Contact has left') : KText::_('KEYS_CONTACT_NONE', 'No contact')).'</span>';
        $controller = self::getEditController($record);

        if ($controller !== '') {
            $url = KLink::getRoute('index.php?option=com_configbox&controller='.$controller.'&task=edit&id='.(int) $record->id, false);
            $html .= '<div class="small"><a href="'.hsc($url).'">'.hsc(KText::_('KEYS_CONTACT_CHOOSE', 'Choose a person')).'</a></div>';
        }

        return $html;
    }

    /**
     * Person (linked to the customer record) and company or partner (linked to its record).
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function renderOwnerCell($record)
    {

        $types = self::getOwnerTypeChoices();

        if (in_array((string) $record->owner_type, ['store', 'person'], true)) {
            return self::renderStaffOwner($record);
        }

        $html = '';

        if (!empty($record->access_id)) {
            $html .= '<div class="cb-api-key-owner-system">'.hsc(sprintf(KText::_('API_KEYS_OWNER_SYSTEM', 'System: %s'), (string) $record->access_name)).'</div>';
        } else {
            $name = trim((string) $record->owner_first_name.' '.(string) $record->owner_last_name);
            $label = ($name !== '') ? $name : (string) $record->owner_email;
            if ($label === '') {
                $label = '#'.(int) $record->cb_user_id;
            }
            $url = KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.(int) $record->cb_user_id, false);
            $html .= '<div><a class="cb-api-key-owner" href="'.hsc($url).'">'.hsc($label).'</a></div>';
            if ($name !== '' && (string) $record->owner_email !== '') {
                $html .= '<div class="small text-body-secondary">'.hsc($record->owner_email).'</div>';
            }
        }

        if (!empty($record->owner_company_id)) {
            $url = KLink::getRoute('index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $record->owner_company_id, false);
            $html .= '<div class="small"><a class="cb-api-key-owner-company" href="'.hsc($url).'">'.hsc($record->owner_company_name).'</a> · '.hsc(isset($types[$record->owner_type]) ? $types[$record->owner_type] : '').'</div>';
        } else {
            $html .= '<div class="small text-body-secondary">'.hsc($types['customer']).'</div>';
        }

        return $html;
    }

    /**
     * @param stdClass $record
     * @return string HTML
     */
    public static function renderMadeByCell($record)
    {

        $via = (string) $record->made_via;
        $makerName = trim((string) $record->maker_first_name.' '.(string) $record->maker_last_name);
        if ($makerName === '') {
            $makerName = (string) $record->maker_email;
        }

        if (($via === ConfigboxApiTokenHelper::CREATED_VIA_CUSTOMER || $via === ConfigboxApiTokenHelper::CREATED_VIA_SYSTEM) && !empty($record->maker_id)) {
            $url = KLink::getRoute('index.php?option=com_configbox&controller=admincustomers&task=edit&id='.(int) $record->maker_id, false);
            return '<a class="cb-api-key-maker" href="'.hsc($url).'">'.hsc($makerName).'</a>';
        }

        if ($via === ConfigboxApiTokenHelper::CREATED_VIA_BACKOFFICE) {
            // created_via `backoffice`: a back-office user (on Magento an admin user, never the customer with that number)
            $name = ConfigboxBackOfficeAccounts::getFullName((int) $record->made_by_user_id);
            return '<span class="cb-api-key-maker">'.hsc(($name !== '') ? $name : KText::_('API_TOKEN_KIND_STAFF', 'Back office')).'</span>';
        }

        if ($via === ConfigboxApiTokenHelper::CREATED_VIA_CLI) {
            return '<span class="cb-api-key-maker">'.hsc(KText::_('API_KEYS_MADE_BY_CLI', 'Command line')).'</span>';
        }

        if ($via === ConfigboxApiTokenHelper::CREATED_VIA_AGENT) {
            return '<span class="cb-api-key-maker">'.hsc(KText::_('API_KEYS_MADE_BY_AGENT', 'AI agent')).'</span>';
        }

        $since = KenedoTimeHelper::getFormatted(ConfigboxApiTokenHelper::MAKER_RECORDED_SINCE.' 00:00:00', 'date');
        $title = sprintf(KText::_('API_KEYS_MADE_BY_UNKNOWN', 'Not recorded for keys made before %s'), $since);

        return '<span class="cb-api-key-maker cb-api-key-maker-unknown text-body-secondary" title="'.hsc($title).'" data-bs-toggle="tooltip">—<span class="visually-hidden"> '.hsc($title).'</span></span>';
    }

    /**
     * The status as a badge; a revoked key says by whom and why underneath.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function renderStatusCell($record)
    {

        $choices = self::getStatusChoices();
        $badges = ['active' => 'success', 'expired' => 'secondary', 'revoked' => 'danger'];
        $status = (string) $record->status;

        $html = '<span class="badge text-bg-'.hsc(isset($badges[$status]) ? $badges[$status] : 'secondary').' cb-api-key-status" data-status="'.hsc($status).'">'.hsc(isset($choices[$status]) ? $choices[$status] : $status).'</span>';

        if ($status === 'revoked') {

            $by = '';
            switch ((string) $record->revoked_by) {
                case ConfigboxApiTokenHelper::REVOKED_BY_STORE:
                    $by = KText::_('API_KEYS_REVOKED_BY_STORE', 'by the store');
                    // revoked_by `store`: a back-office user (on Magento an admin user)
                    $name = ConfigboxBackOfficeAccounts::getFullName((int) $record->revoked_by_user_id);
                    if ($name !== '') {
                        $who = sprintf(KText::_('API_KEYS_REVOKED_BY_STORE_NAMED', 'by the store (%s)'), $name);
                    }
                    break;
                case 'update':
                    $by = KText::_('KEYS_ENDED_BY_UPDATE', 'by the update to the new permissions');
                    break;
                case ConfigboxApiTokenHelper::REVOKED_BY_OWNER:
                    $by = KText::_('API_KEYS_REVOKED_BY_OWNER', 'by the owner');
                    break;
                case ConfigboxApiTokenHelper::REVOKED_BY_COMPANY_ADMIN:
                    $by = KText::_('API_KEYS_REVOKED_BY_COMPANY_ADMIN', 'by the company administrator');
                    break;
            }

            $when = !empty($record->revoked_at) ? KenedoTimeHelper::getFormatted($record->revoked_at, 'date') : '';

            // Who exactly (the back-office user's name) on hover: the column stays narrow.
            if ($by !== '') {
                $html .= '<div class="small text-body-secondary cb-api-key-revoked-by"'.(isset($who) ? ' title="'.hsc($who).'"' : '').'>'.hsc($by).'</div>';
            }
            if ($when !== '') {
                $html .= '<div class="small text-body-secondary cb-api-key-revoked-at">'.hsc($when).'</div>';
            }
            if ((string) $record->revoke_reason !== '') {
                $html .= '<div class="small text-body-secondary cb-api-key-revoke-reason">'.hsc($record->revoke_reason).'</div>';
            }
        }

        return $html;
    }

    /**
     * Revoke, for an active key. The script (configbox/adminApiTokens) asks first, with the key's name.
     *
     * @param stdClass $record
     * @return string HTML
     */
    public static function renderActionCell($record)
    {

        if ((string) $record->status !== 'active') {
            return '';
        }

        return '<button type="button" class="btn btn-sm btn-outline-danger cb-api-key-revoke" data-id="'.(int) $record->id.'">'
            .'<span class="spinner-border spinner-border-sm d-none me-1" aria-hidden="true"></span>'
            .hsc(KText::_('API_KEYS_REVOKE', 'Revoke')).'</button>';
    }

    /**
     * Hands the one-time cleartext token from the minting request to the next rendered view, and
     * forgets it. KSession-backed so it survives the redirect/XHR hop between the store POST and
     * the re-rendered list or form - and ONLY that hop.
     *
     * @return string|null The minted token, or null when there is nothing to show
     */
    public static function takeMintedTokenFlash()
    {

        $token = KSession::get(self::FLASH_KEY_MINTED_TOKEN);

        if ($token !== null) {
            KSession::delete(self::FLASH_KEY_MINTED_TOKEN);
        }

        return is_string($token) ? $token : null;

    }

}
