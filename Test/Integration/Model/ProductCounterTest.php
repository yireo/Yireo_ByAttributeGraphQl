<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Integration\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Catalog\Test\Fixture\SelectAttribute as SelectAttributeFixture;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\Cache\StateInterface as CacheState;
use Magento\Framework\App\Cache\Type\Collection as CollectionCache;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\CacheTags;
use Yireo\ByAttributeGraphQl\Model\ProductCounter;

#[AppArea('graphql'), DbIsolation(true)]
class ProductCounterTest extends TestCase
{
    private const CACHE_PREFIX = 'yireo_byattribute_graphql_counts';

    private bool $cacheWasEnabled = false;

    protected function setUp(): void
    {
        $cacheState = Bootstrap::getObjectManager()->get(CacheState::class);
        $this->cacheWasEnabled = $cacheState->isEnabled(CollectionCache::TYPE_IDENTIFIER);
        $cacheState->setEnabled(CollectionCache::TYPE_IDENTIFIER, true);
    }

    protected function tearDown(): void
    {
        Bootstrap::getObjectManager()->get(CacheState::class)
            ->setEnabled(CollectionCache::TYPE_IDENTIFIER, $this->cacheWasEnabled);
    }

    #[
        DataFixture(SelectAttributeFixture::class, ['attribute_code' => 'yireo_bagql_pc_save', 'is_filterable' => 1], 'attr'),
        DataFixture(ProductFixture::class, [
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_pc_save' => '$attr.option_1$'],
        ], 'p1'),
    ]
    public function testCountsAreSavedInCollectionCacheWithModuleTag(): void
    {
        $this->reindexProducts(['p1']);
        $attribute = $this->getAttribute('yireo_bagql_pc_save');
        $store = $this->getStore();

        $counts = $this->createCounter()->getCounts($attribute, $store);
        $this->assertSame([$this->getOptionValue(1) => 1], $counts);
        $this->assertSame($counts, $this->loadCachedCounts($attribute, $store));

        $this->getCache()->clean([CacheTags::COUNTS_TAG]);
        $this->assertNull($this->loadCachedCounts($attribute, $store));
    }

    #[
        DataFixture(SelectAttributeFixture::class, ['attribute_code' => 'yireo_bagql_pc_reuse', 'is_filterable' => 1], 'attr'),
    ]
    public function testCachedCountsAreReusedByNewInstance(): void
    {
        $attribute = $this->getAttribute('yireo_bagql_pc_reuse');
        $store = $this->getStore();

        $this->assertSame([], $this->createCounter()->getCounts($attribute, $store));

        $serializer = Bootstrap::getObjectManager()->get(SerializerInterface::class);
        Bootstrap::getObjectManager()->get(CollectionCache::class)->save(
            (string)$serializer->serialize(['42' => '7']),
            $this->getCacheKey($attribute, $store)
        );

        $this->assertSame(['42' => 7], $this->createCounter()->getCounts($attribute, $store));
    }

    #[
        DataFixture(SelectAttributeFixture::class, ['attribute_code' => 'yireo_bagql_pc_clean', 'is_filterable' => 1], 'attr'),
    ]
    public function testCleaningProductCacheTagClearsCounts(): void
    {
        $attribute = $this->getAttribute('yireo_bagql_pc_clean');
        $store = $this->getStore();

        $this->createCounter()->getCounts($attribute, $store);
        $this->assertSame([], $this->loadCachedCounts($attribute, $store));

        $this->getCache()->clean([Product::CACHE_TAG]);
        $this->assertNull($this->loadCachedCounts($attribute, $store));
    }

    #[
        DataFixture(SelectAttributeFixture::class, ['attribute_code' => 'yireo_bagql_pc_off', 'is_filterable' => 1], 'attr'),
    ]
    public function testCountsAreNotCachedWhenCacheIsDisabled(): void
    {
        Bootstrap::getObjectManager()->get(CacheState::class)->setEnabled(CollectionCache::TYPE_IDENTIFIER, false);
        $attribute = $this->getAttribute('yireo_bagql_pc_off');
        $store = $this->getStore();

        $this->createCounter()->getCounts($attribute, $store);
        $this->assertNull($this->loadCachedCounts($attribute, $store));
    }

    #[
        DataFixture(SelectAttributeFixture::class, ['attribute_code' => 'yireo_bagql_pc_stock', 'is_filterable' => 1], 'attr'),
        DataFixture(ProductFixture::class, [
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_pc_stock' => '$attr.option_1$'],
        ], 'p1'),
        DataFixture(ProductFixture::class, [
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_pc_stock' => '$attr.option_1$'],
        ], 'p2'),
    ]
    public function testProductGoingOutOfStockUpdatesCachedCounts(): void
    {
        $this->reindexProducts(['p1', 'p2']);
        $attribute = $this->getAttribute('yireo_bagql_pc_stock');
        $store = $this->getStore();
        $optionValue = $this->getOptionValue(1);

        $this->assertSame([$optionValue => 2], $this->createCounter()->getCounts($attribute, $store));

        $sku = (string)$this->getFixture('p2')->getSku();
        $stockRegistry = Bootstrap::getObjectManager()->get(StockRegistryInterface::class);
        $stockItem = $stockRegistry->getStockItemBySku($sku);
        $stockItem->setQty(0);
        $stockItem->setIsInStock(false);
        $stockRegistry->updateStockItemBySku($sku, $stockItem);
        $this->reindexProducts(['p2']);

        $this->assertSame([$optionValue => 1], $this->createCounter()->getCounts($attribute, $store));
    }

    private function createCounter(): ProductCounter
    {
        return Bootstrap::getObjectManager()->create(ProductCounter::class);
    }

    private function getAttribute(string $attributeCode): AbstractAttribute
    {
        $eavConfig = Bootstrap::getObjectManager()->get(EavConfig::class);
        $eavConfig->clear();

        return $eavConfig->getAttribute(Product::ENTITY, $attributeCode);
    }

    private function getStore(): StoreInterface
    {
        return Bootstrap::getObjectManager()->get(StoreManagerInterface::class)->getStore('default');
    }

    private function getOptionValue(int $optionNumber): string
    {
        return (string)$this->getFixture('attr')->getData('option_' . $optionNumber);
    }

    private function getCache(): CacheInterface
    {
        return Bootstrap::getObjectManager()->get(CacheInterface::class);
    }

    private function getCacheKey(AbstractAttribute $attribute, StoreInterface $store): string
    {
        return implode('_', [self::CACHE_PREFIX, (int)$attribute->getAttributeId(), (int)$store->getId(), 0]);
    }

    /**
     * @return array<string, int>|null
     */
    private function loadCachedCounts(AbstractAttribute $attribute, StoreInterface $store): ?array
    {
        $data = Bootstrap::getObjectManager()->get(CollectionCache::class)
            ->load($this->getCacheKey($attribute, $store));
        if (!is_string($data) || $data === '') {
            return null;
        }

        return Bootstrap::getObjectManager()->get(SerializerInterface::class)->unserialize($data);
    }

    /**
     * @param string[] $productFixtureNames
     */
    private function reindexProducts(array $productFixtureNames): void
    {
        $productIds = [];
        foreach ($productFixtureNames as $productFixtureName) {
            $productIds[] = (int)$this->getFixture($productFixtureName)->getId();
        }

        $indexerRegistry = Bootstrap::getObjectManager()->get(IndexerRegistry::class);
        foreach (['catalog_product_category', 'catalog_product_attribute', 'cataloginventory_stock'] as $indexerId) {
            $indexerRegistry->get($indexerId)->reindexList($productIds);
        }
    }

    private function getFixture(string $name): mixed
    {
        return DataFixtureStorageManager::getStorage()->get($name);
    }
}
