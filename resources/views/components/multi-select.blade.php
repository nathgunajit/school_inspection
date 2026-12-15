{{-- 15-12-2026 (round 39): a multi-select for report filters (School category): a dropdown of checkboxes, name[]
     values; the button reads "All …", the one label or "N …". Ticking does not submit: the form's Apply does
     (resources/js/multi-select.js updates the button text and Clear). --}}
@props(['name', 'options', 'selected' => [], 'all' => 'All', 'many' => 'selected', 'id' => null, 'size' => 'sm'])
@php
    $id ??= 'ms-'.\Illuminate\Support\Str::slug($name);
    $picked = array_map('intval', (array) $selected);
    $chosen = collect($options)->filter(fn ($o) => in_array((int) $o->id, $picked, true));
    $text = match ($chosen->count()) { 0 => $all, 1 => $chosen->first()->label, default => $chosen->count().' '.$many };
@endphp
<div {{ $attributes->merge(['class' => 'dropdown msel']) }} data-msel data-all="{{ $all }}" data-many="{{ $many }}">
    <button type="button" id="{{ $id }}" class="form-select {{ $size === 'sm' ? 'form-select-sm' : '' }} msel-btn text-start" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"><span class="msel-text">{{ $text }}</span></button>
    <div class="dropdown-menu msel-menu p-2" aria-labelledby="{{ $id }}">
        @foreach ($options as $o)
            <label class="dropdown-item msel-item"><input type="checkbox" class="form-check-input me-2" name="{{ $name }}[]" value="{{ $o->id }}" data-label="{{ $o->label }}" @checked(in_array((int) $o->id, $picked, true))>{{ $o->label }}</label>
        @endforeach
        <div class="dropdown-divider"></div>
        <button type="button" class="btn btn-link btn-sm msel-clear">Clear</button>
    </div>
</div>
