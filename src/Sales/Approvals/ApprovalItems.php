<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KText;
use Rovexo\CbxCore\Agents\Access\AccessRequests;
use Rovexo\CbxCore\Agents\Connections\DocumentAuthors;
use Rovexo\CbxCore\Agents\Orders\StoreApprovalQueue;
use Rovexo\CbxCore\Customer\Companies\CompanyChangeFields;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingLinks;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Store\Places\AddressLines;
use stdClass;

/**
 * One approval as every surface shows it: the storefront's Approvals page, the dashboard, the REST API.
 *
 *   type, typeLabel   the kind and its name
 *   id, key           the approval's id, and kind-id as one text
 *   title, subtitle   what it is about and whose it is
 *   requestedAt, requestedBy
 *   facts             label => text, what a decider needs to see
 *   said              the person's own words
 *   amount            for a quote: its net total in the store's money format
 *   link              where to look closer on the storefront (the quote); '' for none
 *   backOfficeLink    where the back office has it; '' for none
 *   decisions         the buttons of the kind
 *   row               the approval as its kind keeps it
 *   blocker, mayDecide  why the person of the request may not decide it ('' when they may)
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\ApprovalItems`; describe() is where a kind of
 * its own says how it is shown.
 */
class ApprovalItems
{
    public function __construct(
        protected ApprovalKinds $kinds,
        protected ApprovalBlockers $blockers,
        protected ApprovalTexts $texts,
        protected AddressLines $addressLines,
        protected CompanyChangeFields $changeFields,
        protected AccessRequests $agentRequests,
        protected MachineAccessModule $machineAccess,
        protected DocumentAuthors $authors,
        protected QuotePricingPermissions $pricing,
        protected QuotePricingLinks $pricingLinks,
        protected StoreApprovalQueue $agentOrders,
        protected CurrencyRepository $currencies
    ) {
    }

    /**
     * @param object|null $row The approval as its kind keeps it; null gives an empty item nobody may decide
     */
    #[LegacyName('ConfigboxApprovals::getItem')]
    public function getFor(string $type, ?object $row): object
    {
        $definition = $this->kinds->get($type);
        $values = new Row(($row !== null) ? \get_object_vars($row) : []);

        $item = new stdClass();
        $item->type = $type;
        $item->typeLabel = ($definition !== null) ? $definition['label'] : $type;
        $item->id = $values->int('id');
        $item->key = $type . '-' . $values->int('id');
        $item->title = '';
        $item->subtitle = '';
        $item->requestedAt = '';
        $item->requestedBy = '';
        $item->facts = [];
        $item->said = '';
        $item->amount = '';
        $item->link = '';
        $item->backOfficeLink = '';
        $item->decisions = ($definition !== null) ? $definition['decisions'] : [];
        $item->row = $row;

        if ($row !== null) {
            $this->describe($item, $type, $values, $row);
        }

        $item->blocker = $this->blockers->getFor($type, $row);
        $item->mayDecide = ($item->blocker === '');

        return $item;
    }

    /**
     * Fills in what the kind shows of its approval.
     *
     * @param stdClass $item   getFor()'s record, with its texts still empty
     * @param Row      $values The approval's values
     */
    protected function describe(stdClass $item, string $type, Row $values, object $row): void
    {
        $facts = [];
        $requestsLink = 'index.php?option=com_configbox&controller=companies&show=requests&request_type=' . $type;

        switch ($type) {
            case ApprovalTypes::SALES_PARTNER:
            case ApprovalTypes::DIRECT_CUSTOMER:
                $item->title = $values->string('display_name');
                $item->subtitle = $values->string('company_name');
                $item->requestedAt = !empty($values->raw('requested_at')) ? $values->string('requested_at') : $values->string('created_at');
                $info = new Row(\is_array($values->raw('info')) ? $values->raw('info') : []);

                if (!empty($values->raw('email'))) {
                    $facts[KText::_('APPROVALS_FACT_EMAIL', 'E-mail')] = $values->string('email');
                }

                $place = \trim(\implode(', ', \array_filter([
                    \trim(\trim($info->string('postal_code')) . ' ' . \trim($info->string('city'))),
                    empty($info->raw('country_code')) ? '' : $this->addressLines->getRegionLine($info->string('country_code')),
                ])));

                if ($place !== '') {
                    $facts[KText::_('APPROVALS_FACT_PLACE', 'Where')] = $place;
                }

                if (!empty($info->raw('tax_id'))) {
                    $facts[KText::_('APPROVALS_FACT_TAX_ID', 'VAT ID')] = $info->string('tax_id');
                }

                $item->said = $info->has('application_note') ? \trim($info->string('application_note')) : '';
                $item->backOfficeLink = $requestsLink;
                break;

            case ApprovalTypes::COMPANY_CHANGE:
                $item->title = $values->string('company_name');
                $item->subtitle = $values->string('display_name');
                $item->requestedAt = $values->string('requested_at');
                $fields = $this->changeFields->getFor();
                $previous = \is_array($values->raw('previous')) ? $values->raw('previous') : [];

                foreach ((array) $values->raw('proposed') as $name => $value) {
                    $field = $fields[$name] ?? null;
                    $label = \is_array($field) ? self::toText($field['label'] ?? null) : (string) $name;
                    $was = isset($previous[$name]) ? $this->changeFields->getDisplayValue((string) $name, self::toText($previous[$name])) : '';
                    $facts[$label] = (($was !== '') ? $was : '-') . ' → ' . ((\trim(self::toText($value)) !== '') ? $this->changeFields->getDisplayValue((string) $name, self::toText($value)) : '-');
                }

                $item->said = \trim($values->string('message'));
                $item->backOfficeLink = 'index.php?option=com_configbox&controller=companies&task=edit&id=' . $values->int('company_id');
                break;

            case ApprovalTypes::AGENT_USE:
                $item->title = $values->string('display_name');
                $item->subtitle = $values->string('company_name');
                $item->requestedAt = $values->string('requested_at');
                $intents = $this->agentRequests->getIntents();

                if (!empty($values->raw('email'))) {
                    $facts[KText::_('APPROVALS_FACT_EMAIL', 'E-mail')] = $values->string('email');
                }

                if (\trim($values->string('software')) !== '') {
                    $facts[KText::_('AGENT_REQUEST_FIELD_SOFTWARE', 'Which AI assistant or software')] = $values->string('software');
                }

                $facts[KText::_('AGENT_REQUEST_FIELD_INTENT', 'What it should be able to do')] = self::choose($intents, $values->raw('intent'));
                $item->said = \trim($values->string('purpose'));
                $item->backOfficeLink = $requestsLink;
                break;

            case ApprovalTypes::MACHINE_ACCESS:
                $item->title = $values->string('name');
                $item->subtitle = $values->string('company_name');
                $item->requestedBy = $values->string('display_name');
                $item->requestedAt = $values->string('requested_at');

                if ($values->has('software') && \trim($values->string('software')) !== '') {
                    $facts[KText::_('MACHINE_ACCESS_FIELD_SOFTWARE', 'Which software')] = $values->string('software');
                }

                if ($values->has('powers')) {
                    $facts[KText::_('MACHINE_ACCESS_FIELD_POWERS', 'What it may do')] = self::choose($this->machineAccess->getPowers(), $values->raw('powers'));
                }

                $item->said = $values->has('purpose') ? \trim($values->string('purpose')) : '';
                $item->backOfficeLink = $requestsLink;
                break;

            case ApprovalTypes::AGENT_ORDER:
                $item->title = \sprintf(KText::_('APPROVALS_QUOTE_TITLE', 'Quote %s'), $values->string('quote_number'));
                $item->subtitle = $values->string('customer_name');
                $item->requestedBy = $values->string('requested_by_name');
                $item->requestedAt = $values->string('store_approval_requested_at');
                $item->amount = $this->texts->formatAmount($values->float('total_net'), $values->string('currency'));
                $facts[KText::_('APPROVALS_FACT_AGENT', 'AI agent')] = $this->authors->getAgentLabel($row);
                // The store's people see a quote on the pricing page - the buyer's page is the buyer's only
                $item->link = $this->pricing->mayViewQuote($row) ? $this->pricingLinks->getPageLink($values->int('id')) : '';
                $item->backOfficeLink = $this->agentOrders->getLink();
                break;

            case ApprovalTypes::PRICE_RELEASE:
                $item->title = \sprintf(KText::_('APPROVALS_QUOTE_TITLE', 'Quote %s'), $values->string('quote_number'));
                $item->subtitle = $values->string('customer_name');
                $item->requestedBy = $values->string('author_name');
                $item->requestedAt = $values->string('created_at');
                $item->amount = $this->texts->formatAmount($values->float('total_net'), $values->string('currency'));
                $facts[KText::_('APPROVALS_FACT_CALCULATED', 'As calculated')] = $item->amount . ' ' . KText::_('APPROVALS_NET', 'net');
                $item->link = $this->pricingLinks->getPageLink($values->int('id'));
                $item->backOfficeLink = 'index.php?option=com_configbox&controller=quotes&task=edit&id=' . $values->int('id');
                break;

            case ApprovalTypes::COMPANY_ORDER:
                $item->title = \sprintf(KText::_('APPROVALS_QUOTE_TITLE', 'Quote %s'), $values->string('quote_number'));
                $item->subtitle = $values->string('customer_name');
                $item->requestedBy = $values->string('requested_by_name');
                $item->requestedAt = $values->string('approval_requested_at');
                $item->amount = $this->texts->formatAmount($values->float('total_net'), $values->string('currency'));
                $facts[KText::_('COMMERCE2_COMPANY_LIMIT', 'Limit')] = $this->texts->formatAmount($values->float('approval_limit_net'), $this->currencies->getBase()->code ?? '');
                $item->said = \trim($values->string('approval_note'));
                $item->link = 'index.php?option=com_configbox&controller=commerce2quotes&task=showQuote&quote_id=' . $values->int('id');
                break;
        }

        $item->facts = $facts;
    }

    /**
     * @param array<array-key, mixed> $choices Value => its words
     * @return string The words of a value, the value itself where the choices do not know it
     */
    protected static function choose(array $choices, mixed $value): string
    {
        $words = (\is_int($value) || \is_string($value)) ? ($choices[$value] ?? null) : null;

        return ($words !== null) ? self::toText($words) : self::toText($value);
    }

    protected static function toText(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }
}
