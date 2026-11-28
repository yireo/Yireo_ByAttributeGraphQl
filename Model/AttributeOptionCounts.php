<?php
declare(strict_types=1);

namespace Yireo\ByAttributeGraphQl\Model;

use Magento\Catalog\Model\Category;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Store\Api\Data\StoreInterface;

class AttributeOptionCounts
{
    /**
     * @var array<string, int>|null
     */
    private ?array $counts = null;

    public function __construct(
        private readonly ProductCounter $productCounter,
        private readonly AbstractAttribute $attribute,
        private readonly StoreInterface $store,
        private readonly ?Category $category = null
    ) {
    }

    /**
     * @param string $optionValue
     * @return int
     */
    public function getCount(string $optionValue): int
    {
        if ($this->counts === null) {
            $this->counts = $this->productCounter->getCounts($this->attribute, $this->store, $this->category);
        }

        return $this->counts[$optionValue] ?? 0;
    }
}
