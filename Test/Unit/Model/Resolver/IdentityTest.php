<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Unit\Model\Resolver;

use Magento\Catalog\Model\Product;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\CacheTags;
use Yireo\ByAttributeGraphQl\Model\Resolver\Identity;

class IdentityTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>, int}>
     */
    public static function getResolvedData(): array
    {
        return [
            'no category' => [['code' => 'color'], 0],
            'zero category' => [['category_id' => 0], 0],
            'category' => [['category_id' => 42], 42],
            'string category' => [['category_id' => '42'], 42],
        ];
    }

    /**
     * @param array<string, mixed> $resolvedData
     * @param int $categoryId
     */
    #[DataProvider('getResolvedData')]
    public function testGetIdentities(array $resolvedData, int $categoryId): void
    {
        $identities = (new Identity(new CacheTags()))->getIdentities($resolvedData);

        $this->assertSame((new CacheTags())->getTags($categoryId), $identities);
        $this->assertContains(Product::CACHE_TAG, $identities);
        $this->assertContains(CacheTags::COUNTS_TAG, $identities);
    }
}
