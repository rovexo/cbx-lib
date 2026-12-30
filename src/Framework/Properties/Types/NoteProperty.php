<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;
use stdClass;

use function defined;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyNote')]
class NoteProperty extends KenedoProperty
{
    use HoldsNoValue;

    /**
     * @param array<string, mixed> $propertyDefinition
     */
    public function __construct($propertyDefinition, KenedoModel $model)
    {
        parent::__construct($propertyDefinition, $model);
        // A line of explanation (noteText) sits in the form without the box a field has.
        if (!empty($propertyDefinition['noteText'])) {
            $this->cssClasses[] = 'cb-field--note';
        }
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        if ($this->getPropertyDefinition('default')) {
            $data->{$this->propertyName} = $this->getPropertyDefinition('default');
        }
    }
}
