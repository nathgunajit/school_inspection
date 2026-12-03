{{-- 27-11-2026: how the report is counted, for every report user. $how = CoverageReportService::howCounted() --}}
{{-- 03-12-2026: one Coverage figure: a school is covered when an inspection of it is submitted in the period (no visit distance) --}}
<p class="cov-how" role="note">
    <i class="bi bi-info-circle"></i>
    <span><b class="cov-how-title">How this report is counted:</b> It shows <b>{{ $how['period_name'] }} ({{ $how['period_dates'] }})</b>.
        A school counts as covered when an inspection of it is <b>submitted in this period</b>.</span>
</p>
