<?php

namespace App\Support;

use App\Models\MasterValue;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * 15-12-2026 (round 39): the School category filter of the reports is a multi-select, `category_id[]=3&category_id[]=5`.
 * An old single `category_id=3` (links, exports) is still read. Unknown ids are refused (422), like every report filter.
 */
class CategoryFilter
{
    public const MAX = 50;

    /** @return list<int> the picked category ids, sorted, without duplicates */
    public static function ids(Request $request): array
    {
        $raw = $request->query('category_id', $request->input('category_id'));
        if ($raw === null || $raw === '' || $raw === []) {
            return [];
        }
        $list = array_values(array_filter((array) $raw, fn ($v) => $v !== null && $v !== ''));
        validator(['category_id' => $list], [
            'category_id' => ['array', 'max:'.self::MAX],
            'category_id.*' => ['integer', Rule::exists('master_values', 'id')->where('type', 'category')],
        ], [
            'category_id.*.integer' => 'Pick school categories from the list shown.',
            'category_id.*.exists' => 'Pick school categories from the list shown.',
        ])->validate();
        $ids = array_values(array_unique(array_map('intval', $list)));
        sort($ids);

        return $ids;
    }

    /** "Category: Primary, Upper Primary" for report headers, null when none is picked. */
    public static function label(array $ids): ?string
    {
        if (! $ids) {
            return null;
        }
        $labels = MasterValue::whereIn('id', $ids)->orderBy('sort')->pluck('label')->all();

        return (count($ids) > 1 ? 'Categories: ' : 'Category: ').implode(', ', $labels);
    }
}
