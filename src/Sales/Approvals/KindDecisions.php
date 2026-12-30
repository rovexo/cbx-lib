<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Approvals;

use KenedoValidationException;
use KText;
use Rovexo\CbxCore\Agents\Access\AccessRequests;
use Rovexo\CbxCore\Agents\Orders\StoreApprovals;
use Rovexo\CbxCore\Customer\Companies\CompanyChanges;
use Rovexo\CbxCore\Customer\Companies\CompanyParties;
use Rovexo\CbxCore\Customer\CompanyAccounts\CompanyAccountDecisions;
use Rovexo\CbxCore\Customer\Parties\RequestParty;
use Rovexo\CbxCore\Customer\Partners\NewPartners;
use Rovexo\CbxCore\Customer\Partners\PartnerMemory;
use Rovexo\CbxCore\Customer\Partners\PartnerRequestDecisions;
use Rovexo\CbxCore\Customer\Partners\Partners;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Sales\Approvals\Company\OrderDecisions;

/**
 * What a decision does, per kind: each ends in the decision service the kind always had.
 *
 *   sales_partner    PartnerRequestDecisions::decide()  - approved for a company: an existing one, a new one
 *                    by its name, or one made from the whole company form
 *   direct_customer  CompanyAccountDecisions::decide()  - the same
 *   company_change   CompanyChanges::markApplied() / decline() - approved as it was asked, unless the store
 *                    saved the values itself first (option alreadySaved)
 *   ai_agent         AccessRequests::decide()
 *   machine_access   the module's own (MachineAccessModule)
 *   agent_order      StoreApprovals::decide()
 *   price_release    the quote is released with the store's prices, or the request declined (StoreQuotes)
 *   company_order    OrderDecisions::decide() - by the party of the request, or the one named
 *
 * It decides; whether the person may is asked before (ApprovalDecisions). One rule is here because it is about
 * what is chosen, not about the approval: a regional sales manager approves a sales partner request for one of
 * their own sales partners only.
 *
 * A store replaces this class with `CbxCustom\Sales\Approvals\KindDecisions`; run() is where a kind of its
 * own says what a decision does.
 */
class KindDecisions
{
    public function __construct(
        protected DecisionPlace $place,
        protected ActingAccount $acting,
        protected RegionalManagers $managers,
        protected PartnerRequestDecisions $partnerRequests,
        protected NewPartners $newPartners,
        protected CompaniesFromRequests $companiesFromRequests,
        protected CompanyAccountDecisions $companyAccounts,
        protected CompanyChanges $companyChanges,
        protected CompanyParties $companyParties,
        protected PartnerMemory $partnerMemory,
        protected AccessRequests $agentRequests,
        protected MachineAccessModule $machineAccess,
        protected StoreApprovals $agentOrders,
        protected StoreQuotes $quotes,
        protected RequestParty $party,
        protected OrderDecisions $companyOrders,
        protected SchemaReader $schema,
        protected Database $database
    ) {
    }

    /**
     * @param object                  $row     The approval, read under the lock and still waiting
     * @param string                  $note    For the person who asked (where the kind has a message)
     * @param array<array-key, mixed> $options What the kind needs beyond yes or no (ApprovalDecisions::decide())
     * @return array{approved: bool, orderId: int, companyId: int, record: mixed}
     */
    public function run(string $type, object $row, bool $approve, string $note, array $options): array
    {
        // In the back office the back-office user decides (on Magento an admin user, not the storefront's customer)
        $inBackOffice = $this->place->isBackOffice();
        $deciderId = $this->place->getDeciderId();
        $values = new Row(\get_object_vars($row));
        $given = new Row($options);
        $id = $values->int('id');
        $result = ['approved' => $approve, 'orderId' => 0, 'companyId' => 0, 'record' => null];

        switch ($type) {
            case ApprovalTypes::SALES_PARTNER:
                if (!$approve) {
                    $result['record'] = $this->partnerRequests->decide($id, Partners::STATUS_REJECTED, $note, $deciderId);
                    break;
                }

                $companyData = $given->raw('company_data');

                if ($given->raw('mode') === 'new' && \is_object($companyData)) {
                    // The whole company form was filled in
                    $partnerId = $this->companiesFromRequests->create($type, $row, $companyData);
                } elseif ($given->raw('mode') === 'new') {
                    $partner = $this->newPartners->createFromRequest($id, $given->string('company_name'), $given->int('regional_sales_manager_id'));
                    $partnerId = ($partner !== null) ? (new Row(\get_object_vars($partner)))->int('id') : 0;
                } else {
                    $partnerId = $given->int('existing_partner_id');

                    // A regional sales manager approves for one of their own sales partners
                    if (!$partnerId || ($this->managers->isRestricted() && !\in_array($partnerId, $this->managers->getPartnerIds(), true))) {
                        throw $this->refuseField('existing_partner_id', KText::_('COMMERCE2_PARTNER_JOIN_CHOOSE', 'Choose the company the applicant belongs to.'));
                    }
                }

                $result['record'] = $this->partnerRequests->decide($id, Partners::STATUS_APPROVED, $note, $deciderId, $partnerId);
                $result['companyId'] = $partnerId;
                break;

            case ApprovalTypes::DIRECT_CUSTOMER:
                if (!$approve) {
                    $result['record'] = $this->companyAccounts->decide($id, Partners::STATUS_REJECTED, $note, $deciderId);
                    break;
                }

                $companyData = $given->raw('company_data');

                if ($given->raw('mode') === 'new' && \is_object($companyData)) {
                    $companyId = $this->companiesFromRequests->create($type, $row, $companyData);
                } elseif ($given->raw('mode') === 'new') {
                    $this->companiesFromRequests->assertPersonIsFree($type, $row);
                    $company = $this->companyAccounts->createCompany($id, $given->string('company_name'), $given->int('customer_group_id'));
                    $companyId = (new Row(\get_object_vars($company)))->int('id');
                } else {
                    $companyId = $given->int('existing_partner_id');

                    if (!$companyId) {
                        throw $this->refuseField('existing_partner_id', KText::_('COMMERCE2_CUSTOMER_DECIDE_CHOOSE', 'Choose the company the applicant belongs to.'));
                    }
                }

                $result['record'] = $this->companyAccounts->decide($id, Partners::STATUS_APPROVED, $note, $deciderId, $companyId);
                $result['companyId'] = $companyId;
                break;

            case ApprovalTypes::COMPANY_CHANGE:
                if (!$approve) {
                    $result['record'] = $this->companyChanges->decline($values->int('company_id'), $note, $deciderId);
                    break;
                }

                // From the company's form the store saved the values first. From anywhere else the request is
                // applied as it was asked
                if (empty($options['alreadySaved'])) {
                    $this->applyChangeAsAsked($values);
                }

                $result['record'] = $this->companyChanges->markApplied($values->int('company_id'), $deciderId);
                $result['companyId'] = $values->int('company_id');
                break;

            case ApprovalTypes::AGENT_USE:
                $result['record'] = $this->agentRequests->decide($id, $approve, $note, $deciderId);
                break;

            case ApprovalTypes::MACHINE_ACCESS:
                $result['record'] = $this->machineAccess->decide($id, $approve, $note, $deciderId);
                break;

            case ApprovalTypes::AGENT_ORDER:
                $result['orderId'] = $this->agentOrders->decide($id, $approve, $note, $deciderId);
                break;

            case ApprovalTypes::PRICE_RELEASE:
                // A release records the back-office user itself (released_in_back_office, from no website
                // account); it gets the website account as before
                $accountId = (int) $this->acting->getId();

                if ($approve) {
                    $result['record'] = $this->quotes->release($id, (array) $given->raw('unit_prices'), \trim($given->string('valid_until')), $accountId, $given->has('reason') ? $given->string('reason') : 'approvals');
                } else {
                    // Declined: final (declined), or back to the buyer to change and send again (returned)
                    $outcome = ($given->raw('outcome') === StoreQuotes::DECLINE_RETURN) ? StoreQuotes::DECLINE_RETURN : StoreQuotes::DECLINE_FINAL;
                    $result['record'] = $this->quotes->decline($id, $note, $outcome, $accountId);
                }
                break;

            case ApprovalTypes::COMPANY_ORDER:
                // The signed-in buyer, or - from a customer's own agent - the party its connection acts as,
                // whose mandate then also has to cover the connection (OrderDecisions::decide() checks both)
                $partyId = $given->has('party_id') ? $given->int('party_id') : (int) $this->party->getId();
                $result['orderId'] = $this->companyOrders->decide($id, $partyId, $approve, $note, !empty($options['via_connection']));
                break;
        }

        // Where it was decided, for the decider's name. A price release records its own; a company's order is
        // decided by a party
        $this->place->record($type, $id, $inBackOffice, $result['orderId']);

        return $result;
    }

    /**
     * Writes what a sales partner asked for onto the company - the company columns among the proposed values,
     * nothing else - and keeps the company's own party in step. A value named id is never written: it is the key
     * of the record, and would point the change at another company.
     *
     * @param Row $request The change request: company_id, proposed (name => value)
     */
    protected function applyChangeAsAsked(Row $request): void
    {
        $companyId = $request->int('company_id');
        $update = ['id' => (string) $companyId];
        $changed = false;

        foreach ((array) $request->raw('proposed') as $name => $value) {
            $name = (string) $name;

            if ($name !== 'id' && \preg_match('/^[a-z0-9_]+$/', $name) && $this->schema->hasColumn('#__cbx_company', $name)) {
                $update[$name] = \is_scalar($value) ? (string) $value : '';
                $changed = true;
            }
        }

        if (!$changed) {
            return;
        }

        $assignments = [];
        $values = ['key' => $update['id']];
        $position = 0;

        foreach ($update as $name => $value) {
            $placeholder = 'v' . $position++;
            $assignments[] = '`' . $name . '` = :' . $placeholder;
            $values[$placeholder] = $value;
        }

        $this->database->run('UPDATE `#__cbx_company` SET ' . \implode(', ', $assignments) . ' WHERE `id` = :key', $values);
        $this->companyParties->sync($companyId);
        $this->partnerMemory->forget();
    }

    protected function refuseField(string $field, string $message): KenedoValidationException
    {
        return new KenedoValidationException($message, [['field' => $field, 'label' => '', 'message' => $message]]);
    }
}
