<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\FriendlyUrl;

use KramKit\LayerNavigation\Model\FriendlyUrl\Transport;
use Magento\Catalog\Model\Layer\Filter\Item;

final class Links
{
    public function __construct(private readonly Transport $transport)
    {
    }

    public function afterGetUrl(Item $subject, string $result): string
    {
        return $this->transport->convert($result, $subject->getFilter()->getRequestVar());
    }

    public function afterGetRemoveUrl(Item $subject, string $result): string
    {
        return $this->transport->convert($result, $subject->getFilter()->getRequestVar());
    }
}
