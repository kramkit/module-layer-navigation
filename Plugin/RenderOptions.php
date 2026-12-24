<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin;

use KramKit\LayerNavigation\Model\Config;
use KramKit\LayerNavigation\Model\Options;
use KramKit\LayerNavigation\Model\Special\Filter as SpecialFilter;
use Magento\Catalog\Model\Layer\Filter\FilterInterface;
use Magento\CatalogSearch\Model\Layer\Filter\Attribute;
use Magento\LayeredNavigation\Block\Navigation\FilterRenderer;

final class RenderOptions
{
    public function __construct(
        private readonly Config $config,
        private readonly Options $options
    ) {
    }

    public function aroundRender(FilterRenderer $subject, callable $proceed, FilterInterface $filter): string
    {
        if ($filter instanceof SpecialFilter) {
            $subject->setData('kk_special', $filter);
            try {
                $template = $subject->getTemplateFile('KramKit_LayerNavigation::presentation/filter-help.phtml');
                return $subject->fetchView($template) . $proceed($filter);
            } finally {
                $subject->unsetData('kk_special');
            }
        }
        $route = $subject->getRequest()->getFullActionName();
        if (
            !$filter instanceof Attribute || !$this->config->isEnabled()
            || !in_array($route, ['catalog_category_view', 'catalogsearch_result_index'], true)
            || !in_array($filter->getAttributeModel()->getFrontendInput(), ['select', 'multiselect', 'boolean'], true)
        ) {
            return $proceed($filter);
        }

        $data = $this->options->build($filter);
        if (!$data) {
            return $proceed($filter);
        }

        // Magento reuses this block for every facet, including native category and price filters.
        $subject->setData('kk_facet', $data);
        try {
            return $subject->fetchView($subject->getTemplateFile('KramKit_LayerNavigation::filter.phtml'));
        } finally {
            $subject->unsetData('kk_facet');
        }
    }
}
