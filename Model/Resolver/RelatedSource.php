<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Resolver;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Settings;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Query\Uid;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;

class RelatedSource
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly Settings $settings,
        private readonly CollectionFactory $products,
        private readonly Uid $uid,
        private readonly UrlInterface $url,
        private readonly Visibility $visibility
    ) {
    }

    public function attributeCode(): ?string
    {
        $attribute = $this->catalog->attribute();
        return $this->settings->flag('show_related') && $attribute?->getUsedInProductListing()
            ? $attribute->getAttributeCode() : null;
    }

    public function limit(): int
    {
        return $this->settings->moreLimit();
    }

    public function visibleProduct(int $id, string $attribute, StoreInterface $store): ?Product
    {
        $product = $this->products->create()
            ->setStoreId((int) $store->getId())
            ->addStoreFilter($store)
            ->addIdFilter($id)
            ->addAttributeToSelect($attribute)
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->setVisibility($this->visibility->getVisibleInCatalogIds())
            ->setPageSize(1)->getFirstItem();
        return $product->getId() ? $product : null;
    }

    /** @param array<int, Product> $parents @return array<int, int> */
    public function parentBrands(array $parents, string $attribute, StoreInterface $store): array
    {
        $brands = [];
        $missing = [];
        foreach ($parents as $id => $product) {
            if (!$product->hasData($attribute) || (int) $product->getStoreId() !== (int) $store->getId()) {
                $missing[] = $id;
                continue;
            }
            $brands[$id] = (int) $product->getData($attribute);
        }
        if ($missing) {
            $collection = $this->products->create()
                ->setStoreId((int) $store->getId())
                ->addStoreFilter($store)
                ->addIdFilter($missing)
                ->addAttributeToSelect($attribute);
            foreach ($collection as $product) {
                $brands[(int) $product->getId()] = (int) $product->getData($attribute);
            }
        }

        return array_filter($brands, static fn (int $brand): bool => $brand > 0);
    }

    /** @return array<int, array{uid: string, sku: string, name: string, url: string}> */
    public function candidates(string $attribute, int $brand, int $limit): array
    {
        try {
            // Keep one extra candidate so each parent can exclude itself without another query.
            $collection = array_slice($this->catalog->relatedCandidates($attribute, $brand, 0), 0, $limit + 1);
            $rows = [];
            foreach ($collection as $product) {
                $id = (int) $product->getId();
                $path = $product->getRequestPath() ?: 'catalog/product/view/id/' . $id;
                $rows[$id] = [
                    'uid' => $this->uid->encode((string) $id),
                    'sku' => (string) $product->getSku(),
                    'name' => (string) $product->getName(),
                    'url' => $this->url->getUrl('', ['_direct' => $path]),
                ];
            }
            return $rows;
        } catch (NoSuchEntityException $exception) {
            return [];
        }
    }
}
