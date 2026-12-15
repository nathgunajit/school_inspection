{{-- List PDF (23-11-2026): App\Support\MasterPdf. Vars: $title, $sections (title, headings, rows), $records, $filters, $logos, $generatedAt.
     A single table may also be passed as $headings + $rows. --}}
@php
    $sections ??= [['title' => null, 'headings' => $headings ?? [], 'rows' => $rows ?? []]];
    $records ??= count(end($sections)['rows'] ?? []);
    $chunk ??= 40; // 04-12-2026 (later): MasterPdf::ONE_TABLE for the capped lists: the heading prints at the top of each page only
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $title }} · {{ config('app.name') }}</title>
<style>
    @page { margin: 40mm 12mm 20mm 12mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #1f2937; }
    table { width: 100%; border-collapse: collapse; }
    @include('pdf.partials.header-styles') {{-- 04-12-2026: the shared header / footer --}}
    .meta { margin-bottom: 2.5mm; font-size: 7.5pt; color: #334155; }
    .meta span { display: inline-block; background: #f1f5f9; border: .5px solid #d8dee8; border-radius: 1.2mm; padding: .3mm 1.6mm; margin: 0 1mm .8mm 0; }
    .meta b { color: #0d47a1; }
    .sec { font-size: 9pt; font-weight: bold; color: #0d47a1; margin: 4mm 0 1.4mm; }
    .list th { background: #eef4fb; color: #0d47a1; font-size: 7pt; text-align: left; padding: 1.6mm 1.6mm; border-bottom: .8px solid #1565c0; text-transform: uppercase; letter-spacing: .3pt; } /* 05-12-2026: lighter head */
    .list td { padding: 1.2mm 1.6mm; border-bottom: .5px solid #e6ecf4; }
    .list tr.z td { background: #f8fafc; } /* 04-12-2026 (later): zebra rows */
    .list td.c-sl, .list th.c-sl { text-align: center; width: 7mm; }
    .list td.c-sl { color: #64748b; }
    .list td.c-nw { white-space: nowrap; }
    .pill { display: inline-block; padding: .2mm 1.6mm; border-radius: 2mm; font-size: 6.8pt; font-weight: bold; }
    .pill-ok { background: #e3f4ea; color: #167a3a; }
    .pill-warn { background: #fff1e0; color: #b45309; }
    .list thead { display: table-header-group; }
    /* 14-12-2026 (round 21): wide tables (MasterPdf widths): fixed columns, compact heads, long words wrap */
    .list.is-fixed { table-layout: fixed; }
    .list.is-fixed th { font-size: 6pt; text-transform: none; letter-spacing: 0; padding: 1.4mm .9mm; vertical-align: bottom; word-wrap: break-word; line-height: 1.2; } /* 14-12-2026 (round 23): heads wrap inside their column */
    .list.is-fixed td { font-size: 6.8pt; padding: 1mm .9mm; vertical-align: top; word-wrap: break-word; }
    .list.is-fixed th.c-sl, .list.is-fixed td.c-sl { width: auto; }
    /* 15-12-2026 (round 42, user request): Total rows and the Summary table stand out (MasterPdf::prepareSection) */
    .list tr.tot td { background: #e3edfb; font-weight: bold; color: #0d3c82; border-top: 1.5px solid #1565c0; border-bottom: 1px solid #1565c0; }
    .list.is-summary td { background: #f3f7fd; }
    .list.is-summary td:first-child { color: #475569; width: 45%; }
    .list.is-summary td + td { font-weight: bold; color: #0d47a1; }
    .empty { padding: 6mm; text-align: center; color: #64748b; }
    /* 04-12-2026 (later, user request): the officer card: name, designation and District / Block / Cluster */
    .oc { margin-bottom: 3mm; border: .5px solid #c9d8ee; background: #f3f7fd; }
    .oc td { vertical-align: middle; }
    .oc .oc-bar { width: 1.6mm; background: #f39223; padding: 0; }
    .oc .oc-who { padding: 2mm 3mm; width: 62mm; border-right: .5px solid #d6e2f2; }
    .oc .oc-name { font-size: 11pt; font-weight: bold; color: #0d47a1; }
    .oc .oc-role { font-size: 7.4pt; color: #475569; margin-top: .4mm; }
    .oc .oc-cell { padding: 2mm 3mm; }
    .oc .k { color: #64748b; font-weight: bold; text-transform: uppercase; font-size: 6.4pt; letter-spacing: .4pt; }
    .oc .v { color: #1e293b; font-weight: bold; font-size: 8.6pt; margin-top: .4mm; }
</style>
</head>
<body>
@include('pdf.partials.header', ['title' => $title, 'logos' => $logos ?? [], 'generatedAt' => $generatedAt])

@include('inspections.partials.pdf-watermark', ['logo' => $logos['ssa'] ?? null, 'title' => mb_strtoupper($title), 'top' => 40])

{{-- 04-12-2026 (later, user request): the officer card (ReportController::officerArea): name, designation, District / Block / Cluster --}}
@if (! empty($area))
@php $places = collect($area)->except(['Officer', 'Designation']); @endphp
<table class="oc"><tr>
    <td class="oc-bar"></td>
    <td class="oc-who"><div class="k">Officer</div><div class="oc-name">{{ $area['Officer'] ?? '—' }}</div>@if (! empty($area['Designation']))<div class="oc-role">{{ $area['Designation'] }}</div>@endif</td>
    @foreach ($places as $k => $v)<td class="oc-cell"><div class="k">{{ $k }}</div><div class="v">{{ $v }}</div></td>@endforeach
</tr></table>
@endif
<div class="meta">
    <span>Records <b>{{ number_format($records) }}</b></span>
    @forelse ($filters as $f)<span>{{ $f }}</span>@empty<span>All records</span>@endforelse
</div>
@foreach ($sections as $sec)
@if (! empty($sec['title']))<div class="sec">{{ $sec['title'] }}</div>@endif
{{-- several tables: DomPDF keeps a cell map per table, and one table of 4,600 rows runs out of memory; 04-12-2026 (later): 40 rows each (one page) build about 30 % faster and with 35 % less memory than 300.
     The capped lists pass $chunk = MasterPdf::ONE_TABLE (one table, the heading repeats only at the top of each page). --}}
{{-- 14-12-2026 (round 21, user request "PDF report header top not properly visible"): a section with 'widths' (%) is a fixed-layout
     table with compact heads; the 18 columns of the Video Call Report ran past the right edge of the page --}}
@php $w = $sec['widths'] ?? []; $fixed = count($w) === count($sec['headings']); @endphp
@php $tot = array_flip($sec['total_rows'] ?? []); @endphp
@forelse (array_chunk($sec['rows'], $chunk, true) as $part)
<table @class(['list', 'is-fixed' => $fixed, 'is-summary' => $sec['summary'] ?? false])>
    <thead><tr>@foreach ($sec['headings'] as $hi => $h)<th @class(['c-sl' => $h === 'Sl']) @if ($fixed) style="width: {{ $w[$hi] }}%" @endif>{{ $h }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($part as $n => $row)
        <tr @class(['z' => $n % 2 && ! isset($tot[$n]), 'tot' => isset($tot[$n])])>@foreach (array_values($row) as $c => $cell)@php $h = $sec['headings'][$c] ?? ''; @endphp
            @if ($h === 'Status' && in_array($cell, ['Submitted', 'Unlocked'], true))<td><span class="pill {{ $cell === 'Submitted' ? 'pill-ok' : 'pill-warn' }}">{{ $cell }}</span></td>
            @else<td @class(['c-sl' => $h === 'Sl', 'c-nw' => ! $fixed && str_contains($h, 'Date')])>{{ $cell }}</td>@endif
        @endforeach</tr>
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
