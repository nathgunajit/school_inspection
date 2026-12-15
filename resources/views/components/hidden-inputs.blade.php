{{-- 15-12-2026 (round 39): hidden copies of query values; an array (category_id[]) is written as name[] --}}
@props(['values' => []])
@foreach ($values as $k => $v)
    @if (is_array($v))
        @foreach ($v as $item)<input type="hidden" name="{{ $k }}[]" value="{{ $item }}">@endforeach
    @elseif ($v !== null && $v !== '')
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endif
@endforeach
