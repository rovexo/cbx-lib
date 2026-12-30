<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Recommendations;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Database\Database;
use stdClass;
use Throwable;

/**
 * The host's permission "See all recommendations" (Joomla: the action configbox.recommendations of the component;
 * WordPress: the capability configbox_recommendations; Magento: an ACL resource of the module): whether anybody
 * ever granted or denied it, and deciding it where nobody has.
 *
 * Undecided, the hosts let everybody who opens ConfigBox pass an action. For the visitors' words that is no
 * default, so the recommendations take an undecided permission as "no" (RecommendationPermissions::isAdmin()).
 *
 * A store replaces this class with `CbxCustom\Assistant\Recommendations\SeeAllPermission`.
 */
class SeeAllPermission
{
    /** The component permission (configbox.recommendations): see and work on every recommendation */
    public const CAPABILITY = 'recommendations';

    /** Whether it is decided, once that was looked up - for the rest of the request, or until decide() is asked */
    protected ?bool $decided = null;

    public function __construct(protected Database $database)
    {
    }

    /**
     * @return bool Whether anybody ever granted or denied the permission. Magento's ACL has no "undecided": a role
     *              has the resource or not
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::isPermissionDecided')]
    public function isDecided(): bool
    {
        if ($this->decided !== null) {
            return $this->decided;
        }

        $platform = $this->getPlatformName();

        try {
            if ($platform === 'joomla') {
                $rules = json_decode((string) $this->database->getValue("SELECT `rules` FROM `#__assets` WHERE `name` = 'com_configbox' LIMIT 1"), true);

                return $this->decided = (\is_array($rules) && \array_key_exists('configbox.' . static::CAPABILITY, $rules));
            }

            if ($platform === 'wordpress') {
                $roles = $this->getWordPressRoles();

                if ($roles !== null) {
                    return $this->decided = $this->isNamedOnARole($roles);
                }
            }
        } catch (Throwable) {
            return $this->decided = false;
        }

        return $this->decided = true;
    }

    /**
     * Decides the permission - granted to nobody - where nobody decided it yet. Before the permission existed only
     * Super Users (WordPress: administrators) saw the recommendations, and that is what deciding keeps.
     *
     * What isDecided() remembered is from before: it is forgotten here, so that whoever asks next reads the answer
     * again - also when nothing was decided now.
     *
     * @return bool Whether it was decided now
     */
    #[LegacyName('ConfigboxRecommendationWorkflow::decidePermission')]
    public function decide(): bool
    {
        $this->decided = null;

        $platform = $this->getPlatformName();

        if ($platform === 'joomla') {
            $asset = $this->database->getRow("SELECT `id`, `rules` FROM `#__assets` WHERE `name` = 'com_configbox' LIMIT 1");

            if ($asset === null) {
                return false;
            }

            $rules = json_decode((string) $asset['rules']);
            $rules = ($rules instanceof stdClass) ? $rules : new stdClass();
            $action = 'configbox.' . static::CAPABILITY;

            if (property_exists($rules, $action)) {
                return false;
            }

            $rules->{$action} = new stdClass();

            $this->database->run('UPDATE `#__assets` SET `rules` = :rules WHERE `id` = :id', ['rules' => (string) json_encode($rules), 'id' => (int) $asset['id']]);

            return true;
        }

        if ($platform === 'wordpress' && $this->canChangeWordPressRoles()) {
            if ($this->isNamedOnARole($this->getWordPressRoles() ?? [])) {
                return false;
            }

            // Administrators pass anyway (manage_options); naming it on their role decides it
            return $this->nameOnWordPressAdministrators('configbox_' . static::CAPABILITY);
        }

        // Magento: an ACL resource in the module (Rovexo_Cbx::recommendations) - nobody has a resource before the
        // store grants it, so nothing is to decide
        return false;
    }

    /**
     * @param array<array-key, mixed> $roles WordPress' roles
     */
    protected function isNamedOnARole(array $roles): bool
    {
        foreach ($roles as $role) {
            if (\is_array($role) && isset($role['capabilities']) && \is_array($role['capabilities']) && isset($role['capabilities']['configbox_' . static::CAPABILITY])) {
                return true;
            }
        }

        return false;
    }

    /**
     * By name: only the update 3.8.290 asks, for the shops there were then, each with its own table of rights.
     */
    protected function getPlatformName(): string
    {
        return (string) KenedoPlatform::getName();
    }

    /**
     * @return array<array-key, mixed>|null WordPress' roles, each with its capabilities; null where WordPress'
     *                                      roles cannot be read
     */
    protected function getWordPressRoles(): ?array
    {
        $function = $this->getWordPressFunction('wp_roles');

        if (!\function_exists($function)) {
            return null;
        }

        $registry = $function();
        $roles = \is_object($registry) ? (get_object_vars($registry)['roles'] ?? null) : null;

        return \is_array($roles) ? $roles : [];
    }

    /**
     * @return string The name of one of WordPress' functions, to call where WordPress is the host
     */
    protected function getWordPressFunction(string $name): string
    {
        return $name;
    }

    protected function canChangeWordPressRoles(): bool
    {
        return \function_exists('get_role');
    }

    /**
     * @return bool Whether WordPress has the role and it carries the capability now
     */
    protected function nameOnWordPressAdministrators(string $capability): bool
    {
        $function = $this->getWordPressFunction('get_role');

        if (!\function_exists($function)) {
            return false;
        }

        $administrator = $function('administrator');

        if (!\is_object($administrator) || !method_exists($administrator, 'add_cap')) {
            return false;
        }

        $administrator->add_cap($capability, true);

        return true;
    }
}
