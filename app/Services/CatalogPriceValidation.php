<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Validation\ValidationException;

final class CatalogPriceValidation
{
    public static function isValid(int $cost, int $sellingPrice): bool
    {
        return $cost <= $sellingPrice;
    }

    public static function assertValid(int $cost, int $sellingPrice): void
    {
        if (! self::isValid($cost, $sellingPrice)) {
            throw ValidationException::withMessages([
                'cost_price' => 'Harga modal tidak boleh melebihi harga jual.',
            ]);
        }
    }
}
