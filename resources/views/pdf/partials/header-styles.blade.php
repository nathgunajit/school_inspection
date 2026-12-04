{{--
    04-12-2026 (user request "PDF report header more attractive, elegant and clean, for all reports"): the CSS of the one
    shared PDF header / footer (pdf/partials/header). Include it inside each PDF view's <style>. DomPDF-safe: tables,
    DejaVu Sans, borders and backgrounds only. Each view sets @page { margin-top: 40mm } so the header (30 mm, from 5 mm
    below the page edge) never covers the content. $footerBottom / $footerHeight: where the footer sits in the bottom
    margin (default for a 20 mm margin); "Page X of Y" is stamped on the right by the controller (canvas page_text).
--}}
    header.ph { position: fixed; top: -35mm; left: 0; right: 0; height: 30mm; }
    .ph-band { height: 1.3mm; background: #1565c0; border-bottom: .5mm solid #1e9b4b; }
    .ph-main { margin-top: 1.6mm; }
    .ph-main td { vertical-align: middle; }
    .ph-logo { width: 24mm; text-align: center; }
    .ph-logo img { height: 15.5mm; }
    .ph-logo.ssa img { height: auto; width: 25mm; }
    .ph-center { text-align: center; padding: 0 2mm; }
    .ph-govt { font-size: 7.6pt; font-weight: bold; color: #475569; letter-spacing: 2.4pt; }
    .ph-ssa { font-size: 9.6pt; font-weight: bold; color: #1e7a3e; letter-spacing: .4pt; margin-top: .5mm; }
    .ph-title { font-size: 13.5pt; font-weight: bold; color: #0d47a1; letter-spacing: 1.5pt; margin-top: 1.1mm; }
    .ph-rule { margin-top: 1.5mm; height: .8mm; background: #1565c0; }
    .ph-rule-accent { height: .35mm; background: #f39223; width: 34mm; margin: 0 auto; }
    .ph-strip { margin-top: 1.3mm; font-size: 6.9pt; color: #475569; }
    .ph-strip td { padding: .7mm 2mm; background: #f1f5f9; vertical-align: middle; }
    .ph-strip .ph-sub { color: #334155; }
    .ph-strip .ph-chip { display: inline-block; margin-right: 2.2mm; }
    .ph-strip b { color: #0d47a1; }
    .ph-strip .ph-gen { text-align: right; white-space: nowrap; width: 46mm; }
    footer.pf { position: fixed; bottom: {{ $footerBottom ?? '-15mm' }}; left: 0; right: 0; height: {{ $footerHeight ?? '11mm' }}; font-size: 6.9pt; color: #64748b; border-top: .5px solid #cbd5e1; padding-top: 1.5mm; }
    footer.pf b { color: #1565c0; }
    footer.pf .pf-note { margin-top: .8mm; color: #475569; }
    footer.pf .pf-conf { margin-top: .8mm; font-weight: bold; color: #b91c1c; letter-spacing: 1.2pt; }
    footer.pf .pf-right { float: right; }
