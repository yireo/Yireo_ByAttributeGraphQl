<?php declare(strict_types=1);

namespace Yireo\ByAttributeGraphQlTestFixture\Setup\Patch\Data;

use Magento\Catalog\Api\Data\ProductInterfaceFactory;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Category as CategoryResource;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Setup\EavSetupFactory;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Magento\Store\Model\StoreManagerInterface;

class CreateTestProducts implements DataPatchInterface
{
    private const ATTRIBUTE_CODE = 'bagql_e2e_color';

    private const CATEGORY_NAME = 'BAGQL E2E Category';

    public const PRODUCTS = [
        'bagql-e2e-red-1' => ['E2E Red', true],
        'bagql-e2e-red-2' => ['E2E Red', true],
        'bagql-e2e-blue-1' => ['E2E Blue', true],
        'bagql-e2e-red-out-of-stock' => ['E2E Red', false],
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EavSetupFactory $eavSetupFactory,
        private readonly EavConfig $eavConfig,
        private readonly CategoryFactory $categoryFactory,
        private readonly CategoryResource $categoryResource,
        private readonly CategoryCollectionFactory $categoryCollectionFactory,
        private readonly ProductInterfaceFactory $productFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager,
        private readonly State $appState
    ) {
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }

    public function apply(): self
    {
        $this->createAttribute();
        $categoryId = $this->createCategory();
        $this->appState->emulateAreaCode(
            Area::AREA_ADMINHTML,
            fn () => $this->createProducts($categoryId)
        );

        return $this;
    }

    private function createAttribute(): void
    {
        $eavSetup = $this->eavSetupFactory->create(['setup' => $this->moduleDataSetup]);
        if ($eavSetup->getAttributeId(Product::ENTITY, self::ATTRIBUTE_CODE)) {
            return;
        }

        $eavSetup->addAttribute(Product::ENTITY, self::ATTRIBUTE_CODE, [
            'type' => 'int',
            'label' => 'BAGQL E2E Color',
            'input' => 'select',
            'global' => ScopedAttributeInterface::SCOPE_GLOBAL,
            'visible' => true,
            'required' => false,
            'user_defined' => true,
            'filterable' => 1,
            'visible_on_front' => true,
            'used_in_product_listing' => false,
            'group' => 'General',
            'option' => ['values' => ['E2E Red', 'E2E Blue']],
        ]);
        $this->eavConfig->clear();
    }

    private function createCategory(): int
    {
        $storeGroupId = (int)$this->storeManager->getDefaultStoreView()->getStoreGroupId();
        $rootCategoryId = (int)$this->storeManager->getGroup($storeGroupId)->getRootCategoryId();
        $collection = $this->categoryCollectionFactory->create();
        $collection->addAttributeToFilter('name', self::CATEGORY_NAME);
        $collection->addFieldToFilter('parent_id', $rootCategoryId);
        if ($collection->getSize() > 0) {
            return (int)$collection->getFirstItem()->getId();
        }

        /** @var Category $parentCategory */
        $parentCategory = $this->categoryFactory->create();
        $this->categoryResource->load($parentCategory, $rootCategoryId);

        /** @var Category $category */
        $category = $this->categoryFactory->create();
        $category->setData([
            'name' => self::CATEGORY_NAME,
            'url_key' => 'bagql-e2e-category',
            'parent_id' => $rootCategoryId,
            'path' => $parentCategory->getPath(),
            'is_active' => 1,
            'include_in_menu' => 0,
            'is_anchor' => 1,
            'available_sort_by' => ['position'],
            'default_sort_by' => 'position',
            'store_id' => 0,
            'display_mode' => Category::DM_PRODUCT,
        ]);
        $this->categoryResource->save($category);

        return (int)$category->getId();
    }

    private function createProducts(int $categoryId): void
    {
        $attribute = $this->eavConfig->getAttribute(Product::ENTITY, self::ATTRIBUTE_CODE);
        $websiteId = (int)$this->storeManager->getDefaultStoreView()->getWebsiteId();

        foreach (self::PRODUCTS as $sku => [$optionLabel, $isInStock]) {
            try {
                $this->productRepository->get($sku);
                continue;
            } catch (NoSuchEntityException) {
            }

            /** @var Product $product */
            $product = $this->productFactory->create();
            $product->setTypeId(Type::TYPE_SIMPLE)
                ->setAttributeSetId($product->getDefaultAttributeSetId())
                ->setSku($sku)
                ->setName('BAGQL E2E ' . $sku)
                ->setUrlKey($sku)
                ->setPrice(10)
                ->setWeight(1)
                ->setStatus(Status::STATUS_ENABLED)
                ->setVisibility(Visibility::VISIBILITY_BOTH)
                ->setWebsiteIds([$websiteId])
                ->setCategoryIds([$categoryId])
                ->setStockData([
                    'use_config_manage_stock' => 1,
                    'qty' => $isInStock ? 100 : 0,
                    'is_in_stock' => $isInStock ? 1 : 0,
                ])
                ->setData(self::ATTRIBUTE_CODE, $attribute->getSource()->getOptionId($optionLabel));

            $this->productRepository->save($product);
        }
    }
}
