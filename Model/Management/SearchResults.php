<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Management;

use KramKit\LayerNavigation\Api\Data\RecordSearchResultsInterface;
use Magento\Framework\Api\SearchResults as MagentoSearchResults;

class SearchResults extends MagentoSearchResults implements RecordSearchResultsInterface
{
}
