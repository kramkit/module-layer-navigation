<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Brand;

use KramKit\LayerNavigation\Model\Brand\Context;
use Magento\Cms\Block\BlockByIdentifier as CmsBlock;
use Magento\Framework\View\Element\Template;

class Header extends Template
{
    public function __construct(Template\Context $context, private readonly Context $brandContext, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function brand(): ?array
    {
        return $this->brandContext->brand();
    }

    public function content(string $identifier): string
    {
        if ($identifier === '') {
            return '';
        }
        if (ctype_digit($identifier)) {
            return $this->getLayout()->createBlock(\Magento\Cms\Block\Block::class)
                ->setBlockId((int) $identifier)->toHtml();
        }
        return $this->getLayout()->createBlock(CmsBlock::class)->setData('identifier', $identifier)->toHtml();
    }
}
