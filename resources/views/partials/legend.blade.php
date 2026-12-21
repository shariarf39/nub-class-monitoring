{{--
    Colour key. $items: list of [swatch, label] where swatch is
      ['style' => 'background:…'] | ['class' => 'css classes'] | ['html' => '<span …>…</span>'] (trusted markup only)
    Optional $title (default "Colour key"), $class (wrapper classes).
--}}
<div class="legend-row {{ $class ?? '' }}">
    <span class="lg-title">{{ $title ?? 'Colour key' }}:</span>
    @foreach($items as [$sw, $label])
        <span>
            @if(isset($sw['html'])){!! $sw['html'] !!}
            @else<i class="lg-sw {{ $sw['class'] ?? '' }}" style="{{ $sw['style'] ?? '' }}"></i>@endif
            {{ $label }}
        </span>
    @endforeach
</div>
