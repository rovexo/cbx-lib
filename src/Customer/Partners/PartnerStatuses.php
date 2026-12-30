<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Customer\Partners;

use ConfigboxCommerceEnums;
use KenedoNotFoundException;
use KenedoObject;
use KenedoTimeHelper;
use KenedoValidationException;
use KLog;
use Rovexo\CbxCore\Api\Webhooks\WebhookEmitter;
use Rovexo\CbxCore\Api\Webhooks\WebhookEvents;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Database\Database;

/**
 * A company's own status: active (`approved`) or paused (`suspended`).
 *
 * There is no approving a company - the store keeps its companies itself; what is approved is the person
 * (PartnerRequestDecisions).
 *
 * Tells the webhooks: company.status_changed.
 */
class PartnerStatuses
{
    public function __construct(
        protected Database $database,
        protected Partners $partners,
        protected PartnerMemory $memory,
        protected PartnerCustomers $customers,
        protected WebhookEmitter $webhooks
    ) {
    }

    /**
     * The store pauses a company or takes it back. Setting the status it has changes nothing but the note.
     *
     * @param string $status approved | suspended
     * @param string $note Shown to the company's people with the status
     * @param int $decidedByAccountId The website account of who decided; 0 for nobody in particular (the console)
     * @return KenedoObject|null The company, as Partners::get() gives it
     * @throws KenedoValidationException|KenedoNotFoundException
     */
    #[LegacyName('ConfigboxCommerce2Partner::setStatus')]
    public function set(int $companyId, string $status, string $note = '', int $decidedByAccountId = 0): ?KenedoObject
    {
        $partner = Row::of($this->partners->get($companyId));

        if ($partner === null) {
            throw new KenedoNotFoundException('There is no sales partner with ID ' . $companyId . '.');
        }

        if (!$this->isStatus($status)) {
            throw new KenedoValidationException('"' . $status . '" is not a sales partner status. Use one of: ' . implode(', ', $this->getStatuses()) . '.');
        }

        $now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
        $note = trim($note);

        $this->database->run(
            'UPDATE `#__cbx_company` SET `status` = :status, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user, `updated_at` = :now2 WHERE `id` = :id',
            [
                'status' => $status,
                'note' => ($note !== '') ? $note : null,
                'now' => $now,
                'user' => ($decidedByAccountId !== 0) ? $decidedByAccountId : null,
                'now2' => $now,
                'id' => $partner->int('id'),
            ]
        );

        $this->memory->forget();

        if ($status === Partners::STATUS_APPROVED) {
            $this->memory->forgetCustomerGroups();
            $this->customers->adopt($partner->int('id'));
        }

        KLog::log('Company ' . $partner->string('id') . ' ("' . $partner->string('company_name') . '") set to "' . $status . '" by user ' . $decidedByAccountId . '.', 'debug');

        if ($status !== $partner->raw('status')) {
            $this->emitChanged($partner->int('id'), $partner->string('status'), $status, ($note !== '') ? $note : null, $status . ':' . $now);
        }

        return $this->partners->get($partner->int('id'));
    }

    /**
     * Whether a word is a status a company can have.
     */
    protected function isStatus(string $status): bool
    {
        return (bool) ConfigboxCommerceEnums::isValid('companyStatus', $status);
    }

    /**
     * @return list<string> The statuses a company can have
     */
    protected function getStatuses(): array
    {
        return array_values(array_map('strval', (array) ConfigboxCommerceEnums::keys('companyStatus')));
    }

    /**
     * Tells the webhooks that a company's status changed (company.status_changed).
     *
     * @param string $key Tells one change from the next for the receivers
     */
    protected function emitChanged(int $companyId, string $from, string $to, ?string $note, string $key): void
    {
        $this->webhooks->emit(WebhookEvents::COMPANY_STATUS_CHANGED, $companyId, ['status' => [$from, $to]], ['note' => $note], $key);
    }
}
