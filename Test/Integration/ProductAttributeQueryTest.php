<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Integration;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Action as ProductAction;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Attribute as AttributeResource;
use Magento\Catalog\Model\ResourceModel\Product\Website as ProductWebsiteResource;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\MultiselectAttribute as MultiselectAttributeFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Catalog\Test\Fixture\SelectAttribute as SelectAttributeFixture;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\GraphQl\Schema\Type\TypeRegistry;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\Webapi\Request as WebapiRequest;
use Magento\GraphQl\Service\GraphQlRequest;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

#[AppArea('graphql'), DbIsolation(true)]
class ProductAttributeQueryTest extends TestCase
{
    private const ATTRIBUTE_NOT_FOUND = 'No such attribute could be found';

    private const CATEGORY_NOT_FOUND = 'No such category could be found';

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_count',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_count' => '$attr.option_1$'],
        ], 'p1'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_count' => '$attr.option_1$'],
        ], 'p2'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_count' => '$attr.option_2$'],
        ], 'p3'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'status' => Status::STATUS_DISABLED,
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_count' => '$attr.option_1$'],
        ], 'p4'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'visibility' => Visibility::VISIBILITY_NOT_VISIBLE,
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_count' => '$attr.option_1$'],
        ], 'p5'),
    ]
    public function testProductCountsOnlyIncludeEnabledAndVisibleProducts(): void
    {
        $this->reindexProducts(['p1', 'p2', 'p3', 'p4', 'p5']);
        $categoryId = (int)$this->getFixture('category')->getId();

        $counts = $this->getCounts($this->query(
            '{ productAttribute(code: "yireo_bagql_count", category_id: ' . $categoryId . ') '
            . '{ code options { label value product_count } } }'
        ));
        $this->assertSame(['option_1' => 2, 'option_2' => 1], $counts);

        $counts = $this->getCounts($this->query(
            '{ productAttribute(code: "yireo_bagql_count") { options { label value product_count } } }'
        ));
        $this->assertSame(['option_1' => 2, 'option_2' => 1], $counts);
    }

    #[
        DataFixture(MultiselectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_multi',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => [
                'tax_class_id' => '2',
                'yireo_bagql_multi' => '$attr.option_1$',
            ],
        ], 'p1'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_multi' => '$attr.option_2$'],
        ], 'p2'),
    ]
    public function testMultiselectAttributeIsCountedPerOption(): void
    {
        $attribute = $this->getFixture('attr');
        Bootstrap::getObjectManager()->get(ProductAction::class)->updateAttributes(
            [(int)$this->getFixture('p1')->getId()],
            ['yireo_bagql_multi' => $attribute->getData('option_1') . ',' . $attribute->getData('option_2')],
            0
        );

        $this->reindexProducts(['p1', 'p2']);
        $categoryId = (int)$this->getFixture('category')->getId();

        $counts = $this->getCounts($this->query(
            '{ productAttribute(code: "yireo_bagql_multi", category_id: ' . $categoryId . ') '
            . '{ options { label value product_count } } }'
        ));
        $this->assertSame(['option_1' => 1, 'option_2' => 2], $counts);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_website',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_website' => '$attr.option_1$'],
        ], 'p1'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_website' => '$attr.option_1$'],
        ], 'p2'),
    ]
    public function testProductsOfOtherWebsitesAreNotCounted(): void
    {
        $this->reindexProducts(['p1', 'p2']);
        Bootstrap::getObjectManager()->get(ProductWebsiteResource::class)
            ->removeProducts([1], [(int)$this->getFixture('p2')->getId()]);

        $categoryId = (int)$this->getFixture('category')->getId();

        $counts = $this->getCounts($this->query(
            '{ productAttribute(code: "yireo_bagql_website", category_id: ' . $categoryId . ') '
            . '{ options { label value product_count } } }'
        ));
        $this->assertSame(['option_1' => 1, 'option_2' => 0], $counts);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_empty',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(CategoryFixture::class, as: 'category'),
    ]
    public function testEmptyCategoryReturnsZeroCounts(): void
    {
        $categoryId = (int)$this->getFixture('category')->getId();

        $result = $this->query(
            '{ productAttribute(code: "yireo_bagql_empty", category_id: ' . $categoryId . ') '
            . '{ options { label value product_count } } }'
        );
        $this->assertArrayNotHasKey('errors', $result, (string)json_encode($result));
        $this->assertSame(['option_1' => 0, 'option_2' => 0], $this->getCounts($result));
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_hidden',
            'is_filterable' => 0,
            'is_filterable_in_search' => 0,
        ], 'attr'),
    ]
    public function testNonFilterableAttributeIsNotFound(): void
    {
        $result = $this->query('{ productAttribute(code: "yireo_bagql_hidden") { id options { value } } }');
        $this->assertErrorMessage(self::ATTRIBUTE_NOT_FOUND, $result);
    }

    public function testNonOptionAttributeIsNotFound(): void
    {
        $result = $this->query('{ productAttribute(code: "price") { id } }');
        $this->assertErrorMessage(self::ATTRIBUTE_NOT_FOUND, $result);
    }

    public function testUnknownAttributeIsNotFound(): void
    {
        $result = $this->query('{ productAttribute(code: "yireo_bagql_unknown") { id } }');
        $this->assertErrorMessage(self::ATTRIBUTE_NOT_FOUND, $result);
    }

    public function testNumericAttributeCodeIsRejected(): void
    {
        $result = $this->query('{ productAttribute(code: "1") { id code } }');
        $this->assertErrorMessage('Invalid product attribute code.', $result);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_inactive',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(CategoryFixture::class, ['is_active' => false], 'category'),
    ]
    public function testInactiveCategoryIsNotFound(): void
    {
        $categoryId = (int)$this->getFixture('category')->getId();

        $result = $this->query(
            '{ productAttribute(code: "yireo_bagql_inactive", category_id: ' . $categoryId . ') { id } }'
        );
        $this->assertErrorMessage(self::CATEGORY_NOT_FOUND, $result);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_foreign',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(CategoryFixture::class, ['parent_id' => 1], 'root'),
        DataFixture(CategoryFixture::class, ['parent_id' => '$root.id$'], 'category'),
    ]
    public function testCategoryOfOtherRootIsNotFound(): void
    {
        $categoryId = (int)$this->getFixture('category')->getId();

        $result = $this->query(
            '{ productAttribute(code: "yireo_bagql_foreign", category_id: ' . $categoryId . ') { id } }'
        );
        $this->assertErrorMessage(self::CATEGORY_NOT_FOUND, $result);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_invalid',
            'is_filterable' => 1,
        ], 'attr'),
    ]
    public function testInvalidCategoryIdIsRejected(): void
    {
        $result = $this->query('{ productAttribute(code: "yireo_bagql_invalid", category_id: 0) { id } }');
        $this->assertErrorMessage('Invalid category ID.', $result);

        $result = $this->query('{ productAttribute(code: "yireo_bagql_invalid", category_id: 999999) { id } }');
        $this->assertErrorMessage(self::CATEGORY_NOT_FOUND, $result);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_fields',
            'default_frontend_label' => 'Yireo BAGQL Fields',
            'is_filterable' => 1,
        ], 'attr'),
    ]
    public function testAttributeFieldsAreReturned(): void
    {
        $result = $this->query(
            '{ productAttribute(code: "yireo_bagql_fields") { id code label default_value options { label value } } }'
        );
        $this->assertArrayNotHasKey('errors', $result, (string)json_encode($result));

        $attribute = $this->getFixture('attr');
        $data = $result['data']['productAttribute'];
        $this->assertSame((string)$attribute->getAttributeId(), $data['id']);
        $this->assertSame('yireo_bagql_fields', $data['code']);
        $this->assertSame('Yireo BAGQL Fields', $data['label']);
        $this->assertSame('', $data['default_value']);
        $this->assertSame([
            ['label' => 'option_1', 'value' => (string)$attribute->getData('option_1')],
            ['label' => 'option_2', 'value' => (string)$attribute->getData('option_2')],
        ], $data['options']);
    }

    #[
        DataFixture(StoreFixture::class, as: 'store'),
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_label',
            'default_frontend_label' => 'Yireo BAGQL Default Label',
            'is_filterable' => 1,
        ], 'attr'),
    ]
    public function testStoreLabelIsReturnedForStoreView(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resourceConnection = $objectManager->get(ResourceConnection::class);
        $resourceConnection->getConnection()->insert($resourceConnection->getTableName('eav_attribute_label'), [
            'attribute_id' => (int)$this->getFixture('attr')->getAttributeId(),
            'store_id' => (int)$this->getFixture('store')->getId(),
            'value' => 'Yireo BAGQL Store Label',
        ]);
        if (method_exists($objectManager, 'removeSharedInstance')) {
            $objectManager->removeSharedInstance(AttributeResource::class);
        }

        $result = $this->query(
            '{ productAttribute(code: "yireo_bagql_label") { label } }',
            ['Store' => (string)$this->getFixture('store')->getCode()]
        );
        $this->assertArrayNotHasKey('errors', $result, (string)json_encode($result));
        $this->assertSame('Yireo BAGQL Store Label', $result['data']['productAttribute']['label']);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_search',
            'is_filterable' => 0,
            'is_filterable_in_search' => 1,
        ], 'attr'),
    ]
    public function testAttributeFilterableInSearchIsFound(): void
    {
        $result = $this->query('{ productAttribute(code: "yireo_bagql_search") { code } }');
        $this->assertArrayNotHasKey('errors', $result, (string)json_encode($result));
        $this->assertSame('yireo_bagql_search', $result['data']['productAttribute']['code']);
    }

    public function testMissingAttributeCodeIsRejected(): void
    {
        $result = $this->query('{ productAttribute { id } }');
        $this->assertErrorMessage('You should specify a product attribute code (like "color").', $result);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_root',
            'is_filterable' => 1,
        ], 'attr'),
    ]
    public function testRootCategoryOfStoreIsAccepted(): void
    {
        $result = $this->query('{ productAttribute(code: "yireo_bagql_root", category_id: 2) { code } }');
        $this->assertArrayNotHasKey('errors', $result, (string)json_encode($result));
        $this->assertSame('yireo_bagql_root', $result['data']['productAttribute']['code']);

        $result = $this->query('{ productAttribute(code: "yireo_bagql_root", category_id: 1) { code } }');
        $this->assertErrorMessage(self::CATEGORY_NOT_FOUND, $result);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_stock',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_stock' => '$attr.option_1$'],
        ], 'p1'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_stock' => '$attr.option_1$'],
            'extension_attributes' => ['stock_item' => ['qty' => 0, 'is_in_stock' => false]],
        ], 'p2'),
    ]
    public function testOutOfStockProductsAreNotCounted(): void
    {
        $this->reindexProducts(['p1', 'p2']);
        $categoryId = (int)$this->getFixture('category')->getId();

        $counts = $this->getCounts($this->query(
            '{ productAttribute(code: "yireo_bagql_stock", category_id: ' . $categoryId . ') '
            . '{ options { label value product_count } } }'
        ));
        $this->assertSame(['option_1' => 1, 'option_2' => 0], $counts);
    }

    #[
        Config('cataloginventory/options/show_out_of_stock', 1, 'store', 'default'),
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_shown',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_shown' => '$attr.option_1$'],
        ], 'p1'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$category.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_shown' => '$attr.option_1$'],
            'extension_attributes' => ['stock_item' => ['qty' => 0, 'is_in_stock' => false]],
        ], 'p2'),
    ]
    public function testOutOfStockProductsAreCountedWhenShownInFrontend(): void
    {
        $this->reindexProducts(['p1', 'p2']);
        $categoryId = (int)$this->getFixture('category')->getId();

        $counts = $this->getCounts($this->query(
            '{ productAttribute(code: "yireo_bagql_shown", category_id: ' . $categoryId . ') '
            . '{ options { label value product_count } } }'
        ));
        $this->assertSame(['option_1' => 2, 'option_2' => 0], $counts);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_anchor',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(CategoryFixture::class, as: 'parent'),
        DataFixture(CategoryFixture::class, ['parent_id' => '$parent.id$'], 'child'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$parent.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_anchor' => '$attr.option_1$'],
        ], 'p1'),
        DataFixture(ProductFixture::class, [
            'category_ids' => ['$child.id$'],
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_anchor' => '$attr.option_2$'],
        ], 'p2'),
    ]
    public function testAnchorCategoryCountsProductsOfChildCategories(): void
    {
        $this->reindexProducts(['p1', 'p2']);

        $counts = $this->getCounts($this->query(
            '{ productAttribute(code: "yireo_bagql_anchor", category_id: ' . (int)$this->getFixture('parent')->getId()
            . ') { options { label value product_count } } }'
        ));
        $this->assertSame(['option_1' => 1, 'option_2' => 1], $counts);

        $counts = $this->getCounts($this->query(
            '{ productAttribute(code: "yireo_bagql_anchor", category_id: ' . (int)$this->getFixture('child')->getId()
            . ') { options { label value product_count } } }'
        ));
        $this->assertSame(['option_1' => 0, 'option_2' => 1], $counts);
    }

    #[
        DataFixture(SelectAttributeFixture::class, [
            'attribute_code' => 'yireo_bagql_request',
            'is_filterable' => 1,
        ], 'attr'),
        DataFixture(ProductFixture::class, [
            'custom_attributes' => ['tax_class_id' => '2', 'yireo_bagql_request' => '$attr.option_1$'],
        ], 'p1'),
    ]
    public function testCountsAreReloadedForEveryRequest(): void
    {
        $this->reindexProducts(['p1']);
        $query = '{ productAttribute(code: "yireo_bagql_request") { options { label value product_count } } }';
        $this->assertSame(['option_1' => 1, 'option_2' => 0], $this->getCounts($this->query($query)));

        Bootstrap::getObjectManager()->get(ProductAction::class)->updateAttributes(
            [(int)$this->getFixture('p1')->getId()],
            ['yireo_bagql_request' => $this->getFixture('attr')->getData('option_2')],
            0
        );
        $this->reindexProducts(['p1']);
        Bootstrap::getObjectManager()->get(CacheInterface::class)->clean([Product::CACHE_TAG]);

        $this->assertSame(['option_1' => 0, 'option_2' => 1], $this->getCounts($this->query($query)));
    }

    /**
     * @param string[] $productFixtureNames
     * @return void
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

    /**
     * @param array<string, mixed> $result
     * @return array<string, int>
     */
    private function getCounts(array $result): array
    {
        $this->assertArrayNotHasKey('errors', $result, (string)json_encode($result));

        $counts = [];
        foreach ($result['data']['productAttribute']['options'] ?? [] as $option) {
            $counts[$option['label']] = $option['product_count'];
        }

        ksort($counts);
        return $counts;
    }

    /**
     * @param string $expectedMessage
     * @param array<string, mixed> $result
     * @return void
     */
    private function assertErrorMessage(string $expectedMessage, array $result): void
    {
        $this->assertArrayHasKey('errors', $result, (string)json_encode($result));
        $this->assertSame($expectedMessage, $result['errors'][0]['message'] ?? '', (string)json_encode($result));
    }

    /**
     * @param string $query
     * @param array<string, string> $headers
     * @return array<string, mixed>
     */
    private function query(string $query, array $headers = []): array
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(TypeRegistry::class)->_resetState();
        $objectManager->get(WebapiRequest::class)->getHeaders()->clearHeaders();
        // @phpstan-ignore class.notFound
        $response = $objectManager->create(GraphQlRequest::class)->send($query, [], '', $headers);

        return $objectManager->get(SerializerInterface::class)->unserialize($response->getContent());
    }

    /**
     * @param string $name
     * @return mixed
     */
    private function getFixture(string $name): mixed
    {
        return DataFixtureStorageManager::getStorage()->get($name);
    }
}
