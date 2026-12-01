<?php

namespace App\Support;

class ProductPricing
{
    public static function discountPercentage(?int $price, ?int $compareAtPrice): int
    {
        if ($price === null || $compareAtPrice === null || $price <= 0 || $compareAtPrice <= $price) {
            return 0;
        }

        return max(0, (int) round((($compareAtPrice - $price) / $compareAtPrice) * 100));
    }
}
