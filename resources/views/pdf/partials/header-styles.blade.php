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
--}}
    header.ph { position: fixed; top: -35mm; left: 0; right: 0; height: 30mm; }
    .ph-band { height: 1mm; background: #0d47a1; border-bottom: .6mm solid #1e9b4b; }
    .ph-main { margin-top: 1.6mm; }
    .ph-main td { vertical-align: middle; }
    .ph-logo { width: 24mm; text-align: center; }
    .ph-logo img { height: 15.5mm; }
    .ph-logo.ssa img { height: auto; width: 25mm; }
    .ph-center { text-align: center; padding: 0 2mm; }
    .ph-govt { font-size: 6.8pt; font-weight: bold; color: #64748b; letter-spacing: 1.8pt; }
    .ph-ssa { font-size: 8.8pt; font-weight: bold; color: #1e7a3e; letter-spacing: .3pt; margin-top: .3mm; }
    .ph-title { font-size: 15pt; font-weight: bold; color: #0b2a5b; letter-spacing: .5pt; margin-top: 1.4mm; line-height: 1.15; }
    .ph-rule { margin-top: 1.5mm; height: .45mm; background: #c9d8ee; }
    .ph-rule-accent { height: .7mm; background: #f39223; width: 28mm; margin: -.55mm auto 0; }
    .ph-strip { margin-top: 1.3mm; font-size: 7.1pt; color: #334155; }
    .ph-strip td { padding: 1mm 2.4mm; background: #f7f9fc; border: .4px solid #e6ecf4; vertical-align: middle; }
    .ph-strip .ph-sub { color: #1e293b; }
    .ph-strip .ph-chip { display: inline-block; margin-right: 1.6mm; padding: .2mm 1.8mm; border-radius: 2mm; background: #fff; border: .4px solid #dbe3ef; }
    .ph-strip b { color: #0d47a1; }
    .ph-strip .ph-gen { text-align: right; white-space: nowrap; width: 46mm; }
    footer.pf { position: fixed; bottom: {{ $footerBottom ?? '-15mm' }}; left: 0; right: 0; height: {{ $footerHeight ?? '11mm' }}; font-size: 6.9pt; color: #64748b; border-top: .4px solid #dbe3ef; padding-top: 1.6mm; }
    footer.pf b { color: #1565c0; }
    footer.pf .pf-note { margin-top: .8mm; color: #475569; }
    footer.pf .pf-conf { margin-top: .8mm; font-weight: bold; color: #b91c1c; letter-spacing: 1.2pt; }
    footer.pf .pf-right { float: right; }
