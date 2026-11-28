<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Integration;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Config\Element\Type;
use Magento\Framework\GraphQl\ConfigInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\Resolver\Identity;
use Yireo\ByAttributeGraphQl\Model\Resolver\ProductAttribute;
use Yireo\ByAttributeGraphQl\Model\Resolver\ProductCount;

#[AppArea('graphql')]
class GraphQlSchemaTest extends TestCase
{
    public function testProductAttributeQueryIsDeclared(): void
    {
        $field = $this->getField('Query', 'productAttribute');
        $this->assertSame('ProductAttribute', $field->getTypeName());
        $this->assertSame(ProductAttribute::class, ltrim($field->getResolver(), '\\'));
        $this->assertSame(Identity::class, ltrim((string)($field->getCache()['cacheIdentity'] ?? ''), '\\'));
        $this->assertSame(['code', 'category_id'], array_keys($field->getArguments()));
    }

    public function testProductCountFieldIsDeclared(): void
    {
        $field = $this->getField('ProductAttributeOption', 'product_count');
        $this->assertSame(ProductCount::class, ltrim($field->getResolver(), '\\'));
    }

    public function testProductAttributeTypeIsDeclared(): void
    {
        $fields = $this->getType('ProductAttribute')->getFields();
        foreach (['id', 'code', 'label', 'default_value', 'options'] as $fieldName) {
            $this->assertArrayHasKey($fieldName, $fields);
        }
    }

    public function testProductAttributeTypeIsMergedWithCompareListType(): void
    {
        $fields = $this->getType('ProductAttribute')->getFields();
        if (!isset($fields['value'])) {
            $this->markTestSkipped('Magento_CompareListGraphQl does not declare ProductAttribute.value');
        }

        $this->assertInstanceOf(Field::class, $fields['value']);
        $this->assertTrue($fields['value']->isRequired());
    }

    private function getField(string $typeName, string $fieldName): Field
    {
        $fields = $this->getType($typeName)->getFields();
        $this->assertArrayHasKey($fieldName, $fields);
        $this->assertInstanceOf(Field::class, $fields[$fieldName]);

        return $fields[$fieldName];
    }

    private function getType(string $typeName): Type
    {
        $type = Bootstrap::getObjectManager()->get(ConfigInterface::class)->getConfigElement($typeName);
        $this->assertInstanceOf(Type::class, $type);

        return $type;
    }
}
