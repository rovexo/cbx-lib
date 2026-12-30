<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Configurator\Models;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Files\Files as KenedoFileHelper;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

#[LegacyName('ConfigboxModelTemplates')]
class TemplatesModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'templates';

    /**
     * @return list<stdClass> value and title of each template of the store, the standard one first
     */
    public function getConfiguratorPageTemplates()
    {
        return $this->getTemplates('configuratorpage', static fn (string $file): bool => !\str_contains($file, '_'));
    }

    /**
     * @return list<stdClass>
     */
    public function getProductTemplates()
    {
        return $this->getTemplates('product');
    }

    /**
     * @return list<stdClass>
     */
    public function getProductsTemplates()
    {
        // An overridden part of the page (filter.php, reviews_modal.php ...) is no template for a whole list
        $shipped = KenedoPlatform::p()->getComponentDir('com_configbox') . '/views/productlist/tmpl/';

        return $this->getTemplates('productlist', static fn (string $file): bool => $file === 'default.php' || !\is_file($shipped . $file));
    }

    /**
     * @param string $folder In the store's templates/
     * @param (callable(string): bool)|null $isTemplate Whether a file is one
     * @return list<stdClass>
     */
    protected function getTemplates($folder, $isTemplate = null)
    {
        $templates = [(object) ['value' => 'default', 'title' => KText::_('Default')]];

        foreach (KenedoFileHelper::getFiles(KenedoPlatform::p()->getDirCustomization() . '/templates/' . $folder, '.php$', false, false) as $file) {
            if ($isTemplate === null || $isTemplate($file)) {
                $name = (string) \preg_replace('#\.[^.]*$#', '', $file);
                $templates[] = (object) ['value' => $name, 'title' => \ucwords($name)];
            }
        }

        return $templates;
    }
}
