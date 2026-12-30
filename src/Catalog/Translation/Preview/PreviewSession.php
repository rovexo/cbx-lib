<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Translation\Preview;

use ConfigboxAgentAccessMail;
use ConfigboxApiTokenHelper;
use ConfigboxBackOfficeAccounts;
use ConfigboxBackOfficePermissions;
use ConfigboxBuilderSession;
use ConfigboxCommerce2ManagerScope;
use KenedoObserver;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlan;
use Rovexo\CbxCore\Catalog\Translation\TranslationPlans;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Database\Database;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Store\Licence\Addons;

/**
 * The shop in a language customers do not see yet, for the administrator who checks it.
 *
 * It opens like the storefront builder (ConfigboxBuilderSession): the back office makes a link with a secret, the link
 * works once and within minutes, and from then on this visitor session shows CBX's texts in the language. The website
 * around them, and the addresses, stay in the website's language: it may not have the new one at all.
 *
 * The session only remembers whose preview it is. Every request asks again whether they may manage CBX, and whether
 * the language is still there.
 */
class PreviewSession
{
    protected const LINK_MINUTES = 5;
    protected const HOURS = 12;
    protected const SESSION_KEY = 'translation_preview';

    /** @var array{userId: int, until: int, language: string, from: string, scheme: string, showsOriginal: bool}|false|null */
    protected array|false|null $state = null;

    public function __construct(
        protected Database $database,
        protected TranslationPlans $plans,
        protected Runtime $runtime,
        protected HostUsers $users,
        protected Addons $addons
    ) {
    }

    /**
     * @return bool Whether this platform can have it
     */
    public function isOffered(): bool
    {
        return (bool) ConfigboxBuilderSession::isOffered();
    }

    /**
     * @param int $userId The host's id of the administrator
     * @return string The address that opens it, once
     */
    public function createLink(int $userId, string $languageTag, int $productId = 0): string
    {
        $secret = (string) ConfigboxApiTokenHelper::randomUrlToken(32);
        $scheme = KenedoPlatform::p()->getAdminColorScheme();

        $this->database->run('DELETE FROM `#__cbx_builder_link` WHERE `expires_at` < :now', ['now' => \gmdate('Y-m-d H:i:s')]);
        $this->database->run(
            'INSERT INTO `#__cbx_builder_link` (`token_hash`, `user_id`, `product_id`, `language_tag`, `created_at`, `expires_at`) VALUES (:hash, :user, :product, :language, :now, :expires)',
            [
                'hash' => \hash('sha256', $secret), 'user' => $userId, 'product' => ($productId === 0) ? null : $productId, 'language' => $languageTag,
                'now' => \gmdate('Y-m-d H:i:s'), 'expires' => \gmdate('Y-m-d H:i:s', \time() + static::LINK_MINUTES * 60),
            ]
        );

        return (string) ConfigboxAgentAccessMail::storefrontUrl(
            'index.php?option=com_configbox&controller=translationpreview&task=open&t=' . \rawurlencode($secret) . '&s=' . (\in_array($scheme, ['light', 'dark'], true) ? $scheme : 'auto')
        );
    }

    /**
     * @return int|null The product to go to, 0 for none; null where the link does not work
     */
    public function open(string $secret, string $scheme): ?int
    {
        $link = $this->database->getRow(
            "SELECT * FROM `#__cbx_builder_link` WHERE `token_hash` = :hash AND `expires_at` >= :now AND `language_tag` <> ''",
            ['hash' => \hash('sha256', $secret), 'now' => \gmdate('Y-m-d H:i:s')]
        );

        // Of two clicks at once only one deletes the row
        if ($link === null || $this->database->run('DELETE FROM `#__cbx_builder_link` WHERE `id` = :id', ['id' => $link['id']]) !== 1) {
            return null;
        }

        $userId = (int) $link['user_id'];
        $plan = $this->plans->get((string) $link['language_tag']);

        if ($plan === null || !$this->mayCheck($userId)) {
            return null;
        }

        // One tool at the top of the shop at a time
        ConfigboxBuilderSession::close();
        $this->keep([
            'userId' => $userId, 'until' => \time() + static::HOURS * 3600, 'language' => $plan->to, 'from' => $plan->from,
            'scheme' => \in_array($scheme, ['light', 'dark'], true) ? $scheme : 'auto', 'showsOriginal' => false,
        ]);
        KenedoObserver::triggerEvent('onAfterOpenBuilder', [$userId, (int) $link['product_id']]);

        return (int) $link['product_id'];
    }

    public function close(): void
    {
        KSession::delete(static::SESSION_KEY, 'com_configbox');
        $this->state = false;
        KenedoObserver::triggerEvent('onAfterCloseBuilder');
    }

    public function isOpen(): bool
    {
        return $this->read() !== false;
    }

    /**
     * @return TranslationPlan|null Of the language that is checked
     */
    public function getPlan(): ?TranslationPlan
    {
        $state = $this->read();

        return ($state === false) ? null : $this->plans->get($state['language']);
    }

    /**
     * @return string light, dark or auto
     */
    public function getScheme(): string
    {
        $state = $this->read();

        return ($state === false) ? 'auto' : $state['scheme'];
    }

    public function showsOriginal(): bool
    {
        $state = $this->read();

        return $state !== false && $state['showsOriginal'];
    }

    public function showOriginal(bool $shows): void
    {
        $state = $this->read();

        if ($state !== false) {
            $this->keep(['showsOriginal' => $shows] + $state);
        }
    }

    /**
     * @return string The language the shop's texts are shown in; '' where this is no preview, and for the requests of the
     *                preview's own panel, which is the back office's tool
     */
    public function getShownLanguage(): string
    {
        // With readable addresses the controller may not be known yet when the first text is asked for
        $path = \is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '';

        if (\str_starts_with((string) KRequest::getString('controller', ''), 'admin') || \str_contains($path, '/cbx-api/admin')) {
            return '';
        }

        $state = $this->read();

        return ($state === false) ? '' : ($state['showsOriginal'] ? $state['from'] : $state['language']);
    }

    /**
     * Lets this request work as the administrator, for the tasks of the preview only.
     */
    public function actAsAdministrator(): bool
    {
        $state = $this->read();

        if ($state === false || !$this->isOffered()) {
            return false;
        }

        $this->users->actAsUser($state['userId']);
        ConfigboxCommerce2ManagerScope::forget();
        ConfigboxBackOfficePermissions::forget();

        return ConfigboxCommerce2ManagerScope::isRestricted() == false && ConfigboxBackOfficePermissions::canEditSettings() == true;
    }

    /**
     * @return array{userId: int, until: int, language: string, from: string, scheme: string, showsOriginal: bool}|false
     */
    protected function read(): array|false
    {
        if ($this->state !== null) {
            return $this->state;
        }

        // Said first: what is asked below may ask for a text, and that asks for the language
        $this->state = false;

        // Asking the session starts one: a visitor without its cookie has no preview
        if ($this->runtime->isConsole() || KenedoPlatform::p()->isAdminArea() || empty($_COOKIE[KSession::getSessionName()])) {
            return false;
        }

        /** @var array{userId: int, until: int, language: string, from: string, scheme: string, showsOriginal: bool}|null $state */
        $state = KSession::get(static::SESSION_KEY, null, 'com_configbox');

        if (!\is_array($state) || $state['until'] < \time() || $this->plans->get($state['language']) === null || !$this->mayCheck($state['userId'])) {
            return false;
        }

        return $this->state = $state;
    }

    /**
     * @param array{userId: int, until: int, language: string, from: string, scheme: string, showsOriginal: bool} $state
     */
    protected function keep(array $state): void
    {
        KSession::set(static::SESSION_KEY, $state, 'com_configbox');
        $this->state = $state;
    }

    /**
     * Whether the account may still change the catalog, which the texts belong to.
     */
    protected function mayCheck(int $userId): bool
    {
        $account = ($userId > 0 && $this->isOffered() && $this->addons->has(Addons::AI)) ? ConfigboxBackOfficeAccounts::getAccount($userId) : null;

        if (!\is_object($account) || !empty($account->blocked)) {
            return false;
        }

        return Cbx::get(AccessCheck::class)->mayAccount($userId, 'catalog:manage');
    }
}
