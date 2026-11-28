<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Test\Unit\Plugin;

use Magento\Framework\Indexer\CacheContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yireo\ByAttributeGraphQl\Model\CacheTags;
use Yireo\ByAttributeGraphQl\Plugin\AddProductCountCacheTag;

class AddProductCountCacheTagTest extends TestCase
{
    /**
     * @return array<string, array{string[], string[]}>
     */
    public static function getIdentities(): array
    {
        return [
            'empty' => [[], []],
            'product' => [['cat_p_1', 'cat_p_2'], ['cat_p_1', 'cat_p_2', CacheTags::COUNTS_TAG]],
            'category only' => [['cat_c_3'], ['cat_c_3']],
            'product category only' => [['cat_c_p_3'], ['cat_c_p_3']],
            'generic product tag' => [['cat_p'], ['cat_p']],
            'already tagged' => [['cat_p_1', CacheTags::COUNTS_TAG], ['cat_p_1', CacheTags::COUNTS_TAG]],
        ];
    }

    /**
     * @param string[] $identities
     * @param string[] $expectedIdentities
     */
    #[DataProvider('getIdentities')]
    public function testAfterGetIdentities(array $identities, array $expectedIdentities): void
    {
        $plugin = new AddProductCountCacheTag();
        $this->assertSame(
            $expectedIdentities,
            $plugin->afterGetIdentities($this->createMock(CacheContext::class), $identities)
        );
    }
}
