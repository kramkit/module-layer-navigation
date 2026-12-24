<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\FriendlyUrl;

use KramKit\LayerNavigation\Model\FriendlyUrl\Transport;
use Magento\Theme\Block\Html\Pager;

final class PagerLinks
{
    public function __construct(private readonly Transport $transport)
    {
    }

    public function afterGetPagerUrl(Pager $subject, string $result): string
    {
        return $this->transport->convert($result);
    }
}
