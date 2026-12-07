<div @class(['stat', 'hot' => ($accent ?? false) && is_int($value) && $value > 0])>
  <dt>
    @isset($href)
      <a href="{{ $href }}">{{ $label }} <span aria-hidden="true">→</span></a>
    @else
      {{ $label }}
    @endisset
  </dt>
  <dd data-testid="{{ $testId ?? '' }}">{{ $value }}</dd>
</div>
