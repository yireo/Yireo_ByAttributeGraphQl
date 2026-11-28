<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Plugin;

use Magento\Catalog\Model\Product;
use Magento\Framework\Indexer\CacheContext;
use Yireo\ByAttributeGraphQl\Model\CacheTags;

class AddProductCountCacheTag
{
    /**
     * @param CacheContext $subject
     * @param string[] $identities
     * @return string[]
     */
    public function afterGetIdentities(CacheContext $subject, array $identities): array
    {
        if (in_array(CacheTags::COUNTS_TAG, $identities, true)) {
            return $identities;
        }

        foreach ($identities as $identity) {
            if (str_starts_with((string)$identity, Product::CACHE_TAG . '_')) {
                $identities[] = CacheTags::COUNTS_TAG;
                break;
            }
        }

        return $identities;
    }
}
