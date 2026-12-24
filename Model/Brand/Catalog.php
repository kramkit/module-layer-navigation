<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\CatalogSearch\Model\Layer\Category\ItemCollectionProvider;
use Magento\CatalogSearch\Model\ResourceModel\Fulltext\Collection as IndexedCollection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\StateException;
use Magento\Framework\Filter\TranslitUrl;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Swatches\Helper\Data as Swatches;
use Magento\Swatches\Helper\Media;
use Magento\Swatches\Model\Swatch;

final class Catalog
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ProductAttributeRepositoryInterface $attributes,
        private readonly ItemCollectionProvider $indexedCollections,
        private readonly CategoryRepositoryInterface $categories,
        private readonly StoreManagerInterface $stores,
        private readonly Visibility $visibility,
        private readonly TranslitUrl $translit,
        private readonly UrlInterface $url,
        private readonly Swatches $swatches,
        private readonly IndexedCounts $indexedCounts,
        private readonly Repository $repository
    ) {
    }

    public function attribute(): ?Attribute
    {
        $code = $this->settings->attributeCode();
        if (!$this->settings->enabled() || $code === '') {
            return null;
        }
        try {
            $attribute = $this->attributes->get($code);
            return $attribute instanceof Attribute && $attribute->getFrontendInput() === 'select'
                && (int) $attribute->getIsFilterable() > 0 ? $attribute : null;
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    public function directoryUrl(): string
    {
        return $this->url->getUrl('', ['_direct' => $this->settings->directoryPath()]);
    }

    public function routeOption(Attribute $attribute, int $id): ?array
    {
        $label = $this->options($attribute)[$id] ?? '';
        if ($label === '') {
            return null;
        }
        $metadata = $this->metadata($id);
        return $this->item($id, $label, 0, $metadata[$id] ?? [], []);
    }

    public function routeBrand(string $slug): ?array
    {
        $attribute = $this->attribute();
        if (!$attribute || preg_match('/-([1-9][0-9]*)$/D', $slug, $parts) !== 1) {
            return null;
        }
        $brand = $this->routeOption($attribute, (int) $parts[1]);
        return $brand && $brand['slug'] === $slug ? $brand : null;
    }

    public function items(
        bool $complete = true,
        bool $includeEmpty = true,
        bool $popup = false,
        string $placement = 'directory',
        string $sort = 'position',
        ?bool $showEmpty = null
    ): array {
        $attribute = $this->attribute();
        if (!$attribute) {
            return [];
        }
        $options = $this->options($attribute);
        if ($options === []) {
            return [];
        }
        try {
            $counts = $this->optionCounts($attribute->getAttributeCode(), array_keys($options), $complete);
        } catch (StateException | NoSuchEntityException) {
            return [];
        }
        $metadata = $this->metadata();
        $showEmpty ??= $popup ? $this->settings->popupShowsEmpty() : $this->settings->flag('show_empty');
        if ($includeEmpty && $showEmpty) {
            foreach (array_keys(array_diff_key($options, $counts)) as $id) {
                if ($this->allowsEmptyInStore($metadata[$id] ?? [])) {
                    $counts[$id] = 0;
                }
            }
        }
        $options = array_intersect_key($options, $counts);
        if ($options === []) {
            return [];
        }
        $swatches = $this->swatches->getSwatchesByOptionsId(array_keys($options));
        $items = [];
        foreach ($options as $id => $label) {
            $details = $metadata[$id] ?? [];
            if (self::visibleIn($placement, $details)) {
                $items[] = $this->item($id, $label, (int) $counts[$id], $details, $swatches[$id] ?? []);
            }
        }
        $locale = (string) $this->stores->getStore()->getConfig('general/locale/code');
        $byName = $sort === 'name';
        $sort = new \Collator(str_replace('_', '-', $locale));
        $position = $placement === 'slider' ? 'slider_position' : 'position';
        usort($items, static fn (array $a, array $b): int =>
            ($byName ? 0 : (($a[$position] ?? PHP_INT_MAX) <=> ($b[$position] ?? PHP_INT_MAX)))
            ?: (int) $sort->compare($a['label'], $b['label']) ?: ($a['id'] <=> $b['id']));
        return $items;
    }

    public function brand(int $id): ?array
    {
        $attribute = $this->attribute();
        if (!$attribute || $id < 1 || !isset(($options = $this->options($attribute))[$id])) {
            return null;
        }
        try {
            $count = (int) $this->visibleProducts()->addFieldToFilter($attribute->getAttributeCode(), $id)->getSize();
        } catch (NoSuchEntityException) {
            return null;
        }
        $metadata = $this->metadata($id);
        if (!$count && !$this->allowsEmptyInStore($metadata[$id] ?? [])) {
            return null;
        }
        $swatches = $this->swatches->getSwatchesByOptionsId([$id]);
        return $this->item($id, $options[$id], $count, $metadata[$id] ?? [], $swatches[$id] ?? []);
    }

    public function related(string $attribute, int $brand, int $except, int $limit): Collection
    {
        return $this->visibleProducts()
            ->addAttributeToSelect(['name', 'small_image', 'url_key'])
            ->addFieldToFilter($attribute, $brand)
            ->addAttributeToFilter('entity_id', ['neq' => $except])
            ->addUrlRewrite()
            ->addAttributeToSort('name', 'ASC')
            ->addAttributeToSort('entity_id', 'ASC')
            ->setPageSize($limit + 1);
    }

    public function relatedCandidates(string $attribute, int $brand, int $except): array
    {
        $items = array_values($this->related($attribute, $brand, $except, 49)->getItems());
        shuffle($items);
        return $items;
    }

    private function visibleProducts(): IndexedCollection
    {
        $store = $this->stores->getStore();
        $root = clone $this->categories->get((int) $store->getRootCategoryId(), (int) $store->getId());
        if (!$root instanceof Category || !$root->getIsActive()) {
            throw new NoSuchEntityException(__('The current store does not have an active root category.'));
        }
        $root->setIsAnchor(true);
        return $this->indexedCollections->getCollection($root)->setStoreId($store->getId())
            ->addStoreFilter($store)
            ->addWebsiteFilter([(int) $store->getWebsiteId()])
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->setVisibility($this->visibility->getVisibleInCatalogIds());
    }

    private function optionCounts(string $field, array $ids, bool $complete): array
    {
        if ($complete && $this->settings->usesOpenSearch()) {
            try {
                $counts = $this->indexedCounts->collect(
                    $field,
                    $ids,
                    fn (): array => $this->visibleProducts()->setPageSize(1)->getFacetedData($field),
                    $this->settings->bucketLimit()
                );
            } catch (StateException) {
                $counts = null;
            }
            if ($counts !== null) {
                return $counts;
            }
        }
        $buckets = $this->visibleProducts()->setPageSize(1)->getFacetedData($field);
        $counts = array_filter(array_map(static fn (array $row): int => (int) ($row['count'] ?? 0), $buckets));
        return $complete
            ? $counts + $this->missingCounts($field, array_diff($ids, array_keys($counts)))
            : $counts;
    }

    private function missingCounts(string $field, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $count = (int) $this->visibleProducts()
            ->addFieldToFilter($field, array_values($ids))->setPageSize(1)->getSize();
        if ($count < 1) {
            return [];
        }
        if (count($ids) === 1) {
            return [reset($ids) => $count];
        }
        $counts = [];
        foreach ($ids as $id) {
            $count = (int) $this->visibleProducts()->addFieldToFilter($field, $id)->setPageSize(1)->getSize();
            if ($count > 0) {
                $counts[$id] = $count;
            }
        }
        return $counts;
    }

    private function options(Attribute $attribute): array
    {
        $attribute->setStoreId((int) $this->stores->getStore()->getId());
        $options = [];
        foreach ($attribute->getSource()->getAllOptions(false) as $option) {
            $id = (string) $option['value'];
            $label = trim((string) $option['label']);
            if (ctype_digit($id) && (int) $id > 0 && $label !== '') {
                $options[(int) $id] = $label;
            }
        }
        return $options;
    }

    private function allowsEmptyInStore(array $metadata): bool
    {
        return $metadata['allow_empty']
            ?? in_array((int) $this->stores->getStore()->getId(), $metadata['empty_stores'] ?? [], true);
    }

    public static function visibleIn(string $placement, array $details): bool
    {
        return match ($placement) {
            'directory' => $details['show_directory'] ?? true,
            'slider' => $details['show_slider'] ?? true,
            default => true,
        };
    }

    private function metadata(?int $id = null): array
    {
        $legacy = $this->settings->metadata();
        foreach ($this->repository->get((int) $this->stores->getStore()->getId(), $id) as $optionId => $details) {
            $legacy[$optionId] = array_replace($legacy[$optionId] ?? [], $details);
        }
        return $legacy;
    }

    private function item(int $id, string $label, int $count, array $metadata, array $swatch): array
    {
        $slug = $metadata['alias'] ?? '';
        $slug = $slug !== '' ? $slug : trim((string) $this->translit->filter($label), '-');
        $slug = $slug !== '' ? $slug : 'brand';
        $label = ($metadata['title'] ?? '') ?: $label;
        $media = rtrim($this->stores->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA), '/');
        $path = $metadata['image'] ?? '';
        $small = $metadata['small_image'] ?? '';
        $swatchPath = ltrim((string) ($swatch['value'] ?? ''), '/');
        if (
            $path === '' && (int) ($swatch['type'] ?? -1) === Swatch::SWATCH_TYPE_VISUAL_IMAGE
            && Metadata::isImagePath($swatchPath)
        ) {
            $path = Media::SWATCH_MEDIA_PATH . '/' . $swatchPath;
        }
        return [
            'id' => $id,
            'label' => $label,
            'count' => $count,
            'slug' => $slug . '-' . $id,
            'url' => $this->url->getUrl('', ['_direct' => $this->settings->landingPath($slug . '-' . $id)]),
            'image' => $path !== '' ? $media . '/' . $path : '',
            'small_image' => $small !== '' ? $media . '/' . $small : ($path !== '' ? $media . '/' . $path : ''),
            'alt' => $metadata['alt'] ?? '',
            'description' => $metadata['description'] ?? '',
            'short_description' => $metadata['short_description'] ?? $metadata['description'] ?? '',
            'small_alt' => $metadata['small_alt'] ?? $metadata['alt'] ?? '',
            'meta_title' => ($metadata['meta_title'] ?? '') ?: $label,
            'meta_description' => ($metadata['meta_description'] ?? '') ?: ($metadata['description'] ?? ''),
            'meta_keywords' => $metadata['meta_keywords'] ?? '',
            'cms_block_bottom' => $metadata['cms_block_bottom'] ?? '',
            'show_directory' => $metadata['show_directory'] ?? true,
            'show_slider' => $metadata['show_slider'] ?? true,
            'slider_position' => array_key_exists('slider_position', $metadata)
                ? $metadata['slider_position'] : ($metadata['position'] ?? null),
            'cms_block' => $metadata['cms_block'] ?? '',
            'product_positions' => $metadata['product_positions'] ?? [],
            'position' => $metadata['position'] ?? null,
        ];
    }
}
