{{-- Site footer (styles: public/css/theme.css). Columns, tagline, contact details and copyright
     come from settings: footer_columns, footer_tagline, phone, email, address, whatsapp, copyright. --}}
<footer class="gt-footer">
	<div class="gt-footer__in">
		<div class="gt-footer__brand">
			<a href="/" class="gt-footer__logo"><img loading="lazy" width="300" height="80" src="/images/2026/07/glowth-logo-white-e1785237106441-300x80.png" srcset="/images/2026/07/glowth-logo-white-e1785237106441-300x80.png 300w, /images/2026/07/glowth-logo-white-e1785237106441-768x204.png 768w" sizes="170px" alt="Glowth"></a>
			<p class="gt-footer__tag">{{ setting('footer_tagline') }}</p>
			@if (setting('whatsapp'))
			<a class="gt-footer__wa" href="https://wa.me/{{ setting('whatsapp') }}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12.05 2a9.9 9.9 0 0 0-8.5 14.95L2 22l5.2-1.5A9.9 9.9 0 1 0 12.05 2zm5.42 12.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.16-.17.2-.35.22-.64.08-.3-.15-1.26-.46-2.39-1.48-.88-.79-1.48-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.07c.15.2 2.1 3.2 5.08 4.49 2.5 1.08 3 .87 3.57.82.57-.06 1.76-.72 2-1.41.25-.7.25-1.29.18-1.41-.08-.13-.28-.2-.57-.35z"/></svg><span>Chat on WhatsApp</span></a>
			@endif
		</div>
@foreach (setting('footer_columns', []) as $col)
		<div class="gt-footer__col">
			<p class="gt-footer__title">{{ $col['title'] }}</p>
			<ul>
@foreach ($col['links'] as $link)
				<li><a href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>
@endforeach
			</ul>
		</div>
@endforeach
		<div class="gt-footer__col gt-footer__contact">
			<p class="gt-footer__title">Contact Us</p>
			<ul>
				<li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.45.57 3.57a1 1 0 0 1-.25 1z"/></svg><span><small>Phone Number</small><a href="tel:{{ setting('phone') }}">{{ setting('phone') }}</a></span></li>
				<li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zm8 7.2L4.8 7v10.2h14.4V7z"/></svg><span><small>Email</small>@php($mail = implode('', array_map(fn ($c) => '&#'.ord($c).';', str_split(strtolower((string) setting('email'))))))<a href="&#109;&#97;&#105;&#108;&#116;&#111;&#58;{!! $mail !!}">{!! $mail !!}</a></span></li>
				<li><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5z"/></svg><span><small>Office</small>{{ setting('address') }}</span></li>
			</ul>
		</div>
	</div>
	<div class="gt-footer__bar">
		<p>{{ setting('copyright') }}</p>
		<p class="gt-footer__legal"><a href="/privacy-policy/">Privacy Policy</a><a href="/terms-of-service/">Terms of Service</a><a href="/contact-us/">Contact</a></p>
	</div>
</footer>
