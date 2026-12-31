<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use ConfigboxApprovalRecipients;
use ConfigboxApprovals;
use KenedoPlatform;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Request;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\KeptElsewhere;
use Rovexo\CbxCore\Framework\Properties\Storing\PlainArrays;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientListChanges;
use Rovexo\CbxCore\Sales\Approvals\Recipients\RecipientLists;
use stdClass;

use function defined;
use function is_array;
use function json_encode;

defined('CB_VALID_ENTRY') or die();

/**
 * Who decides the store's approvals and is told about them: per kind of approval, a list of user
 * accounts. A row "Every kind" stands for the kinds that name nobody of their own. Only accounts -
 * since 3.8.285 no website groups and no e-mail addresses of people without an account.
 *
 * No column and no table of its own - kept by ConfigboxApprovalRecipients in the Commerce settings
 * (`approval_recipients`). Being listed lets an account decide; adding one puts it into the website
 * group for approvers, removing one takes it out again (ConfigboxApprovalRecipients::setConfig()).
 *
 * On a record the value is the map: row (default or a kind) => {users: [ids]}. An API write takes the
 * same map and replaces it as a whole; the form posts the rows it shows and leaves the others alone.
 *
 * @see ConfigboxApprovalRecipients
 * @see assets/javascript/properties/accountList.js
 */
#[LegacyName('KenedoPropertyApprovalrecipients')]
class ApprovalrecipientsProperty extends KenedoProperty
{
    use KeptElsewhere;

    public function getJsInitCallsOnce()
    {
        return ['configbox/properties/accountList::initOnce'];
    }

    public function getStyleSheetUrls()
    {
        return [KenedoPlatform::p()->getUrlAssets().'/css/properties/accountlist.css'];
    }

    /**
     * @return array<string, mixed>
     */
    public function getApiValueSchema()
    {
        return [
            // Nothing set is an empty list: PHP has one kind of empty array
            'type' => ['object', 'array'],
            'maxItems' => 0,
            'description' => 'Row => the accounts that decide it. Rows: `default` (every kind that names nobody of its own) and the kinds of approval (sales_partner, direct_customer, company_change, ai_agent, machine_access, agent_order). `users`: platform user ids - any account of the site; being listed lets the account decide and puts it into the website group for approvers. On Magento: admin users whose role opens CBX, no customers. Groups and e-mail addresses are not accepted (since 3.8.285).',
            'additionalProperties' => [
                'type' => 'object',
                'properties' => [
                    'users' => ['type' => 'array', 'items' => ['type' => ['number', 'string']]],
                ],
            ],
        ];
    }

    /**
     * @return string[] row => label, as the form lists them: Every kind, then the kinds the store uses
     *                  and any kind that names somebody already
     */
    public static function getRows()
    {
        $rows = [ConfigboxApprovalRecipients::DEFAULT_ROW => KText::_('APPROVALS_RECIPIENTS_DEFAULT_ROW', 'Every kind')];
        $config = Cbx::get(RecipientLists::class)->getAll();

        foreach (ConfigboxApprovals::getTypes() as $type => $definition) {
            // Prices are told by a setting of their own - Who prices requested quotes (3.8.190).
            if ($definition['scope'] !== ConfigboxApprovals::SCOPE_STORE || $type === ConfigboxApprovals::TYPE_PRICE_RELEASE) {
                continue;
            }
            if (!empty($definition['inUse']) || !empty($config[$type]['users'])) {
                $rows[$type] = $definition['labelPlural'];
            }
        }

        return $rows;
    }

    /**
     * The form posts `<name>[<row>][users][]` per account listed, `<name>[__rows][]` per row it shows
     * and `<name>[__sent]`. Nothing posted at all means "not part of this request".
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        if (Cbx::get(Request::class)->getVar($this->propertyName) === null) {
            $data->{$this->propertyName} = null;
            return;
        }

        $posted = Cbx::get(Request::class)->getArray($this->propertyName);
        $shown = (isset($posted['__rows']) && is_array($posted['__rows'])) ? $posted['__rows'] : null;
        unset($posted['__sent'], $posted['__rows']);

        // The form: the rows it showed, the others as they are.
        if ($shown !== null) {
            $config = Cbx::get(RecipientLists::class)->getAll();
            foreach (array_map(strval(...), array_filter($shown, is_scalar(...))) as $row) {
                $config[$row] = isset($posted[$row]) ? $posted[$row] : ['users' => []];
            }
            $posted = $config;
        }

        $data->{$this->propertyName} = $posted;
    }

    /**
     * @param object $data
     * @return true
     * @throws KenedoValidationException for a row that names groups or e-mail addresses
     */
    public function check($data)
    {
        $config = $data->{$this->propertyName} ?? null;

        if ($config === null) {
            return true;
        }

        $config = Cbx::get(PlainArrays::class)->of($config);

        if (!is_array($config)) {
            throw KenedoValidationException::forProperty($this, KText::_('APPROVALS_RECIPIENTS_INVALID', 'The recipients could not be read.'));
        }

        foreach ($config as $entry) {
            if (is_array($entry) && (!empty($entry['emails']) || !empty($entry['groups']))) {
                throw KenedoValidationException::forProperty($this, KText::_('APPROVALS_RECIPIENTS_ACCOUNTS_ONLY', 'Only user accounts can decide approvals. Add the person\'s account instead of an e-mail address or a group.'));
            }
        }

        return true;
    }

    /**
     * Writes the lists - unless they are what is there already.
     *
     * @param object $data
     * @return bool
     */
    public function store(&$data)
    {
        $config = $data->{$this->propertyName} ?? null;
        unset($data->{$this->propertyName});

        if ($config === null) {
            return true;
        }

        $config = Cbx::get(PlainArrays::class)->of($config);

        // Rows that name nobody are not kept (setConfig()), so an untouched form compares equal.
        $clean = [];
        foreach ((array) $config as $row => $entry) {
            $entry = Cbx::get(RecipientLists::class)->clean($entry);
            if ($entry['users']) {
                $clean[(string) $row] = $entry;
            }
        }

        if (json_encode($clean) !== json_encode(Cbx::get(RecipientLists::class)->getAll())) {
            Cbx::get(RecipientListChanges::class)->replaceAll($clean);
        }

        return true;
    }

    /**
     * @param object $data
     * @return void
     */
    public function appendDataForGetRecord(&$data)
    {
        $data->{$this->propertyName} = Cbx::get(RecipientLists::class)->getAll();
    }
}
