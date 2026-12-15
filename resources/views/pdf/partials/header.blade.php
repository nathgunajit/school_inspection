{{--
    04-12-2026 (user request): the one PDF header and footer of every report (master lists, Coverage / Ranking / Network /
    Map / school lists through MasterPdf, the Ratings report, the inspection report and the blank form). Styles:
    pdf/partials/header-styles. Repeated on every page (position: fixed).
    15-12-2026 (round 43, user request "All PDF report header more attractive and add the project name"): the Samagra
    Shiksha logo on the left and the Government of Assam logo on the right, a three-colour band, one organisation line,
    the project name (config('app.name')) and the report title in a soft panel. Same 30 mm height.
    Vars: $logos (PdfLogos::all(), may be empty), $title, $subtitle (optional), $meta (optional [[label, value], …]: chips
    on the strip), $generatedAt (optional; the strip shows "Generated …" when given), $footerNote (optional line),
    $confidential (optional bool), $footerLeft / $footerRight (optional HTML to replace the footer's own text).
--}}
<header class="ph pdf-head">
    <table class="ph-band"><tr><td class="b1"></td><td class="b2"></td><td class="b3"></td></tr></table>
    <table class="ph-main"><tr>
        <td class="ph-logo ssa">@if (! empty($logos['ssa']))<img src="{{ $logos['ssa'] }}" alt="Samagra Shiksha">@endif</td>
        <td class="ph-center">
            <div class="ph-govt">GOVERNMENT OF ASSAM <span class="ph-dot">&#8226;</span> <span class="ph-ssa">SAMAGRA SHIKSHA AXOM</span></div>
            <div class="ph-app">{{ config('app.name') }}</div>
            <div class="ph-title-box"><div class="ph-title">{{ mb_strtoupper($title) }}</div></div>
        </td>
        <td class="ph-logo">@if (! empty($logos['assam']))<img src="{{ $logos['assam'] }}" alt="Government of Assam">@endif</td>
    </tr></table>
    <table class="ph-strip"><tr>
        <td class="ph-sub">
            @if (! empty($subtitle))<span class="ph-chip">{{ $subtitle }}</span>@endif
            @foreach ($meta ?? [] as [$label, $value])<span class="ph-chip">{{ $label }} <b>{{ $value }}</b></span>@endforeach
            @if (empty($subtitle) && empty($meta))<span class="ph-chip">{{ config('app.name') }}</span>@endif
        </td>
        @if (! empty($generatedAt))<td class="ph-gen">Generated <b>{{ $generatedAt->format('d-m-Y H:i') }}</b></td>@endif
    </tr></table>
</header>
<footer class="pf">
    @if (! empty($footerRight))<span class="pf-right">{!! $footerRight !!}</span>@endif
    @if (! empty($footerLeft)){!! $footerLeft !!}@else<b>{{ config('app.name') }}</b> · Samagra Shiksha Axom @endif
    @if (! empty($footerNote))<div class="pf-note">{{ $footerNote }}</div>@endif
    @if (! empty($confidential))<div class="pf-conf">CONFIDENTIAL · FOR OFFICIAL USE ONLY</div>@endif
</footer>
