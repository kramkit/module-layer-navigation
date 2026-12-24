<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Facet;

use KramKit\LayerNavigation\Model\FriendlyUrl\Transport;
use Magento\Framework\UrlInterface;
use Magento\Theme\Block\Html\Pager;

final class ListingUrl
{
    public function __construct(
        private readonly UrlInterface $url,
        private readonly Pager $pager,
        private readonly ?Transport $transport = null
    ) {
    }

    /** Keep the current friendly path for category and numeric refinements. */
    public function refinement(array $query, bool $escape = false): string
    {
        $native = $this->get($query, $escape);
        return $this->transport?->convert($native) ?? $native;
    }

    public function get(array $query, bool $escape = false): string
    {
        $query[$this->pager->getPageVarName()] = null;
        return $this->url->getUrl('*/*/*', [
            '_current' => true,
            '_use_rewrite' => true,
            '_query' => $query,
            '_escape' => $escape,
        ]);
    }
}
