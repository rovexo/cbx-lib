<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Store\Help;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Platform\Urls;

/**
 * Where the Admin Guide is: the folder that ships with the installation (docs/admin-guide), the help folder of
 * the store's customization, the addresses their pictures are served from, and the file an article path names.
 *
 * The customization's help folder mirrors the guide's, so a customizer moving between the two never has to learn
 * a second convention:
 *
 *   <customization>/help/_screens/<controller>.md   amends or replaces a screen note
 *   <customization>/help/customizations/*.md        articles in the "Customizations" section
 *   <customization>/help/<system>/<article>.md      shadows a core article of the same path
 *   <customization>/help/**\/img/*                  images, resolved against the customization URL
 */
class GuidePaths
{
    /** Folder name, under the customization directory, holding customization-supplied help. */
    public const CUSTOMIZATION_DIR_NAME = 'help';

    /** Folder name (and article path prefix) of the guide section customizations may populate freely. */
    public const CUSTOMIZATION_SECTION = 'customizations';

    public function __construct(protected Paths $paths, protected Urls $urls)
    {
    }

    /**
     * @return string Absolute filesystem path to docs/admin-guide
     */
    #[LegacyName('ConfigboxHelpHelper::getGuideDir')]
    public function getGuideDir(): string
    {
        return $this->paths->getComponentDir('com_configbox') . '/docs/admin-guide';
    }

    /**
     * @return string Absolute path of the customization's help folder (may not exist - callers check)
     */
    #[LegacyName('ConfigboxHelpHelper::getCustomizationHelpDir')]
    public function getCustomizationHelpDir(): string
    {
        return $this->paths->getDirCustomization() . '/' . self::CUSTOMIZATION_DIR_NAME;
    }

    /**
     * URL base for customization-supplied help assets: without it a customization's screenshots would resolve
     * against the component and 404, which for "we added fields to this form" is most of the value lost.
     */
    #[LegacyName('ConfigboxHelpHelper::getCustomizationHelpUrlBase')]
    public function getCustomizationHelpUrlBase(): string
    {
        return \rtrim($this->paths->getUrlCustomization(), '/') . '/' . self::CUSTOMIZATION_DIR_NAME;
    }

    /**
     * Resolves a help path (article path, or `_screens/<name>.md`) inside the customization help folder,
     * rejecting anything that escapes it - these paths reach us from request vars.
     *
     * @return string|null Absolute file path, or NULL when absent or out of bounds
     */
    #[LegacyName('ConfigboxHelpHelper::getCustomizationHelpFile')]
    public function getCustomizationHelpFile(string $relPath): ?string
    {
        if (!$relPath || \substr($relPath, -3) != '.md') {
            return null;
        }

        $baseDir = \realpath($this->getCustomizationHelpDir());

        if (!$baseDir) {
            return null;
        }

        $file = \realpath($baseDir . '/' . $relPath);

        if (!$file || \strpos($file, $baseDir . DIRECTORY_SEPARATOR) !== 0) {
            return null;
        }

        return $file;
    }

    /**
     * URL to docs/admin-guide within the installed component, for serving the co-located screenshots.
     *
     * The default derives it from the assets URL - that works wherever the component dir itself is web-served
     * (Joomla, WordPress). It CANNOT work on Magento 2: there the assets URL points into the published static
     * tree, and Magento only publishes files under a module's view/<area>/web/ - docs/ lives in the PHP lib
     * package and never gets a URL, so every guide image 404s. A platform that needs its own mapping answers
     * getUrlAdminGuide() (the magento2 platform publishes the guide as lib-docs/admin-guide next to lib-assets)
     * and it wins here.
     */
    #[LegacyName('ConfigboxHelpHelper::getGuideUrlBase')]
    public function getGuideUrlBase(): string
    {
        $own = $this->urls->getUrlAdminGuide();

        if ($own !== '') {
            return $own;
        }

        return \dirname($this->paths->getUrlAssets()) . '/docs/admin-guide';
    }

    /**
     * The file an article path is served from - the customization's when it shadows core. Anything that escapes
     * the guide directory is rejected (the path typically comes straight from a request var).
     *
     * The customization layer wins: a file at the same path SHADOWS the core article, and the "customizations"
     * section exists only there. This is the same precedence the payment provider registry and the template chain
     * already use - customization ahead of core.
     *
     * @param string $articlePath Article path relative to docs/admin-guide
     * @return string|null Absolute file path, or NULL if invalid
     */
    #[LegacyName('ConfigboxHelpHelper::getArticleFilePath')]
    public function getArticleFile(string $articlePath): ?string
    {
        if (!$articlePath || \substr($articlePath, -3) != '.md') {
            return null;
        }

        $customFile = $this->getCustomizationHelpFile($articlePath);

        if ($customFile) {
            return $customFile;
        }

        $guideDir = \realpath($this->getGuideDir());
        $file = \realpath($this->getGuideDir() . '/' . $articlePath);

        if (!$guideDir || !$file || \strpos($file, $guideDir . DIRECTORY_SEPARATOR) !== 0 && $file != $guideDir) {
            return null;
        }

        return $file;
    }

    /**
     * Is this article path served by the customization layer (shadowing core, or a "customizations" section
     * article)? Decides which URL base its images resolve against.
     */
    #[LegacyName('ConfigboxHelpHelper::isCustomizationArticle')]
    public function isCustomizationArticle(string $articlePath): bool
    {
        return $this->getCustomizationHelpFile($articlePath) !== null;
    }
}
