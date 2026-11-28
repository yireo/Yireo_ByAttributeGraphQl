<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Unit\Model;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Store\Api\Data\GroupInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\CategoryValidator;

class CategoryValidatorTest extends TestCase
{
    public function testNullCategoryIdReturnsNull(): void
    {
        $categoryRepository = $this->createMock(CategoryRepositoryInterface::class);
        $categoryRepository->expects($this->never())->method('get');

        $validator = new CategoryValidator($categoryRepository, $this->createMock(StoreManagerInterface::class));
        $this->assertNull($validator->getValidCategory(null, $this->getStore()));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function getInvalidCategoryIds(): array
    {
        return [
            'zero' => [0],
            'negative' => [-1],
            'numeric string' => ['5'],
            'float' => [5.0],
            'array' => [[5]],
        ];
    }

    #[DataProvider('getInvalidCategoryIds')]
    public function testInvalidCategoryIdIsRejectedBeforeLookup(mixed $categoryId): void
    {
        $categoryRepository = $this->createMock(CategoryRepositoryInterface::class);
        $categoryRepository->expects($this->never())->method('get');

        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('Invalid category ID.');
        (new CategoryValidator($categoryRepository, $this->createMock(StoreManagerInterface::class)))
            ->getValidCategory($categoryId, $this->getStore());
    }

    public function testCategoryIsLoadedForStore(): void
    {
        $category = $this->getCategory(['is_active' => 1, 'path' => '1/2/42']);
        $categoryRepository = $this->createMock(CategoryRepositoryInterface::class);
        $categoryRepository->expects($this->once())->method('get')->with(42, 3)->willReturn($category);

        $validator = new CategoryValidator($categoryRepository, $this->getStoreManager(2));
        $this->assertSame($category, $validator->getValidCategory(42, $this->getStore(3)));
    }

    public function testMissingCategoryIsNotFound(): void
    {
        $categoryRepository = $this->createMock(CategoryRepositoryInterface::class);
        $categoryRepository->method('get')->willThrowException(new NoSuchEntityException(__('Not found')));

        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->expectExceptionMessage('No such category could be found');
        (new CategoryValidator($categoryRepository, $this->getStoreManager(2)))
            ->getValidCategory(42, $this->getStore());
    }

    public function testCategoryOfOtherClassIsNotFound(): void
    {
        $categoryRepository = $this->createMock(CategoryRepositoryInterface::class);
        $categoryRepository->method('get')->willReturn($this->createMock(CategoryInterface::class));

        $this->expectException(GraphQlNoSuchEntityException::class);
        (new CategoryValidator($categoryRepository, $this->getStoreManager(2)))
            ->getValidCategory(42, $this->getStore());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function getInvalidCategoryData(): array
    {
        return [
            'inactive' => [['is_active' => 0, 'path' => '1/2/42']],
            'other root' => [['is_active' => 1, 'path' => '1/3/42']],
            'root id as substring' => [['is_active' => 1, 'path' => '1/20/21']],
            'no path' => [['is_active' => 1]],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('getInvalidCategoryData')]
    public function testInvalidCategoryIsNotFound(array $data): void
    {
        $categoryRepository = $this->createMock(CategoryRepositoryInterface::class);
        $categoryRepository->method('get')->willReturn($this->getCategory($data));

        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->expectExceptionMessage('No such category could be found');
        (new CategoryValidator($categoryRepository, $this->getStoreManager(2)))
            ->getValidCategory(42, $this->getStore());
    }

    public function testCategoryIsNotFoundWhenStoreGroupFails(): void
    {
        $categoryRepository = $this->createMock(CategoryRepositoryInterface::class);
        $categoryRepository->method('get')->willReturn($this->getCategory(['is_active' => 1, 'path' => '1/2/42']));

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getGroup')->willThrowException(new LocalizedException(__('No group')));

        $this->expectException(GraphQlNoSuchEntityException::class);
        (new CategoryValidator($categoryRepository, $storeManager))->getValidCategory(42, $this->getStore());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function getCategory(array $data): Category
    {
        $category = $this->getMockBuilder(Category::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $category->setData($data);

        return $category;
    }

    private function getStore(int $storeId = 1): StoreInterface
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn($storeId);
        $store->method('getStoreGroupId')->willReturn(1);

        return $store;
    }

    private function getStoreManager(int $rootCategoryId): StoreManagerInterface
    {
        $group = $this->createMock(GroupInterface::class);
        $group->method('getRootCategoryId')->willReturn($rootCategoryId);

        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getGroup')->with(1)->willReturn($group);

        return $storeManager;
    }
}
