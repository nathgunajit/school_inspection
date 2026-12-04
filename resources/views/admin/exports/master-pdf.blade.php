{{-- List PDF (23-11-2026): App\Support\MasterPdf. Vars: $title, $sections (title, headings, rows), $records, $filters, $logos, $generatedAt.
     A single table may also be passed as $headings + $rows. --}}
@php
    $sections ??= [['title' => null, 'headings' => $headings ?? [], 'rows' => $rows ?? []]];
    $records ??= count(end($sections)['rows'] ?? []);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }}</title>
<style>
    @page { margin: 40mm 12mm 20mm 12mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #1f2937; }
    table { width: 100%; border-collapse: collapse; }
    @include('pdf.partials.header-styles') {{-- 04-12-2026: the shared header / footer --}}
    .meta { margin-bottom: 2.5mm; font-size: 7.5pt; color: #334155; }
    .meta span { display: inline-block; background: #f1f5f9; border: .5px solid #d8dee8; border-radius: 1.2mm; padding: .3mm 1.6mm; margin: 0 1mm .8mm 0; }
    .meta b { color: #0d47a1; }
    .sec { font-size: 9pt; font-weight: bold; color: #0d47a1; margin: 4mm 0 1.4mm; }
    .list th { background: #1565c0; color: #fff; font-size: 7.5pt; text-align: left; padding: 1.4mm 1.6mm; border: .5px solid #1565c0; }
    .list td { padding: 1mm 1.6mm; border-bottom: .5px solid #d5dce6; }
    .list thead { display: table-header-group; }
    .empty { padding: 6mm; text-align: center; color: #64748b; }
    .area { width: auto; margin-bottom: 2.5mm; font-size: 8pt; }
    .area td { padding: .4mm 3mm .4mm 0; }
    .area .k { color: #64748b; font-weight: bold; text-transform: uppercase; font-size: 6.8pt; letter-spacing: .3pt; }
    .area .v { color: #0d47a1; font-weight: bold; }
</style>
</head>
<body>
@include('pdf.partials.header', ['title' => $title, 'logos' => $logos ?? [], 'generatedAt' => $generatedAt])

@include('inspections.partials.pdf-watermark', ['logo' => $logos['ssa'] ?? null, 'title' => mb_strtoupper($title), 'top' => 40])

{{-- 04-12-2026 (later, user request): a Cluster officer's District, Block and Cluster, each on its own line --}}
@if (! empty($area))
<table class="area">@foreach ($area as $k => $v)<tr><td class="k">{{ $k }}</td><td class="v">{{ $v }}</td></tr>@endforeach</table>
@endif
<div class="meta">
    <span>Records <b>{{ number_format($records) }}</b></span>
    @forelse ($filters as $f)<span>{{ $f }}</span>@empty<span>All records</span>@endforelse
</div>
@foreach ($sections as $sec)
@if (! empty($sec['title']))<div class="sec">{{ $sec['title'] }}</div>@endif
{{-- several tables: DomPDF keeps a cell map per table, and one table of 4,600 rows runs out of memory; 04-12-2026 (later): 40 rows each (one page) build about 30 % faster and with 35 % less memory than 300 --}}
@forelse (array_chunk($sec['rows'], 40) as $part)
<table class="list">
    <thead><tr>@foreach ($sec['headings'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($part as $row)
        <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
    @endforeach
    </tbody>
</table>
@empty
<table class="list">
    <thead><tr>@foreach ($sec['headings'] as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
    <tbody><tr><td class="empty" colspan="{{ count($sec['headings']) }}">No records match the filters.</td></tr></tbody>
</table>
@endforelse
@endforeach
</body>
</html>
