<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Range;

use KramKit\LayerNavigation\Model\Range\ViewData;
use Magento\Catalog\Model\Layer\Filter\FilterInterface;
use Magento\CatalogSearch\Model\Layer\Filter\Decimal;
use Magento\CatalogSearch\Model\Layer\Filter\Price;
use Magento\LayeredNavigation\Block\Navigation\FilterRenderer;

final class Render
{
    public function __construct(private readonly ViewData $data)
    {
    }

    public function aroundRender(FilterRenderer $block, callable $proceed, FilterInterface $filter): string
    {
        if (!$filter instanceof Price && !$filter instanceof Decimal) {
            return $proceed($filter);
        }
        $request = $block->getRequest();
        if (!in_array($request->getFullActionName(), ['catalog_category_view', 'catalogsearch_result_index'], true)) {
            return $proceed($filter);
        }
        $data = $this->data->build($filter, $request);
        if ($data === null) {
            return $proceed($filter);
        }

        $block->setData('kk_range', $data);
        try {
            $html = $block->fetchView($block->getTemplateFile('KramKit_LayerNavigation::range.phtml'));
        } finally {
            $block->unsetData('kk_range');
        }

        return $html;
    }
}
