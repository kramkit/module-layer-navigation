<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Block\Brand;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Settings;
use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use Magento\Catalog\Block\Product\ImageBuilder;
use Magento\Catalog\Model\Product as CatalogProduct;
use Magento\Framework\DataObject\IdentityInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;

class Product extends Template implements IdentityInterface
{
    private ?array $brandData = null;
    private array $relatedProducts = [];
    private bool $loadedRelated = false;

    public function __construct(
        Template\Context $context,
        private readonly Registry $registry,
        private readonly Settings $settings,
        private readonly Catalog $catalog,
        private readonly ImageBuilder $images,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function brand(): ?array
    {
        $product = $this->registry->registry('current_product');
        if (
            !$product instanceof CatalogProduct || (!$this->settings->flag('show_product_logo')
            && !$this->settings->flag('show_related') && !$this->settings->flag('tooltip_product')
            && !$this->settings->flag('show_product_title') && !$this->settings->flag('show_product_description'))
        ) {
            return null;
        }
        return $this->brandData ??= $this->catalog->brand((int) $product->getData($this->settings->attributeCode()));
    }

    public function logoEnabled(): bool
    {
        return $this->settings->flag('show_product_logo');
    }

    public function titleEnabled(bool $showsLogo): bool
    {
        return $this->settings->showsProductTitle($showsLogo);
    }

    public function descriptionEnabled(): bool
    {
        return $this->settings->flag('show_product_description');
    }

    public function logoDimensions(): array
    {
        return $this->settings->logoDimensions('product');
    }

    public function tooltip(array $brand): array
    {
        return $this->settings->tooltip('product', $brand);
    }

    public function relatedTitle(array $brand): string
    {
        return $this->settings->relatedTitle($brand);
    }

    public function related(): array
    {
        if (!$this->loadedRelated) {
            $this->loadedRelated = true;
            $product = $this->registry->registry('current_product');
            $brand = $this->brand();
            if (
                $product instanceof CatalogProduct && $brand && $this->settings->flag('show_related')
                && $this->catalog->attribute()?->getUsedInProductListing()
            ) {
                $limit = $this->settings->moreLimit();
                $items = $this->catalog->relatedCandidates(
                    $this->settings->attributeCode(),
                    $brand['id'],
                    (int) $product->getId()
                );
                $this->relatedProducts = array_slice($items, 0, $limit);
            }
        }
        return $this->relatedProducts;
    }

    public function image(CatalogProduct $product): string
    {
        return $this->images->create($product, 'category_page_grid')->getImageUrl();
    }

    public function getIdentities(): array
    {
        $store = $this->_storeManager->getStore();
        $tags = ListingIdentity::tags((int) $store->getWebsiteId(), (int) $store->getId());
        foreach ($this->related() as $product) {
            $tags = array_merge($tags, $product->getIdentities());
        }
        return array_values(array_unique($tags));
    }
}
