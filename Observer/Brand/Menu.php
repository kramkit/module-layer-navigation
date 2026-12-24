<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Observer\Brand;

use KramKit\LayerNavigation\Model\Brand\Catalog;
use KramKit\LayerNavigation\Model\Brand\Settings;
use Magento\Framework\Data\Tree\Node;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

final class Menu implements ObserverInterface
{
    private const ID = 'kramkit-brand-directory';

    public function __construct(private readonly Settings $settings, private readonly Catalog $catalog)
    {
    }

    public function execute(Observer $observer): void
    {
        $menu = $observer->getEvent()->getMenu();
        if ($menu instanceof Node) {
            $this->addLink($menu);
        }
    }

    public function afterGetMenuTree(object $subject, Node $menu): Node
    {
        $this->addLink($menu);
        return $menu;
    }

    private function addLink(Node $menu): void
    {
        if (!$this->settings->flag('show_menu') || !$this->catalog->attribute()) {
            return;
        }
        foreach ($menu->getChildren() as $child) {
            if ($child->getId() === self::ID) {
                return;
            }
        }
        $node = new Node([
            'id' => self::ID,
            'class' => 'kk-brand-menu-item',
            'name' => $this->settings->linkLabel(),
            'url' => $this->catalog->directoryUrl(),
            'is_active' => false,
            'is_category' => false,
            'has_active' => false,
            'is_parent_active' => true,
        ], 'id', $menu->getTree(), $menu);
        $children = $menu->getChildren();
        $existing = $this->settings->menuPosition() === 'first' ? $children->getNodes() : [];
        foreach ($existing as $child) {
            $children->delete($child);
        }
        $menu->addChild($node);
        foreach ($existing as $child) {
            $menu->addChild($child);
        }
    }
}
