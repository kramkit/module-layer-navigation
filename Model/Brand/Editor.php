<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Brand;

use InvalidArgumentException;
use KramKit\LayerNavigation\Model\Cache\ListingIdentity;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Api\StoreRepositoryInterface;

final class Editor
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Options $options,
        private readonly Repository $repository,
        private readonly StoreRepositoryInterface $stores,
        private readonly ManagerInterface $events
    ) {
    }

    public function labels(int $storeId): array
    {
        if ($storeId < 1) {
            throw new LocalizedException(__('Select a store view.'));
        }
        $this->stores->getById($storeId);
        $attribute = $this->options->attribute($this->settings->attributeCode($storeId));
        if (!$attribute) {
            throw new LocalizedException(__('Choose a filterable brand attribute in the store configuration.'));
        }
        return $this->options->labels($attribute, $storeId);
    }

    public function details(int $storeId): array
    {
        $legacy = $this->settings->metadata($storeId);
        foreach ($this->repository->get($storeId) as $id => $details) {
            $legacy[$id] = array_replace($legacy[$id] ?? [], $details);
        }
        return $legacy;
    }

    public function save(int $storeId, int $optionId, array $fields): void
    {
        $this->validateOptions($storeId, [$optionId]);
        try {
            $details = self::parse($optionId, $fields);
        } catch (InvalidArgumentException $exception) {
            throw new LocalizedException(__($exception->getMessage()));
        }
        $slider = $details['show_slider'];
        unset($details['show_slider']);
        $this->repository->save($storeId, $optionId, $details, $slider);
        $this->invalidate($storeId);
    }

    public function setSlider(int $storeId, array $optionIds, bool $enabled): void
    {
        if (!$optionIds || count($optionIds) > 100) {
            throw new LocalizedException(__('Select 1 to 100 brands from this store view.'));
        }
        $ids = array_unique(array_map(
            static fn ($id): int => is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : 0,
            $optionIds
        ));
        $this->validateOptions($storeId, $ids);
        $this->repository->setSlider($storeId, $ids, $enabled);
        $this->invalidate($storeId);
    }

    public static function parse(int $optionId, array $fields): array
    {
        $details = [];
        foreach (Metadata::TEXT as $field => $max) {
            $value = self::field($fields, $field);
            if (mb_strlen($value) > $max) {
                throw new InvalidArgumentException('A brand field exceeds its maximum length.');
            }
            $details[$field] = $value;
        }
        foreach (Metadata::POSITIONS as $field) {
            $value = self::field($fields, $field);
            if ($value !== '' && (!ctype_digit($value) || (int) $value > 2147483647)) {
                throw new InvalidArgumentException('Enter a non-negative whole number for each brand position.');
            }
            $details[$field] = $value === '' ? null : (int) $value;
        }
        foreach (Metadata::FLAGS as $field) {
            $value = self::field($fields, $field);
            if (!in_array($value, ['0', '1'], true)) {
                throw new InvalidArgumentException('Select Yes or No for each brand visibility setting.');
            }
            $details[$field] = $value === '1';
        }
        $positions = self::field($fields, 'product_positions');
        $positions = $positions === '' ? [] : preg_split('/[\s,]+/', $positions);
        $details['product_positions'] = array_map(static function (string $id): int {
            if (!ctype_digit($id)) {
                throw new InvalidArgumentException('Enter product IDs separated by commas.');
            }
            return (int) $id;
        }, $positions);
        return Metadata::decode(json_encode([$optionId => $details], JSON_THROW_ON_ERROR))[$optionId];
    }

    private function invalidate(int $storeId): void
    {
        $this->events->dispatch('clean_cache_by_tags', ['object' => new ListingIdentity(store: $storeId)]);
    }

    private function validateOptions(int $storeId, array $ids): void
    {
        if (array_diff_key(array_fill_keys($ids, true), $this->labels($storeId))) {
            throw new LocalizedException(__('Choose brands assigned to this store view’s brand attribute.'));
        }
    }

    private static function field(array $fields, string $field): string
    {
        $value = $fields[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid brand field.');
        }
        return trim($value);
    }
}
