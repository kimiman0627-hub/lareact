<!DOCTYPE html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0" />
        <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
        <link rel="icon" type="image/png" sizes="256x256" href="/favicon-256.png" />
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png" />
        <link rel="apple-touch-icon" sizes="180x180" href="/favicon-apple.png" />
        <link rel="alternate icon" href="/favicon.ico" />
        <meta name="robots" content="index, follow" />
        <meta name="google-adsense-account" content="ca-pub-2524436697997672" />
        <meta property="og:locale" content="ko_KR" />
        <meta property="og:site_name" content="{{ config('app.name') }}" />
        @php $kakaoKey = $siteSettings['kakao_js_key'] ?? config('config.kakao_js_key', '') @endphp
        @if($kakaoKey)
        <meta name="kakao-key" content="{{ $kakaoKey }}" />
        @endif
        {{-- 검색로봇(네이버 등)은 JS 를 실행하지 않으므로 제목·설명·OG 태그를 서버에서 먼저 출력.
             inertia 속성이 있어 화면이 뜬 뒤에는 각 페이지의 <Head> 가 이 태그들을 교체한다. --}}
        @php
            $seo = (array) ($page['props']['seo'] ?? []);
            $seoTitle = (string) ($seo['title'] ?? config('app.name') . ' | 커뮤니티 포털');
            $seoDesc = (string) ($seo['description'] ?? '다양한 주제의 게시글을 읽고 쓰는 커뮤니티 포털입니다. 유머, 연예, 스포츠, 게임, 주식 등 다양한 카테고리의 인기 게시글을 만나보세요.');
            $seoUrl = (string) ($seo['canonical'] ?? url()->current());
            $seoType = (string) ($seo['ogType'] ?? 'website');
            $seoImage = $seo['ogImage'] ?? null;
        @endphp
        <title inertia>{{ $seoTitle }}</title>
        <meta name="description" content="{{ $seoDesc }}" inertia />
        <link rel="canonical" href="{{ $seoUrl }}" inertia />
        <meta property="og:type" content="{{ $seoType }}" inertia />
        <meta property="og:title" content="{{ $seoTitle }}" inertia />
        <meta property="og:description" content="{{ $seoDesc }}" inertia />
        <meta property="og:url" content="{{ $seoUrl }}" inertia />
        @if($seoImage)
        <meta property="og:image" content="{{ $seoImage }}" inertia />
        @endif
        <meta name="twitter:card" content="{{ $seoImage ? 'summary_large_image' : 'summary' }}" inertia />
        <meta name="twitter:title" content="{{ $seoTitle }}" inertia />
        <meta name="twitter:description" content="{{ $seoDesc }}" inertia />
        @inertiaHead
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/service.tsx'])
        @if(!empty($siteSettings['head_code']))
            {!! $siteSettings['head_code'] !!}
        @endif
    </head>
    <body class="overflow-x-hidden">
        @inertia
        @if(!empty($siteSettings['footer_code']))
            {!! $siteSettings['footer_code'] !!}
        @endif
    </body>
</html>
