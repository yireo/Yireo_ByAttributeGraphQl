<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Unit\Model\Resolver;

use Magento\Eav\Api\Data\AttributeOptionInterface;
use Magento\Eav\Model\Entity\Attribute;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\AttributeOptionCounts;
use Yireo\ByAttributeGraphQl\Model\Resolver\ProductCount;

class ProductCountTest extends TestCase
{
    public function testMissingAttributeIsRejected(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('"attribute" value should be specified');
        $this->resolve(['value' => '1', 'option_counts' => $this->createMock(AttributeOptionCounts::class)]);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function getInvalidOptionValues(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'unknown' => ['3'],
        ];
    }

    #[DataProvider('getInvalidOptionValues')]
    public function testInvalidOptionIsNotFound(mixed $optionValue): void
    {
        $optionCounts = $this->createMock(AttributeOptionCounts::class);
        $optionCounts->expects($this->never())->method('getCount');

        $this->expectException(GraphQlNoSuchEntityException::class);
        $this->expectExceptionMessage('No such option could be found');
        $this->resolve(['attribute' => $this->getAttribute(), 'value' => $optionValue, 'option_counts' => $optionCounts]);
    }

    public function testMissingOptionCountsAreRejected(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('"option_counts" value should be specified');
        $this->resolve(['attribute' => $this->getAttribute(), 'value' => '1']);
    }

    public function testCountIsReturned(): void
    {
        $optionCounts = $this->createMock(AttributeOptionCounts::class);
        $optionCounts->expects($this->once())->method('getCount')->with('2')->willReturn(5);

        $this->assertSame(5, $this->resolve([
            'attribute' => $this->getAttribute(),
            'value' => '2',
            'option_counts' => $optionCounts,
        ]));
    }

    /**
     * @param array<string, mixed> $value
     */
    private function resolve(array $value): mixed
    {
        return (new ProductCount())->resolve(
            $this->createMock(Field::class),
            null,
            $this->createMock(ResolveInfo::class),
            $value
        );
    }

    private function getAttribute(): Attribute
    {
        $attribute = $this->getMockBuilder(Attribute::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getOptions'])
            ->getMock();
        $attribute->method('getOptions')->willReturn([
            $this->getOption(''),
            $this->getOption('1'),
            $this->getOption('2'),
        ]);

        return $attribute;
    }

    private function getOption(string $value): AttributeOptionInterface
    {
        $option = $this->createMock(AttributeOptionInterface::class);
        $option->method('getValue')->willReturn($value);

        return $option;
    }
}
