<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostUsers;

/**
 * Who acts on the recommendations in this request: the person at work in the back office, the account a test or
 * the command line named (actAs()), or a token of the API with no person behind it.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationActor`.
 */
class RecommendationActor
{
    /** Who acts, when not the person at work (tests, the command line) */
    protected ?int $actingUserId = null;

    /**
     * A write through the entity API (HTTP or MCP) by a token with no person behind it. The token's scope
     * (conversations: write) was checked before the model was reached, so it acts with an admin's rights; the
     * history names it "API".
     */
    protected bool $viaApiToken = false;

    public function __construct(protected StaffAccounts $accounts, protected HostUsers $hostUsers)
    {
    }

    /**
     * Acts as another account than the person at work, for the rest of the request. Null goes back.
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::actAs')]
    public function actAs(?int $userId): void
    {
        $this->actingUserId = $userId;
    }

    /**
     * The entity API says a token without a person is writing.
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::setViaApiToken')]
    public function setViaApiToken(bool $on): void
    {
        $this->viaApiToken = $on;
    }

    /**
     * @return bool Whether the request acts as an account that was named (actAs())
     */
    public function isActingAsAccount(): bool
    {
        return $this->actingUserId !== null;
    }

    /**
     * @return bool Whether a token of the API without a person writes
     */
    public function isApiToken(): bool
    {
        return $this->viaApiToken;
    }

    /**
     * @return int The account that acts, 0 for nobody
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getCurrentUserId')]
    public function getUserId(): int
    {
        return $this->actingUserId ?? $this->accounts->getCurrentId();
    }

    /**
     * The name the history, the notes and the mails show for an account.
     *
     * @param int $userId 0 for nobody: "API" while a token writes, else ''
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getUserName')]
    public function getNameOf(int $userId): string
    {
        if ($userId === 0) {
            return $this->viaApiToken ? 'API' : '';
        }

        return $this->getAccountName($userId);
    }

    /**
     * The name of an account: the account's, else the name the host has for it, else "#" and its id.
     */
    public function getAccountName(int $userId): string
    {
        $account = $this->accounts->get($userId);
        $name = ($account !== null && isset($account->name) && \is_scalar($account->name)) ? (string) $account->name : '';

        if ($name !== '') {
            return $name;
        }

        // Where the back office has users of its own, the website's account with that id is somebody else
        $name = $this->accounts->areSeparate() ? '' : trim($this->hostUsers->getUserFullName($userId));

        return ($name !== '') ? $name : '#' . $userId;
    }

    /**
     * @return string The name of who acts
     */
    public function getName(): string
    {
        return $this->getNameOf($this->getUserId());
    }
}
