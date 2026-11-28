<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Unit\Model;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\CatalogInventory\Helper\Stock as StockHelper;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\Cache\StateInterface as CacheState;
use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\CacheTags;
use Yireo\ByAttributeGraphQl\Model\ProductCounter;

class ProductCounterTest extends TestCase
{
    public function testCachedCountsAreUsedWithoutQuery(): void
    {
        $cache = $this->createMock(CollectionCache::class);
        $cache->expects($this->once())->method('load')
            ->with('yireo_byattribute_graphql_counts_10_3_42')
            ->willReturn('{"1":"3","2":0}');
        $cache->expects($this->never())->method('save');

        $productCollectionFactory = $this->createMock(ProductCollectionFactory::class);
        $productCollectionFactory->expects($this->never())->method('create');

        $category = $this->createMock(Category::class);
        $category->method('getId')->willReturn('42');

        $counts = $this->getCounter($cache, $productCollectionFactory)
            ->getCounts($this->getAttribute(), $this->getStore(), $category);
        $this->assertSame(['1' => 3, '2' => 0], $counts);
    }

    public function testCacheKeyWithoutCategory(): void
    {
        $cache = $this->createMock(CollectionCache::class);
        $cache->expects($this->once())->method('load')
            ->with('yireo_byattribute_graphql_counts_10_3_0')
            ->willReturn('{"5":1}');

        $counts = $this->getCounter($cache, $this->createMock(ProductCollectionFactory::class))
            ->getCounts($this->getAttribute(), $this->getStore());
        $this->assertSame(['5' => 1], $counts);
    }

    private function getCounter(
        CollectionCache $cache,
        ProductCollectionFactory $productCollectionFactory
    ): ProductCounter {
        $cacheState = $this->createMock(CacheState::class);
        $cacheState->method('isEnabled')->with(CollectionCache::TYPE_IDENTIFIER)->willReturn(true);

        return new ProductCounter(
            $productCollectionFactory,
            $this->createMock(Visibility::class),
            $this->createMock(StockHelper::class),
            $cache,
            $cacheState,
            new Json(),
            new CacheTags()
        );
    }

    private function getAttribute(): AbstractAttribute
    {
        $attribute = $this->createMock(AbstractAttribute::class);
        $attribute->method('getAttributeId')->willReturn('10');

        return $attribute;
    }

    private function getStore(): StoreInterface
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(3);

        return $store;
    }
}
