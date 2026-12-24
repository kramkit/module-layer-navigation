<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Profile;

use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use KramKit\LayerNavigation\Model\Special\Definitions;
use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\CatalogSearch\Model\Indexer\Fulltext\Processor;
use Magento\Eav\Model\Entity\Attribute\Config as AttributeConfig;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;

final class AdminAttributes
{
    public function __construct(
        private readonly CollectionFactory $collectionFactory,
        private readonly ProductAttributeRepositoryInterface $repository,
        private readonly AttributeConfig $config,
        private readonly Processor $fulltext,
        private readonly ManagerInterface $events
    ) {
    }

    public function candidates(): array
    {
        $collection = $this->collectionFactory->create();
        $collection->addFieldToFilter('frontend_input', ['in' => Definition::OPTION_INPUTS]);
        $collection->addFieldToFilter('attribute_code', ['nin' => Definitions::KEYS]);
        $collection->setOrder('attribute_code', 'ASC');
        $attributes = [];
        $locked = $this->config->getEntityAttributesLockedFields(ProductAttributeInterface::ENTITY_TYPE_CODE);
        foreach ($collection as $attribute) {
            $code = $attribute->getAttributeCode();
            $attributes[] = [
                'value' => $code,
                'label' => (string) $attribute->getFrontendLabel() ?: $code,
                'input' => $attribute->getFrontendInput(),
                'position' => (int) $attribute->getPosition(),
                'eligible' => $this->eligibility($attribute),
                'locked' => $locked[$code] ?? [],
            ];
        }
        return $attributes;
    }

    public function options(string $code): array
    {
        $options = [];
        foreach ($this->attribute($code)->getOptions() as $option) {
            $value = (string) $option->getValue();
            if (ctype_digit($value)) {
                $options[] = ['value' => (int) $value, 'label' => (string) $option->getLabel()];
            }
        }
        return $options;
    }

    public function saveEligibility(string $code, array $previous, array $next): array
    {
        $attribute = $this->attribute($code);
        $current = $this->eligibility($attribute);
        if ($current !== $previous) {
            throw new LocalizedException(__('Filter eligibility changed. Reload the page before editing it again.'));
        }
        if ($current === $next) {
            return $current;
        }
        $locked = $this->config->getEntityAttributesLockedFields(ProductAttributeInterface::ENTITY_TYPE_CODE);
        foreach (['category' => 'is_filterable', 'search' => 'is_filterable_in_search'] as $key => $field) {
            if ($current[$key] !== $next[$key] && in_array($field, $locked[$code] ?? [], true)) {
                throw new LocalizedException(__('Magento locks this filter eligibility setting.'));
            }
        }

        $attribute->setIsFilterable($next['category']);
        $attribute->setIsFilterableInSearch($next['search']);
        $this->repository->save($attribute);
        $this->fulltext->markIndexerAsInvalid();
        $this->events->dispatch('clean_cache_by_tags', ['object' => new ListingIdentity()]);
        return $next;
    }

    private function attribute(string $code): ProductAttributeInterface
    {
        $attribute = $this->repository->get($code);
        if (
            in_array($code, Definitions::KEYS, true)
            || !in_array($attribute->getFrontendInput(), Definition::OPTION_INPUTS, true)
        ) {
            throw new LocalizedException(__('This product attribute cannot be managed here.'));
        }
        return $attribute;
    }

    private function eligibility(ProductAttributeInterface $attribute): array
    {
        return [
            'category' => (int) $attribute->getIsFilterable(),
            'search' => (int) $attribute->getIsFilterableInSearch(),
        ];
    }
}
