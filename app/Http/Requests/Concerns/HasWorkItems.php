<?php

namespace App\Http\Requests\Concerns;

use App\Models\PriceItem;
use App\Support\Numbers;

/**
 * The items of a work form: tidied as they arrive, and ready to record.
 */
trait HasWorkItems
{
    /**
     * Accept prices typed with Arabic digits, and a free item's empty id.
     *
     * @return list<array{price_item_id: mixed, description: string, quantity: mixed, unit_price: mixed}>
     */
    private function tidyItems(mixed $items): array
    {
        return collect(is_array($items) ? $items : [])
            ->map(fn ($item) => [
                'price_item_id' => ($item['price_item_id'] ?? null) ?: null,
                'description' => trim((string) ($item['description'] ?? '')),
                'quantity' => $item['quantity'] ?? 1,
                'unit_price' => Numbers::normalize($item['unit_price'] ?? null),
            ])
            ->values()
            ->all();
    }

    /**
     * The checks on each item, for the items found at $key.
     *
     * @return array<string, list<string>>
     */
    private function itemRules(string $key): array
    {
        return [
            $key => ['required', 'array', 'min:1', 'max:30'],
            $key.'.*.price_item_id' => ['nullable', 'integer', 'exists:price_items,id'],
            $key.'.*.description' => ['required', 'string', 'min:2', 'max:150', 'regex:/\p{L}/u'],
            $key.'.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            $key.'.*.unit_price' => ['required', 'numeric', 'gt:0', 'max:9999.99', 'decimal:0,2'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function itemMessages(string $key): array
    {
        return [
            $key.'.required' => 'أضف صنفاً واحداً على الأقل.',
            $key.'.min' => 'أضف صنفاً واحداً على الأقل.',
            $key.'.*.description.required' => 'اكتب وصف البند.',
            $key.'.*.description.min' => 'اكتب وصفاً للبند بالكلمات، مثل: طحن سكر.',
            $key.'.*.description.regex' => 'اكتب وصفاً للبند بالكلمات، مثل: طحن سكر.',
            $key.'.*.unit_price.gt' => 'سعر البند يجب أن يكون أكبر من صفر.',
            $key.'.*.unit_price.decimal' => 'يقبل السعر منزلتين عشريتين على الأكثر.',
        ];
    }

    /**
     * The items ready to record, with the category taken from the price list
     * (a free item is "other").
     *
     * @param  list<array<string, mixed>>  $items  validated
     * @return list<array{price_item_id: int|null, category: string, description: string, quantity: int, unit_price: string}>
     */
    private function readyItems(array $items): array
    {
        $priceItems = PriceItem::whereIn('id', collect($items)->pluck('price_item_id')->filter())->get()->keyBy('id');

        return collect($items)
            ->map(fn (array $item) => [
                'price_item_id' => $item['price_item_id'] ? (int) $item['price_item_id'] : null,
                'category' => $priceItems->get($item['price_item_id'])?->category ?? 'other',
                'description' => $priceItems->get($item['price_item_id'])?->name ?? $item['description'],
                'quantity' => (int) $item['quantity'],
                'unit_price' => number_format((float) $item['unit_price'], 2, '.', ''),
            ])
            ->values()
            ->all();
    }
}
