<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\ScheduledJobs;

use ConfigboxChatVendorRelayHelper;
use ConfigboxPartSourceRegistry;
use ConfigboxPaymentRegistry;
use ConfigboxTracking;
use KLog;
use Rovexo\CbxCore\Api\Webhooks\WebhookDeliveries;
use Rovexo\CbxCore\Assistant\Advisor\Settings\AdvisorAvailability;
use Rovexo\CbxCore\Assistant\Recommendations\Recommendations;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Database\Schema\SchemaReader;
use Rovexo\CbxCore\Pricing\Tax\DocumentVatIdChecks;
use Rovexo\CbxCore\Pricing\Tax\TaxTreatments;
use Rovexo\CbxCore\Pricing\Tax\VatIdRechecks;
use Rovexo\CbxCore\Sales\Commerce\Payments\PaymentProviders;
use Rovexo\CbxCore\Sales\Commerce\Payments\ProviderSettings;
use Rovexo\CbxCore\Store\Licence\Addons;
use Rovexo\CbxCore\Store\Licence\LicenceServer;
use Throwable;

/**
 * Whether a scheduled job matters on this site at all. A job nobody needs is never reported and never run.
 *
 * The classes from before the namespaces (the assistant, the part sources, the payment providers,
 * the conversion tracking) are asked in small methods of their own, so that a store or a test can answer for them.
 */
class JobNeeds
{
    public function __construct(
        protected Database $database,
        protected SchemaReader $schema,
        protected WebhookDeliveries $webhookDeliveries,
        protected TaxTreatments $taxTreatments,
        protected DocumentVatIdChecks $documentVatIdChecks,
        protected Addons $addons,
        protected LicenceServer $licenceServer,
        protected PaymentProviders $paymentProviders,
        protected ProviderSettings $providerSettings,
        protected AdvisorAvailability $advisorAvailability
    ) {
    }

    /**
     * A failure while asking (a table that is not there yet, an update in between) is "not needed", not an error
     * page; it is logged.
     */
    #[LegacyName('ConfigboxScheduledJobsHelper::isNeeded')]
    public function isNeeded(string $jobKey): bool
    {
        try {
            return $this->decide($jobKey);
        } catch (Throwable $e) {
            KLog::log('Scheduled jobs: could not tell whether "' . $jobKey . '" is needed: ' . $e->getMessage(), 'error');
        }

        return false;
    }

    /**
     * @throws Throwable Whatever asking the store threw
     */
    protected function decide(string $jobKey): bool
    {
        switch ($jobKey) {
            // Either surface being live is enough: a store running only the product finder still has
            // conversations to review. Without the `ai` add-on the run only enforces the retention: still needed
            // while there are conversations to delete on time.
            case ScheduledJobs::CHAT_ANALYSIS:
                if (!$this->addons->has(Addons::AI)) {
                    return $this->count('SELECT COUNT(*) FROM `#__cbx_chat_conversations`') > 0;
                }

                return $this->isAssistantConfigured('configurator') || $this->isAssistantConfigured('productlist');

            case ScheduledJobs::VENDOR_RELAY:
                return $this->isNeeded(ScheduledJobs::CHAT_ANALYSIS) && $this->isVendorRelayOn();

                // An active source that is fetched from. A pushed source is filled from outside.
            case ScheduledJobs::MATERIALS_SYNC:
                if (!$this->addons->has(Addons::BOM)) {
                    return false;
                }

                foreach ($this->database->getColumn('SELECT `source_key` FROM `#__cbx_part_sources` WHERE `is_active` = 1') as $sourceKey) {
                    if (!$this->isPushedPartSource((string) $sourceKey)) {
                        return true;
                    }
                }

                return false;

                // Any active webhook: a queued one waits for the pass, and one sent at once needs the pass for its
                // retries. Without `ai` no event is queued any more; what was queued while licensed still goes out.
            case ScheduledJobs::WEBHOOKS_DELIVER:
                if (!$this->addons->has(Addons::AI)) {
                    return $this->webhookDeliveries->countQueued() > 0;
                }

                return $this->count('SELECT COUNT(*) FROM `#__cbx_webhooks` WHERE `is_active` = 1') > 0;

                // Only where requests cannot check after their response (no PHP-FPM)
            case ScheduledJobs::LICENCE_REFRESH:
                return $this->licenceServer->getUrl() !== '' && !$this->canWorkAfterTheResponse();

                // Recommendations somebody works on: their deadlines and the new ones are what the reminders are
                // about - with or without the AI assistant switched on. The recommendations are the `ai` add-on:
                // without it their screens are hidden, so nobody is reminded of them.
            case ScheduledJobs::RECOMMENDATION_REMINDERS:
                if (!$this->addons->has(Addons::AI)) {
                    return false;
                }

                return $this->count('SELECT COUNT(*) FROM `#__cbx_chat_recommendations` WHERE `status` IN (:statuses)', ['statuses' => Recommendations::ACTIVE_STATUSES]) > 0;

            case ScheduledJobs::TRACKING_SEND:
                return $this->isTrackingSentByTheServer();

                // Quotes or orders whose VAT ID check got no answer, under the EU rules
            case ScheduledJobs::VAT_ID_RECHECK:
                if (!$this->taxTreatments->storeAppliesEuRules()) {
                    return false;
                }

                return \count($this->documentVatIdChecks->getPending(\gmdate('Y-m-d H:i:s', $this->now() - VatIdRechecks::RECHECK_DAYS * 86400))) > 0;

                // Short links in use: a working one expires some day, an expired one is removed a year later.
                // Links made before short links were switched off still expire, so the setting does not count.
            case ScheduledJobs::CONFIGURATION_LINKS_PRUNE:
                if (!$this->schema->hasTable('#__cbx_configuration_links')) {
                    return false;
                }

                return $this->count('SELECT COUNT(*) FROM (SELECT 1 FROM `#__cbx_configuration_links` LIMIT 1) AS `l`') > 0;

                // CBX translates something at the moment. What an agent of the store translates needs no job.
            case ScheduledJobs::TRANSLATION:
                if (!$this->addons->has(Addons::AI) || !$this->schema->hasTable('#__cbx_translation_language')) {
                    return false;
                }

                return $this->count("SELECT COUNT(*) FROM `#__cbx_translation_language` WHERE `translator` = 'cbx' AND `status` = 'running'") > 0;

                // An active account with a carrier: its parcels' status is asked for
            case ScheduledJobs::SHIPMENTS_UPDATE:
                if (!$this->schema->hasTable('#__cbx_shipments')) {
                    return false;
                }

                return $this->count('SELECT COUNT(*) FROM `#__cbx_carrier_accounts` WHERE `is_active` = 1') > 0;

                // A published payment method on a provider that can be asked about a payment. Or a method of the
                // Commerce checkout whose provider says a payment can be complete without the store hearing of it.
            case ScheduledJobs::PAYMENTS_POLL:
                return $this->hasPaymentsToPoll();
        }

        return $this->isOtherJobNeeded($jobKey);
    }

    /**
     * Whether a job that is none of the component's is needed: no. A store's class answers for its own jobs here.
     */
    protected function isOtherJobNeeded(string $jobKey): bool
    {
        return false;
    }

    /**
     * @param array<string, list<string>> $values
     */
    protected function count(string $sql, array $values = []): int
    {
        return (int) $this->database->getValue($sql, $values);
    }

    protected function hasPaymentsToPoll(): bool
    {
        foreach ($this->database->getColumn("SELECT DISTINCT `provider` FROM `#__cbx_payment_methods` WHERE `published` = '1' AND `provider` != ''") as $providerKey) {
            if ($this->canProviderBeAsked((string) $providerKey)) {
                return true;
            }
        }

        foreach ($this->database->getRows('SELECT * FROM `#__cbx_payment_provider` WHERE `published` = 1') as $row) {
            if ($this->needsCommerceProviderACheck((object) $row)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return bool Whether the classic checkout's provider of that key can be asked about a payment
     */
    protected function canProviderBeAsked(string $providerKey): bool
    {
        return ConfigboxPaymentRegistry::hasProvider($providerKey) && ConfigboxPaymentRegistry::getProvider($providerKey)->supportsPolling();
    }

    /**
     * @param object $row The row of `#__cbx_payment_provider`
     * @return bool Whether the Commerce checkout's provider says a payment can be complete without the store
     *              hearing of it (needsScheduledCheck(): PayPal's card fields)
     */
    protected function needsCommerceProviderACheck(object $row): bool
    {
        $provider = $this->paymentProviders->get(\is_scalar($row->provider_key ?? null) ? (string) $row->provider_key : '');

        return $provider !== null && \method_exists($provider, 'needsScheduledCheck') && $provider->needsScheduledCheck($this->providerSettings->of($row));
    }

    /**
     * @return bool Whether the part source of that key is filled from outside. One that is not there (its adapter
     *              is gone) counts as fetched from, as before.
     */
    protected function isPushedPartSource(string $sourceKey): bool
    {
        return ConfigboxPartSourceRegistry::hasSource($sourceKey) && ConfigboxPartSourceRegistry::getSource($sourceKey)->isPushed();
    }

    /**
     * @return bool Whether a request can go on working after its response is sent (PHP-FPM)
     */
    protected function canWorkAfterTheResponse(): bool
    {
        return \function_exists('fastcgi_finish_request');
    }

    /**
     * @param string $surface configurator | productlist
     */
    protected function isAssistantConfigured(string $surface): bool
    {
        return $this->advisorAvailability->isAvailable($surface);
    }

    protected function isVendorRelayOn(): bool
    {
        return (bool) ConfigboxChatVendorRelayHelper::isEnabled();
    }

    protected function isTrackingSentByTheServer(): bool
    {
        return ConfigboxTracking::isEnabled() && ConfigboxTracking::getGa4Sender() === 'server';
    }

    /**
     * @return int The time, as a unix timestamp
     */
    protected function now(): int
    {
        return \time();
    }
}
