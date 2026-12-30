<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Rovexo\CbxCore\Framework\Http\Request;

/**
 * The constants with folders and addresses from before the platform interfaces: `CONFIGBOX_URL_PRODUCT_IMAGES`,
 * `KPATH_ROOT` and the others. Templates and code of stores use them; new code asks Paths and Urls.
 *
 * For the hosts that had them (Host::start() calls define()). A host that never had them has no code that asks.
 */
class OldConstants
{
    /** @var array<string, string> Constant => folder below the store's own files, for CONFIGBOX_DIR_ and CONFIGBOX_URL_ */
    protected const STORE_FOLDERS = [
        'PRODUCT_IMAGES' => '/public/product_images',
        'PRODUCT_DETAIL_PANE_ICONS' => '/public/product_detail_pane_icons',
        'VIS_PRODUCT_BASE_IMAGES' => '/public/vis_product_images',
        'VIS_ANSWER_IMAGES' => '/public/vis_answer_images',
        'DEFAULT_IMAGES' => '/public/default_images',
        'QUESTION_DECORATIONS' => '/public/question_decorations',
        'ANSWER_IMAGES' => '/public/answer_images',
        'ANSWER_PICKER_IMAGES' => '/public/answer_picker_images',
        'SHOP_LOGOS' => '/public/shoplogos',
        'MAXMIND_DBS' => '/private/maxmind',
    ];

    /** @var array<string, string> The same below what customers hand in or get made */
    protected const CUSTOMER_FOLDERS = [
        'CONFIGURATOR_FILEUPLOADS' => '/public/file_uploads',
        'POSITION_IMAGES' => '/public/position_images',
    ];

    public function __construct(protected Paths $paths, protected Urls $urls, protected Request $request)
    {
    }

    /**
     * What is defined already stays as it is.
     */
    public function define(): void
    {
        foreach ($this->getAll() as $name => $value) {
            if (!\defined($name)) {
                \define($name, $value);
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function getAll(): array
    {
        $constants = [
            'CONFIGBOX_DIR_CACHE' => $this->paths->getDirCache() . '/configbox',
            'CONFIGBOX_DIR_SETTINGS' => $this->paths->getDirCustomizationSettings(),
            'CONFIGBOX_DIR_MODEL_PROPERTY_CUSTOMIZATION' => $this->paths->getDirCustomization() . '/model_property_customization',
            'CONFIGBOX_DIR_QUOTATIONS' => $this->paths->getDirDataCustomer() . '/private/quotations',
            'CONFIGBOX_DIR_INVOICES' => $this->paths->getDirDataCustomer() . '/private/invoices',
            'CONFIGBOX_URL_PRODUCT_GALLERY_IMAGES' => $this->paths->getUrlDataStore() . '/public/product_gallery_images',
        ];

        foreach (static::STORE_FOLDERS as $name => $folder) {
            $constants['CONFIGBOX_DIR_' . $name] = $this->paths->getDirDataStore() . $folder;
            $constants['CONFIGBOX_URL_' . $name] = $this->paths->getUrlDataStore() . $folder;
        }

        foreach (static::CUSTOMER_FOLDERS as $name => $folder) {
            $constants['CONFIGBOX_DIR_' . $name] = $this->paths->getDirDataCustomer() . $folder;
            $constants['CONFIGBOX_URL_' . $name] = $this->paths->getUrlDataCustomer() . $folder;
        }

        return $constants + [
            'KPATH_SCHEME' => $this->urls->requestUsesHttps() ? 'https' : 'http',
            'KPATH_HOST' => $this->getHostName(),
            'KPATH_URL_BASE' => $this->urls->getUrlBase(),
            'KPATH_ROOT' => $this->paths->getRootDirectory(),
            'KPATH_DIR_CB' => $this->paths->getComponentDir(),
        ];
    }

    /**
     * @return string As the browser names it, with a port where there is one; '' on the console
     */
    protected function getHostName(): string
    {
        return \str_starts_with(PHP_SAPI, 'cli') ? '' : $this->request->getServer('HTTP_HOST');
    }
}
