<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Search;

use Magento\CatalogSearch\Model\Indexer\Fulltext;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Model\AbstractModel;
use Magento\Review\Model\ResourceModel\Review;

final class Reviews
{
    public function __construct(private readonly IndexerRegistry $indexers)
    {
    }

    public function afterAggregate(Review $subject, mixed $result, AbstractModel $object): mixed
    {
        $id = (int) $object->getEntityPkValue();
        if ($id > 0 && (int) $object->getEntityId() === (int) $subject->getEntityIdByCode('product')) {
            $indexer = $this->indexers->get(Fulltext::INDEXER_ID);
            if (!$indexer->isScheduled()) {
                $indexer->reindexRow($id);
            }
        }
        return $result;
    }
}
