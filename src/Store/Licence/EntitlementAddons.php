<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Licence;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * What the stored entitlement says about add-ons, read strictly: which it lists, which run today, and whether
 * the licence as a whole lets add-ons run. No grace in here (AddonGrace), and no memory of "licensed now"
 * (Addons::has() is the answer callers want).
 */
class EntitlementAddons
{
    /** @var array<string, bool> hasStrictly() per add-on */
    protected array $memo = [];

    public function __construct(protected StoredEntitlement $stored, protected LicenceClock $clock, protected EngineAddons $engine)
    {
    }

    /**
     * What the stored token says, read strictly: the encoded engine's answer where it has one (decision D1),
     * else the add-on runs today and the licence lets add-ons run.
     *
     * @param string $addon One of Addons::ALL (the caller has checked)
     */
    public function hasStrictly(string $addon): bool
    {
        if (isset($this->memo[$addon])) {
            return $this->memo[$addon];
        }

        // Reading the entitlement here first is what refreshes a copied site's token (StoredEntitlement::get())
        if ($this->stored->get() !== null && $this->engine->decides()) {
            return $this->memo[$addon] = $this->engine->has($addon);
        }

        return $this->memo[$addon] = ($this->get($addon) !== null && $this->areOn());
    }

    /**
     * Whether the licence as a whole lets add-ons run: a verified token, not past `exp`, no denial, the licence
     * active or expired within its grace.
     *
     * @param bool $ignoreExp For the grace of a token past its `exp` (AddonGrace)
     */
    public function areOn(bool $ignoreExp = false): bool
    {
        $entitlement = $this->stored->get();

        if ($entitlement === null) {
            return false;
        }

        if (!$ignoreExp && isset($entitlement['exp']) && Claims::int($entitlement['exp']) < $this->clock->now()) {
            return false;
        }

        if (!empty($entitlement['denial'])) {
            return false;
        }

        $status = Claims::text(Claims::at($entitlement, 'licence', 'status'));

        if ($status === 'active') {
            return true;
        }

        if ($status === 'expired') {
            $graceEnd = Claims::text(Claims::at($entitlement, 'licence', 'graceEnd'));

            return $graceEnd !== '' && $this->clock->today() <= $graceEnd;
        }

        return false;
    }

    /**
     * One add-on as the entitlement lists it - only while it runs (start reached, end not passed).
     *
     * @return array{id: string, source: string, startsAt: string, endsAt: string, endsAtTermEnd: bool, daysLeft: int|null}|null
     */
    #[LegacyName('ConfigboxLicense::getAddon')]
    public function get(string $addon): ?array
    {
        $listed = $this->getListed($addon);

        if ($listed === null) {
            return null;
        }

        $today = $this->clock->today();

        if ($listed['startsAt'] !== '' && $today < $listed['startsAt']) {
            return null;
        }

        if ($listed['endsAt'] !== '' && $today > $listed['endsAt']) {
            return null;
        }

        return $listed;
    }

    /**
     * One add-on as the entitlement lists it, whatever its dates.
     *
     * @return array{id: string, source: string, startsAt: string, endsAt: string, endsAtTermEnd: bool, daysLeft: int|null}|null
     */
    #[LegacyName('ConfigboxLicense::getListedAddon')]
    public function getListed(string $addon): ?array
    {
        $entitlement = $this->stored->get();

        if ($entitlement === null || empty($entitlement['addons']) || !\is_array($entitlement['addons'])) {
            return null;
        }

        foreach ($entitlement['addons'] as $item) {
            if (!\is_array($item) || !isset($item['id']) || $item['id'] !== $addon) {
                continue;
            }

            $end = isset($item['end']) ? Claims::text($item['end']) : '';

            return [
                'id' => $addon,
                'source' => isset($item['source']) ? Claims::text($item['source']) : 'ordered',
                'startsAt' => isset($item['start']) ? Claims::text($item['start']) : '',
                'endsAt' => $end,
                'endsAtTermEnd' => !empty($item['endsAtTermEnd']),
                'daysLeft' => ($end !== '') ? $this->clock->daysUntil($end) : null,
            ];
        }

        return null;
    }

    /**
     * Forgets the strict answers of the request.
     */
    public function forget(): void
    {
        $this->memo = [];
    }
}
