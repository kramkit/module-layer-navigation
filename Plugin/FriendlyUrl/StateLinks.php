<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\FriendlyUrl;

use KramKit\LayerNavigation\Model\FriendlyUrl\Transport;
use Magento\LayeredNavigation\Block\Navigation\State;

final class StateLinks
{
    public function __construct(private readonly Transport $transport)
    {
    }

    public function afterGetClearUrl(State $subject, string $result): string
    {
        return $this->transport->convert($result, null, true);
    }
}
