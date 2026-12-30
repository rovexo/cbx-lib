<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing\Tax;

use ConfigboxVatIdProvider;
use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Store\StoreRecords;
use Throwable;

/**
 * The ONE VAT ID check of the store: whether a customer's VAT ID is registered for cross-border trade in the EU,
 * asked of the EU's VIES service (vatid/providers/vies), cached, and kept as proof.
 *
 * WHY: a VAT-free intra-Community supply (Article 138 Directive 2006/112/EC) needs a buyer whose VAT ID is valid. A
 * store that cannot show it checked owes the VAT itself. So the exemption is granted only on a VALID answer
 * (TaxTreatmentRules::decide() is told), and the answer - with VIES's consultation number when the check named
 * the store's own VAT ID - is frozen onto every quote and order made with it and printed on its documents
 * (DocumentVatIdChecks). The statuses are VatIdCheckResult's.
 *
 * CACHE: the newest check of an ID is used again while it is young enough (VatIdCheckLog, VatIdCheckPolicy); older,
 * the ID is asked again. That is also what happens when an order or a quote is placed: a result older than the
 * window is checked again.
 *
 * WHEN IT ASKS: when a customer's VAT ID is stored (classic customer form, Commerce address - AddressVatIdChecks),
 * when the tax treatment would make a delivery VAT-free and has no young enough result (forExemption()), when a
 * document is frozen (AddressVatIdChecks::prepareForDocument()), on the admin's "Check the VAT ID again" and in the
 * scheduled job (VatIdRechecks). Only for IDs whose prefix a provider serves and whose shape is right.
 *
 * EXTENDING: providers (VatIdProviders, ConfigboxVatIdProvider) and two events - see
 * docs/customization/com_configbox_vat_id_check.md:
 *   onConfigboxBeforeVatIdCheck(&$request)  $request: vatId, countryCode, number, requesterVatId, context, force,
 *                                           result (null - set an object as newResult() makes it, its plain record,
 *                                           to answer yourself)
 *   onConfigboxAfterVatIdCheck(&$result)    the result's plain record, before it is stored and used
 *
 * @see docs/technical/com_configbox_tax_treatment.md
 */
class VatIdChecks
{
    /** @var array<string, VatIdCheckResult> The answers this request already has, by normalised ID */
    protected array $memo = [];

    public function __construct(
        protected VatIdFormat $format,
        protected VatIdProviders $providers,
        protected VatIdCheckLog $log,
        protected VatIdCheckPolicy $policy,
        protected StoreRecords $storeRecords
    ) {
    }

    /**
     * The answer for a VAT ID: the newest stored one while it is young enough (see the class comment), else a new
     * check. An answer a service gave is stored.
     *
     * @param string $context What asked (address, customer, order, quote, price, recheck, admin) - stored with it
     * @param bool $force Ask again even when a young enough answer is there
     * @return VatIdCheckResult|null Null for an empty ID
     */
    #[LegacyName('ConfigboxVatIdValidation::check')]
    public function check(string $vatId, string $context = '', bool $force = false): ?VatIdCheckResult
    {
        $vatId = $this->format->normalize($vatId);

        if ($vatId === '') {
            return null;
        }

        if (!$force) {
            if (isset($this->memo[$vatId])) {
                return $this->memo[$vatId];
            }

            $known = $this->log->getFresh($vatId);

            if ($known !== null) {
                return $this->memo[$vatId] = $known;
            }
        }

        [$prefix, $number] = $this->format->split($vatId);

        $result = $this->newResult($vatId)->with(['context' => $context]);

        $provider = ($prefix !== '') ? $this->providers->getFor($prefix) : null;

        if ($provider === null) {
            return $this->memo[$vatId] = $result->with(['status' => VatIdCheckResult::UNSUPPORTED]);
        }

        // An EU ID of the wrong shape is wrong without asking - VIES would answer INVALID_INPUT
        if ($this->format->isViesPrefix($prefix) && !$this->format->isWellFormed($vatId)) {
            return $this->memo[$vatId] = $result->with(['status' => VatIdCheckResult::BAD_INPUT, 'provider' => $provider->getKey()]);
        }

        $request = new \stdClass();
        $request->vatId = $vatId;
        $request->countryCode = $prefix;
        $request->number = $number;
        $request->requesterVatId = $this->getRequesterVatId($provider);
        $request->context = $context;
        $request->force = $force;
        $request->result = null;
        KenedoObserver::triggerEvent('onConfigboxBeforeVatIdCheck', [&$request]);

        $asked = new Row(get_object_vars($request));
        $answered = $asked->raw('result');

        if (is_object($answered)) {
            $result = VatIdCheckResult::fromRecord($answered);
        } else {
            $result = $this->ask($provider, $result, $prefix, $number, $asked->string('requesterVatId'));
        }

        $record = $result->record;
        KenedoObserver::triggerEvent('onConfigboxAfterVatIdCheck', [&$record]);

        $result = $this->log->add(VatIdCheckResult::fromRecord($record));

        // A new answer for this ID can change a VAT-free delivery: CustomerTaxes::getRate() asks the treatment again.
        // Asked for here and not in the constructor: the customer's taxes are worked out with this service
        Cbx::get(CustomerTaxes::class)->forget();

        return $this->memo[$vatId] = $result;
    }

    /**
     * An answer that says nothing yet, for this ID as of now.
     */
    #[LegacyName('ConfigboxVatIdValidation::newResult')]
    public function newResult(string $vatId): VatIdCheckResult
    {
        [$prefix, $number] = $this->format->split($vatId);

        return VatIdCheckResult::unchecked($this->format->normalize($vatId), $prefix, $number, gmdate('Y-m-d H:i:s', $this->now()));
    }

    /**
     * What the tax treatment needs to grant an intra-Community exemption for this ID: the answer (checked now when
     * there is no young enough one) and whether the exemption may be granted on it.
     *
     * Called by TaxTreatments only when the delivery would be VAT-free with a valid ID - so a domestic customer's
     * or a consumer's ID is never sent anywhere.
     */
    #[LegacyName('ConfigboxVatIdValidation::forExemption')]
    public function forExemption(string $vatId): VatIdCheck
    {
        return $this->describe($this->check($vatId, 'tax'));
    }

    /**
     * A check as the tax treatment and the screens read it: the answer, whether the exemption may be granted on it
     * (valid, or no answer with the policy "accept and flag") and whether nobody could tell (VIES did not answer, or
     * was not asked).
     *
     * @param VatIdCheckResult|null $result Null for no answer at all: unchecked
     */
    #[LegacyName('ConfigboxVatIdValidation::describe')]
    public function describe(?VatIdCheckResult $result): VatIdCheck
    {
        $status = ($result !== null) ? $result->status : VatIdCheckResult::UNCHECKED;
        $notVerified = in_array($status, [VatIdCheckResult::UNAVAILABLE, VatIdCheckResult::UNCHECKED], true);

        $check = new \stdClass();
        $check->vatId = ($result !== null) ? $result->vatId : '';
        $check->status = $status;
        $check->ref = ($result !== null) ? $result->requestIdentifier : '';
        $check->checkedAt = ($result !== null && $result->id !== 0) ? $result->checkedAt : '';
        $check->name = ($result !== null) ? $result->traderName : '';
        $check->address = ($result !== null) ? $result->traderAddress : '';
        $check->checkId = ($result !== null) ? $result->id : 0;
        $check->provider = ($result !== null) ? $result->provider : '';
        $check->accepted = ($status === VatIdCheckResult::VALID) || ($notVerified && $this->policy->getUnverifiedPolicy() === VatIdCheckPolicy::ACCEPT);
        $check->notVerified = $notVerified;

        return VatIdCheck::fromRecord($check);
    }

    /**
     * Forgets the answers of this request and the providers found (tests, the CLI after a change).
     */
    #[LegacyName('ConfigboxVatIdValidation::reset')]
    public function forget(): void
    {
        $this->memo = [];
        $this->providers->forget();
        // Asked for here and not in the constructor: the customer's taxes are worked out with this service
        Cbx::get(CustomerTaxes::class)->forget();
    }

    /**
     * One request to the provider - again without the store's VAT ID when the service refused that as requester.
     *
     * @param VatIdCheckResult $result The answer so far (newResult())
     * @param string $requester The store's VAT ID, '' for none
     */
    protected function ask(ConfigboxVatIdProvider $provider, VatIdCheckResult $result, string $prefix, string $number, string $requester): VatIdCheckResult
    {
        [$requesterPrefix, $requesterNumber] = ($requester !== '') ? $this->format->split($requester) : ['', ''];

        try {
            $answer = $this->answer($provider->check($prefix, $number, $requesterPrefix, $requesterNumber));

            if ($answer->bool('requesterRejected') && $requester !== '') {
                KLog::log('VAT ID check: ' . $provider->getKey() . ' refused the store\'s own VAT ID "' . $requester . '" as requester. Asked without it - there is no consultation number. Check the VAT ID in Store Information.', 'warning');
                $requester = '';
                $answer = $this->answer($provider->check($prefix, $number, '', ''));
            }
        } catch (Throwable $e) {
            KLog::log('VAT ID check: provider ' . $provider->getKey() . ' failed: ' . $e->getMessage(), 'error');
            $answer = new Row(['errorCode' => 'PROVIDER_ERROR'] + $this->answer($provider->newAnswer(VatIdCheckResult::UNAVAILABLE))->all());
        }

        $status = $answer->raw('status');
        $known = [VatIdCheckResult::VALID, VatIdCheckResult::INVALID, VatIdCheckResult::UNAVAILABLE, VatIdCheckResult::BAD_INPUT];

        return $result->with([
            'status' => in_array($status, $known, true) ? $status : VatIdCheckResult::UNAVAILABLE,
            'provider' => $provider->getKey(),
            'errorCode' => $answer->string('errorCode'),
            'requestIdentifier' => $answer->string('requestIdentifier'),
            'requesterVatId' => $requester,
            'traderName' => mb_substr($answer->string('name'), 0, 255),
            'traderAddress' => $answer->string('address'),
        ]);
    }

    /**
     * @param mixed $answer What a provider's check() gave (ConfigboxVatIdProvider::newAnswer())
     * @return Row status, errorCode, requestIdentifier, name, address, requesterRejected
     */
    protected function answer(mixed $answer): Row
    {
        return new Row(is_object($answer) ? get_object_vars($answer) : []);
    }

    /**
     * The store's own VAT ID (Store Information), for a qualified check: only one the provider serves and of the right
     * shape. '' for none - the check is made without it, and VIES gives no consultation number.
     */
    protected function getRequesterVatId(ConfigboxVatIdProvider $provider): string
    {
        $store = $this->storeRecords->get();
        $vatId = ($store !== null) ? $this->format->normalize((new Row(get_object_vars($store)))->string('shopuid')) : '';
        [$prefix] = $this->format->split($vatId);

        if ($prefix === '' || !$provider->supportsPrefix($prefix)) {
            return '';
        }

        if ($this->format->isViesPrefix($prefix) && !$this->format->isWellFormed($vatId)) {
            return '';
        }

        return $vatId;
    }

    /**
     * @return int The time now (a test sets its own)
     */
    protected function now(): int
    {
        return time();
    }
}
