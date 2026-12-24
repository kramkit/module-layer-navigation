<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Profile;

use KramKit\LayerNavigation\Model\Config;
use Magento\LayeredNavigation\Block\Navigation\State;

final class ActiveFilters
{
    public function __construct(private readonly Config $config)
    {
    }

    public function aroundToHtml(State $subject, callable $proceed): string
    {
        $route = $subject->getRequest()->getFullActionName();
        if (
            !$this->config->isEnabled()
            || !in_array($route, ['catalog_category_view', 'catalogsearch_result_index'], true)
        ) {
            return $proceed();
        }
        $limit = $this->config->stateLimit();
        if ($limit === 0 || count($subject->getActiveFilters()) <= $limit) {
            return $proceed();
        }

        $template = $subject->getTemplate();
        $subject->setData('kk_state_limit', $limit);
        $subject->setTemplate('KramKit_LayerNavigation::active-filters.phtml');
        try {
            return $proceed();
        } finally {
            $subject->setTemplate($template);
            $subject->unsetData('kk_state_limit');
        }
    }
}
