<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Presentation;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Options;
use KramKit\LayerNavigation\Model\Presentation\Settings;
use KramKit\LayerNavigation\Model\Profile\Definition;
use KramKit\LayerNavigation\Model\Special\Definitions;
use KramKit\LayerNavigation\Model\Special\Facets;
use KramKit\LayerNavigation\Model\Special\Filter as SpecialFilter;
use Magento\Catalog\Model\Layer\Resolver;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\Framework\View\Element\Template;
use Magento\LayeredNavigation\Block\Navigation;
use Magento\LayeredNavigation\Block\Navigation\State;

class Filters extends Template
{
    private ?Navigation $native = null;
    private ?Template $facetRenderer = null;
    private string $placement = 'sidebar';

    public function __construct(
        Template\Context $context,
        private readonly Settings $settings,
        private readonly Resolver $layerResolver,
        private readonly Options $options,
        private readonly Config $config,
        private readonly Facets $special,
        private readonly \KramKit\LayerNavigation\Model\Content\LinkPolicy $links,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines the block lifecycle method.
    protected function _prepareLayout()
    {
        $search = $this->getRequest()->getFullActionName() === 'catalogsearch_result_index';
        $name = $search ? 'catalogsearch.leftnav' : 'catalog.leftnav';
        $native = $this->getLayout()->getBlock($name);
        $this->native = $native instanceof Navigation ? $native : null;
        $this->placement = $this->settings->placement();
        $overrides = [];
        $enabledSpecial = $this->special->enabled();
        foreach ($this->config->profiles() as $code => $profile) {
            $override = $profile['placement'] ?? 'inherit';
            if (
                $override !== 'inherit' && ($profile['visibility'] ?? 'show') !== 'hide'
                && (!in_array($code, Definitions::KEYS, true) || in_array($code, $enabledSpecial, true))
            ) {
                $overrides[] = $override;
            }
        }
        if (
            $this->native === null
            && ($search || $this->layerResolver->get()->getCurrentCategory()->getIsAnchor())
        ) {
            $this->placement = 'top';
            $type = Navigation::class . ($search ? '\\Search' : '\\Category');
            $this->native = $this->getLayout()->createBlock($type, 'kramkit.presentation.native');
            $this->native->setData('kk_no_sidebar', true);
            $state = $this->getLayout()->createBlock(State::class, 'kramkit.presentation.state');
            $this->native->setChild('state', $state);
        } elseif ($this->native !== null && array_diff($overrides, [$this->placement]) !== []) {
            $this->placement = 'both';
        }
        return parent::_prepareLayout();
    }

    public function placement(): string
    {
        return $this->placement;
    }

    public function sticky(): bool
    {
        return $this->settings->flag('presentation/sticky');
    }

    public function accordion(): bool
    {
        return $this->settings->flag('presentation/accordion');
    }

    public function active(): array
    {
        $state = $this->native?->getChildBlock('state');
        return $state instanceof State ? $state->getActiveFilters() : [];
    }

    public function clearUrl(): string
    {
        return $this->native ? (string) $this->native->getClearUrl() : '';
    }

    public function groups(): array
    {
        if ($this->placement === 'sidebar' || $this->native === null) {
            return [];
        }
        $this->native->setData('kk_filter_panel', 'top');
        try {
            $filters = $this->native->canShowBlock() ? $this->native->getFilters() : [];
        } finally {
            $this->native->unsetData('kk_filter_panel');
        }
        $groups = [];
        $active = [];
        foreach ($this->active() as $item) {
            $value = $item->getValue();
            if (is_scalar($value)) {
                $active[$item->getFilter()->getRequestVar()][(string) $value] = $item;
            }
        }
        foreach ($filters as $filter) {
            $code = $filter->getRequestVar();
            $label = (string) $filter->getName();
            if (
                $filter instanceof Attribute
                && in_array(
                    $filter->getAttributeModel()->getFrontendInput(),
                    Definition::OPTION_INPUTS,
                    true
                )
                && ($facet = $this->options->build($filter))
            ) {
                $groups[] = ['label' => $label, 'facet' => $facet, 'code' => $code, 'expansion' => $facet['expansion']];
                continue;
            }
            $options = [];
            foreach ($filter->getItems() as $item) {
                $value = (string) $item->getValue();
                $selection = $active[$code][$value] ?? null;
                $count = (int) $item->getCount();
                $href = $selection ? $selection->getRemoveUrl() : ($count > 0 ? $item->getUrl() : '');
                $options[] = [
                    'value' => $value,
                    'label' => $this->label((string) $item->getLabel()),
                    'count' => max(0, $count),
                    'active' => $selection !== null,
                    'href' => $href,
                    'nofollow' => $this->links->nofollow($code, $href),
                ];
            }
            if ($options !== []) {
                $group = ['label' => $label, 'options' => $options, 'code' => $code];
                if ($filter instanceof SpecialFilter) {
                    $group['helpText'] = $filter->helpText();
                    $group['expansion'] = $filter->expansion();
                }
                $groups[] = $group;
            }
        }
        return $groups;
    }

    public function label(string $label): string
    {
        return html_entity_decode(strip_tags($label), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    public function facetHtml(array $facet): string
    {
        $this->facetRenderer ??= $this->getLayout()->createBlock(Template::class)
            ->setTemplate('KramKit_LayerNavigation::filter.phtml');
        return $this->facetRenderer->setData('kk_facet', $facet)->toHtml();
    }
}
