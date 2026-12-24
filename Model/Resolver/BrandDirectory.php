<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Resolver;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Display;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use WeakMap;

class BrandDirectory implements ResolverInterface
{
    /** @var WeakMap<object, array> Rows shared by matching aliases of one GraphQL context. */
    private WeakMap $directory;

    public function __construct(private readonly Catalog $catalog, private readonly ContextStore $scope)
    {
        $this->directory = new WeakMap();
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $this->scope->get($context);
        $args ??= [];
        $fieldName = $field->getName();
        $slider = in_array($fieldName, ['kramkitBrandSlider', 'kramkitBrandSliderDisplay'], true);
        $display = Display::options(($args['display'] ?? []) + ['sort' => $args['sort'] ?? 'position'], $slider);
        if ($slider) {
            $limit = $args['limit'] ?? 12;
            if ($limit < 1 || $limit > Pagination::MAX_SLIDER_SIZE) {
                throw new GraphQlInputException(__('Use a slider limit from 1 to %1.', Pagination::MAX_SLIDER_SIZE));
            }
            $items = array_slice(
                $this->items($context, 'slider', $display['sort'], $args['showEmpty'] ?? null),
                0,
                $limit
            );
            return $fieldName === 'kramkitBrandSlider' ? $items : ['items' => $items, 'display' => $display];
        }

        Pagination::validate($args);
        $popup = $args['popup'] ?? false;
        $items = $this->items($context, $popup ? 'popup' : 'directory', $display['sort'], $args['showEmpty'] ?? null);
        return Pagination::page($items, $args) + ['display' => $display];
    }

    private function items(object $context, string $placement, string $sort, ?bool $showEmpty): array
    {
        $key = $placement . ':' . $sort . ':' . var_export($showEmpty, true);
        $cached = $this->directory[$context] ?? [];
        if (!isset($cached[$key])) {
            $cached[$key] = array_map(static function (array $item): array {
                $item['id'] = (string) $item['id'];
                $item['letter'] = Pagination::letter($item['label']);
                $item['image'] = $item['image'] ?: null;
                $item['small_image'] = $item['small_image'] ?: null;
                $item['position'] = isset($item['position']) ? min($item['position'], 2147483647) : null;
                $item['slider_position'] = isset($item['slider_position'])
                    ? min($item['slider_position'], 2147483647) : null;
                return $item;
            }, $this->catalog->items(
                popup: $placement === 'popup',
                placement: $placement === 'slider' ? 'slider' : 'directory',
                sort: $sort,
                showEmpty: $showEmpty
            ));
            $this->directory[$context] = $cached;
        }
        return $cached[$key];
    }
}
