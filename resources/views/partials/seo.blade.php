{{-- 08-12-2026 (user request): browser tab title + SEO tags for every page (app, portal and error layouts).
     $pageTitle = the page's own title. Uses only config() / url() / asset(), so it also works on error pages. --}}
@php
    $seoSite = config('app.page_title');
    $seoTitle = trim(($pageTitle ?? '') !== '' ? $pageTitle.' · '.$seoSite : $seoSite);
    $seo = config('app.seo', []);
    $seoImage = str_replace(' ', '%20', asset('logo/SSA LOGO.png'));
    $seoUrl = url()->current();
@endphp
<title>{{ $seoTitle }}</title>
<meta name="description" content="{{ $seo['description'] ?? '' }}">
<meta name="keywords" content="{{ $seo['keywords'] ?? '' }}">
<meta name="author" content="{{ $seo['author'] ?? '' }}">
<meta name="robots" content="index, follow">
<meta name="application-name" content="{{ config('app.name') }}">
<meta name="apple-mobile-web-app-title" content="{{ config('app.short_name') }}">
<link rel="canonical" href="{{ $seoUrl }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ $seoSite }}">
<meta property="og:title" content="{{ $seoTitle }}">
<meta property="og:description" content="{{ $seo['description'] ?? '' }}">
<meta property="og:url" content="{{ $seoUrl }}">
<meta property="og:image" content="{{ $seoImage }}">
<meta property="og:image:alt" content="Samagra Shiksha Axom (SSA) logo">
<meta property="og:locale" content="en_IN">
<meta name="twitter:card" content="summary">
<meta name="twitter:title" content="{{ $seoTitle }}">
<meta name="twitter:description" content="{{ $seo['description'] ?? '' }}">
<meta name="twitter:image" content="{{ $seoImage }}">
