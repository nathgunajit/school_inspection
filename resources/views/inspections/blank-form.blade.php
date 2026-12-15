{{-- Modification V11 item 2: printable blank inspection form for a school with no internet.
     The officer fills it on paper and enters it in the app later. Vars: $school, $steps, $logos, $photoLabels ($questions is
     no longer read: the sections take the question list from QuestionnaireDefinition).
     23-11-2026: it follows the questionnaire as the app shows it (questions, options, conditions, group headings, notes,
     calculated boxes all from QuestionnaireDefinition).
     15-12-2026 (round 34, user request "Blank Inspection Form PDF design issue, find and fix it; display according to the
     question list"): rebuilt on the shared paper-form partials (partials/form/*, also used by the filled report):
     - numbering = the app's step numbers (1–6, Fund Details out) and {step}.{n} in the order of the question list;
     - one look with the report (rounded number badge + orange rule, light-blue group bands, light table heads, blue ticks);
     - page breaks: no hand-tuned page fill; every row, group block and short table is kept whole, a heading stays with its
       first row, and only Class Room Performance starts a page (10 absent-teacher rows, 7 classroom rows).
     Every box is a table cell (DomPDF misplaces inline boxes); text at least 8 pt and dark for an office / mono printer. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Inspection form (blank) · {{ $school->udise_code }} · {{ config('app.name') }}</title>
<style>
    @page { margin: 40mm 13mm 20mm 13mm; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #111827; line-height: 1.35; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: middle; }
    @include('pdf.partials.header-styles') {{-- 04-12-2026: the shared header / footer --}}
    .pg:after { content: counter(page); }

    /* School details */
    .sc { border: .6px solid #c9d8ee; border-left: 1.4mm solid #1565c0; }
    .sc td { border: .6px solid #c9d8ee; padding: 1.6mm 2.4mm; vertical-align: top; }
    .lbl { font-size: 7.4pt; text-transform: uppercase; letter-spacing: .6pt; color: #475569; font-weight: bold; }
    .val { font-size: 10pt; font-weight: bold; color: #0f172a; margin-top: .5mm; }
    .line { border-bottom: .8px solid #475569; height: 6mm; }

    /* How to fill */
    .how { margin-top: 2.6mm; border: .6px solid #c9d8ee; }
    .how td { padding: 1.6mm 2.4mm; font-size: 8.2pt; color: #111827; vertical-align: middle; }
    .how td.t { font-weight: bold; width: 22mm; background: #eef4fb; color: #0d47a1; }

    /* 15-12-2026 (round 34): the questions, row tables and headings are the shared paper-form layout (partials/form) */
    @include('inspections.partials.form.styles')

    .sig { margin-top: 10mm; page-break-inside: avoid; }
    .sig td { padding-top: 12mm; width: 50%; }
    .sig .ln { border-top: .8px solid #111827; padding-top: 1mm; font-size: 8.5pt; color: #111827; width: 72mm; }
</style>
</head>
<body>
{{-- Background on every page (23-11-2026): faint SSA logo, title and SSA, ASSAM --}}
@include('inspections.partials.pdf-watermark', ['logo' => $logos['ssa'] ?? null, 'title' => 'SCHOOL INSPECTION FORM', 'top' => 92])
@include('pdf.partials.header', ['title' => 'SCHOOL INSPECTION FORM', 'logos' => $logos ?? [], 'generatedAt' => now(),
    'subtitle' => 'Paper copy for use without internet · enter it in the app when the network is back',
    'footerLeft' => 'School '.e($school->name).' · UDISE '.e($school->udise_code),
    'footerRight' => 'Page <span class="pg"></span> · <span class="req">*</span> required in the app'])

<table class="sc">
    <tr><td colspan="2"><div class="lbl">School</div><div class="val">{{ $school->name }}</div></td>
        <td><div class="lbl">UDISE code</div><div class="val">{{ $school->udise_code }}</div></td>
        <td><div class="lbl">Cluster</div><div class="val">{{ $school->cluster?->label ?? '—' }}</div></td></tr>
    <tr><td><div class="lbl">District</div><div class="val">{{ $school->district?->label ?? '—' }}</div></td>
        <td><div class="lbl">Block</div><div class="val">{{ $school->block?->label ?? '—' }}</div></td>
        <td><div class="lbl">Date of inspection</div><div class="line"></div></td>
        <td><div class="lbl">Time</div><div class="line"></div></td></tr>
    <tr><td colspan="2"><div class="lbl">Inspecting officer</div><div class="line"></div></td>
        <td colspan="2"><div class="lbl">Designation</div><div class="line"></div></td></tr>
</table>

<table class="how"><tr>
    <td class="t">How to fill</td>
    <td>Tick one box per question (✓) · write numbers in the boxes · shaded rows are totals: add up and write ·
        write remarks on the line under the question · <span class="req">*</span> must be answered</td>
</tr></table>

{{-- 15-12-2026 (round 34): every step through the shared paper-form section (numbered as the app shows it, Fund Details out);
     only Class Room Performance starts a new page --}}
@foreach ($steps as $n => $meta)
    @include('inspections.partials.form.section', ['n' => $n, 'meta' => $meta, 'answers' => null, 'school' => $school,
        'photoLabels' => $photoLabels, 'newpage' => $n === 4])
@endforeach

<table class="sig"><tr>
    <td><div class="ln">Signature of the inspecting officer</div></td>
    <td><div class="ln">Signature of the Head of the school</div></td>
</tr></table>
</body>
</html>
