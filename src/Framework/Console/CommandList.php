<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Console;

use Rovexo\CbxCore\Agents\Commands\AgentLogLinkCommand;
use Rovexo\CbxCore\Agents\Commands\AgentLogPruneCommand;
use Rovexo\CbxCore\Api\Commands\ApiExportCommand;
use Rovexo\CbxCore\Api\Commands\ClientCreateCommand;
use Rovexo\CbxCore\Api\Commands\DocsReferenceCommand;
use Rovexo\CbxCore\Api\Commands\GenerateTypesCommand;
use Rovexo\CbxCore\Api\Commands\KeyCreateCommand;
use Rovexo\CbxCore\Api\Commands\KeyListCommand;
use Rovexo\CbxCore\Api\Commands\KeyPermissionsCommand;
use Rovexo\CbxCore\Api\Commands\KeyRevokeCommand;
use Rovexo\CbxCore\Api\Commands\KeyServerCommand;
use Rovexo\CbxCore\Api\Commands\McpCommand;
use Rovexo\CbxCore\Api\Commands\WebhooksDeliverCommand;
use Rovexo\CbxCore\Assistant\Commands\ChatAdvisorAnalyzeCommand;
use Rovexo\CbxCore\Assistant\Commands\ChatAdvisorRelayCommand;
use Rovexo\CbxCore\Assistant\Commands\RecommendationsRemindCommand;
use Rovexo\CbxCore\Catalog\Commands\MaterialsSyncCommand;
use Rovexo\CbxCore\Catalog\Commands\MaterialsVerifyCommand;
use Rovexo\CbxCore\Catalog\Commands\ProductExportCommand;
use Rovexo\CbxCore\Catalog\Commands\ProductImportCommand;
use Rovexo\CbxCore\Catalog\Commands\TranslationRunCommand;
use Rovexo\CbxCore\Configurator\Commands\ConfigurationLinksPruneCommand;
use Rovexo\CbxCore\Configurator\Commands\UploadsSweepCommand;
use Rovexo\CbxCore\Customer\Commands\GroupsBackfillCommand;
use Rovexo\CbxCore\Customer\Commands\LocatorGeocodeCommand;
use Rovexo\CbxCore\Customer\Commands\SigninResetCommand;
use Rovexo\CbxCore\Customer\Commands\VatIdsRecheckCommand;
use Rovexo\CbxCore\Customization\Commands\CustomizationCheckCommand;
use Rovexo\CbxCore\Framework\Autoloader;
use Rovexo\CbxCore\Framework\Commands\CacheClearCommand;
use Rovexo\CbxCore\Framework\Commands\CharsetCommand;
use Rovexo\CbxCore\Framework\Commands\CustomCommand;
use Rovexo\CbxCore\Framework\Commands\EngineStatusCommand;
use Rovexo\CbxCore\Framework\Commands\MigrateCommand;
use Rovexo\CbxCore\Framework\Commands\MigrateUnblockCommand;
use Rovexo\CbxCore\Framework\Commands\PlatformCheckCommand;
use Rovexo\CbxCore\Framework\Commands\RunTaskCommand;
use Rovexo\CbxCore\Framework\Commands\SecretsRotateCommand;
use Rovexo\CbxCore\Framework\Commands\StringsCheckCommand;
use Rovexo\CbxCore\Framework\Commands\StringsPurgeCommand;
use Rovexo\CbxCore\Framework\Commands\SysvarGetCommand;
use Rovexo\CbxCore\Framework\Commands\SysvarListCommand;
use Rovexo\CbxCore\Framework\Commands\SysvarSetCommand;
use Rovexo\CbxCore\Payment\Commands\AgentPaymentRefundCommand;
use Rovexo\CbxCore\Payment\Commands\PaymentsPollCommand;
use Rovexo\CbxCore\Sales\Commands\PunchoutAccountCommand;
use Rovexo\CbxCore\Sales\Commands\ShipmentsUpdateCommand;
use Rovexo\CbxCore\Store\Commands\ConfigGetCommand;
use Rovexo\CbxCore\Store\Commands\ConfigListCommand;
use Rovexo\CbxCore\Store\Commands\ConfigSetCommand;
use Rovexo\CbxCore\Store\Commands\LicenceDevInstallCommand;
use Rovexo\CbxCore\Store\Commands\LicenceRefreshCommand;
use Rovexo\CbxCore\Store\Commands\LicenceStatusCommand;
use Rovexo\CbxCore\Store\Commands\SampleDataSeedCommand;
use Rovexo\CbxCore\Store\Commands\TrackingSendCommand;
use Throwable;

/**
 * Every command of CBX, in the order they were added: the component's, and the store's classes that replace one or
 * add one. What a store writes in `cli/commands.php` is in CustomCommands.
 *
 * It can be asked before CBX has started. It then needs to be told where the store's customization folder is, or it
 * knows the component's own commands only.
 */
class CommandList
{
    /** @var list<class-string<Command>> */
    protected const COMMANDS = [
        CacheClearCommand::class,
        EngineStatusCommand::class,
        PlatformCheckCommand::class,
        CustomCommand::class,
        PaymentsPollCommand::class,
        TrackingSendCommand::class,
        TranslationRunCommand::class,
        VatIdsRecheckCommand::class,
        ConfigurationLinksPruneCommand::class,
        ShipmentsUpdateCommand::class,
        AgentPaymentRefundCommand::class,
        CharsetCommand::class,
        MigrateCommand::class,
        MigrateUnblockCommand::class,
        RunTaskCommand::class,
        ProductExportCommand::class,
        ProductImportCommand::class,
        McpCommand::class,
        ChatAdvisorAnalyzeCommand::class,
        ChatAdvisorRelayCommand::class,
        GenerateTypesCommand::class,
        DocsReferenceCommand::class,
        StringsCheckCommand::class,
        CustomizationCheckCommand::class,
        StringsPurgeCommand::class,
        SysvarGetCommand::class,
        SysvarSetCommand::class,
        SysvarListCommand::class,
        ConfigGetCommand::class,
        ConfigSetCommand::class,
        ConfigListCommand::class,
        ApiExportCommand::class,
        KeyCreateCommand::class,
        KeyListCommand::class,
        KeyRevokeCommand::class,
        KeyPermissionsCommand::class,
        KeyServerCommand::class,
        SigninResetCommand::class,
        ClientCreateCommand::class,
        PunchoutAccountCommand::class,
        UploadsSweepCommand::class,
        AgentLogPruneCommand::class,
        AgentLogLinkCommand::class,
        GroupsBackfillCommand::class,
        LocatorGeocodeCommand::class,
        SampleDataSeedCommand::class,
        MaterialsVerifyCommand::class,
        MaterialsSyncCommand::class,
        WebhooksDeliverCommand::class,
        RecommendationsRemindCommand::class,
        SecretsRotateCommand::class,
        LicenceStatusCommand::class,
        LicenceRefreshCommand::class,
        LicenceDevInstallCommand::class,
    ];

    /** Names of before => the ones of today. They still answer, say the new one and do nothing. */
    public const RETIRED = [
        'configbox:token:mint' => 'cbx:key:create',
        'configbox:token:list' => 'cbx:key:list',
        'configbox:token:revoke' => 'cbx:key:revoke',
        'configbox:token:scopes' => 'cbx:key:permissions',
    ];

    /** Where a store's own command classes are, in its customization folder */
    protected const STORE_FOLDER = 'Commands';

    /** @var array<string, Entry>|null */
    protected ?array $entries = null;

    /**
     * @param string $customizationDir The store's customization folder, for asking before the start; '' once CBX has
     *                                 started
     */
    public function __construct(string $customizationDir = '')
    {
        if ($customizationDir !== '') {
            Autoloader::knowCustomizationBeforeStart($customizationDir);
        }
    }

    /**
     * @return array<string, Entry> By name
     */
    public function getAll(): array
    {
        return $this->entries ??= $this->find();
    }

    public function get(string $name): ?Entry
    {
        return $this->getAll()[$name] ?? null;
    }

    /**
     * The component's own commands as they are described there, without anything of the store: for the reference
     * pages.
     *
     * @return array<string, Description>
     */
    public function getOwnDescriptions(): array
    {
        $descriptions = [];

        foreach (static::COMMANDS as $class) {
            $description = $class::describe();
            $descriptions[$description->getName()] = $description;
        }

        return $descriptions;
    }

    /**
     * @return array<string, Entry>
     */
    protected function find(): array
    {
        $entries = [];

        foreach (static::COMMANDS as $class) {
            $description = $this->describe($class);
            $entries[$description->getName()] = new Entry($description, $class);
        }

        foreach (\array_keys(self::RETIRED) as $name) {
            $entries[$name] = new Entry(RetiredCommand::describeName($name), RetiredCommand::class, ['name' => $name]);
        }

        foreach ($this->findStoreClasses() as $class) {
            try {
                $description = $class::describe();
                $entries[$description->getName()] = new Entry($description, $class);
            } catch (Throwable) {
                // The store's own mistake costs the store's own command and no other
            }
        }

        return $entries;
    }

    /**
     * @param class-string<Command> $class
     */
    protected function describe(string $class): Description
    {
        try {
            $custom = Autoloader::getCustomClassFor($class);

            if ($custom !== null && \is_subclass_of($custom, $class)) {
                return $custom::describe();
            }
        } catch (Throwable) {
            // A store's class that cannot be loaded says so when the command runs
        }

        return $class::describe();
    }

    /**
     * @return list<class-string<Command>>
     */
    protected function findStoreClasses(): array
    {
        $dir = Autoloader::getCustomDir();
        $classes = [];

        foreach (($dir !== '') ? (\glob($dir . '/' . self::STORE_FOLDER . '/*.php') ?: []) : [] as $file) {
            $class = Autoloader::CUSTOM_PREFIX . self::STORE_FOLDER . '\\' . \basename($file, '.php');

            try {
                if (\is_subclass_of($class, Command::class) && !(new \ReflectionClass($class))->isAbstract()) {
                    $classes[] = $class;
                }
            } catch (Throwable) {
                // A file with a mistake in it: the other commands go on
            }
        }

        return $classes;
    }
}
