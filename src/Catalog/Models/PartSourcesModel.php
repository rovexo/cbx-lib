<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxApiTokenHelper;
use ConfigboxPartSourceRegistry;
use ConfigboxRecordPartSource;
use ConfigboxWritePartSource;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_merge;
use function intval;
use function is_object;

/**
 * Where parts come from: a configured import adapter (a CSV file, a REST endpoint, a client's own
 * ERP connector) that delivers the ERP's current item master into the catalogue on a schedule.
 *
 * The adapter is named by `source_key` and lives under parts/sources/<key>/ (component or
 * customization); its settings are an encrypted blob with no property definition of its own. The
 * sync runs page-wise and resumably, and a periodic FULL run is the only one that marks parts
 * obsolete - an incremental run cannot see what disappeared.
 *
 * @method ConfigboxRecordPartSource|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordPartSource[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePartSource getDataFromRequest()
 */
#[LegacyName('ConfigboxModelPartSources')]
class PartSourcesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'partsources';

    public function getEntityName()
    {
        return 'part-source';
    }

    public function getApiArea()
    {
        return ConfigboxApiTokenHelper::AREA_MATERIALS;
    }

    public function getTableName()
    {
        return '#__cbx_part_sources';
    }

    public function getTableKey()
    {
        return 'id';
    }

    /**
     * @param string $sourceKey
     * @param array<string, mixed> $showWhen setting name => allowed values
     * @return array<string, array<array-key, mixed>> property name => allowed values
     */
    protected static function prefixedShowWhen($sourceKey, array $showWhen)
    {
        $out = [];
        foreach ($showWhen as $name => $values) {
            $out['ssetting_'.$sourceKey.'_'.$name] = (array) $values;
        }
        return $out;
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'positionList' => 10,
            'canSortBy' => true,
            'positionForm' => 100,
        ];

        $propDefs['title'] = [
            'name' => 'title', 'dataType' => 'varchar(200)',
            'label' => KText::_('Title'),
            'type' => 'string',
            'required' => 1,
            'maxLength' => 200,
            'positionList' => 20,
            'canSortBy' => true,
            'addSearchBox' => true,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminpartsources',
            'positionForm' => 200,
            'apiTitle' => 'Title',
            'apiDescription' => 'How the source is named in the admin, e.g. "Business Central, live".',
        ];

        $propDefs['source_key'] = [
            'name' => 'source_key', 'dataType' => 'varchar(60)',
            'label' => KText::_('Adapter'),
            'tooltip' => KText::_('Which adapter reads the parts - a CSV or XLSX file, a REST endpoint, or a client-specific adapter from the customization layer.'),
            'type' => 'dropdown',
            'choices' => ConfigboxPartSourceRegistry::getChoices(),
            'required' => 1,
            'positionList' => 30,
            'canSortBy' => true,
            'positionForm' => 300,
            'apiTitle' => 'Adapter key',
            'apiDescription' => 'The adapter that reads this source: `csv`, `rest`, `push` (filled from outside through POST /materials/parts), or a customization-added key. The adapter\'s own settings are posted as `ssetting_<adapter>_<field>`.',
        ];

        // Every adapter's settings as REAL form rows, shown live for the chosen adapter - the same
        // arrangement as the payment providers' fields. Layout storage: no columns of their own; the
        // settings property below is the blob's one writer.
        $position = 301;
        try {
            foreach (ConfigboxPartSourceRegistry::getSources() as $sourceKey => $adapter) {
                foreach ($adapter->getConfigFields() as $field) {
                    $propDefs['ssetting_'.$sourceKey.'_'.$field['name']] = [
                        'name' => 'ssetting_'.$sourceKey.'_'.$field['name'],
                        'type' => 'providersetting',
                        'settingsRegistry' => 'parts',
                        'label' => $field['label'],
                        'hideAdminLabel' => (($field['label'] ?? '') === '') ? 1 : 0,
                        'required' => !empty($field['required']) ? 1 : 0,
                        'tooltip' => isset($field['tooltip']) ? $field['tooltip'] : null,
                        'settingType' => $field['type'],
                        'settingName' => $field['name'],
                        'providerKey' => $sourceKey,
                        'choices' => isset($field['choices']) ? $field['choices'] : [],
                        'default' => isset($field['default']) ? $field['default'] : '',
                        'helpText' => isset($field['helpText']) ? $field['helpText'] : '',
                        // A field may show only for certain values of a sibling setting - the
                        // session fields for a session login. `showWhen` names siblings by their
                        // adapter-side names; the form knows them by their prefixed property names.
                        'appliesWhen' => array_merge(['source_key' => $sourceKey], self::prefixedShowWhen($sourceKey, isset($field['showWhen']) ? (array) $field['showWhen'] : [])),
                        'positionForm' => $position++,
                    ];
                }
                // A pushed source has nothing to fetch and nothing to reach: no Import row.
                if (!$adapter->isPushed()) {
                    $propDefs['ssetting_'.$sourceKey.'_actions'] = [
                        'name' => 'ssetting_'.$sourceKey.'_actions',
                        'type' => 'providersetting',
                        'settingsRegistry' => 'parts',
                        'label' => KText::_('Import'), 'hideAdminLabel' => 0,
                        'settingType' => 'actions',
                        'settingName' => '_actions',
                        'providerKey' => $sourceKey,
                        'appliesWhen' => ['source_key' => $sourceKey],
                        'positionForm' => $position++,
                    ];
                }
                $propDefs['ssetting_'.$sourceKey.'_status'] = [
                    'name' => 'ssetting_'.$sourceKey.'_status',
                    'type' => 'providersetting',
                    'settingsRegistry' => 'parts',
                    'label' => '', 'hideAdminLabel' => 1,
                    'settingType' => 'status',
                    'settingName' => '_status',
                    'providerKey' => $sourceKey,
                    'appliesWhen' => ['source_key' => $sourceKey],
                    'positionForm' => $position++,
                ];
            }
        } catch (Exception $e) {
            KLog::log('Part source form: the adapter registry is unavailable: '.$e->getMessage(), 'error');
        }

        $propDefs['settings'] = [
            'name' => 'settings', 'nullable' => true, 'dataType' => 'mediumtext',
            'label' => KText::_('Settings'),
            'hideAdminLabel' => 1,
            'type' => 'partsourcesettings',
            // Credentials. Accepted on writes, never returned by any API read.
            'apiSensitive' => true,
            'required' => 0,
            'positionForm' => 399,
            'apiTitle' => 'Settings',
            'apiDescription' => 'The adapter\'s settings blob. Write-only: post the adapter\'s fields as `ssetting_<adapter>_<field>` instead of this.',
        ];

        $propDefs['is_active'] = [
            'name' => 'is_active',
            'label' => KText::_('Active'),
            'tooltip' => KText::_('An inactive source is skipped by the scheduled sync and can still be run by hand.'),
            'type' => 'boolean',
            'default' => 1,
            'required' => 0,
            'positionList' => 40,
            'listCellWidth' => '60px',
            'positionForm' => 400,
            'apiTitle' => 'Active',
            'apiDescription' => 'Whether the scheduled sync includes this source.',
        ];

        $propDefs['last_sync_at'] = [
            'name' => 'last_sync_at',
            'label' => KText::_('Last sync'),
            'type' => 'datetime',
            'required' => 0,
            'positionList' => 50,
            'canSortBy' => true,
            'invisible' => true,
            'positionForm' => 500,
            'apiTitle' => 'Last sync at',
            'apiDescription' => 'When the last sync finished, whatever its outcome.',
        ];

        $propDefs['last_sync_status'] = [
            'name' => 'last_sync_status', 'dataType' => 'varchar(20)',
            'label' => KText::_('Last sync outcome'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 20,
            'positionList' => 60,
            'invisible' => true,
            'positionForm' => 600,
            'apiTitle' => 'Last sync status',
            'apiDescription' => '`ok`, `failed`, or empty before the first run.',
        ];

        $propDefs['last_sync_message'] = [
            'name' => 'last_sync_message', 'dataType' => 'varchar(500)',
            'label' => KText::_('Last sync message'),
            'type' => 'string',
            'required' => 0,
            'maxLength' => 500,
            'invisible' => true,
            'positionForm' => 700,
            'apiTitle' => 'Last sync message',
            'apiDescription' => 'What the last run reported - the counts, or the error.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'canSortBy' => true,
            'positionList' => 15,
            'positionForm' => 1000,
        ];

        $propDefs['runs'] = [
            'name' => 'runs',
            'label' => KText::_('Import runs'),
            'tooltip' => KText::_('Every import of this source, newest first, with what it found.'),
            'type' => 'childentries',
            'viewClass' => 'ConfigboxViewAdminpartsyncruns',
            'viewFilters' => [
                ['filterName' => 'partsyncruns.source_id', 'filterValueKey' => 'id'],
            ],
            'foreignKeyField' => 'source_id',
            'parentKeyField' => 'id',
            'copyWithParent' => false,
            'positionForm' => 1100,
        ];

        return $propDefs;

    }

    public function prepareForStorage($data)
    {

        parent::prepareForStorage($data);

        if (!ConfigboxPartSourceRegistry::hasSource((string) $data->source_key)) {
            throw $this->refuse('source_key', KText::_('Pick one of the installed adapters.'));
        }

        return true;

    }

    /**
     * A source still named by parts may not go: its parts would lose where they came from, and
     * the FK sets source_id NULL silently. Obsolete the source's parts or move them first.
     * @inheritDoc
     */
    public function canDelete($id)
    {

        parent::canDelete($id);

        $db = KenedoPlatform::getDb();
        $db->setQuery('SELECT COUNT(*) FROM `#__cbx_bom_parts` WHERE `source_id` = '.intval($id));
        $count = (int) $db->loadResult();

        if ($count) {
            throw new KenedoValidationException(KText::sprintf('You cannot remove %s, %s parts came from it. Remove or reassign them first.', $this->describeRecord($id), $count));
        }

        return true;

    }

    public function describeRecord($id)
    {
        $record = is_object($id) ? $id : $this->getRecord($id);
        $id = is_object($id) ? (int) $id->id : (int) $id;
        return $record ? KText::sprintf('part source %s', $record->title) : KText::sprintf('part source ID %s', intval($id));
    }

}
