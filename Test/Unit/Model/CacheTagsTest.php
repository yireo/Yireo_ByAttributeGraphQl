<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Unit\Model;

use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\CacheTags;

class CacheTagsTest extends TestCase
{
    /**
     * @return array<string, array{int, string[]}>
     */
    public static function getCategoryIds(): array
    {
        $baseTags = [Product::CACHE_TAG, Attribute::CACHE_TAG, CacheTags::COUNTS_TAG];

        return [
            'no category' => [0, $baseTags],
            'negative category' => [-1, $baseTags],
            'category' => [42, [...$baseTags, Product::CACHE_PRODUCT_CATEGORY_TAG . '_42']],
        ];
    }

    /**
     * @param int $categoryId
     * @param string[] $expectedTags
     */
    #[DataProvider('getCategoryIds')]
    public function testGetTags(int $categoryId, array $expectedTags): void
    {
        $this->assertSame($expectedTags, (new CacheTags())->getTags($categoryId));
    }

    public function testGetTagsWithoutArgument(): void
    {
        $this->assertSame((new CacheTags())->getTags(0), (new CacheTags())->getTags());
    }
}
