<?php declare(strict_types=1);

namespace Yireo\ByAttributeGraphQlTestFixture\Setup;

use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Setup\InstallDataInterface;
use Magento\Framework\Setup\ModuleContextInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Yireo\ByAttributeGraphQlTestFixture\Setup\Patch\Data\CreateTestProducts;

class RecurringData implements InstallDataInterface
{
    private const INDEXERS = [
        'catalog_category_product',
        'catalog_product_category',
        'catalog_product_attribute',
        'cataloginventory_stock',
        'inventory',
    ];

    public function __construct(
        private readonly ProductResource $productResource,
        private readonly IndexerRegistry $indexerRegistry
    ) {
    }

    public function install(ModuleDataSetupInterface $setup, ModuleContextInterface $context): void
    {
        $productIds = array_values(array_filter(array_map(
            fn (string $sku) => (int)$this->productResource->getIdBySku($sku),
            array_keys(CreateTestProducts::PRODUCTS)
        )));
        if ($productIds === []) {
            return;
        }

        foreach (self::INDEXERS as $indexerId) {
            try {
                $indexer = $this->indexerRegistry->get($indexerId);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $indexer->reindexList($productIds);
        }
    }
}
