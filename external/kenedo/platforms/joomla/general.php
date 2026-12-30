<?php

declare(strict_types=1);

use Joomla\CMS\Event\AbstractEvent;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Platform\LegacyPlatform;
use Rovexo\CbxCore\Framework\Platform\OldPlatform;
use Rovexo\CbxJoomla\Joomla;
use Rovexo\CbxJoomla\Page\JoomlaDelivery;
use Rovexo\CbxJoomla\Site\JoomlaPaths;

defined('CB_VALID_ENTRY') or die();

/**
 * What `KenedoPlatform::p()` gives out in Joomla, for templates and code of stores. Every answer comes from the
 * platform interfaces (Rovexo\CbxCore\Framework\Platform) and Joomla's classes for them, in
 * administrator/components/com_configbox/src/Host. Here is only what those do not have.
 */
class KenedoPlatformJoomla extends OldPlatform
{
    /**
     * Inside a task it is the task's response; anywhere else (a plugin, a template) Joomla redirects at once.
     */
    public function redirect(mixed $url, mixed $httpCode = 303)
    {
        $url = LegacyPlatform::toString($url);
        $status = LegacyPlatform::toInt($httpCode);

        Cbx::get(Kernel::class)->endTaskWithRedirect($url, $status);

        $this->getJoomla()->getApplication()->redirect(str_replace('&amp;', '&', $url), $status);
    }

    /**
     * Inside a task its output is the whole answer; anywhere else Joomla ends the request at once.
     */
    public function endRequest(mixed $code = 0)
    {
        Cbx::get(Kernel::class)->endTaskWithOutput();

        $this->getJoomla()->getApplication()->close(LegacyPlatform::toInt($code));
    }

    public function renderOutput(&$output)
    {
        parent::renderOutput($output);

        Cbx::get(JoomlaDelivery::class)->showEndOfPage();
    }

    /**
     * An event for Joomla's plugins. New code uses Joomla's dispatcher and its event classes.
     */
    public function triggerEvent(mixed $eventName, mixed $data)
    {
        $arguments = is_array($data) ? $data : [];
        $arguments['subject'] = $arguments['subject'] ?? new stdClass();

        return $this->getJoomla()->dispatch(AbstractEvent::create(LegacyPlatform::toString($eventName), $arguments));
    }

    /**
     * @return string The website's default template
     */
    public function getTemplateName()
    {
        return Cbx::get(JoomlaPaths::class)->getSiteTemplate();
    }

    protected function getJoomla(): Joomla
    {
        return Cbx::get(Joomla::class);
    }
}
