<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Unit\Model;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\AttributeOptionCounts;
use Yireo\ByAttributeGraphQl\Model\ProductCounter;

class AttributeOptionCountsTest extends TestCase
{
    public function testCountsAreLoadedOnceAndOnlyWhenNeeded(): void
    {
        $attribute = $this->createMock(AbstractAttribute::class);
        $store = $this->createMock(StoreInterface::class);
        $category = $this->createMock(Category::class);

        $productCounter = $this->createMock(ProductCounter::class);
        $productCounter->expects($this->once())->method('getCounts')
            ->with($attribute, $store, $category)
            ->willReturn(['1' => 3, '2' => 0]);

        $optionCounts = new AttributeOptionCounts($productCounter, $attribute, $store, $category);
        $this->assertSame(3, $optionCounts->getCount('1'));
        $this->assertSame(0, $optionCounts->getCount('2'));
        $this->assertSame(0, $optionCounts->getCount('3'));
    }

    public function testCountsAreNotLoadedWithoutCall(): void
    {
        $productCounter = $this->createMock(ProductCounter::class);
        $productCounter->expects($this->never())->method('getCounts');

        $optionCounts = new AttributeOptionCounts(
            $productCounter,
            $this->createMock(AbstractAttribute::class),
            $this->createMock(StoreInterface::class)
        );
        $this->assertInstanceOf(AttributeOptionCounts::class, $optionCounts);
    }
}
