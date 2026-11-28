<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Unit\Model\Resolver;

use Magento\Catalog\Model\Category;
use Magento\Eav\Api\Data\AttributeOptionInterface;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\AttributeOptionCounts;
use Yireo\ByAttributeGraphQl\Model\AttributeOptionCountsFactory;
use Yireo\ByAttributeGraphQl\Model\AttributeValidator;
use Yireo\ByAttributeGraphQl\Model\CategoryValidator;
use Yireo\ByAttributeGraphQl\Model\Resolver\ProductAttribute;

class ProductAttributeTest extends TestCase
{
    public function testMissingCodeIsRejected(): void
    {
        $attributeValidator = $this->createMock(AttributeValidator::class);
        $attributeValidator->expects($this->never())->method('getValidAttribute');

        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('You should specify a product attribute code (like "color").');
        $this->resolve($this->getResolver($attributeValidator), $this->getContext($this->getStore()), []);
    }

    public function testMissingStoreIsRejected(): void
    {
        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage('No store could be determined');
        $this->resolve(
            $this->getResolver($this->createMock(AttributeValidator::class)),
            $this->getContext(null),
            ['code' => 'color']
        );
    }

    public function testResolveWithoutCategory(): void
    {
        $store = $this->getStore();
        $attribute = $this->getAttribute();
        $optionCounts = $this->createMock(AttributeOptionCounts::class);

        $attributeValidator = $this->createMock(AttributeValidator::class);
        $attributeValidator->method('getValidAttribute')->with('color')->willReturn($attribute);

        $categoryValidator = $this->createMock(CategoryValidator::class);
        $categoryValidator->method('getValidCategory')->with(null, $store)->willReturn(null);

        $factory = $this->createMock(AttributeOptionCountsFactory::class);
        $factory->expects($this->once())->method('create')
            ->with(['attribute' => $attribute, 'store' => $store, 'category' => null])
            ->willReturn($optionCounts);

        $result = $this->resolve(
            $this->getResolver($attributeValidator, $categoryValidator, $factory),
            $this->getContext($store),
            ['code' => 'color']
        );

        $this->assertSame([
            'id' => 10,
            'code' => 'color',
            'label' => 'Store Color',
            'default_value' => '',
            'category_id' => 0,
            'options' => [
                ['label' => 'Red', 'value' => '1', 'attribute' => $attribute, 'option_counts' => $optionCounts],
                ['label' => 'Blue', 'value' => '2', 'attribute' => $attribute, 'option_counts' => $optionCounts],
            ],
        ], $result);
        $this->assertSame(3, $attribute->getData('store_id'));
    }

    public function testResolveWithCategory(): void
    {
        $store = $this->getStore();
        $attribute = $this->getAttribute();
        $category = $this->getMockBuilder(Category::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId'])
            ->getMock();
        $category->method('getId')->willReturn('42');

        $attributeValidator = $this->createMock(AttributeValidator::class);
        $attributeValidator->method('getValidAttribute')->willReturn($attribute);

        $categoryValidator = $this->createMock(CategoryValidator::class);
        $categoryValidator->method('getValidCategory')->with(42, $store)->willReturn($category);

        $factory = $this->createMock(AttributeOptionCountsFactory::class);
        $factory->expects($this->once())->method('create')
            ->with(['attribute' => $attribute, 'store' => $store, 'category' => $category])
            ->willReturn($this->createMock(AttributeOptionCounts::class));

        $result = $this->resolve(
            $this->getResolver($attributeValidator, $categoryValidator, $factory),
            $this->getContext($store),
            ['code' => 'color', 'category_id' => 42]
        );

        $this->assertSame(42, $result['category_id']);
        $this->assertCount(2, $result['options']);
    }

    private function getResolver(
        AttributeValidator $attributeValidator,
        ?CategoryValidator $categoryValidator = null,
        ?AttributeOptionCountsFactory $factory = null
    ): ProductAttribute {
        return new ProductAttribute(
            $attributeValidator,
            $categoryValidator ?? $this->createMock(CategoryValidator::class),
            $factory ?? $this->createMock(AttributeOptionCountsFactory::class)
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function resolve(ProductAttribute $resolver, object $context, array $args): array
    {
        return $resolver->resolve(
            $this->createMock(Field::class),
            $context,
            $this->createMock(ResolveInfo::class),
            null,
            $args
        );
    }

    private function getAttribute(): Attribute&MockObject
    {
        $attribute = $this->getMockBuilder(Attribute::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getOptions', 'getStoreLabel'])
            ->getMock();
        $attribute->setData(['attribute_id' => 10, 'attribute_code' => 'color']);
        $attribute->method('getStoreLabel')->with(3)->willReturn('Store Color');
        $attribute->method('getOptions')->willReturn([
            $this->getOption('', ' '),
            $this->getOption('1', 'Red'),
            $this->getOption('2', 'Blue'),
        ]);

        return $attribute;
    }

    private function getOption(string $value, string $label): AttributeOptionInterface
    {
        $option = $this->createMock(AttributeOptionInterface::class);
        $option->method('getValue')->willReturn($value);
        $option->method('getLabel')->willReturn($label);

        return $option;
    }

    private function getStore(): StoreInterface
    {
        $store = $this->createMock(StoreInterface::class);
        $store->method('getId')->willReturn(3);

        return $store;
    }

    private function getContext(?StoreInterface $store): object
    {
        $extensionAttributes = new class($store) {
            public function __construct(private readonly ?StoreInterface $store)
            {
            }

            public function getStore(): ?StoreInterface
            {
                return $this->store;
            }
        };

        return new class($extensionAttributes) {
            public function __construct(private readonly object $extensionAttributes)
            {
            }

            public function getExtensionAttributes(): object
            {
                return $this->extensionAttributes;
            }
        };
    }
}
