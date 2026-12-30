<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Settings;

use CbSettings;
use Exception;
use KenedoObserver;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Transport\ModelTransport;
use Rovexo\CbxCore\Customer\Permissions\ConfiguratorAccess;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * THE ONE GATE of the assistant for visitors: whether it is set up AND available to the visitor of this request.
 *
 * The views ask it before they render the panel and load its assets, and the endpoint asks it before it accepts a
 * message - so "no" removes the feature rather than hiding it.
 *
 * The event `onConfigboxChatAdvisorIsAvailable` ($surface) lets a store decide WHO gets it: an observer that
 * returns exactly false withholds it; any other answer is no opinion. AN OBSERVER THAT THROWS WITHHOLDS (a typo
 * must not reopen the assistant to everyone), and is logged as an error. The store is asked once per surface and
 * request; forgetting the settings does not ask it again.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Settings\AdvisorAvailability`.
 */
class AdvisorAvailability
{
    public const EVENT = 'onConfigboxChatAdvisorIsAvailable';

    /** @var array<string, bool> surface => what the store's observers said */
    protected array $memoAvailable = [];

    public function __construct(
        protected Addons $addons,
        protected AdvisorSettings $settings,
        protected AdvisorSurfaces $surfaces,
        protected ModelTransport $transport,
        protected ConfiguratorAccess $configuratorAccess
    ) {
    }

    /**
     * @param string $surface An unknown surface is read as the configurator
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::isConfigured')]
    public function isAvailable(string $surface = 'configurator'): bool
    {
        // The assistant for visitors is the add-on `ai`. Without it the storefront shows no chat and no product
        // finder - exactly as if they were switched off.
        if (!$this->addons->has(Addons::AI)) {
            return false;
        }

        $settings = $this->settings->get();

        // The chat's model must be one this version knows, and its provider's key must be set
        if (!$this->transport->isUsable($this->modelOf($settings))) {
            return false;
        }

        // WHICH SWITCH. The configuring assistant (configurator and cart) and the product finder on list pages
        // are enabled separately. An unknown surface is read as the configurator one: a new caller must land on a
        // switch somebody has deliberately set.
        $surface = $this->surfaces->normalize($surface);

        if ($surface === 'productlist') {
            if (empty($settings['catalogEnabled'])) {
                return false;
            }
        } elseif (empty($settings['enabled'])) {
            return false;
        } elseif ($this->surfaces->isCheckoutSurface($surface) && !$settings['mayAssistCheckout']) {
            return false;
        }

        // Kept because this is asked several times per request and a store's check may read the database or the
        // session. Per surface, since the veto is asked per surface and may differ.
        if (isset($this->memoAvailable[$surface])) {
            return $this->memoAvailable[$surface];
        }

        $this->memoAvailable[$surface] = true;

        try {
            // The surface is passed, so an observer can allow the product finder to everyone while keeping the
            // configuring assistant to staff, or the other way round
            foreach ((array) KenedoObserver::triggerEvent(static::EVENT, [$surface]) as $verdict) {
                if ($verdict === false) {
                    $this->memoAvailable[$surface] = false;

                    break;
                }
            }
        } catch (Exception $e) {
            KLog::log('Chat advisor availability check threw, so the advisor is withheld for this request: ' . $e->getMessage(), 'error');
            $this->memoAvailable[$surface] = false;
        }

        return $this->memoAvailable[$surface];
    }

    /**
     * Whether THIS visitor would be shown a sign-in note instead of a configurator: the store runs the
     * configurator for signed-in customers only and nobody is signed in. The product finder says so before it
     * hands over.
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::visitorMustSignInToConfigure')]
    public function visitorMustSignIn(): bool
    {
        try {
            return (bool) CbSettings::getInstance()->get('configurator_requires_login')
                && $this->configuratorAccess->isAllowed() == false;
        } catch (Exception $e) {
            KLog::logException($e);

            return false;
        }
    }

    /**
     * @param array<string, mixed> $settings
     * @return string The chat's model choice; what is no text (a settings file can say anything) names no model
     */
    protected function modelOf(array $settings): string
    {
        $model = $settings['model'] ?? '';

        return \is_scalar($model) ? (string) $model : '';
    }
}
