{{--
    04-12-2026 (user request "PDF report header more attractive, elegant and clean, for all reports"): the CSS of the one
    shared PDF header / footer (pdf/partials/header). Include it inside each PDF view's <style>. DomPDF-safe: tables,
    DejaVu Sans, borders and backgrounds only. Each view sets @page { margin-top: 40mm } so the header (30 mm, from 5 mm
    below the page edge) never covers the content. $footerBottom / $footerHeight: where the footer sits in the bottom
    margin (default for a 20 mm margin); "Page X of Y" is stamped on the right by the controller (canvas page_text).
    05-12-2026 (user request "PDF reports more attractive, clean and elegant"): a slimmer two-tone band, softer strip with
    pill chips, lighter footer rule.
    10-12-2026 (user request "PDF page headings more clear"): the report title is larger and darker and reads as words (less
    letter spacing), the orange accent sits right under it; the Government / Samagra lines are quieter; the strip chips
    have darker labels. Same 30 mm height.
    15-12-2026 (round 43, user request "All PDF report header more attractive, with the project name"): a blue / green /
    orange band, the Samagra Shiksha logo left and the Government of Assam logo right, one organisation line, the project
    name, the title in a soft blue panel with an orange underline, the strip with a blue edge. Same 30 mm height.
--}}
    header.ph { position: fixed; top: -35mm; left: 0; right: 0; height: 30mm; }
    .ph-band { width: 100%; border-collapse: collapse; }
    .ph-band td { height: 1.3mm; padding: 0; font-size: 1pt; line-height: 1pt; }
    .ph-band .b1 { width: 62%; background: #0d47a1; }
    .ph-band .b2 { width: 24%; background: #1e9b4b; }
    .ph-band .b3 { width: 14%; background: #f39223; }
    .ph-main { width: 100%; margin-top: 1.4mm; border-collapse: collapse; }
    .ph-main td { vertical-align: middle; }
    .ph-logo { width: 25mm; text-align: center; }
    .ph-logo img { height: 15mm; }
    .ph-logo.ssa img { height: auto; width: 23mm; }
    .ph-center { text-align: center; padding: 0 2mm; }
    .ph-govt { font-size: 6.4pt; font-weight: bold; color: #64748b; letter-spacing: 1.4pt; }
    .ph-govt .ph-ssa { color: #1e7a3e; }
    .ph-govt .ph-dot { color: #f39223; }
    .ph-app { font-size: 10pt; font-weight: bold; color: #1565c0; letter-spacing: .3pt; margin-top: .6mm; }
    .ph-title-box { margin: 1.1mm 6mm 0; padding: .9mm 4mm 1mm; background: #eef4fc; border: .4px solid #d3e1f4;
        border-bottom: .8mm solid #f39223; border-radius: 1.6mm; }
    .ph-title { font-size: 13.5pt; font-weight: bold; color: #0b2a5b; letter-spacing: .4pt; line-height: 1.15; }
    .ph-strip { width: 100%; margin-top: 1.6mm; font-size: 7.1pt; color: #334155; border-collapse: collapse; }
    .ph-strip td { padding: 1mm 2.4mm; background: #f7f9fc; border-top: .4px solid #dbe3ef; border-bottom: .4px solid #dbe3ef; vertical-align: middle; }
    .ph-strip .ph-sub { color: #1e293b; border-left: .8mm solid #1565c0; }
    .ph-strip .ph-chip { display: inline-block; margin-right: 1.6mm; padding: .2mm 1.8mm; border-radius: 2mm; background: #fff; border: .4px solid #dbe3ef; }
    .ph-strip b { color: #0d47a1; }
    .ph-strip .ph-gen { text-align: right; white-space: nowrap; width: 46mm; }
    footer.pf { position: fixed; bottom: {{ $footerBottom ?? '-15mm' }}; left: 0; right: 0; height: {{ $footerHeight ?? '11mm' }}; font-size: 6.9pt; color: #64748b; border-top: .4px solid #dbe3ef; padding-top: 1.6mm; }
    footer.pf b { color: #1565c0; }
    footer.pf .pf-note { margin-top: .8mm; color: #475569; }
    footer.pf .pf-conf { margin-top: .8mm; font-weight: bold; color: #b91c1c; letter-spacing: 1.2pt; }
    footer.pf .pf-right { float: right; }
