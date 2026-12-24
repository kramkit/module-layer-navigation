<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\Content;

use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Model\Block;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManager\ConfigInterface as ObjectManagerConfig;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\ScopeInterface;
use Psr\Log\LoggerInterface;
use ReflectionException;

final class AdminCmsBlocks
{
    private const EDITOR = 'Hyva\\CmsLiveviewEditor\\Controller\\Adminhtml\\Editor\\Index';
    private const PREVIEW_STORES = 'Hyva\\CmsLiveviewEditor\\Model\\HyvaCompatibleOptions';
    private const BLOCK_REPOSITORY = 'Hyva\\CmsMagento\\Api\\BlockRepositoryInterface';
    private const EDITOR_ENABLED = 'hyva_cms/general/enabled';
    private const BLOCKS_ENABLED = 'hyva_cms/magento_cms/cms_block_enabled';

    public function __construct(
        private readonly CollectionFactory $blocks,
        private readonly UrlInterface $urls,
        private readonly AuthorizationInterface $authorization,
        private readonly ScopeConfigInterface $config,
        private readonly Manager $modules,
        private readonly ObjectManagerConfig $objectConfig,
        private readonly ObjectManagerInterface $objects,
        private readonly SearchCriteriaBuilder $criteria,
        private readonly LoggerInterface $logger
    ) {
    }

    /** @param list<int> $views */
    public function choices(int $store, array $views): array
    {
        if ($views === []) {
            return [];
        }
        $collection = $this->blocks->create()->addFieldToFilter('is_active', 1)
            ->addStoreFilter($views)->setOrder('title', 'ASC');
        // Use the database collation just like Magento's storefront identifier lookup.
        // Preserve every stored spelling so reopening an existing rule never changes its value.
        $collection->getSelect()->columns([
            'identifier_group' => new \Zend_Db_Expr('DENSE_RANK() OVER (ORDER BY main_table.identifier)'),
        ]);
        $buckets = [];
        $aliases = [];
        foreach ($collection as $block) {
            $group = $block->getData('identifier_group');
            $buckets[$group][] = $block;
            $aliases[$block->getIdentifier()] = $group;
        }
        $groups = [];
        foreach ($aliases as $identifier => $group) {
            $groups[$identifier] = $buckets[$group];
        }

        $nativeEdit = $this->authorization->isAllowed('Magento_Cms::block');
        $resolved = [];
        $ids = [];
        foreach ($groups as $identifier => $blocks) {
            $resolved[$identifier] = $this->resolve($blocks, $views);
            if (count($resolved[$identifier]) === 1) {
                $ids[] = (int) reset($resolved[$identifier])->getId();
            }
        }
        [$liveviewBlocks, $previewStores] = $this->liveviewAvailability($store, $ids, $nativeEdit);
        $choices = [];
        foreach ($groups as $identifier => $blocks) {
            $effective = $resolved[$identifier];
            $block = count($effective) === 1 ? reset($effective) : null;
            $id = (int) $block?->getId();
            $previewStore = null;
            if (isset($liveviewBlocks[$id])) {
                $assigned = self::assignedStores($block);
                foreach ($previewStores as $previewId) {
                    if (in_array(0, $assigned, true) || in_array($previewId, $assigned, true)) {
                        $previewStore = $previewId;
                        break;
                    }
                }
            }
            // The native block editor opens on the first assigned compatible preview store.
            $direct = $previewStore !== null && in_array($previewStore, $views, true)
                && $this->enabledForStore($previewStore);
            $choices[] = [
                'value' => (string) $identifier,
                'label' => ($block ?? $blocks[0])->getTitle() . ' (' . $identifier . ')',
                'edit' => $nativeEdit && $id ? $this->urls->getUrl('cms/block/edit', ['block_id' => $id]) : '',
                'liveview' => $direct ? $this->urls->getUrl('liveview/editor/index', [
                    'type' => 'cms_block', 'id' => $id, 'store' => $previewStore, 'return' => 'default-path',
                ]) : '',
                'ambiguous' => count($effective) > 1,
            ];
        }
        return $choices;
    }

    /**
     * @param list<Block> $blocks
     * @param list<int> $views
     * @return array<int, Block>
     */
    private function resolve(array $blocks, array $views): array
    {
        $assigned = [];
        foreach ($blocks as $block) {
            foreach (self::assignedStores($block) as $store) {
                $assigned[$store][(int) $block->getId()] = $block;
            }
        }
        $effective = [];
        foreach ($views as $store) {
            // Magento loads active store-specific CMS blocks before blocks assigned to all stores.
            $effective += $assigned[$store] ?? $assigned[0] ?? [];
        }
        return $effective;
    }

    private static function assignedStores(Block $block): array
    {
        return array_map('intval', (array) $block->getData('store_id'));
    }

    private function liveviewAvailability(int $store, array $ids, bool $nativeEdit): array
    {
        if (
            $ids === []
            || !$this->modules->isEnabled('Hyva_CmsLiveviewEditor')
            || !$this->modules->isEnabled('Hyva_CmsMagento')
            || !$this->config->isSetFlag(Rules::PATH . 'liveview', ScopeInterface::SCOPE_STORE, $store)
            || !$this->config->isSetFlag(self::EDITOR_ENABLED, ScopeInterface::SCOPE_STORE)
            || !method_exists(self::PREVIEW_STORES, 'getStores')
            || !interface_exists(self::BLOCK_REPOSITORY)
            || !$this->canEditInLiveview($nativeEdit)
        ) {
            return [[], []];
        }

        try {
            if ($this->objectConfig->getPreference(self::BLOCK_REPOSITORY) === self::BLOCK_REPOSITORY) {
                return [[], []];
            }
            $previewStores = $this->objects->get(self::PREVIEW_STORES)->getStores();
            if ($previewStores === []) {
                return [[], []];
            }
            $criteria = $this->criteria->addFilter('cms_block_id', $ids, 'in')->create();
            $blocks = $this->objects->get(self::BLOCK_REPOSITORY)->getList($criteria)->getItems();
        } catch (LocalizedException | ReflectionException $exception) {
            $this->logger->warning('Could not load Hyvä CMS Liveview block availability.', ['exception' => $exception]);
            return [[], []];
        }
        $enabled = [];
        foreach ($blocks as $block) {
            if ($block->isLiveviewEnabled()) {
                $enabled[$block->getCmsBlockId()] = true;
            }
        }
        // The editor sorts by sort_order and then store_id before opening its first assigned view.
        usort($previewStores, static fn ($a, $b): int =>
            [(int) $a->getData('sort_order'), (int) $a->getId()]
            <=> [(int) $b->getData('sort_order'), (int) $b->getId()]);
        return [$enabled, array_map(static fn ($view): int => (int) $view->getId(), $previewStores)];
    }

    private function canEditInLiveview(bool $nativeEdit): bool
    {
        $resourceConstant = self::EDITOR . '::ADMIN_RESOURCE';
        if (!defined($resourceConstant)) {
            return false;
        }
        $resource = constant($resourceConstant);
        if ($resource === 'Magento_Backend::content') {
            return $nativeEdit && $this->authorization->isAllowed($resource);
        }
        return $resource === 'Hyva_Cms::cms'
            && $this->authorization->isAllowed($resource)
            && $this->authorization->isAllowed('Hyva_Cms::block_view')
            && ($this->authorization->isAllowed('Hyva_Cms::block_save')
                || $this->authorization->isAllowed('Hyva_Cms::block_publish'));
    }

    private function enabledForStore(int $store): bool
    {
        foreach ([Rules::PATH . 'liveview', self::EDITOR_ENABLED, self::BLOCKS_ENABLED] as $path) {
            if (!$this->config->isSetFlag($path, ScopeInterface::SCOPE_STORE, $store)) {
                return false;
            }
        }
        return true;
    }
}
