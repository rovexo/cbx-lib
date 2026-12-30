<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use ConfigboxProductMediaHelper;
use ConfigboxRecordProductMedia;
use ConfigboxWriteProductMedia;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Properties\Types\FileProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use stdClass;

use function array_merge;
use function in_array;
use function is_file;
use function preg_match;
use function strpos;
use function trim;
use function unlink;

/**
 * A product's media gallery items: pictures, video files, YouTube videos and embedded pages, shown
 * after the product image in the slideshow on the product page.
 *
 * Edited inside the product form (the products model's `product_media` childentries); deleted,
 * copied and exported with the product through that same property.
 *
 * @see ConfigboxProductMediaHelper for the types, the URL handling and what the storefront reads
 * @see helpers/updates/3.8.64.php for the table
 *
 * @method ConfigboxRecordProductMedia|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordProductMedia[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteProductMedia getDataFromRequest()
 */
#[LegacyName('ConfigboxModelProductMedia')]
class ProductMediaModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'productmedia';

    /**
     * @return string
     */
    public function getEntityName()
    {
        return 'product-media';
    }

    public function getTableName()
    {
        return '#__cbx_product_media';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {

        $propDefs = [];

        $propDefs['id'] = [
            'name' => 'id',
            'label' => KText::_('ID'),
            'type' => 'id',
            'default' => 0,
            'positionList' => 90,
            'canSortBy' => true,
            'listCellWidth' => '60px',
            'positionForm' => 100,
        ];

        $propDefs['product_id'] = [
            'name' => 'product_id',
            'label' => KText::_('Product'),
            'type' => 'join',

            'propNameKey' => 'id',
            'propNameDisplay' => 'title',
            'defaultlabel' => KText::_('Select Product'),

            'modelClass' => 'ConfigboxModelProducts',
            'modelMethod' => 'getFilterSelectData',

            'required' => 1,
            'addDropdownFilter' => true,
            'positionForm' => 200,
            'invisible' => true,
            'apiTitle' => 'Product',
            'apiDescription' => 'The product whose slideshow this item belongs to.',
        ];

        $propDefs['preview'] = [
            'name' => 'preview',
            'label' => KText::_('PRODUCT_MEDIA_PREVIEW', 'Preview'),
            'type' => 'mediapreview',
            'positionList' => 12,
            'listCellWidth' => '120px',
            'positionForm' => 250,
        ];

        $propDefs['title'] = [
            'name' => 'title',
            'label' => KText::_('PRODUCT_MEDIA_TITLE', 'Title'),
            'tooltip' => KText::_('PRODUCT_MEDIA_TITLE_TOOLTIP', 'Shown below the slide in the slideshow. Leave it empty for no caption.'),
            'type' => 'translatable',
            'langType' => 140,
            'required' => 0,
            'positionList' => 20,
            'makeEditLink' => true,
            'component' => 'com_configbox',
            'controller' => 'adminproductmedia',
            'positionForm' => 300,
            'apiTitle' => 'Title',
            'apiDescription' => 'Caption shown below the slide. Optional.',
        ];

        $propDefs['media_type'] = [
            'name' => 'media_type',
            'label' => KText::_('PRODUCT_MEDIA_TYPE', 'Kind'),
            'type' => 'dropdown',
            'choices' => ConfigboxProductMediaHelper::getTypeLabels(),
            'default' => ConfigboxProductMediaHelper::TYPE_IMAGE,
            'required' => 1,
            'positionList' => 30,
            'listCellWidth' => '160px',
            'positionForm' => 400,
            'apiTitle' => 'Kind',
            'apiDescription' => '`image` (an uploaded picture), `video` (an uploaded video file), `youtube` (a YouTube video by id) or `embed` (an https page shown in a frame, e.g. a Vimeo player). Decides which of file, youtube_id and embed_url apply.',
        ];

        $propDefs['file'] = [
            'name' => 'file',
            'label' => KText::_('PRODUCT_MEDIA_FILE', 'File'),
            'tooltip' => KText::_('PRODUCT_MEDIA_FILE_TOOLTIP', 'A picture (JPG, PNG, GIF or WebP) or a video (MP4 or WebM). Videos are never played by themselves; visitors start them.'),
            'type' => 'file',
            'appendSerial' => 1,
            'allowedExtensions' => array_merge(ConfigboxProductMediaHelper::IMAGE_EXTENSIONS, ConfigboxProductMediaHelper::VIDEO_EXTENSIONS),
            'allowedMimeTypes' => [
                'image/jpeg', 'image/pjpeg', 'image/jpg', 'image/png', 'image/x-png', 'image/gif', 'image/webp',
                'video/mp4', 'video/webm', 'video/x-m4v', 'application/mp4',
            ],
            'maxFileSizeKb' => '60000',
            'dirBase' => ConfigboxProductMediaHelper::getDirFiles(),
            'urlBase' => ConfigboxProductMediaHelper::getUrlFiles(),
            'options' => 'FILENAME_TO_RECORD_ID',
            'required' => 0,
            'positionForm' => 500,
            'appliesWhen' => [
                'media_type' => [ConfigboxProductMediaHelper::TYPE_IMAGE, ConfigboxProductMediaHelper::TYPE_VIDEO],
            ],
            'apiTitle' => 'File',
            'apiDescription' => 'File name of the uploaded picture or video in the public data store (product_media/). Upload it through the admin form; `file_href` is its URL.',
        ];

        $propDefs['youtube_id'] = [
            'name' => 'youtube_id',
            'label' => KText::_('PRODUCT_MEDIA_YOUTUBE', 'YouTube video'),
            'tooltip' => KText::_('PRODUCT_MEDIA_YOUTUBE_TOOLTIP', 'Paste the video address from YouTube, any form of it. The video is only loaded from YouTube when a visitor presses play.'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 600,
            'appliesWhen' => [
                'media_type' => [ConfigboxProductMediaHelper::TYPE_YOUTUBE],
            ],
            'apiTitle' => 'YouTube video id',
            'apiDescription' => 'The 11-character YouTube video id. Any YouTube address sent here (watch, share, shorts, embed) is reduced to the id on save.',
        ];

        $propDefs['embed_url'] = [
            'name' => 'embed_url',
            'label' => KText::_('PRODUCT_MEDIA_EMBED_URL', 'Address of the page to embed'),
            'tooltip' => KText::_('PRODUCT_MEDIA_EMBED_URL_TOOLTIP', 'The player address the other site gives you for embedding, starting with https. For Vimeo: https://player.vimeo.com/video/ followed by the number. It is loaded only when a visitor presses play.'),
            'type' => 'string',
            'required' => 0,
            'positionForm' => 700,
            'appliesWhen' => [
                'media_type' => [ConfigboxProductMediaHelper::TYPE_EMBED],
            ],
            'apiTitle' => 'Embed address',
            'apiDescription' => 'An https address shown in a sandboxed frame (for example https://player.vimeo.com/video/76979871). Loaded only when the visitor presses play.',
        ];

        $propDefs['poster'] = [
            'name' => 'poster',
            'label' => KText::_('PRODUCT_MEDIA_POSTER', 'Still picture'),
            'tooltip' => KText::_('PRODUCT_MEDIA_POSTER_TOOLTIP', 'Shown before the video plays and in the row of small pictures. For YouTube videos the still is taken from YouTube when you save, unless you upload one.'),
            'type' => 'file',
            'appendSerial' => 1,
            'allowedExtensions' => ConfigboxProductMediaHelper::IMAGE_EXTENSIONS,
            'allowedMimeTypes' => ['image/jpeg', 'image/pjpeg', 'image/jpg', 'image/png', 'image/x-png', 'image/gif', 'image/webp'],
            'maxFileSizeKb' => '5000',
            'dirBase' => ConfigboxProductMediaHelper::getDirPosters(),
            'urlBase' => ConfigboxProductMediaHelper::getUrlPosters(),
            'options' => 'FILENAME_TO_RECORD_ID',
            'required' => 0,
            'positionForm' => 800,
            'appliesWhen' => [
                'media_type' => [ConfigboxProductMediaHelper::TYPE_VIDEO, ConfigboxProductMediaHelper::TYPE_YOUTUBE, ConfigboxProductMediaHelper::TYPE_EMBED],
            ],
            'apiTitle' => 'Still picture',
            'apiDescription' => 'File name of the still shown before a video or embed plays (product_media_posters/). For YouTube items it is fetched from YouTube on save when none was uploaded.',
        ];

        $propDefs['alt'] = [
            'name' => 'alt',
            'label' => KText::_('PRODUCT_MEDIA_ALT', 'Description for people who cannot see it'),
            'tooltip' => KText::_('PRODUCT_MEDIA_ALT_TOOLTIP', 'Read out by screen readers, and used by search engines and AI assistants. Say what the picture or video shows. Empty means the title, or else the product name, is used.'),
            'type' => 'translatable',
            'langType' => 141,
            'required' => 0,
            'positionForm' => 900,
            'apiTitle' => 'Alternative text',
            'apiDescription' => 'What the item shows, for screen readers, search engines and agents. Falls back to the title, then the product title.',
        ];

        $propDefs['published'] = [
            'name' => 'published',
            'label' => KText::_('PRODUCT_MEDIA_PUBLISHED', 'Show in the slideshow'),
            'labelList' => KText::_('Active'),
            'type' => 'published',
            'default' => 1,
            'positionList' => 80,
            'listCellWidth' => '60px',
            'positionForm' => 1000,
            'apiTitle' => 'Published',
            'apiDescription' => 'Whether the item is shown in the storefront slideshow and handed to agents.',
        ];

        $propDefs['ordering'] = [
            'name' => 'ordering', 'dataType' => 'int',
            'label' => KText::_('Ordering'),
            'type' => 'ordering',
            'group' => 'product_id',
            'canSortBy' => true,
            'positionList' => 5,
            'positionForm' => 1100,
            'apiTitle' => 'Position',
            'apiDescription' => 'Position in the slideshow, ascending. The product image is always shown first.',
        ];

        return $propDefs;

    }

    /**
     * Reduces a pasted YouTube address to its id and trims the embed address.
     *
     * @param stdClass $data
     * @return true
     * @throws KenedoValidationException
     */
    public function prepareForStorage($data)
    {

        if (isset($data->youtube_id) && $data->youtube_id !== '') {
            $id = ConfigboxProductMediaHelper::parseYoutubeId($data->youtube_id);
            // Left as typed when nothing was found in it, so validateData() can say what is wrong.
            if ($id !== '') {
                $data->youtube_id = $id;
            }
        }

        if (isset($data->embed_url)) {
            $data->embed_url = trim((string) $data->embed_url);
        }

        return parent::prepareForStorage($data);

    }

    /**
     * What each kind of item needs: a picture file, a video file, a YouTube video, an https address.
     *
     * @param stdClass $data
     * @param string $context
     * @return true
     * @throws KenedoValidationException
     */
    public function validateData($data, $context = '')
    {

        $failure = null;

        try {
            parent::validateData($data, $context);
        } catch (KenedoValidationException $e) {
            $failure = $e;
        }

        $type = isset($data->media_type) ? (string) $data->media_type : '';
        $problem = null;

        if (!isset(ConfigboxProductMediaHelper::getTypeLabels()[$type])) {
            $problem = $this->refuse('media_type', KText::_('PRODUCT_MEDIA_ERROR_TYPE', 'Choose what kind of item this is.'));
        } elseif ($type === ConfigboxProductMediaHelper::TYPE_IMAGE || $type === ConfigboxProductMediaHelper::TYPE_VIDEO) {

            $fileName = $this->getIncomingFileName($data);
            $extensions = ($type === ConfigboxProductMediaHelper::TYPE_IMAGE) ? ConfigboxProductMediaHelper::IMAGE_EXTENSIONS : ConfigboxProductMediaHelper::VIDEO_EXTENSIONS;

            if ($fileName === '') {
                $problem = $this->refuse('file', ($type === ConfigboxProductMediaHelper::TYPE_IMAGE)
                    ? KText::_('PRODUCT_MEDIA_ERROR_NO_IMAGE', 'Upload the picture.')
                    : KText::_('PRODUCT_MEDIA_ERROR_NO_VIDEO', 'Upload the video file.'));
            } elseif (!in_array(ConfigboxProductMediaHelper::getExtension($fileName), $extensions, true)) {
                $problem = $this->refuse('file', ($type === ConfigboxProductMediaHelper::TYPE_IMAGE)
                    ? KText::_('PRODUCT_MEDIA_ERROR_NOT_IMAGE', 'This file is not a picture. Upload a JPG, PNG, GIF or WebP file, or change the kind to video.')
                    : KText::_('PRODUCT_MEDIA_ERROR_NOT_VIDEO', 'This file is not a video. Upload an MP4 or WebM file, or change the kind to picture.'));
            }

        } elseif ($type === ConfigboxProductMediaHelper::TYPE_YOUTUBE) {
            if (!preg_match('/^[A-Za-z0-9_-]{11}$/', (string) ($data->youtube_id ?? ''))) {
                $problem = $this->refuse('youtube_id', KText::_('PRODUCT_MEDIA_ERROR_YOUTUBE', 'This is not a YouTube video address. Copy the address from the video\'s page or its share button.'));
            }
        } elseif ($type === ConfigboxProductMediaHelper::TYPE_EMBED) {
            if (ConfigboxProductMediaHelper::normalizeEmbedUrl($data->embed_url ?? '') === '') {
                $problem = $this->refuse('embed_url', KText::_('PRODUCT_MEDIA_ERROR_EMBED', 'Enter the full address of the page to embed, starting with https.'));
            }
        }

        if ($problem !== null) {
            if ($failure === null) {
                $failure = $problem;
            } else {
                $failure->absorb($problem);
            }
        }

        if ($failure !== null) {
            throw $failure;
        }

        return true;

    }

    /**
     * The file an image or video item will have after this save: the one uploaded now, else the one
     * it has.
     *
     * @param stdClass $data
     * @return string
     */
    protected function getIncomingFileName($data)
    {

        $properties = $this->getProperties();
        $property = $properties['file'] ?? null;
        $upload = $property instanceof FileProperty ? $property->getFile() : null;

        if (is_array($upload) && is_string($upload['name'] ?? null) && $upload['name'] !== '') {
            return $upload['name'];
        }

        if (!empty($data->id)) {
            $db = KenedoPlatform::getDb();
            $db->setPreparedQuery('SELECT `file` FROM `#__cbx_product_media` WHERE `id` = :id', ['id' => (int) $data->id]);
            $stored = (string) $db->loadResult();
            // A delete ticked in this same save leaves nothing.
            if ($stored !== '' && KRequest::getInt('file-delete', 0) != 1) {
                return $stored;
            }
        }

        return '';

    }

    /**
     * Fetches the YouTube still when a YouTube item has no poster, or has a fetched one of another
     * video; removes a fetched still that a change of kind left behind.
     *
     * @param int  $id
     * @param bool $wasInsert
     * @return bool
     */
    public function afterStore($id, $wasInsert)
    {

        ConfigboxProductMediaHelper::forget();

        $db = KenedoPlatform::getDb();
        $db->setPreparedQuery('SELECT `media_type`, `youtube_id`, `poster` FROM `#__cbx_product_media` WHERE `id` = :id', ['id' => (int) $id]);
        $row = $db->loadAssoc();

        if (!$row || $row['media_type'] !== ConfigboxProductMediaHelper::TYPE_YOUTUBE) {
            return true;
        }

        $poster = (string) $row['poster'];
        $fetched = ConfigboxProductMediaHelper::isFetchedYoutubePoster($poster);

        if ($poster !== '' && !$fetched) {
            return true;
        }

        if ($fetched && strpos($poster, '-youtube-'.$row['youtube_id'].'.') !== false && is_file(ConfigboxProductMediaHelper::getDirPosters().'/'.$poster)) {
            return true;
        }

        $name = ConfigboxProductMediaHelper::fetchYoutubePoster($id, $row['youtube_id']);

        if ($name !== '' && $name !== $poster) {

            $db->setPreparedQuery('UPDATE `#__cbx_product_media` SET `poster` = :poster WHERE `id` = :id', ['poster' => $name, 'id' => (int) $id]);
            $db->query();

            if ($fetched && is_file(ConfigboxProductMediaHelper::getDirPosters().'/'.$poster)) {
                @unlink(ConfigboxProductMediaHelper::getDirPosters().'/'.$poster);
            }
        }

        return true;

    }

}
