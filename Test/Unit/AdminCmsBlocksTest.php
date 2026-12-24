<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit;

use ArrayIterator;
use KramKit\LayerNavigation\Model\Content\AdminCmsBlocks;
use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Model\Block;
use Magento\Cms\Model\ResourceModel\Block\Collection;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManager\ConfigInterface as ObjectManagerConfig;
use Magento\Framework\ObjectManagerInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionException;

final class AdminCmsBlocksTest extends TestCase
{
    private const EDITOR = 'Hyva\\CmsLiveviewEditor\\Controller\\Adminhtml\\Editor\\Index';
    private const PREVIEW_STORES = 'Hyva\\CmsLiveviewEditor\\Model\\HyvaCompatibleOptions';
    private const REPOSITORY = 'Hyva\\CmsMagento\\Api\\BlockRepositoryInterface';
    private const LINK = 'liveview/editor/index?type=cms_block&id=21&store=2&return=default-path';

    public function testScopedBlockOverridesGlobalBlockAndUsesNativeEditorWithoutHyva(): void
    {
        $service = $this->service();
        self::assertSame([[
            'value' => 'hero',
            'label' => 'Block 21 (hero)',
            'edit' => 'cms/block/edit?block_id=21',
            'liveview' => '',
            'ambiguous' => false,
        ]], $service->choices(2, [2]));
        $choice = $service->choices(0, [2, 3])[0];
        self::assertSame('', $choice['edit']);
        self::assertSame('', $choice['liveview']);
        self::assertTrue($choice['ambiguous']);
    }

    #[RunInSeparateProcess]
    public function testLiveviewRequiresBlockFlagScopeAndEditingGrants(): void
    {
        $this->substituteLiveviewServices(AvailableLiveviewEditor::class);

        $otherFirst = $this->service(true, true, [[2, 20], [3, 10]], true, [2, 3]);
        self::assertSame('', $otherFirst->choices(2, [2])[0]['liveview']);
        self::assertStringContainsString('store=3', $otherFirst->choices(3, [3])[0]['liveview']);
        $tied = $this->service(true, true, [[3, 0], [2, 0]], true, [2, 3]);
        self::assertStringContainsString('store=2', $tied->choices(2, [2])[0]['liveview']);
        $aliases = $this->service(true, true, [2], true, [2], 'Hero')->choices(2, [2]);
        self::assertSame(['hero', 'Hero'], array_column($aliases, 'value'));
        self::assertSame($aliases[0]['liveview'], $aliases[1]['liveview']);
        self::assertStringContainsString('id=21', $aliases[0]['liveview']);
        $service = $this->service(true);
        self::assertSame(self::LINK, $service->choices(2, [2])[0]['liveview']);
        self::assertSame('', $service->choices(3, [3])[0]['liveview']);
        self::assertSame('', $this->service(true, false)->choices(2, [2])[0]['liveview']);
        self::assertSame('', $this->service(true, true, [3])->choices(2, [2])[0]['liveview']);
        self::assertSame('', $this->service(true, true, [2], false)->choices(2, [2])[0]['liveview']);
    }

    #[RunInSeparateProcess]
    public function testLiveviewRequiresEnabledScopeAndPreviewSettings(): void
    {
        $this->substituteLiveviewServices(AvailableLiveviewEditor::class);

        self::assertSame(self::LINK, $this->service(true)->choices(0, [2])[0]['liveview']);
        $disabledSettings = [
            ['kramkit_navigation/content/liveview', 0],
            ['kramkit_navigation/content/liveview', 2],
            ['hyva_cms/general/enabled', null],
            ['hyva_cms/general/enabled', 2],
            ['hyva_cms/magento_cms/cms_block_enabled', 2],
        ];
        foreach ($disabledSettings as [$path, $store]) {
            $choice = $this->service(true, disabledConfig: [$path => [$store]])->choices(0, [2])[0];
            self::assertSame('', $choice['liveview']);
            self::assertSame('cms/block/edit?block_id=21', $choice['edit']);
        }
    }

    #[RunInSeparateProcess]
    public function testCurrentEditorRequiresCmsAccessPreviewAndSaveOrPublish(): void
    {
        $this->substituteLiveviewServices(AvailableLiveviewEditor::class);

        $publishOnly = $this->service(true, canSave: false, canPublish: true, deniedResources: ['Magento_Cms::block']);
        $choice = $publishOnly->choices(2, [2])[0];
        self::assertSame(self::LINK, $choice['liveview']);
        self::assertSame('', $choice['edit']);
        foreach (['Hyva_Cms::cms', 'Hyva_Cms::block_view'] as $resource) {
            $choice = $this->service(true, deniedResources: [$resource])->choices(2, [2])[0];
            self::assertSame('', $choice['liveview']);
            self::assertSame('cms/block/edit?block_id=21', $choice['edit']);
        }
    }

    #[RunInSeparateProcess]
    public function testLegacyEditorRequiresMagentoContentAndBlockAccess(): void
    {
        $this->substituteLiveviewServices(LegacyLiveviewEditor::class);

        self::assertSame(self::LINK, $this->service(true, canSave: false)->choices(2, [2])[0]['liveview']);
        $noContent = $this->service(true, deniedResources: ['Magento_Backend::content'])->choices(2, [2])[0];
        self::assertSame('', $noContent['liveview']);
        self::assertSame('cms/block/edit?block_id=21', $noContent['edit']);
        $noBlock = $this->service(true, deniedResources: ['Magento_Cms::block'])->choices(2, [2])[0];
        self::assertSame('', $noBlock['liveview']);
        self::assertSame('', $noBlock['edit']);
    }

    #[RunInSeparateProcess]
    public function testEditorWithoutAclResourceUsesNativeFallback(): void
    {
        $this->substituteLiveviewServices(LiveviewEditorWithoutAcl::class);

        $choice = $this->service(true)->choices(2, [2])[0];
        self::assertSame('', $choice['liveview']);
        self::assertSame('cms/block/edit?block_id=21', $choice['edit']);
    }

    #[RunInSeparateProcess]
    public function testUnavailableOptionalServicesUseNativeFallback(): void
    {
        $this->substituteLiveviewServices(AvailableLiveviewEditor::class);

        $unavailableServices = [
            $this->service(true, hasRepositoryPreference: false),
            $this->service(true, serviceFailure: new ReflectionException('Configured preview service is unavailable.')),
        ];
        foreach ($unavailableServices as $service) {
            $choice = $service->choices(2, [2])[0];
            self::assertSame('', $choice['liveview']);
            self::assertSame('cms/block/edit?block_id=21', $choice['edit']);
        }
    }

    private function substituteLiveviewServices(string $editor): void
    {
        if (class_exists(self::EDITOR) || class_exists(self::PREVIEW_STORES) || interface_exists(self::REPOSITORY)) {
            self::markTestSkipped('This test substitutes the optional Hyvä CMS services.');
        }
        class_alias($editor, self::EDITOR);
        class_alias(AvailableLiveviewPreviewStores::class, self::PREVIEW_STORES);
        class_alias(LiveviewRepositoryFixture::class, self::REPOSITORY);
    }

    private function service(
        bool $hyva = false,
        bool $canSave = true,
        array $previewStores = [2, 3],
        bool $blockEnabled = true,
        array $assignment = [2],
        string $spelling = 'hero',
        bool $canPublish = false,
        array $deniedResources = [],
        array $disabledConfig = [],
        bool $hasRepositoryPreference = true,
        ?ReflectionException $serviceFailure = null
    ): AdminCmsBlocks {
        $collection = $this->createMock(Collection::class);
        $collection->method('getSelect')->willReturn($this->createStub(\Magento\Framework\DB\Select::class));
        $collection->method('addFieldToFilter')->with('is_active', 1)->willReturnSelf();
        $collection->method('addStoreFilter')->willReturnSelf();
        $collection->method('setOrder')->with('title', 'ASC')->willReturnSelf();
        $collection->method('getIterator')->willReturnCallback(fn (): ArrayIterator => new ArrayIterator([
            $this->block(10, [0]), $this->block(21, $assignment, $spelling),
        ]));
        $factory = $this->createStub(CollectionFactory::class);
        $factory->method('create')->willReturn($collection);
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => $route . '?' . http_build_query($params)
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => match ($resource) {
                'Hyva_Cms::block_publish' => $canPublish,
                'Hyva_Cms::block_save' => $canSave,
                default => !in_array($resource, $deniedResources, true),
            }
        );
        $config = $this->createStub(ScopeConfigInterface::class);
        $config->method('isSetFlag')->willReturnCallback(
            static function (string $path, string $scope, ?int $store = null) use ($disabledConfig): bool {
                self::assertSame(ScopeInterface::SCOPE_STORE, $scope);
                return !in_array($store, $disabledConfig[$path] ?? [], true);
            }
        );
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn($hyva);
        $objectConfig = $this->createStub(ObjectManagerConfig::class);
        $objectConfig->method('getPreference')->willReturnMap([
            [self::REPOSITORY, $hasRepositoryPreference ? AvailableLiveviewRepository::class : self::REPOSITORY],
        ]);
        $objects = $this->createStub(ObjectManagerInterface::class);
        if ($serviceFailure === null) {
            $objects->method('get')->willReturnMap([
                [self::PREVIEW_STORES, new AvailableLiveviewPreviewStores($previewStores)],
                [self::REPOSITORY, new AvailableLiveviewRepository($blockEnabled)],
            ]);
        } else {
            $objects->method('get')->willThrowException($serviceFailure);
        }
        $criteria = $this->createStub(SearchCriteriaBuilder::class);
        $criteria->method('addFilter')->willReturnSelf();
        $criteria->method('create')->willReturn(new SearchCriteria());
        return new AdminCmsBlocks(
            $factory,
            $urls,
            $authorization,
            $config,
            $modules,
            $objectConfig,
            $objects,
            $criteria,
            new NullLogger()
        );
    }

    private function block(int $id, array $stores, string $spelling = 'hero'): Block
    {
        $block = (new ReflectionClass(Block::class))->newInstanceWithoutConstructor();
        $block->setData(['block_id' => $id, 'title' => 'Block ' . $id, 'identifier' => $spelling, 'store_id' => $stores,
            'identifier_group' => 1]);
        return $block;
    }
}

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- Local fixtures for optional services.
final class AvailableLiveviewEditor
{
    public const ADMIN_RESOURCE = 'Hyva_Cms::cms';
}

final class LegacyLiveviewEditor
{
    public const ADMIN_RESOURCE = 'Magento_Backend::content';
}

final class LiveviewEditorWithoutAcl
{
}

final class AvailableLiveviewPreviewStores
{
    public function __construct(private readonly array $stores)
    {
    }

    public function getStores(): array
    {
        return array_map(static function ($store): DataObject {
            [$id, $sort] = is_array($store) ? $store : [$store, 0];
            return new DataObject(['id' => $id, 'sort_order' => $sort]);
        }, $this->stores);
    }
}

interface LiveviewRepositoryFixture
{
    public function getList(SearchCriteria $criteria): DataObject;
}

final class AvailableLiveviewRepository implements LiveviewRepositoryFixture
{
    public function __construct(private readonly bool $enabled)
    {
    }

    public function getList(SearchCriteria $criteria): DataObject
    {
        $block = new class (['cms_block_id' => 21, 'liveview_enabled' => $this->enabled]) extends DataObject {
            public function isLiveviewEnabled(): bool
            {
                return $this->getData('liveview_enabled');
            }
        };
        return new DataObject(['items' => [$block]]);
    }
}
