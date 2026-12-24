<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Facet;

use KramKit\LayerNavigation\Model\Facet\ListingUrl;
use KramKit\LayerNavigation\Model\Facet\Selection;
use Magento\Catalog\Model\Layer\Filter\Item;

final class ItemUrl
{
    public function __construct(private readonly ListingUrl $url)
    {
    }

    public function aroundGetUrl(Item $subject, callable $proceed): string
    {
        $selection = $subject->getData(Selection::ITEM_SELECTION);
        if (!$selection instanceof Selection) {
            return $proceed();
        }

        return $this->url->get([
            $subject->getFilter()->getRequestVar() => $selection->queryValue((string) $subject->getValue(), false),
        ]);
    }

    public function aroundGetRemoveUrl(Item $subject, callable $proceed): string
    {
        $selection = $subject->getData(Selection::ITEM_SELECTION);
        if (!$selection instanceof Selection) {
            return $proceed();
        }

        return $this->url->get([
            $subject->getFilter()->getRequestVar() => $selection->queryValue((string) $subject->getValue(), true),
        ], true);
    }
}
