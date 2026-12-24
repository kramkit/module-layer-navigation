<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Plugin\Brand;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Settings;
use KramKit\LayerNavigation\Model\RequestResetInterface;
use Magento\Catalog\Block\Product\AbstractProduct;
use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\Template;

final class ProductLogo implements RequestResetInterface
{
    private ?array $brands = null;

    public function __construct(private readonly Settings $settings, private readonly Catalog $catalog)
    {
    }

    public function afterGetProductDetailsHtml(AbstractProduct $subject, string $html, Product $product): string
    {
        if (
            (!$this->settings->flag('show_listing_logo') && !$this->settings->flag('tooltip_listing')) || !in_array(
                $subject->getRequest()->getFullActionName(),
                ['catalog_category_view', 'catalogsearch_result_index'],
                true
            )
        ) {
            return $html;
        }
        $attribute = $this->catalog->attribute();
        if (!$attribute || !$attribute->getUsedInProductListing()) {
            return $html;
        }
        $id = (int) $product->getData($attribute->getAttributeCode());
        if ($id < 1) {
            return $html;
        }
        $this->brands ??= array_column($this->catalog->items(true, false, placement: 'listing'), null, 'id');
        $brand = $this->brands[$id] ?? null;
        if (!$brand) {
            return $html;
        }
        $showLogo = $this->settings->flag('show_listing_logo') && $brand['small_image'] !== '';
        $tooltip = $this->settings->tooltip('listing', $brand);
        if (!$showLogo && $tooltip === []) {
            return $html;
        }
        return $html . $subject->getLayout()->createBlock(Template::class)
            ->setTemplate('KramKit_LayerNavigation::brand/logo.phtml')
            ->addData([
                'brand' => $brand, 'show_logo' => $showLogo, 'tooltip' => $tooltip,
                'logo_dimensions' => $this->settings->logoDimensions('listing'),
            ])->toHtml();
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento defines the request reset method.
    public function _resetState(): void
    {
        $this->brands = null;
    }
}
