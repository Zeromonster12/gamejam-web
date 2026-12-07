@php($top = max(1, ...array_map(fn ($r) => $r['value'], $rows ?: [['value' => 0]])))
<ul class="bars">
  @foreach ($rows as $r)
    <li title="{{ $r['label'] }}: {{ $r['value'] }} {{ \App\Support\Sk::plural($r['value'], $unit) }}{{ ! empty($r['note']) ? ' ('.$r['note'].')' : '' }}">
      <span>{{ $r['label'] }}@if (! empty($r['note']))<span class="block muted">{{ $r['note'] }}</span>@endif</span>
      <span class="bar" aria-hidden="true"><span data-w="{{ round($r['value'] / $top * 100, 2) }}"></span></span>
      <span class="val">{{ $r['value'] }}</span>
    </li>
  @endforeach
</ul>
