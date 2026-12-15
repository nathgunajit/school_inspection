{{--
    15-12-2026 (round 34, user request "Blank Inspection Form PDF design issue: find and fix it, display according to the
    question list" + "the School Inspection Report in the same design, like the inspection form"): the CSS of the one paper-form
    layout shared by the blank form (inspections/blank-form) and the filled report (inspections/pdf). Include it inside the
    view's <style>. DomPDF-safe: tables, borders and backgrounds only; text at least 8 pt, dark enough for an office printer.
    Every box is a table cell (DomPDF misplaces inline boxes against their label).
--}}
    /* Section heading: rounded blue number badge, title, count on the right, hairline with an orange accent */
    .h { margin: 6mm 0 1.4mm; page-break-after: avoid; }
    .h td { padding: 0; vertical-align: middle; }
    .h .n { width: 7mm; height: 7mm; background: #1565c0; color: #fff; text-align: center; font-size: 9.5pt; font-weight: bold; border-radius: 1.4mm; }
    .h .t { padding-left: 2.8mm; font-size: 11.5pt; font-weight: bold; color: #0d47a1; letter-spacing: .2pt; }
    .h .c { text-align: right; font-size: 7.8pt; color: #475569; }
    .h-rule { border-top: .6px solid #c9d8ee; margin: 0 0 2mm; }
    .h-rule:before { content: ''; display: block; width: 18mm; border-top: .8mm solid #f39223; margin-top: -.7mm; }
    .fnote { font-size: 8.2pt; color: #1f2937; margin: 0 0 2mm; padding: 1.4mm 2.4mm; background: #f5f8fd; border-left: .8mm solid #90b4e6; page-break-after: avoid; }
    .newpage { page-break-before: always; }
    .keep { page-break-inside: avoid; }

    /* Questions: one fixed-column table (No. / Question / Answer); the first row fixes the widths (DomPDF ignores colgroup) */
    .fq { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .fq tr { page-break-inside: avoid; }
    .fq td { vertical-align: top; }
    .fq tr.cols td { height: 0; padding: 0; border: 0; }
    .fq td.no { width: 8%; }
    .fq td.q { width: 54%; }
    .fq td.a { width: 38%; }
    .fq tr.qr > td { padding: 1.9mm 2mm; border-bottom: .6px solid #d5deea; }
    .fq tr.qr > td.no { font-weight: bold; color: #1565c0; font-size: 8.6pt; }
    .fq tr.qr > td.q { color: #111827; }
    .fq tr.blk > td { padding: 0; border: 0; }
    .fq .cond { font-size: 7.8pt; color: #334155; font-style: italic; margin-top: .6mm; }
    .fq .hint { font-size: 7.8pt; color: #334155; margin-top: .6mm; }
    .fq tr.grp > td { padding: 1.5mm 2.4mm; background: #e8f0fb; color: #0d47a1; font-weight: bold; font-size: 8.8pt; border-left: 1.2mm solid #1565c0; border-bottom: .6px solid #c9d8ee; }
    .fq tr.qr.na > td { color: #64748b; }
    .fq tr.qr.na > td.no { color: #94a3b8; }
    .req { color: #c62828; font-weight: bold; }

    /* Tick box + label as cells; a ticked box (filled form) shows ✔ */
    .chk { width: auto; border-collapse: separate; border-spacing: 0 .7mm; }
    .chk td { padding: 0; border: 0; vertical-align: middle; }
    .chk td.bxc { width: 4.2mm; height: 4.2mm; border: .9px solid #1f2937; background: #fff; text-align: center; font-size: 7.4pt; line-height: 4.2mm; font-weight: bold; color: #fff; }
    .chk td.bxc.on { background: #1565c0; border-color: #1565c0; }
    .chk td.ol { padding: 0 4mm 0 1.6mm; font-size: 8.8pt; color: #111827; white-space: nowrap; }
    .chk td.ol.on { font-weight: bold; color: #0d47a1; }
    .chk td.ol.on.tg { color: #166534; } .chk td.ol.on.tm { color: #9a4a00; } .chk td.ol.on.tb { color: #b42318; }
    .chk td.ol.off { color: #64748b; }
    .multi { font-size: 7.8pt; font-style: italic; color: #334155; margin-top: .4mm; }

    /* Number box (blank: empty; filled: the number) */
    .nb { width: auto; border-collapse: collapse; }
    .nb td.nbx { width: 24mm; height: 6.6mm; border: .9px solid #1f2937; background: #fff; padding: 0 2mm; font-size: 10.5pt; font-weight: bold; color: #0d47a1; vertical-align: middle; }
    /* Writing lines (blank) and written text (filled) */
    .txt { border-bottom: .8px solid #475569; height: 6.2mm; }
    .txtv { border-bottom: .6px solid #94a3b8; padding: .6mm 0 .8mm; font-weight: bold; color: #0f172a; }
    .rmk { font-size: 7.8pt; color: #334155; margin-top: 1mm; }
    .rmk .txt { height: 5.4mm; }
    .rmk-v { font-size: 7.8pt; color: #334155; font-style: italic; margin-top: 1mm; }
    .nans { font-size: 7.6pt; color: #94a3b8; font-style: italic; margin-top: .4mm; }
    .napp { display: inline-block; padding: .2mm 1.8mm; border-radius: 2mm; background: #eef2f6; color: #475569; font-size: 7.6pt; font-weight: bold; }

    /* Calculated boxes (CALC_BOXES, blank form), rows of the question table */
    .fq tr.calc > td { background: #eef4fb; border-top: .8px solid #90b4e6; border-bottom: .8px solid #90b4e6; padding: 1.9mm 2mm; }
    .fq tr.calc > td:first-child { border-left: .8px solid #90b4e6; }
    .fq tr.calc > td:last-child { border-right: .8px solid #90b4e6; }
    .fq tr.calc.hi > td { background: #e1ecfa; border-color: #1565c0; }
    .cl { font-weight: bold; color: #0d47a1; font-size: 9pt; }
    .cf { font-size: 7.8pt; color: #334155; }
    .fq tr.calc-cells > td { padding: 1.9mm 0; }
    .cells { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .cells td { border: .8px solid #90b4e6; }
    .cells td.ch { background: #e1ecfa; color: #0d47a1; font-weight: bold; font-size: 8.6pt; padding: 1.4mm 2mm; }
    .cells td.cc { background: #f5f8fd; padding: 1.6mm 2mm; vertical-align: top; }
    .cells .cf { margin-bottom: 1mm; }

    /* Row tables (absent teachers, classrooms, suggestions): light head with a blue rule; the head repeats on a new page */
    .ft { width: 100%; border-collapse: collapse; table-layout: fixed; margin-top: .4mm; }
    .ft th { background: #eef4fb; color: #0d47a1; text-align: left; font-size: 7.6pt; font-weight: bold; padding: 1.7mm 1.8mm; border: .6px solid #c9d8ee; border-bottom: .9px solid #1565c0; text-transform: uppercase; letter-spacing: .3pt; }
    .ft th.c, .ft td.c { text-align: center; }
    .ft td { border: .6px solid #c9d8ee; padding: 1.4mm 1.8mm; font-size: 8.4pt; color: #111827; vertical-align: top; word-wrap: break-word; }
    .ft td.sl { text-align: center; font-weight: bold; color: #1565c0; }
    .ft tr { page-break-inside: avoid; }
    .ft.blank > tbody > tr > td { height: 8mm; }
    .ft.blank.cls > tbody > tr > td { height: 10mm; }
    .ft tr.rm td { height: auto; font-size: 7.8pt; color: #334155; background: #fafcfe; }
    .ft.blank > tbody > tr.rm > td { height: 6mm; }
    .ft .chk td.ol { font-size: 8pt; padding-right: 1mm; white-space: normal; }
    .ft .wl { border-bottom: .6px solid #475569; height: 4.6mm; font-size: 7.6pt; font-weight: bold; color: #0d47a1; }
    .ft .wl.ecce { color: #9a3412; }
    .ft .small { font-size: 7.6pt; color: #475569; margin-top: .4mm; }
    /* Nested boxes keep their own look inside the row / question cells (DomPDF applies outer td rules to nested cells) */
    .ft .chk td, .fq .chk td, .cells .chk td { border: 0; height: auto; padding: 0; background: none; }
    .ft .chk td.bxc, .fq .chk td.bxc { width: 4.2mm; height: 4.2mm; border: .9px solid #1f2937; background: #fff; }
    .ft .chk td.bxc.on, .fq .chk td.bxc.on { background: #1565c0; border-color: #1565c0; }
    .ft .chk td.ol, .fq .chk td.ol { padding: 0 4mm 0 1.6mm; }
    .ft .chk td.ol { padding-right: 2.6mm; }
    .fq .nb td.nbx, .cells .nb td.nbx { width: 24mm; height: 6.6mm; border: .9px solid #1f2937; background: #fff; padding: 0 2mm; }
    .legend { font-size: 7.8pt; color: #1f2937; margin-top: 1.4mm; line-height: 1.6; }
    .legend b { color: #0d47a1; }
    .fempty { padding: 2mm 3mm; background: #f8fafc; border: .6px dashed #cbd5e1; border-radius: 1.4mm; color: #475569; font-size: 8.4pt; }
    .chk.ctr { margin: 0 auto; }
    .ft th.sub { font-size: 6.8pt; padding: 1.2mm .6mm; text-transform: none; letter-spacing: 0; }
    .ft.abs > tbody > tr > td { vertical-align: middle; }
