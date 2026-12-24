<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Api\Data;

use Magento\Framework\Api\SearchResultsInterface;

/** @api */
interface RecordSearchResultsInterface extends SearchResultsInterface
{
    /** @return \KramKit\LayerNavigation\Api\Data\RecordInterface[] */
    public function getItems();

    /**
     * @param \KramKit\LayerNavigation\Api\Data\RecordInterface[] $items
     * @return \KramKit\LayerNavigation\Api\Data\RecordSearchResultsInterface
     */
    public function setItems(array $items);
}
