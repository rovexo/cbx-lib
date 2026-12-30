<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use Rovexo\CbxCore\Access\Staff\NamingRights;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Sales\Commerce\CommerceSettings;

/**
 * The people of the recommendations, as Settings > AI assistant names them (kept in the Commerce settings):
 *
 *   recipients       per audience (catalog, product-owner, developers, team) a list of accounts. The software
 *                    vendor is no audience of people: its recommendations are sent.
 *   supervisor       one account. With "Route all recommendations through a supervisor" switched on, new
 *                    recommendations go to them only, and they hand them out.
 *   vendor reviewer  who reads what goes to the software vendor before it is sent, while the automatic relay
 *                    is off. The supervisor unless somebody is named.
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\RecommendationPeople`.
 */
class RecommendationPeople
{
    /** The audiences people work on. The software vendor's are sent, not worked. */
    public const AUDIENCES = ['catalog', 'product-owner', 'developers', 'team'];

    public const AUDIENCE_VENDOR = 'vendor';

    public const SETTING_RECIPIENTS = 'recommendation_recipients';
    public const SETTING_SUPERVISED = 'recommendation_supervised';
    public const SETTING_SUPERVISOR = 'recommendation_supervisor';
    public const SETTING_VENDOR_REVIEWER = 'recommendation_vendor_reviewer';

    /** @var array<string, array{users: list<int>}>|null The recipients, once they were read */
    protected ?array $recipients = null;

    public function __construct(protected CommerceSettings $settings, protected NamingRights $naming)
    {
    }

    /**
     * @return array<string, array{users: list<int>}> Audience => its accounts; every audience is there
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getRecipientConfig')]
    public function getRecipients(): array
    {
        if ($this->recipients !== null) {
            return $this->recipients;
        }

        $decoded = json_decode((string) $this->settings->get(static::SETTING_RECIPIENTS, ''), true);
        $config = [];

        foreach (static::AUDIENCES as $audience) {
            $config[$audience] = ['users' => []];
            if (\is_array($decoded) && isset($decoded[$audience])) {
                $config[$audience] = $this->cleanEntry($decoded[$audience]);
            }
        }

        return $this->recipients = $config;
    }

    /**
     * An audience's accounts out of what a form or the setting holds: each id once, nothing that is no account id.
     *
     * @param mixed $entry {users: [...]} or a plain list of ids
     * @return array{users: list<int>}
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::cleanEntry')]
    public function cleanEntry(mixed $entry): array
    {
        if (\is_object($entry)) {
            $entry = json_decode((string) json_encode($entry), true);
        }

        $ids = [];

        if (\is_array($entry)) {
            if (isset($entry['users'])) {
                $ids = \is_array($entry['users']) ? $entry['users'] : [];
            } else {
                $ids = $entry;
            }
        }

        $out = [];

        foreach ($ids as $id) {
            if (is_numeric($id) && (int) $id > 0 && !\in_array((int) $id, $out, true)) {
                $out[] = (int) $id;
            }
        }

        return ['users' => $out];
    }

    /**
     * Stores the recipients. An audience without accounts is not stored.
     *
     * @param array<array-key, mixed> $config audience => {users} or a list of ids
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::setRecipientConfig')]
    public function setRecipients(array $config): void
    {
        $clean = [];

        foreach (static::AUDIENCES as $audience) {
            if (isset($config[$audience])) {
                $entry = $this->cleanEntry($config[$audience]);
                if ($entry['users']) {
                    $clean[$audience] = $entry;
                }
            }
        }

        if ($clean != array_filter($this->getRecipients(), static fn (array $entry): bool => $entry['users'] !== [])) {
            $this->naming->assertMayName(['conversations:manage']);
        }

        $this->settings->set(static::SETTING_RECIPIENTS, $clean ? (string) json_encode($clean) : '');
        $this->forget();
    }

    /**
     * @return list<int> The accounts of an audience; none for what is no audience of people
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getRecipientIds')]
    public function getRecipientIds(string $audience): array
    {
        return $this->getRecipients()[$audience]['users'] ?? [];
    }

    /**
     * @return list<string> The audiences the account is a recipient of
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getAudiencesOf')]
    public function getAudiencesOf(int $userId): array
    {
        $out = [];

        foreach ($this->getRecipients() as $audience => $entry) {
            if ($userId !== 0 && \in_array($userId, $entry['users'], true)) {
                $out[] = $audience;
            }
        }

        return $out;
    }

    /**
     * @return int The supervisor's account, 0 for none
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getSupervisorId')]
    public function getSupervisorId(): int
    {
        return (int) $this->settings->get(static::SETTING_SUPERVISOR, '0');
    }

    /**
     * @return bool Whether everything goes through the supervisor: the switch is on and somebody is named
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::isSupervised')]
    public function isSupervised(): bool
    {
        return $this->settings->get(static::SETTING_SUPERVISED, '0') === '1' && $this->getSupervisorId() > 0;
    }

    /**
     * @return int Who reviews what goes to the software vendor: the one named, else the supervisor; 0 for nobody
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::getVendorReviewerId')]
    public function getVendorReviewerId(): int
    {
        $id = (int) $this->settings->get(static::SETTING_VENDOR_REVIEWER, '0');

        if ($id > 0) {
            return $id;
        }

        return $this->isSupervised() ? $this->getSupervisorId() : 0;
    }

    /**
     * Forgets the recipients this request read, and the Commerce settings with them: after the settings were
     * written by something else than this class.
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::flushCache')]
    public function forget(): void
    {
        $this->recipients = null;
        $this->settings->forget();
    }
}
