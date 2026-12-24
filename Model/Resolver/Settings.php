<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Resolver;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Settings as BrandSettings;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class Settings implements ResolverInterface
{
    public function __construct(
        private readonly Catalog $catalog,
        private readonly BrandSettings $settings,
        private readonly ContextStore $scope
    ) {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $store = $this->scope->get($context);
        $attribute = $this->catalog->attribute();
        $enabled = $attribute !== null;
        [$popupWidth, $popupHeight] = $this->settings->logoDimensions('popup');
        return [
            'store_code' => (string) $store->getCode(),
            'enabled' => $enabled,
            'attribute_code' => $attribute?->getAttributeCode(),
            'attribute_label' => $enabled ? (string) $attribute->getStoreLabel((int) $store->getId()) : null,
            'directory_url' => $enabled ? $this->catalog->directoryUrl() : null,
            'show_menu' => $enabled && $this->settings->flag('show_menu'),
            'show_account' => $enabled && $this->settings->flag('show_account'),
            'show_product_logo' => $enabled && $this->settings->flag('show_product_logo'),
            'show_listing_logo' => $enabled && (bool) $attribute->getUsedInProductListing()
                && $this->settings->flag('show_listing_logo'),
            'show_related' => $enabled && (bool) $attribute->getUsedInProductListing()
                && $this->settings->flag('show_related'),
            'menu_label' => $this->settings->linkLabel(),
            'menu_position' => $this->settings->menuPosition(),
            'popup_enabled' => $enabled && $this->settings->popupEnabled(),
            'popup_logos' => $this->settings->flag('popup_logos'),
            'popup_counts' => $this->settings->flag('popup_counts'),
            'popup_alphabet' => $this->settings->flag('popup_alphabet'),
            'popup_empty_letters' => $this->settings->flag('popup_empty_letters'),
            'popup_show_empty' => $this->settings->popupShowsEmpty(),
            'popup_image_width' => $popupWidth,
            'popup_image_height' => $popupHeight,
            'tooltip_directory' => $enabled && $this->settings->flag('tooltip_directory'),
            'tooltip_product' => $enabled && $this->settings->flag('tooltip_product'),
            'tooltip_listing' => $enabled && $this->settings->flag('tooltip_listing'),
            'tooltip_template' => $this->settings->tooltipTemplate(),
            'related_title_template' => $this->settings->relatedTitleTemplate(),
            'more_limit' => $enabled ? $this->settings->moreLimit() : 0,
        ];
    }
}
