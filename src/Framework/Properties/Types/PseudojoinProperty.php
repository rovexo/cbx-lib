<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Types\JoinProperty as KenedoPropertyJoin;
use Rovexo\CbxCore\Framework\Properties\Types\PseudojoinProperty as KenedoPropertyPseudojoin;
use stdClass;

use function defined;

defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyPseudojoin — a picker whose options come from a model METHOD rather than a table.
 *
 * A real join stores an integer foreign key and reaches the related row with a LEFT JOIN. These do
 * neither. The option list is produced by calling `modelMethod` on `modelClass` (template folders on
 * disk, installed PSP connectors, and the like), and what gets stored is the option's own string
 * key — a template directory name such as 'default', a connector name such as 'paypal'. There is no
 * table to join to, so there is no join in the query and no integer key in the column.
 *
 * They were previously declared as `'type' => 'join', 'isPseudoJoin' => true`, which worked because
 * KenedoPropertyJoin checks that flag and skips the join. The cost was that everything reading a
 * property's shape saw "join" and inferred an int unsigned foreign key, when the column is really a
 * short string. Giving them their own type states what they are, and the storage vocabulary follows
 * from that rather than from an exception flag.
 *
 * `isPseudoJoin` is still honoured on the join type, so existing customization code declaring the
 * old shape keeps working.
 *
 * Declaration is unchanged apart from the type:
 *
 *   ['type' => 'pseudojoin', 'modelClass' => 'ConfigboxModelTemplates',
 *    'modelMethod' => 'getProductTemplates', 'propNameKey' => 'value', 'propNameDisplay' => 'title']
 *
 * @see KenedoPropertyJoin The real thing, for integer foreign keys into a table
 */
#[LegacyName('KenedoPropertyPseudojoin')]
class PseudojoinProperty extends KenedoPropertyJoin
{
    /**
     * Always a pseudo join, whatever the definition says - that is what this type means.
     *
     * The flag is set on the definition before the parent constructor sees it, because
     * KenedoProperty::getPropertyDefinition() is final and cannot be intercepted. KenedoPropertyJoin
     * reads the flag to decide whether to emit a LEFT JOIN and a joined display column, so setting
     * it here is what makes the inherited query building behave.
     *
     * @param array<string, mixed> $propertyDefinition
     * @param KenedoModel $model
     */
    public function __construct($propertyDefinition, KenedoModel $model)
    {
        $propertyDefinition['isPseudoJoin'] = true;

        parent::__construct($propertyDefinition, $model);
    }

    /**
     * The stored value is the option's own string key, not a foreign key.
     *
     * varchar(100) comfortably holds a template folder or connector name (the longest in use is
     * seven characters) without being so wide that the column cannot be indexed. A picker whose keys
     * are genuinely longer carries an explicit 'dataType'.
     *
     * @return string
     */
    public function getDefaultDataType()
    {
        return 'varchar(100)';
    }

    /**
     * Plain pass-through, overriding the join parent. The parent normalises no-selection to NULL
     * for its integer FK column; a pseudojoin stores the option's own STRING key on (typically
     * NOT NULL) varchar columns, where '' and even '0' are values, not absences - a product's
     * `layoutname` arrives as '' when no theme is picked, and its column refuses NULL.
     *
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        $data->{$this->propertyName} = KRequest::getString($this->propertyName, null);
    }
}
