@php
  $adult = (int) config('gamejam.ages.adult');
  $minor = $p['age'] < $adult;
  $focusLabels = config('gamejam.focus_labels');
@endphp
<div class="person">
  <div class="head">
    <span class="name">{{ $p['firstName'] }} {{ $p['lastName'] }}</span>
    @if ($p['isLeader'])<span class="badge b-lime">kapitán</span>@endif
    @if ($p['origin'] === 'solo')<span class="badge b-violet">sólo</span>@endif
    @if ($minor)<span class="badge b-pink">&lt;{{ $adult }}</span>@endif
    @if ($p['allergies'])<span class="badge b-gold">alergie</span>@endif
  </div>
  <dl class="kv">
    <dt>Vek</dt>
    <dd>{{ $p['age'] }}</dd>
    <dt>Škola</dt>
    <dd>{{ $p['schoolName'] }} <span class="muted">({{ config('gamejam.school_type_labels')[$p['schoolType']] ?? $p['schoolType'] }})</span></dd>
    <dt>Zameranie</dt>
    <dd>
      {{ implode(', ', array_map(fn ($f) => $focusLabels[$f] ?? $f, $p['focus'])) }}
      @if ($p['focusNote'])<span class="block muted">{{ $p['focusNote'] }}</span>@endif
    </dd>
    <dt>E-mail</dt>
    <dd>@if ($p['email'])<a href="mailto:{{ $p['email'] }}">{{ $p['email'] }}</a>@else — @endif</dd>
    <dt>Alergie</dt>
    <dd @class(['pre', 'c-gold' => $p['allergies']])>{{ $p['allergies'] ?? '—' }}</dd>
    @if ($minor)
      <dt>Zástupca</dt>
      <dd>
        {{ $p['guardianName'] ?? '—' }}
        @if ($p['guardianContact'])<span class="block">{{ $p['guardianContact'] }}</span>@endif
        <span @class(['block', 'c-lime' => $p['guardianConsent'], 'c-pink' => ! $p['guardianConsent']])>
          {{ $p['guardianConsent'] ? 'súhlas udelený vo formulári' : 'chýba súhlas' }} – na mieste treba podpísaný súhlas
        </span>
      </dd>
    @endif
  </dl>
</div>
