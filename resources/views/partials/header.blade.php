@php
    // The page being shown, as the menu links write it: / or /about-us/
    $here = trim(request()->path(), '/');
    $here = $here === '' ? '/' : '/'.$here.'/';
    $on = fn (string ...$urls) => in_array($here, $urls, true);
    $cta = setting('header_cta', ['label' => '', 'url' => '/']);
@endphp
{{-- Site header (styles: public/css/theme.css, behaviour: public/js/theme.js). Menu, top bar and
     button come from settings: nav_menu, topbar_html, header_cta. --}}
@if (setting('topbar_html'))
<div class="gt-topbar"><div class="gt-topbar__in">{!! setting('topbar_html') !!}</div></div>
@endif
<header class="gt-header" id="masthead">
	<div class="gt-header__in">
		<a href="/" class="gt-logo" rel="home" @if($on('/')) aria-current="page" @endif><img width="205" height="48" src="/images/2026/07/cropped-glowth-logo-transparent-205x48.png" srcset="/images/2026/07/cropped-glowth-logo-transparent-205x48.png 205w, /images/2026/07/cropped-glowth-logo-transparent-410x95.png 410w" sizes="160px" alt="Glowth" decoding="async"></a>
		<nav class="gt-nav" id="gt-nav" aria-label="Primary">
			<ul class="gt-menu">
@include('partials.nav-menu', ['items' => setting('nav_menu', [])])
			</ul>
			@if ($cta['label'])
			<a class="gt-btn gt-btn--primary gt-nav__cta" href="{{ $cta['url'] }}"><span>{{ $cta['label'] }}</span></a>
			@endif
		</nav>
		@if ($cta['label'])
		<a class="gt-btn gt-btn--primary gt-header__cta" href="{{ $cta['url'] }}"><span>{{ $cta['label'] }}</span></a>
		@endif
		<button class="gt-burger" type="button" aria-expanded="false" aria-controls="gt-nav" aria-label="Open menu"><span></span><span></span><span></span></button>
	</div>
</header>
