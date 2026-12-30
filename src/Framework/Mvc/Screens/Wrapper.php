<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Mvc\Screens;

use ConfigboxStorefrontSchemeHelper;
use KRequest;
use Rovexo\CbxCore\Framework\Mvc\View;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Framework\Texts\Text;

/**
 * The element around a view: its classes, and the attributes with which the scripts start the view.
 */
class Wrapper
{
    public function __construct(
        protected Urls $urls,
        protected Document $document,
        protected HostSettings $settings,
        protected BackOfficeViews $backOffice
    ) {
    }

    /**
     * @return list<string>
     */
    public function getClasses(View $view): array
    {
        $classes = ['cb-content', 'kenedo-view', 'view-' . $view->view];

        if ($this->urls->isSiteArea()) {
            \array_push($classes, ...$this->getClassesOfPage());
        }

        // The store's colour scheme, for every view drawn in the storefront design
        if (!$this->backOffice->has($view->view)) {
            $scheme = (string) ConfigboxStorefrontSchemeHelper::getCssClass();

            if ($scheme !== '' && ConfigboxStorefrontSchemeHelper::isStorefrontDesign($view->getStyleSheetUrls())) {
                $classes[] = $scheme;
            }
        }

        return $classes;
    }

    /**
     * @param list<string> $callsOnce The view's scripts to start, `module::function`
     * @param list<string> $callsEach
     * @param string       $tracking  JSON for conversion tracking, empty for none
     * @return array<string, string> Name => value, not escaped
     */
    public function getAttributes(View $view, array $callsOnce, array $callsEach, string $tracking): array
    {
        $attributes = [
            'class' => \implode(' ', $view->getViewCssClasses()),
            'data-view-id' => $view->view,
            // For the search field that the scripts put into long dropdowns
            'data-text-search' => Text::_('Type to search'),
            'data-text-no-results' => Text::_('TOMSELECT_NO_RESULTS', 'No matches'),
        ];

        // A host that leaves the scheme to the system ("auto") gets no attribute: then admin-theme.css asks the browser
        $scheme = $this->backOffice->has($view->view) ? $this->document->getAdminColorScheme() : '';

        if (\in_array($scheme, ['light', 'dark'], true)) {
            $attributes['data-bs-theme'] = $scheme;
        }

        if ($this->isMainContent($view)) {
            $attributes['data-cb-main'] = '1';
        }

        // Only where the view is put into a page that is there already: what combines the stylesheets of a whole page
        // on some hosts would load them twice
        $attributes['data-stylesheets'] = $this->isLoadedLater() ? $this->toJson(\array_values($view->getOptimizedStylesheetUrls())) : '[]';
        $attributes['data-init-calls-once'] = $this->toJson($callsOnce);
        $attributes['data-init-calls-each'] = $this->toJson($callsEach);

        if ($tracking !== '') {
            $attributes['data-cb-tracking'] = $tracking;
        }

        return $attributes;
    }

    /**
     * For a view whose content stands inside another view: its scripts start, without the wrapper's classes and look.
     *
     * @param list<string> $callsOnce
     * @param list<string> $callsEach
     * @return array<string, string> Name => value, not escaped
     */
    public function getAttributesInsideAnotherView(View $view, array $callsOnce, array $callsEach): array
    {
        return [
            'data-view-id' => $view->view,
            'data-stylesheets' => '[]',
            'data-init-calls-once' => $this->toJson($callsOnce),
            'data-init-calls-each' => $this->toJson($callsEach),
        ];
    }

    /**
     * @param array<string, string> $attributes
     * @return string For the element's tag, escaped
     */
    public function toHtml(array $attributes): string
    {
        $pairs = [];

        foreach ($attributes as $name => $value) {
            $pairs[] = $name . '="' . hsc($value) . '"';
        }

        return \implode(' ', $pairs);
    }

    /**
     * The view the request names is where the storefront's skip link leads (configbox/a11y).
     */
    protected function isMainContent(View $view): bool
    {
        return !$this->backOffice->has($view->view) && !$this->isLoadedLater() && $view->view === KRequest::getKeyword('view', '');
    }

    protected function isLoadedLater(): bool
    {
        return KRequest::getKeyword('output_mode') === 'view_only';
    }

    /**
     * The classes the host's page has (Joomla: the menu item's), with a prefix against clashes.
     *
     * @return list<string>
     */
    protected function getClassesOfPage(): array
    {
        $settings = $this->settings->getAppParameters();
        $classes = \method_exists($settings, 'get') ? $settings->get('pageclass_sfx') : '';

        if (!\is_string($classes) || \in_array($classes, ['', '0'], true)) {
            return [];
        }

        return \array_map(static fn (string $class): string => 'page-class-' . $class, \explode(' ', $classes));
    }

    /**
     * @param list<string> $list
     */
    protected function toJson(array $list): string
    {
        return (string) \json_encode($list, JSON_UNESCAPED_SLASHES);
    }
}
