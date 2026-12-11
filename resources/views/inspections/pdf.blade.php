@php
    use App\Questionnaire\QuestionnaireDefinition as QD;
    use App\Questionnaire\InspectionValidator as V;
    $s = $inspection->school;
    $fmtDist = fn ($d) => $d === null ? '' : ' ('.($d < 1000 ? $d.' m' : round($d / 1000, 2).' km').' from school)';
    // 26-11-2026: only photos that reached the server (a failed / pending upload has no image to print)
    $photos = $inspection->evidence->where('kind', 'photo')->filter(fn ($e) => $e->status === \App\Enums\EvidenceStatus::Uploaded)->values();
    // answer tone dot: green / amber / red, from the same mapping as the web report
    $dot = fn ($v) => match (QD::tone(is_array($v) ? ($v[0] ?? null) : $v)) { 'tone-good' => 'g', 'tone-mid' => 'm', 'tone-bad' => 'b', default => '' };
    $sec = 0; // running section number
    // 28-11-2026: declaration mode (ReportController::networkDeclaration()): the same entered details, no photos, then the
    // no-internet declaration with the signature boxes of the officer and the Block / District officer
    $declaration ??= false;
    $docTitle = $declaration ? 'NO-INTERNET DECLARATION' : 'SCHOOL INSPECTION REPORT';
    if ($declaration) { $photos = collect(); }
    $netYes = in_array('yes', (array) ($answers['NET_01'] ?? null), true);
    $declared = in_array('agree', (array) ($answers['NET_02'] ?? null), true);
    $declDocs = $inspection->evidence->where('kind', 'document')->where('question_code', 'NET_02');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Inspection Report {{ $inspection->inspection_no }} · {{ config('app.name') }}</title>
<style>
    /* Clean official style: white page, one blue accent, soft tints. DomPDF: tables + simple CSS only. */
    @page { margin: 40mm 14mm 26mm 14mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #1f2937; line-height: 1.35; }
    table { width: 100%; border-collapse: collapse; }

    /* Header and footer (every page): 04-12-2026 the shared pdf/partials/header */
    @include('pdf.partials.header-styles', ['footerBottom' => '-21mm', 'footerHeight' => '16mm'])

    /* Footer (every page); the background watermark is partials/pdf-watermark */

    /* School card */
    .sc { border: .6px solid #c9d8ee; border-left: 1.4mm solid #1565c0; border-radius: 1.6mm; margin-bottom: 1mm; }
    .sc-head { padding: 3mm 4mm 2.6mm; background: #f5f8fd; }
    .sc-top td { vertical-align: top; padding: 0; }
    .sc-top td.sc-qr { width: 25mm; text-align: center; padding-left: 3mm; }
    .sc-qr img { width: 22mm; height: 22mm; background: #fff; border: .5px solid #cbd5e1; }
    .sc-qr-cap { font-size: 6.2pt; color: #334155; line-height: 1.25; margin-top: .6mm; }
    .sc-ref { font-size: 6.8pt; font-weight: bold; color: #0f172a; margin-top: .5mm; font-family: DejaVu Sans Mono, monospace; } /* 28-11-2026 */
    .sc-label { font-size: 6.8pt; letter-spacing: 1.6pt; color: #1565c0; font-weight: bold; }
    .sc-name { font-size: 14.5pt; font-weight: bold; color: #0f172a; line-height: 1.2; margin-top: .6mm; }
    .sc-chip { display: inline-block; padding: .3mm 2mm; margin: 1.4mm 1.2mm 0 0; border-radius: 2mm; background: #fff; border: .5px solid #cbd5e1; color: #334155; font-size: 7.5pt; }
    .sc-chip.st { border-color: #86c79b; background: #ecf8f0; color: #166534; font-weight: bold; }
    .sc-grid td { width: 25%; padding: 2.2mm 4mm; vertical-align: top; border-top: .6px solid #e2e8f0; border-right: .6px solid #e2e8f0; }
    .sc-grid td.c4 { border-right: 0; }
    .lbl { font-size: 6.6pt; text-transform: uppercase; letter-spacing: .8pt; color: #64748b; font-weight: bold; }
    .val { font-size: 10pt; font-weight: bold; color: #0f172a; margin-top: .6mm; }
    .mono { font-family: DejaVu Sans Mono, monospace; letter-spacing: .5pt; }

    /* Section heading: numbered badge + title + hairline (05-12-2026: rounded badge, accent rule) */
    .h { margin: 6.5mm 0 2.2mm; page-break-after: avoid; }
    .h td { vertical-align: middle; }
    .h td { padding: 0; }
    .h .n { width: 6.5mm; height: 6.5mm; background: #1565c0; color: #fff; text-align: center; vertical-align: middle; font-size: 8.5pt; font-weight: bold; border-radius: 1.4mm; }
    .h .t { font-size: 11pt; font-weight: bold; color: #0d47a1; padding-left: 2.8mm; letter-spacing: .3pt; }
    .h .c { text-align: right; font-size: 7.5pt; color: #64748b; }
    .h-rule { border-top: .6px solid #dbe3ef; margin: -1mm 0 2.4mm; }
    .h-rule:before { content: ''; display: block; width: 18mm; border-top: .8mm solid #f39223; margin-top: -.7mm; }

    /* Key / value and question tables: zebra rows, no vertical borders */
    .kv td { padding: 2mm 2.6mm; border-bottom: .5px solid #edf1f6; vertical-align: top; }
    .kv tr:nth-child(even) td { background: #f8fafc; }
    .kv td.k { width: 21%; color: #64748b; }
    .kv td.v { width: 29%; font-weight: bold; color: #0f172a; }
    .qa td { padding: 2mm 2.6mm; border-bottom: .5px solid #edf1f6; vertical-align: top; }
    .qa tr.z td { background: rgba(15, 23, 42, .03); } /* see-through, so the background logo shows */
    .qa td.no { width: 6%; color: #94a3b8; }
    .qa td.v { width: 34%; font-weight: bold; color: #0f172a; }
    .rem { color: #64748b; font-size: 7.8pt; font-style: italic; margin-top: .6mm; }
    .d { font-size: 8pt; padding-right: 1.2mm; color: #cbd5e1; }
    .d.g { color: #1e9b4b; } .d.m { color: #f39223; } .d.b { color: #d93025; }

    /* Data tables: light head with a blue rule (05-12-2026, cleaner than the solid dark head), zebra rows, Sl. column */
    .dt { margin-top: 1mm; table-layout: fixed; }
    .dt td { word-wrap: break-word; }
    .dt th { background: #eef4fb; color: #0d47a1; text-align: left; font-size: 7.2pt; font-weight: bold; padding: 1.9mm 2.2mm; letter-spacing: .4pt; text-transform: uppercase; border-bottom: .8px solid #1565c0; }
    .dt td { padding: 1.9mm 2.2mm; border-bottom: .5px solid #edf1f6; vertical-align: top; }
    .dt tr:nth-child(even) td { background: #f8fafc; }
    .dt td.sl, .dt th.sl { width: 7%; text-align: center; color: #64748b; }
    .dt th.sl { color: #0d47a1; }
    .dt tr.tot td { background: #eaf2fc; font-weight: bold; color: #0d47a1; border-bottom: 0; }
    .r, .dt th.r, .dt td.r { text-align: right; }
    .keep { page-break-inside: avoid; }
    /* classroom rows carry a second line (TLM items), so their zebra is set per record */
    .dt.cls tr td { background: #fff; }
    .dt.cls tr.z td { background: #f8fafc; }
    .dt.cls tr.main td { border-bottom: 0; }
    .dt.cls tr.sub td { padding-top: 0; font-size: 7.6pt; color: #475569; }
    .dt.cls tr.sub b.fln { color: #0d47a1; } .dt.cls tr.sub b.ecce { color: #9a4a00; }
    /* FLN (blue) / ECCE (orange) TLM tags */
    .tag { display: inline-block; padding: .1mm 1.3mm; border-radius: 1.5mm; font-size: 6.6pt; font-weight: bold; margin-left: .8mm; }
    .tag.fln { background: #e3eefb; color: #0d47a1; } .tag.ecce { background: #fff1de; color: #9a4a00; }
    .dt.cls tr.sub .tag { margin-left: 0; }
    /* V10: absent teachers on one line */
    .dt.abs td { vertical-align: middle; }
    .dt td.nw { white-space: nowrap; overflow: hidden; }
    .dt.abs .pill { padding: .2mm 1.4mm; font-size: 7pt; }
    .pill { display: inline-block; padding: .2mm 1.8mm; border-radius: 2mm; font-size: 7.4pt; font-weight: bold; }
    .pill.na { background: #eef2f6; color: #475569; } .pill.ok { background: #e3f4e9; color: #166534; } .pill.bad { background: #fde8e7; color: #b42318; } .pill.warn { background: #fef1df; color: #9a4a00; }
    .small { font-size: 7.4pt; color: #475569; margin-top: .6mm; }
    .fy { margin: 2.4mm 0 .6mm; font-weight: bold; color: #0f172a; }
    .fy span { font-weight: normal; color: #64748b; font-size: 7.6pt; }

    /* Step 2 figure boxes */
    /* 23-11-2026: the four boxes are the cells themselves (equal size in one row), with fixed rows so the numbers line up */
    .figs { table-layout: fixed; border-collapse: separate; border-spacing: 2.2mm 0; margin-left: -2.2mm; width: 186.4mm; } /* 182 mm content + the two outer gaps, so the box edges line up with the rows below */
    .figs td.fig { width: 25%; height: 21mm; padding: 2mm 2.6mm; vertical-align: top; border: .8px solid #c9d6ea; border-radius: 1.6mm; background: #f5f8fd; }
    .fig .lbl { height: 4mm; white-space: nowrap; overflow: hidden; }
    .fig .big { height: 8.5mm; font-size: 14pt; font-weight: bold; color: #0d47a1; line-height: 8.5mm; margin: .4mm 0 0; }
    .fig .small { height: 4mm; white-space: nowrap; overflow: hidden; margin-top: .2mm; }
    .figs td.fig.hi { border: 1.4px solid #1565c0; background: #e8f0fc; }
    .figs td.fig.hi.warn { border-color: #f39223; background: #fff4e6; } .fig.hi.warn .big { color: #b45309; }

    /* Photos */
    .photos td { width: 50%; padding: 1.6mm; vertical-align: top; }
    .frame { border: .5px solid #dbe3ef; border-radius: 1.8mm; padding: 1.4mm; background: #fbfcfe; }
    /* 25-11-2026: every photo is a 4:3 image (PdfPhoto), so a full-width image is the same size in every card */
    .frame img { width: 100%; height: auto; display: block; }
    .cap { font-size: 7.4pt; color: #334155; margin-top: 1.2mm; line-height: 1.4; min-height: 15mm; }
    .cap b { color: #0f172a; }
    .muted { color: #64748b; }
    .note { padding: 2mm 3mm; background: #f8fafc; border: .6px dashed #cbd5e1; border-radius: 1.4mm; color: #475569; }

    /* Signature */
    /* 28-11-2026: no-internet declaration */
    .decl { border: .8px solid #c9d8ee; border-left: 1.4mm solid #f39223; border-radius: 1.6mm; padding: 2.4mm 3mm; font-size: 8.6pt; }
    .decl-tick td { vertical-align: top; }
    .decl-tick td.bxw { width: 7mm; }
    .decl-tick .bx { width: 5.4mm; height: 5.4mm; line-height: 5.4mm; border: 1px solid #334155; text-align: center; font-weight: bold; font-size: 10pt; color: #14532d; }
    .decl-tick td + td { padding-left: 2.6mm; line-height: 1.45; }
    .decl-sig { margin-top: 5mm; }
    .decl-sig > tbody > tr > td, .decl-sig td { width: 50%; padding: 0 1.6mm; vertical-align: top; }
    .decl-sig .box { border: .8px solid #64748b; border-radius: 1.4mm; padding: 2.4mm 3mm; height: 56mm; }
    .decl-sig .role { font-size: 7.6pt; text-transform: uppercase; letter-spacing: .6pt; color: #0d47a1; font-weight: bold; margin-bottom: 1.4mm; }
    .decl-sig .space { height: 17mm; border-bottom: .8px solid #334155; margin-bottom: 1.6mm; }
    .decl-sig .row { padding: 1.1mm 0; border-bottom: .5px dotted #64748b; font-size: 8.4pt; }
    .decl-note { margin-top: 3mm; font-size: 8pt; color: #334155; }
    .sig { margin-top: 16mm; page-break-inside: avoid; }
    .sig td { vertical-align: bottom; }
    .sig td.box { width: 42%; border-top: .8px solid #1565c0; text-align: center; padding-top: 2mm; font-size: 8.5pt; color: #0f172a; }
    .sig .role { font-size: 7.2pt; text-transform: uppercase; letter-spacing: .8pt; color: #64748b; margin-bottom: .6mm; }
</style>
</head>
<body>
{{-- Official header and footer, repeated on every page (04-12-2026: shared partial); "Page X of Y" is stamped by ReportController::pdf() --}}
@include('pdf.partials.header', ['title' => $docTitle, 'logos' => $logos ?? [], 'generatedAt' => $generatedAt ?? now(),
    'meta' => [['ID', $inspection->inspection_no ?? 'DRAFT'], ['Status', $inspection->status->label()], ['UDISE', $s->udise_code]],
    'footerLeft' => 'Generated by: <b>'.e(config('app.name')).'</b> · Samagra Shiksha Axom', 'confidential' => true])

{{-- Background on every page (23-11-2026): faint SSA logo, title and SSA, ASSAM --}}
@include('inspections.partials.pdf-watermark', ['logo' => $logos['ssa'] ?? null, 'title' => $docTitle, 'top' => 82])


{{-- School identity card --}}
<div class="sc">
    <div class="sc-head"><table class="sc-top"><tr><td>
        <div class="sc-label">SCHOOL</div>
        <div class="sc-name">{{ $s->name }}</div>
        <div>
            <span class="sc-chip">{{ $s->category?->label ?? 'Category —' }}</span>
            {{-- 23-11-2026: limited school data; school type, rural / urban, medium and (04-12-2026) management are not printed --}}
            <span class="sc-chip st">{{ $inspection->status->label() }}</span>
        </div>
        </td>
        {{-- 28-11-2026: scan to open this report online (public, view-only page; ReportController::qrData()) --}}
        @if (! empty($qr))
            <td class="sc-qr"><img src="{{ $qr }}" alt="QR code"><div class="sc-qr-cap">Scan to view this<br>report online</div>@if (! empty($refCode))<div class="sc-ref">Ref. {{ $refCode }}</div>@endif</td>
        @endif
    </tr></table></div>
    <table class="sc-grid"><tr>
        <td class="c1"><div class="lbl">UDISE Code</div><div class="val mono">{{ $s->udise_code }}</div></td>
        <td class="c2"><div class="lbl">District</div><div class="val">{{ $s->district?->label ?? '—' }}</div></td>
        <td class="c3"><div class="lbl">Block</div><div class="val">{{ $s->block?->label ?? '—' }}</div></td>
        <td class="c4"><div class="lbl">Cluster</div><div class="val">{{ $s->cluster?->label ?? '—' }}</div></td>
    </tr></table>
</div>

@php $sec++; @endphp
<table class="h"><tr><td class="n">{{ $sec }}</td><td class="t">Basic Information</td></tr></table><div class="h-rule"></div>
@php
    // Modification V8: the device location at start and submit is no longer printed (still stored, shown on the web report)
    $basic = [
        ['Inspection ID', $inspection->inspection_no ?? '—', 'Status', $inspection->status->label()],
        ['Inspecting officer', $inspection->officer->name, 'Designation', $inspection->officer->designation_label ?? '—'],
        ['Inspection started', $inspection->started_at->format('d M Y, h:i A'), 'Submitted', $inspection->submitted_at?->format('d M Y, h:i A') ?? '—'],
    ];
    if ($inspection->person_met_name) { // V9: no longer asked; printed only for older inspections that have it
        $basic[] = ['Person met', $inspection->person_met_name, 'Their designation', $inspection->person_met_designation ?: '—'];
    }
@endphp
<table class="kv">
    @foreach ($basic as [$k1, $v1, $k2, $v2])
        <tr><td class="k">{{ $k1 }}</td><td class="v">{{ $v1 }}</td><td class="k">{{ $k2 }}</td><td class="v">{{ $v2 }}</td></tr>
    @endforeach
</table>

@foreach ($steps as $n => $st)
    @continue($n === array_key_last($steps)) {{-- 08-12-2026: keys have a gap (Fund Details removed) --}}
    @php
        $sec++;
        $qs = collect($questions[$n])->reject(fn ($q) => str_starts_with($q['code'], 'BAS_') || $q['code'] === 'ABS_00')
            // the male / female split (TSI_10..13); an inspection with only the V10 totals (TSI_14 / TSI_15, rolled back) prints those
            ->filter(fn ($q) => $n === 2 && in_array($q['code'], array_merge(QD::TEACHER_BREAKDOWN_CODES, QD::TOTALS_ONLY_CODES), true)
                ? in_array($q['code'], QD::shownBreakdownCodes($answers), true) : V::visible($q, $answers))->values();
        $count = match ($n) {
            3 => $inspection->absentTeachers->count().' absent', 4 => $inspection->classroomObservations->count().' observed',
            default => '',
        };
    @endphp
    @php
        $lead = 3; // question rows kept on the same page as the heading
        $smallTable = ($n === 3 && $inspection->absentTeachers->count() <= 10) || ($n === 4 && $inspection->classroomObservations->count() <= 6);
        $open = true; // the keep block below is still open
    @endphp
    <div class="keep">
    <table class="h"><tr><td class="n">{{ $sec }}</td><td class="t">{{ $st['title'] }}</td><td class="c">{{ $count }}</td></tr></table><div class="h-rule"></div>

    @if ($n === 2)
        {{-- figures first: three boxes with the automatic totals --}}
        @php $totS = QD::totalStudents($answers); $totT = QD::totalTeachers($answers); $bd = QD::teacherBreakdown($answers); $fa = QD::withDefaults($answers); @endphp
        {{-- 23-11-2026: four boxes; trained / untrained with the male / female totals, then Teachers absent today (highlighted) --}}
        @php $absT = V::absentLimit($answers); @endphp
        <table class="figs"><tr>
            <td class="fig"><div class="lbl">Total students</div><div class="big">{{ $totS ?? '—' }}</div><div class="small">Present {{ $fa['TSI_01'] ?? '—' }} · Absent {{ $fa['TSI_02'] ?? '—' }}</div></td>
            <td class="fig hi"><div class="lbl">Total teachers</div><div class="big">{{ $totT ?? '—' }}</div><div class="small">Present {{ $fa['TSI_09'] ?? '—' }}</div></td>
            <td class="fig"><div class="lbl">Trained / Untrained</div><div class="big">{{ $bd ? $bd['trained'].' / '.$bd['untrained'] : '—' }}</div><div class="small">@if ($bd && $bd['split'])Male {{ $bd['male'] }} · Female {{ $bd['female'] }}@else of {{ $bd['sum'] ?? '—' }} counted @endif</div></td>
            <td class="fig hi {{ $absT ? 'warn' : '' }}"><div class="lbl">Absent today</div><div class="big">{{ $absT ?? '—' }}</div><div class="small">Total teachers − Present</div></td>
        </tr></table>
        @if ($qs->isNotEmpty())
            <table class="qa" style="margin-top:2.4mm">
                @foreach ($qs as $i => $q)
                    @if ($i === $lead)</table></div>@php $open = false; @endphp<table class="qa">@endif
                    <tr class="{{ $i % 2 ? 'z' : '' }}"><td class="no">{{ $i + 1 }}</td><td>{{ $q['label'] }}</td><td class="v">{{ $fa[$q['code']] ?? '—' }}</td></tr>
                @endforeach
            </table>
        @endif
    @elseif ($qs->isNotEmpty())
        <table class="qa">
            @foreach ($qs as $i => $q)
                @php $a = $answers[$q['code']] ?? null; $tone = $dot($a); @endphp
                @if ($i === $lead)</table></div>@php $open = false; @endphp<table class="qa">@endif
                <tr class="{{ $i % 2 ? 'z' : '' }}">
                    <td class="no">{{ $i + 1 }}</td>
                    <td>{{ $q['label'] }}@if (! empty($remarks[$q['code']]))<div class="rem">Remarks: {{ $remarks[$q['code']] }}</div>@endif</td>
                    <td class="v">@if ($tone)<span class="d {{ $tone }}">●</span>@endif{{ QD::optionLabel($q['code'], $a) }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    @if ($open && in_array($n, [3, 4], true) && ! $smallTable)</div>@php $open = false; @endphp @endif
    @if ($n === 3)
        @if ($inspection->absentTeachers->isNotEmpty())
            {{-- Modification V10: one line per absent teacher (type and reason do not wrap) --}}
            <table class="dt abs"><thead><tr><th class="sl">Sl.</th><th style="width:30%">Name of the teacher</th><th style="width:18%">Type</th><th style="width:24%">Reason for absence</th><th>Remarks</th></tr></thead>
                @foreach ($inspection->absentTeachers as $i => $t)
                    <tr><td class="sl">{{ $i + 1 }}</td><td><b>{{ $t->teacher_name }}</b></td><td class="nw">{{ $t->typeLabel() }}</td>
                        <td class="nw"><span class="pill {{ $t->reason === 'UL' ? 'bad' : 'warn' }}">{{ $t->reasonLabel() }}</span></td><td>{{ $t->remarks ?: '—' }}</td></tr>
                @endforeach
            </table>
        @else <div class="note">{{ V::allTeachersPresent($answers) || V::absentLimit($answers) === 0 ? 'All teachers present (no absent teacher).' : 'No absent teachers recorded.' }}</div> @endif
    @endif
    @if ($n === 4)
        @if ($inspection->classroomObservations->isNotEmpty())
            <table class="dt cls"><thead><tr><th class="sl">Sl.</th><th style="width:13%">Class</th><th style="width:29%">Subject &amp; teacher</th><th style="width:14%">Use of TLM / ECCE</th><th style="width:18%">Participation</th><th style="width:19%">Remarks</th></tr></thead>
                @foreach ($inspection->classroomObservations as $i => $c)
                    @php $groups = \App\Models\TlmItem::asked() ? $c->tlmGroups() : []; /* 08-12-2026 */ $z = $i % 2 ? 'z' : ''; @endphp
                    <tr class="{{ $z }} {{ $groups ? 'main' : '' }}"><td class="sl">{{ $i + 1 }}</td>
                        <td><b>{{ \App\Models\InspectionClassroomObservation::CLASSES[$c->class] ?? $c->class }}</b></td>
                        <td><b>{{ $c->subject }}</b><div class="small">{{ $c->teacher_name }}</div></td>
                        <td>@if (! $c->tlm_used && ! \App\Models\InspectionClassroomObservation::tlmAllowed($c->class))<span class="pill na">N/A</span>@else<span class="pill {{ $c->tlm_used ? 'ok' : 'bad' }}">{{ $c->tlm_used ? 'Yes' : 'No' }}</span>@endif
                            @foreach ($groups as $g)<span class="tag {{ $g['list'] }}">{{ $g['short'] }} {{ count($g['items']) }}</span>@endforeach</td>
                        <td><span class="pill {{ $c->participation === 'satisfactory' ? 'ok' : 'bad' }}">{{ $c->participationLabel() }}</span></td>
                        <td>{{ $c->remarks ?: '—' }}</td></tr>
                    @foreach ($groups as $g)
                        <tr class="sub {{ $z }} {{ $loop->last ? '' : 'main' }}"><td></td><td colspan="5"><span class="tag {{ $g['list'] }}">{{ $g['short'] }}</span> <b class="{{ $g['list'] }}">{{ $g['label'] }}:</b> {{ implode(' · ', $g['items']) }}</td></tr>
                    @endforeach
                @endforeach
            </table>
        @else <div class="note">No classroom records.</div> @endif
    @endif
    @if ($n === 6)
        @php $sug = $inspection->remarks->where('type', 'suggestion')->values(); @endphp
        <div class="fy">Suggestions</div>
        @if ($sug->isNotEmpty())
            <table class="dt"><thead><tr><th class="sl">Sl.</th><th style="width:93%">Suggestion</th></tr></thead>
                @foreach ($sug as $i => $sg)<tr><td class="sl">{{ $i + 1 }}</td><td>{{ $sg->body }}</td></tr>@endforeach
            </table>
        @else
            <div class="note">No suggestions recorded.</div>
        @endif
    @endif
    @if ($open)</div>@endif
@endforeach

@if ($photos->isNotEmpty())
    @php $sec++; @endphp
    <div class="keep">
    <table class="h"><tr><td class="n">{{ $sec }}</td><td class="t">Photographs of School</td><td class="c">{{ $photos->count() }} photo(s)</td></tr></table><div class="h-rule"></div>
    @foreach ($photos->chunk(2)->values() as $ri => $pair)
        @if ($ri === 1)</div>@endif
        <table class="photos keep"><tr>
            @foreach ($pair as $p)
                <td><div class="frame">
                    @if (! empty($images[$p->id]))<img src="{{ $images[$p->id] }}" alt="">@endif
                    <div class="cap"><b>{{ $p->category?->label }}</b>@if ($p->source === 'gallery') · <em>From gallery</em>@endif @if ($p->question_code) · {{ QD::find($p->question_code)['label'] ?? $p->question_code }}@endif @if ($p->caption) · {{ $p->caption }}@endif<br>
                        {{ $p->taken_at?->format('d M Y, h:i:s A') }} ·
                        @if ($p->hasLocation()) {{ number_format($p->latitude, 6) }}, {{ number_format($p->longitude, 6) }}{{ $fmtDist($inspection->distanceFromSchool($p->latitude, $p->longitude)) }}
                        @else <b>No location</b>{{ $p->no_location_reason ? ': '.$p->no_location_reason : '' }} @endif<br>
                        <span class="muted">SHA-256 {{ substr($p->sha256, 0, 16) }}…</span></div>
                </div></td>
            @endforeach
            @if ($pair->count() === 1)<td></td>@endif
        </tr></table>
    @endforeach
    @if ($photos->count() <= 2)</div>@endif
@endif

{{-- Modification V9: the automatic rating is no longer printed --}}

@if (($vskNotes ?? collect())->isNotEmpty())
    {{-- 09-12-2026: VSK follow-up notes (stored apart; the inspection is not changed) --}}
    @php $sec++; $vq = $vskQuestions ?? []; @endphp
    <div class="keep">
    <table class="h"><tr><td class="n">{{ $sec }}</td><td class="t">VSK Follow-up</td><td class="c">{{ $vskNotes->count() }} note(s)</td></tr></table><div class="h-rule"></div>
    <table class="dt"><thead><tr><th class="sl">Sl.</th><th style="width:30%">Question / remark</th><th>Note</th><th style="width:20%">By · date</th></tr></thead>
        @foreach ($vskNotes as $i => $vn)
            <tr><td class="sl">{{ $i + 1 }}</td>
                <td>@if ($vn->question_code){{ $vq[$vn->question_code]['label'] ?? (QD::find($vn->question_code)['label'] ?? $vn->question_code) }}@if (isset($vq[$vn->question_code])) <span class="muted">({{ $vq[$vn->question_code]['answer'] }})</span>@endif @else General remark @endif</td>
                <td>{{ $vn->body }}</td>
                <td>{{ $vn->author?->name }} (VSK)<br><span class="muted">{{ $vn->created_at->format('d-m-Y H:i') }}</span></td></tr>
        @endforeach
    </table>
    </div>
@endif

@php $pdfVerifs = ($verifications ?? collect())->where('status', \App\Models\InspectionVerification::SUBMITTED); @endphp
@if ($pdfVerifs->isNotEmpty())
    {{-- 09-12-2026: VSK Inspection Verification (stored apart; the inspection is not changed): result, items Not correct, answers --}}
    @php
        $sec++;
        $vdSections = $pdfVerifs->contains(fn ($pv) => $pv->hasLegacyChecks()) ? \App\Verification\VerificationDefinition::sections($inspection) : [];
        $vdItems = collect($vdSections)->flatMap(fn ($s) => collect($s['items']));
        $vdTlm = \App\Verification\VerificationDefinition::tlmOptions($inspection);
    @endphp
    @foreach ($pdfVerifs as $pv)
        @php $px = $pv->extraAnswers(); $pbad = $pv->items->where('status', 'incorrect')->values(); @endphp
        <div class="keep">
        <table class="h"><tr><td class="n">{{ $sec }}</td><td class="t">VSK Verification · {{ $pv->resultLabel() }}</td><td class="c">{{ $pv->author?->name }} (VSK) · {{ $pv->submitted_at?->format('d-m-Y') }}</td></tr></table><div class="h-rule"></div>
        @php $pRows = $pv->monitorRows(); @endphp
        <table class="dt">
            @if ($pRows)<tr><td style="width:30%">Classes monitored</td><td>{{ count($pRows) }}</td></tr>@endif
            @if ($pv->hasLegacyChecks())<tr><td style="width:30%">Items</td><td>{{ $pv->correct_count }} correct · {{ $pv->incorrect_count }} not correct · {{ $pv->unchecked_count }} not checked</td></tr>@endif
            @if ($pv->overall_remark)<tr><td style="width:30%">Overall remark</td><td>{{ $pv->overall_remark }}</td></tr>@endif
        </table>
        @if ($pRows)
            {{-- 10-12-2026: class monitoring (the VSK's rows) --}}
            <table class="dt"><thead><tr><th class="sl">Sl.</th><th style="width:20%">Class · Subject</th><th style="width:22%">Lesson</th><th style="width:12%">Academic Calendar</th><th style="width:20%">TLM</th><th>Recommendation</th></tr></thead>
                @foreach (array_values($pRows) as $ri => $r)
                    <tr><td class="sl">{{ $ri + 1 }}</td><td>{{ \App\Verification\VerificationDefinition::rowTitle($r) }}</td><td>{{ $r['lesson'] ?: '—' }}</td>
                        <td>{{ \App\Verification\VerificationDefinition::CALENDAR[$r['calendar'] ?? ''] ?? '—' }}</td><td>{{ \App\Verification\VerificationDefinition::rowTlm($r, $vdTlm) }}</td><td>{{ $r['recommend'] }}</td></tr>
                @endforeach
            </table>
        @endif
        @if ($pbad->isNotEmpty())
            <table class="dt"><thead><tr><th class="sl">Sl.</th><th style="width:32%">Item not correct</th><th style="width:22%">Filed</th><th style="width:16%">Correct value</th><th>Remark</th></tr></thead>
                @foreach ($pbad as $bi => $it)
                    <tr><td class="sl">{{ $bi + 1 }}</td><td>{{ $vdItems->get($it->item_key)['label'] ?? $it->item_key }}</td><td>{{ $vdItems->get($it->item_key)['filed'] ?? '—' }}</td><td>{{ $it->value ?? '—' }}</td><td>{{ $it->remark }}</td></tr>
                @endforeach
            </table>
        @endif
        @php $pca = $pv->classAnswers(); $pcl = \App\Verification\VerificationDefinition::classrooms($inspection); @endphp
        @if ($pcl && $pca)
            {{-- 09-12-2026: classroom monitoring --}}
            <table class="dt"><thead><tr><th class="sl">Sl.</th><th style="width:28%">Class</th><th style="width:16%">VSK rating</th><th style="width:28%">TLM seen</th><th>Remark / recommendation</th></tr></thead>
                @foreach ($pcl as $uid => $cl)
                    @php $a = $pca[$uid] ?? ['rating' => null, 'remark' => null, 'tlm' => null];
                        $seenNames = collect($cl['lists'])->flatMap(fn ($l) => collect($l['items'])->only($a['tlm'] ?? [])->map(fn ($n) => $l['short'].': '.$n))->implode(', '); @endphp
                    <tr><td class="sl">{{ $loop->iteration }}</td><td>{{ $cl['label'] }}@if ($cl['teacher']) · {{ $cl['teacher'] }}@endif</td>
                        <td>{{ \App\Verification\VerificationDefinition::CLASS_RATINGS[$a['rating']] ?? '—' }}</td><td>{{ $seenNames ?: '—' }}</td><td>{{ $a['remark'] }}</td></tr>
                @endforeach
            </table>
        @endif
        @if ($px)
        <table class="dt"><thead><tr><th style="width:55%">Verification question</th><th>Answer</th></tr></thead>
            @foreach (\App\Verification\VerificationDefinition::extra() as $code => $q)
                @continue(! \App\Verification\VerificationDefinition::shown($q, $px))
                @php
                    $val = $px[$code] ?? null;
                    $txt = match ($q['type']) {
                        'radio' => $q['options'][$val] ?? null,
                        // 11-12-2026 (round 13): a multi with its own options (VER_16 / VER_17 / VER_35), else the TLM Master
                        'multi' => collect((array) $val)->map(fn ($id) => ($q['options'] ?? $vdTlm)[$id] ?? null)->filter()->implode(', '),
                        'date' => $val ? \Illuminate\Support\Carbon::parse($val)->format('d-m-Y') : null,
                        default => $val,
                    };
                @endphp
                {{-- 11-12-2026 (round 13): optional questions left empty are not printed --}}
                @continue(blank($txt) && empty($q['required']))
                <tr><td>{{ $q['label'] }}</td><td>{{ filled($txt) ? $txt : '—' }}</td></tr>
            @endforeach
        </table>
        @endif
        </div>
    @endforeach
@endif

@if ($declaration || $netYes)
    {{-- 28-11-2026: the no-internet Declaration, the last section (the declaration form ends with it; the report shows it when NET_01 = Yes) --}}
    @php $sec++; @endphp
    <div class="keep">
    <table class="h"><tr><td class="n">{{ $sec }}</td><td class="t">Declaration · No internet at the school</td></tr></table><div class="h-rule"></div>
    <div class="decl">
        <table class="decl-tick"><tr>
            <td class="bxw"><div class="bx">{{ $declared ? '✔' : '' }}</div></td>
            <td>I, <b>{{ $inspection->officer->name }}</b>@if ($inspection->officer->designation_label), {{ $inspection->officer->designation_label }}@endif, declare that during this inspection of
                <b>{{ $s->name }}</b> (UDISE {{ $s->udise_code }}) on <b>{{ \Illuminate\Support\Carbon::parse($inspection->inspection_date)->format('d-m-Y') }}</b> there was
                <b>no internet / mobile network</b> at the school, and that the details recorded in this form are true to the best of my knowledge.</td>
        </tr></table>
        @if (! empty($remarks['NET_01']))<div class="rem" style="margin-top:1.6mm">Problem observed: {{ $remarks['NET_01'] }}</div>@endif
        @unless ($declaration)
            <div class="rem" style="margin-top:1.6mm">Declaration ticked: {{ $declared ? 'Yes' : 'No' }} · Signed declaration (PDF): {{ $declDocs->isNotEmpty() ? 'attached ('.$declDocs->pluck('original_name')->implode(', ').')' : 'not attached' }}</div>
            {{-- 05-12-2026: the officer's signature check at upload --}}
            @foreach ($declDocs as $d)
                <div class="rem">{{ $d->original_name }}: {{ $d->signature_checked_at ? 'Signature checked by the officer · '.$d->signature_checked_at->format('d-m-Y H:i') : 'Signature check: not recorded' }}</div>
            @endforeach
        @endunless
    </div>
    @if ($declaration)
        <table class="decl-sig"><tr>
            <td><div class="box">
                <div class="role">Inspecting officer</div>
                <div class="space"></div>
                <div class="row">Name: <b>{{ $inspection->officer->name }}</b></div>
                <div class="row">Designation: {{ $inspection->officer->designation_label ?? '—' }}</div>
                <div class="row">Level: {{ $inspection->officer->level?->label() ?? '—' }}</div>
                <div class="row">Date:</div>
            </div></td>
            <td><div class="box">
                <div class="role">Verified by the Block / District officer</div>
                <div class="space"></div>
                <div class="row">Name:</div>
                <div class="row">Designation:</div>
                <div class="row">Office seal:</div>
                <div class="row">Date:</div>
            </div></td>
        </tr></table>
        {{-- 28-11-2026: when this form was downloaded for the school (kept with the record, drafts too) and the shared reference code --}}
        <div class="decl-note">Form downloaded: <b>{{ $inspection->declaration_last_at?->format('d-m-Y h:i A') ?? now()->format('d-m-Y h:i A') }}</b>@if ((int) $inspection->declaration_downloads > 1) (download {{ $inspection->declaration_downloads }}, first {{ $inspection->declaration_first_at?->format('d-m-Y h:i A') }})@endif · Inspection status: <b>{{ $inspection->status->label() }}</b>@if (! empty($refCode)) · Reference code: <b>{{ $refCode }}</b> (the same code is printed on the inspection report of this school)@endif</div>
        <div class="decl-note">After signing, scan this form as a PDF and attach it in the app: last step, <b>Declaration</b> → Attach signed PDF. The inspection cannot be submitted without it.</div>
    @endif
    </div>
@endif

@unless ($declaration)
<table class="sig"><tr>
    <td style="width:58%" class="muted">Date: {{ ($inspection->submitted_at ?? $generatedAt ?? now())->format('d M Y') }}</td>
    <td class="box"><div class="role">Signature of Inspecting Officer</div><b>{{ $inspection->officer->name }}</b><br><span class="muted">{{ $inspection->officer->designation_label }}</span></td>
</tr></table>
@endunless
</body>
</html>
