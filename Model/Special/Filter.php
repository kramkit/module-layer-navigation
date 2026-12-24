<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Special;

use Magento\Catalog\Model\Layer\Filter\AbstractFilter;
use Magento\Framework\App\RequestInterface;

class Filter extends AbstractFilter
{
    public function getName(): string
    {
        $label = $this->getData('profile')['label'] ?? '';
        return $label === '' ? Definitions::title($this->getRequestVar()) : $label;
    }

    public function placement(string $default): string
    {
        $placement = $this->getData('profile')['placement'] ?? 'inherit';
        return $placement === 'inherit' ? $default : $placement;
    }

    public function position(string $panel): ?int
    {
        $profile = $this->getData('profile');
        $key = $panel === 'top' ? 'top_position' : 'side_position';
        return $profile[$key] ?? $profile['position'] ?? null;
    }

    public function expansion(): string
    {
        return $this->getData('profile')['expansion'] ?? 'auto';
    }

    public function helpText(): string
    {
        return $this->getData('show_help') ? ($this->getData('profile')['help_text'] ?? '') : '';
    }

    public function apply(RequestInterface $request): static
    {
        $key = $this->getRequestVar();
        $selected = $this->getData('facets')->selection($key);
        $this->getLayer()->getProductCollection()->addFieldToFilter(
            Facets::FIELD_PREFIX . $key,
            $selected ?? Facets::UNSELECTED
        );
        if ($selected !== null) {
            $this->getLayer()->getState()->addFilter(
                $this->_createItem((string) Definitions::choices($key)[$selected], $selected)
            );
            $this->setItems([]);
        }
        return $this;
    }

    // phpcs:ignore PSR2.Methods.MethodDeclaration.Underscore -- Magento filter extension point.
    protected function _getItemsData(): array
    {
        $this->getLayer()->getProductCollection()->getSize();
        return $this->getData('facets')->items($this->getRequestVar());
    }
}
