{{-- 14-12-2026 (round 24, V17 "Header top – Excel and PDF Button more attractive"): one Excel / PDF download button for
     the top bar and its phone copy. A white button with a coloured file chip (Excel green, PDF red); the hover fills it.
     data-no-loader, so filter-partial.js and the page loader leave it alone. Add `download` only where the page had it:
     an export that redirects back with a message (too many rows) must stay a normal link.
     14-12-2026 (round 33, user request "All reports Ajax based without reloading the page"): `check` (an export with a row
     cap that answers App\Support\DownloadCheck) adds data-dl-check: download-busy.js asks first, and a "too many rows"
     answer is a toast instead of a page reload. Only for exports that support the check (others would build the file twice). --}}
@props(['kind' => 'excel', 'href', 'label' => null, 'title' => null, 'block' => false, 'check' => false])
@php
    $pdf = $kind === 'pdf';
    $label ??= $pdf ? 'PDF' : 'Excel';
@endphp
<a href="{{ $href }}" {{ $attributes->merge(['class' => 'btn btn-dl '.($pdf ? 'is-pdf' : 'is-excel').($block ? ' flex-fill' : '')]) }} data-no-loader
   @if ($check) data-dl-check @endif
   @if ($title) title="{{ $title }}" @endif><span class="btn-dl-ic" aria-hidden="true"><i class="bi {{ $pdf ? 'bi-file-earmark-pdf-fill' : 'bi-file-earmark-excel-fill' }}"></i></span><span class="btn-dl-t">{{ $label }}</span></a>
