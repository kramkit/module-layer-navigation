<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Test\Unit\Resolver;

use KramKit\LayerNavigation\Model\Resolver\ContextStore;
use KramKit\LayerNavigation\Model\Resolver\MoreFromBrand;
use KramKit\LayerNavigation\Model\Resolver\Pagination;
use KramKit\LayerNavigation\Model\Resolver\RelatedSource;
use Magento\Catalog\Model\Product;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\Resolver\BatchRequestItemInterface;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

final class BrandGraphQlTest extends TestCase
{
    public function testSearchLetterGroupingAndStablePages(): void
    {
        $items = array_map(static fn (string $label): array => [
            'label' => $label,
            'letter' => Pagination::letter($label),
        ], ['Amber', 'Élan', 'Blue', 'Acme', '23 Zero']);
        $page = Pagination::page($items, ['pageSize' => 1, 'currentPage' => 2, 'letter' => 'a']);
        self::assertSame([['label' => 'Acme', 'letter' => 'A']], $page['items']);
        self::assertSame(['A', 'É', 'B', '#'], $page['available_letters']);
        self::assertSame(['current_page' => 2, 'page_size' => 1, 'total_pages' => 2], $page['page_info']);
        $search = Pagination::page($items, ['search' => 'BLUE']);
        self::assertSame(['B'], $search['available_letters']);
        self::assertSame(1, $search['total_count']);
        self::assertSame([], Pagination::page($items, ['currentPage' => 20])['items']);
    }

    public function testOversizedPageRejectedBeforeLoadingRows(): void
    {
        $this->expectException(GraphQlInputException::class);
        Pagination::validate(['pageSize' => Pagination::MAX_PAGE_SIZE + 1]);
    }

    public function testResolverRejectsMismatchedStoreInsteadOfUsingDefaultCatalog(): void
    {
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($this->store(2));
        $scope = new ContextStore($stores);
        $scope->assertCurrent($this->store(2));

        $this->expectException(GraphQlInputException::class);
        $scope->assertCurrent($this->store(1));
    }

    public function testRelatedLoadsOneCandidateSetPerBrandAndExcludesEachParent(): void
    {
        $source = $this->createMock(RelatedSource::class);
        $store = $this->store(2);
        $scope = $this->createStub(ContextStore::class);
        $scope->method('get')->willReturn($store);
        $source->method('attributeCode')->willReturn('kk_tone');
        $source->method('limit')->willReturn(2);
        $source->expects($this->exactly(2))->method('parentBrands')
            ->willReturnCallback(static function (
                array $parents,
                string $attribute,
                StoreInterface $actual
            ) use ($store): array {
                self::assertSame('kk_tone', $attribute);
                self::assertSame($store, $actual);
                return array_fill_keys(array_keys($parents), 4);
            });
        $source->expects($this->once())->method('candidates')->with('kk_tone', 4, 2)->willReturn([
            10 => ['sku' => 'a'], 11 => ['sku' => 'b'], 12 => ['sku' => 'c'],
        ]);
        $context = $this->createStub(ContextInterface::class);
        $field = new Field('kramkit_more_from_brand', 'KramKitBrandProduct', false, true);
        $resolver = new MoreFromBrand($source, $scope);
        $first = $this->request(10, 1);
        $second = $this->request(11, 12);
        $batch = $resolver->resolve($context, $field, [$first, $second]);
        self::assertSame([['sku' => 'b']], $batch->findResponseFor($first));
        self::assertSame([['sku' => 'a'], ['sku' => 'c']], $batch->findResponseFor($second));
        $third = $this->request(12, 1);
        $batch = $resolver->resolve($context, $field, [$third]);
        self::assertSame([['sku' => 'a']], $batch->findResponseFor($third));
    }

    public function testRelatedBatchRejectsTooManyDistinctBrandsBeforeIndexedLookups(): void
    {
        $source = $this->createMock(RelatedSource::class);
        $scope = $this->createStub(ContextStore::class);
        $scope->method('get')->willReturn($this->store(2));
        $source->method('attributeCode')->willReturn('kk_tone');
        $source->method('limit')->willReturn(2);
        $source->method('parentBrands')->willReturn(array_combine(range(1, 13), range(20, 32)));
        $source->expects($this->never())->method('candidates');
        $context = $this->createStub(ContextInterface::class);
        $field = new Field('kramkit_more_from_brand', 'KramKitBrandProduct', false, true);
        $requests = array_map(fn (int $id): BatchRequestItemInterface => $this->request($id, 1), range(1, 13));

        $this->expectException(GraphQlInputException::class);
        (new MoreFromBrand($source, $scope))->resolve($context, $field, $requests);
    }

    private function store(int $id): StoreInterface
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn($id);
        return $store;
    }

    private function request(int $id, int $limit): BatchRequestItemInterface
    {
        $product = $this->createStub(Product::class);
        $product->method('getId')->willReturn($id);
        $request = $this->createStub(BatchRequestItemInterface::class);
        $request->method('getValue')->willReturn(['model' => $product]);
        $request->method('getArgs')->willReturn(['limit' => $limit]);
        return $request;
    }
}
