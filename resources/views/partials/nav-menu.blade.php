{{-- The header menu: settings nav_menu. On phones the items marked "mobile": false are hidden. --}}
@foreach ($items as $item)
@php($kids = $item['children'] ?? [])
@php($current = $item['url'] !== '/' && $on($item['url']) || $item['url'] === '/' && ! $kids && $on('/'))
@if ($kids)
<li @class(['gt-menu__item', 'gt-menu__item--parent', $item['class'] ?? null, 'gt-desk-only' => ($item['mobile'] ?? true) === false, 'is-current' => $current || $on(...array_column($kids, 'url'))])>
	<a href="{{ $item['url'] }}" class="gt-menu__link" @if($current) aria-current="page" @endif>{{ $item['label'] }}</a>
	<button class="gt-menu__toggle" type="button" aria-expanded="false" aria-label="{{ $item['label'] }} menu"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></button>
	<ul class="gt-sub">
@foreach ($kids as $kid)
		<li><a href="{{ $kid['url'] }}" @if($on($kid['url'])) aria-current="page" @endif>{{ $kid['label'] }}</a></li>
@endforeach
	</ul>
</li>
@else
<li @class(['gt-menu__item', $item['class'] ?? null, 'gt-desk-only' => ($item['mobile'] ?? true) === false, 'is-current' => $current])><a href="{{ $item['url'] }}" class="gt-menu__link" @if($current) aria-current="page" @endif>{{ $item['label'] }}</a></li>
@endif
@endforeach
