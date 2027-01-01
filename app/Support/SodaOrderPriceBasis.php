<?php

namespace App\Support;

use App\Models\OrderItem;
use App\Services\KgContract;

class SodaOrderPriceBasis
{
    public const FOR = 'For';

    public const TO_PAY = 'To Pay';

    public const FREIGHT = 'Freight';

    /** @return list<string> */
    public static function options(): array
    {
        return [
            self::FOR,
            self::TO_PAY,
            self::FREIGHT,
        ];
    }

    public static function normalize(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        foreach (self::options() as $option) {
            if (strcasecmp($text, $option) === 0) {
                return $option;
            }
        }

        return null;
    }

    /**
     * Saved label for a Contract KG order line. QTY and retail lines return an empty string.
     * Older Contract KG lines with no saved value return an em dash.
     */
    public static function display(?OrderItem $item): string
    {
        if ($item === null || ! app(KgContract::class)->usesKg($item)) {
            return '';
        }

        $saved = self::normalize($item->price_basis);

        return $saved ?? '—';
    }

    public static function exportValue(?OrderItem $item): string
    {
        $label = self::display($item);

        return $label !== '' ? $label : '—';
    }

    /**
     * @param  iterable<int, object>  $lines
     */
    public static function exportValueForLines(iterable $lines): string
    {
        $values = [];
        foreach ($lines as $line) {
            $value = self::exportValue($line->orderItem ?? null);
            if ($value !== '—' && ! in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        return $values === [] ? '—' : implode(', ', $values);
    }

    public static function suffix(?OrderItem $item): string
    {
        if ($item === null || ! app(KgContract::class)->usesKg($item)) {
            return '';
        }

        $saved = self::normalize($item->price_basis);

        return $saved !== null ? ' · '.$saved : '';
    }
}
