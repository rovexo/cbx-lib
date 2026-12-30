<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Properties\Types;

use KRequest;
use KSession;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Properties\Storing\HoldsNoValue;
use stdClass;

use function array_filter;
use function array_map;
use function defined;
use function explode;
use function in_array;

defined('CB_VALID_ENTRY') or die();

#[LegacyName('KenedoPropertyGroupstart')]
class GroupstartProperty extends KenedoProperty
{
    use HoldsNoValue;

    /**
     * @return bool
     */
    public function usesWrapper()
    {
        return false;
    }

    /**
     * @param stdClass $data
     * @return void
     */
    public function getDataFromRequest(&$data)
    {
        // If the group has an open/close toggle, read out the state and save it in session data
        if ($this->getPropertyDefinition('toggle')) {
            $sessionKey = $this->getSessionKey();
            $defaultState = $this->getPropertyDefinition('defaultState', 'closed');
            $value = KRequest::getKeyword('toggle-state-'.$this->propertyName, $defaultState);
            KSession::set($sessionKey, $value, 'kenedo');
        }
    }

    /**
     * Whether the request asks for this group to be shown unfolded: `&open=<group name>`, several
     * names separated by commas (name a nested group's parent along with it). That is how a link
     * from another screen lands on "its" settings instead of on a column of folded headings. It
     * wins over the state remembered in the session, for this one rendering only - the remembered
     * state changes when the form is next saved, as it always did.
     *
     * @return bool
     */
    public function isOpenedByRequest()
    {
        $requested = array_filter(array_map('trim', explode(',', (string) KRequest::getString('open', ''))));

        return in_array($this->propertyName, $requested, true);
    }

    /**
     * @return string Where the session keeps whether the group is unfolded
     */
    protected function getSessionKey()
    {
        return 'toggles.'. $this->model->getModelName() .'.'. $this->propertyName;
    }
}
