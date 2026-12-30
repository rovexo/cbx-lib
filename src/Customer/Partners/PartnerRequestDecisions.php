<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use KenedoNotFoundException;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use KText;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Customer\Companies\CompanyTypes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * The store decides a person's request for an account: approve them as one of a company's people, or decline.
 *
 * Why approval: being a partner's person changes what somebody is shown and may do - partner prices (the
 * company's customer group), documents raised in another party's name, and, when the store allows it, binding
 * orders. None of that should follow from filling in a form.
 *
 * Approving ties the person to the company, puts them in its customer group, hands the customers they kept to
 * the company and sends them the welcome e-mail (once, when the store switched that on). Declining tells them
 * (once). The webhooks are told (account_request.decided).
 */
class PartnerRequestDecisions
{
    /** What a request can be decided as */
    public const DECISIONS = [Partners::STATUS_APPROVED, Partners::STATUS_REJECTED];

    public function __construct(
        protected Database $database,
        protected Partners $partners,
        protected PartnerEmployees $employees,
        protected PartnerPeople $people,
        protected PartnerMemory $memory,
        protected PartnerWelcomeTexts $welcomeTexts,
        protected PartnerWelcomeMails $welcomeMails,
        protected PartnerRequestMails $requestMails,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * Deciding the same thing twice changes nothing but the note.
     *
     * @param string $status approved | rejected
     * @param string $note Shown to the person
     * @param int $decidedByAccountId The website account of who decides; 0 for nobody in particular (the console)
     * @param int $companyId Approving: the company the person belongs to
     * @return KenedoObject|null The person's record (PartnerEmployees)
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxCommerce2Partner::decideEmployee')]
    public function decide(int $employeeId, string $status, string $note = '', int $decidedByAccountId = 0, int $companyId = 0): ?KenedoObject
    {
        $employee = $this->employees->get($employeeId);

        if ($employee === null) {
            throw new KenedoNotFoundException('There is no sales partner account request with ID ' . $employeeId . '.');
        }

        if (!\in_array($status, static::DECISIONS, true)) {
            throw new KenedoValidationException('"' . $status . '" is not a decision. Use one of: approved, rejected.');
        }

        $request = new Row(get_object_vars($employee));
        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        $partyId = $request->int('party_id');
        $partner = null;

        if ($status === Partners::STATUS_APPROVED) {
            $partner = Row::of($this->partners->get($companyId));

            if ($partner === null) {
                throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_JOIN_CHOOSE', 'Choose the company the applicant belongs to.'));
            }
        }

        $note = trim($note);

        $this->database->transaction(function () use ($request, $partner, $partyId, $status, $note, $now, $decidedByAccountId): void {
            // Whatever company they were with before - a person has one. Somebody who is declined keeps the
            // company they buy with: asking for a partner account costs nobody their own company.
            $former = ($request->int('company_id') !== 0) ? Row::of($this->partners->get($request->int('company_id'))) : null;
            $keepsFormer = ($former !== null && $partner === null && $former->raw('company_type') !== CompanyTypes::SALES_PARTNER);

            if ($former !== null && !$keepsFormer && ($partner === null || $former->int('id') !== $partner->int('id'))) {
                $this->database->run(
                    "DELETE FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `from_party_id` = :person AND `to_party_id` = :company",
                    ['person' => $partyId, 'company' => $former->int('party_id')]
                );
            }

            if ($partner !== null) {
                $this->people->add($partner->int('id'), $partyId);

                // Invited as a supervisor by one of the partner's supervisors
                $info = $request->raw('info');

                if (\is_array($info) && isset($info['partner_role']) && $this->isSupervisorRole($info['partner_role'])) {
                    $this->database->run(
                        "UPDATE `#__cbx_party_relationship` SET `partner_role` = 'supervisor' WHERE `relation` = 'works_at' AND `from_party_id` = :person AND `to_party_id` = :company",
                        ['person' => $partyId, 'company' => $partner->int('party_id')]
                    );
                }
            }

            $this->database->run(
                'UPDATE `#__cbx_company_user`
                SET `status` = :status, `company_id` = :partner, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user, `updated_at` = :now2
                WHERE `id` = :id',
                [
                    'status' => $status,
                    'partner' => ($partner !== null) ? $partner->int('id') : (($keepsFormer && $former !== null) ? $former->int('id') : null),
                    'note' => ($note !== '') ? $note : null,
                    'now' => $now,
                    'user' => ($decidedByAccountId !== 0) ? $decidedByAccountId : null,
                    'now2' => $now,
                    'id' => $request->int('id'),
                ]
            );
        });

        $this->memory->forget();

        if ($partner !== null) {
            $this->memory->forgetCustomerGroups();
        }

        KLog::log('Sales partner account request ' . $request->string('id') . ' (party ' . $partyId . ') set to "' . $status . '"' . (($partner !== null) ? ' for partner ' . $partner->string('id') . ' ("' . $partner->string('company_name') . '")' : '') . ' by user ' . $decidedByAccountId . '.', 'debug');

        if ($partner !== null && $partner->raw('status') === Partners::STATUS_APPROVED && empty($request->raw('welcome_sent_at')) && $this->welcomeTexts->isAutomatic()) {
            // Told once, on the way in; the back office can send the e-mail again by hand
            $this->welcomeMails->sendToEmployee($request->int('id'));
        }

        if ($status === Partners::STATUS_REJECTED && $request->raw('status') !== Partners::STATUS_REJECTED) {
            // Told once, when the decision is made; declining what is already declined writes nothing
            $this->requestMails->tellOfDecline($request->int('id'));
        }

        if ($status !== $request->raw('status') || $request->int('company_id') !== (($partner !== null) ? $partner->int('id') : 0)) {
            $this->emitDecided($request->int('id'), $request->string('status'), $status, $status . ':' . $now);
        }

        return $this->employees->get($request->int('id'));
    }

    /**
     * Whether what a request says about the person's role in the company is "supervisor".
     */
    protected function isSupervisorRole(mixed $role): bool
    {
        return $role === PartnerTeamRoles::SUPERVISOR;
    }

    /**
     * Tells the webhooks that a request was decided (account_request.decided).
     *
     * @param string $key Tells one decision from the next for the receivers
     */
    protected function emitDecided(int $employeeId, string $from, string $to, string $key): void
    {
        $this->webhooks->emit(WebhookEvents::ACCOUNT_REQUEST_DECIDED, $employeeId, ['status' => [$from, $to]], [], $key);
    }
}
