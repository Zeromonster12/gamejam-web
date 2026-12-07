@extends('admin.layout', ['title' => 'Prehľad'])

@php
  $adult = (int) config('gamejam.ages.adult');
  $min = (int) config('gamejam.team.min');
  $max = (int) config('gamejam.team.max');
  $totals = $d['totals'];
  $health = $d['teamHealth'];
  $PLAYERS = ['hráč', 'hráči', 'hráčov'];
  $TEAMS = ['tím', 'tímy', 'tímov'];
  $SCHOOLS = ['škola', 'školy', 'škôl'];
  $UNASSIGNED = ['nepriradený', 'nepriradení', 'nepriradených'];
  $signups = $d['signups'];
  $peak = null;
  foreach ($signups['buckets'] as $b) {
      if ($peak === null || $b['count'] > $peak['count']) {
          $peak = $b;
      }
  }
  $chartMax = max(1, ...array_map(fn ($b) => $b['count'], $signups['buckets'] ?: [['count' => 0]]));
@endphp

@section('body')
<main class="wrap">
  <header class="top">
    <div>
      <p class="kicker">{{ config('gamejam.event_name') }}</p>
      <h1>Prehľad</h1>
      <p class="small muted">Súhrn registrácií pre organizátorov, aktuálny k času načítania stránky.</p>
    </div>
    <nav aria-label="Admin navigácia" class="nav">
      <a href="/admin" class="btn" data-testid="back-to-admin">← Správa tímov</a>
      <a href="/admin/export?type=diet" class="btn">Export strava/alergie</a>
    </nav>
  </header>

  <section aria-labelledby="kpi-h">
    <h2 id="kpi-h" class="sr-only">Kľúčové čísla</h2>
    <dl class="stats" data-testid="insights-stats">
      @include('admin.partials.stat', ['label' => 'Hráči', 'value' => $totals['participants'], 'testId' => 'ins-participants'])
      @include('admin.partials.stat', ['label' => 'Tímy', 'value' => $totals['teams'], 'testId' => 'ins-teams'])
      @include('admin.partials.stat', ['label' => 'Nepriradení sólisti', 'value' => $totals['unassigned'], 'accent' => true, 'href' => '/admin#solo', 'testId' => 'ins-unassigned'])
      @include('admin.partials.stat', ['label' => "Tímy pod minimom (< {$min})", 'value' => $health['belowMin'], 'accent' => true, 'testId' => 'ins-below-min'])
      @include('admin.partials.stat', ['label' => 'Priemerná veľkosť tímu', 'value' => $health['avgSize'] === null ? '—' : \App\Support\Sk::num($health['avgSize'])])
      @include('admin.partials.stat', ['label' => "Mladiství (< {$adult})", 'value' => $totals['minors'], 'href' => '#mladistvi', 'testId' => 'ins-minors'])
      @include('admin.partials.stat', ['label' => 'S alergiami / stravou', 'value' => $totals['allergies'], 'href' => '#alergie', 'testId' => 'ins-allergies'])
      @include('admin.partials.stat', ['label' => 'Bez e-mailu', 'value' => $totals['withoutEmail'], 'testId' => 'ins-no-email'])
    </dl>
  </section>

  <section id="alergie" aria-labelledby="alergie-h" class="stack" data-testid="allergies">
    <h2 id="alergie-h">Strava a alergie <span class="muted">({{ count($d['allergies']['people']) }})</span></h2>
    <p class="small muted prose">Údaje o zdraví – len pre organizátorov a catering. Pre catering použi „Export strava/alergie“ (bez kontaktov), snímky obrazovky ďalej neposielaj.</p>
    @if (count($d['allergies']['people']) === 0)
      <p class="small muted">Nikto zatiaľ neuviedol alergie ani špeciálnu stravu.</p>
    @else
      @if (count($d['allergies']['items']) > 0)
        <div>
          <h3>Najčastejšie položky (orientačne podľa textu)</h3>
          <ul class="chips" data-testid="allergy-items">
            @foreach (array_slice($d['allergies']['items'], 0, 20) as $i)
              <li>{{ $i['label'] }} <span class="px c-gold">×{{ $i['count'] }}</span></li>
            @endforeach
          </ul>
        </div>
      @endif
      <div class="tablewrap">
        <table data-testid="allergies-table">
          <thead><tr><th scope="col">Hráč</th><th scope="col">Tím</th><th scope="col">Vek</th><th scope="col">Alergie / strava</th></tr></thead>
          <tbody>
            @foreach ($d['allergies']['people'] as $p)
              <tr>
                <td class="nowrap"><strong>{{ $p['firstName'] }} {{ $p['lastName'] }}</strong></td>
                <td>@if ($p['teamName']){{ $p['teamName'] }}@else<span class="muted">nepriradený</span>@endif</td>
                <td>{{ $p['age'] }} @if ($p['age'] < $adult)<span class="badge b-pink">&lt;{{ $adult }}</span>@endif</td>
                <td class="pre c-gold">{{ $p['allergies'] }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>

  <section aria-labelledby="coverage-h" class="stack" data-testid="coverage">
    <h2 id="coverage-h">Pokrytie rolí v tímoch</h2>
    <p class="small muted prose">Koľko členov tímu uviedlo dané zameranie. Ružová <strong class="c-pink">0</strong> znamená, že rola v tíme chýba. Spodný riadok ukazuje nepriradených sólistov, ktorí by ju vedeli doplniť.</p>
    @if (count($d['coverage']['teams']) === 0)
      <p class="small muted">Zatiaľ žiadne tímy.</p>
    @else
      <div class="tablewrap">
        <table>
          <thead>
            <tr>
              <th scope="col">Tím</th>
              <th scope="col" class="num">Hráči</th>
              @foreach ($d['coverage']['roles'] as $r)<th scope="col" class="ctr">{{ $r['label'] }}</th>@endforeach
            </tr>
          </thead>
          <tbody>
            @foreach ($d['coverage']['teams'] as $t)
              <tr data-testid="coverage-row" data-team-name="{{ $t['name'] }}">
                <th scope="row">{{ $t['name'] }}</th>
                <td @class(['num', 'c-pink' => $t['size'] < $min]) @if ($t['size'] < $min) title="pod minimom" @endif>{{ $t['size'] }}/{{ $max }}</td>
                @foreach ($d['coverage']['roles'] as $r)
                  <td class="ctr" data-role="{{ $r['key'] }}">
                    @if ($t['counts'][$r['key']] > 0)
                      {{ $t['counts'][$r['key']] }}
                    @else
                      <strong @class(['c-pink' => $t['size'] > 0, 'c-dim' => $t['size'] === 0])>0</strong><span class="sr-only"> – chýba</span>
                    @endif
                  </td>
                @endforeach
              </tr>
            @endforeach
          </tbody>
          <tfoot>
            <tr>
              <th scope="row" colspan="2">Tímov bez tejto roly</th>
              @foreach ($d['coverage']['roles'] as $r)
                @php($n = $d['coverage']['summary'][$r['key']]['teamsMissing'])
                <td @class(['ctr', 'c-pink' => $n > 0])>{{ $n }}</td>
              @endforeach
            </tr>
            <tr>
              <th scope="row" colspan="2">Nepriradení s touto rolou</th>
              @foreach ($d['coverage']['roles'] as $r)
                @php($n = $d['coverage']['summary'][$r['key']]['unassigned'])
                <td @class(['ctr', 'c-lime' => $n > 0])>{{ $n }}</td>
              @endforeach
            </tr>
          </tfoot>
        </table>
      </div>
    @endif
  </section>

  <div class="charts">
    <section aria-labelledby="focus-h" class="stack" data-testid="focus-chart">
      <h2 id="focus-h">Zameranie hráčov</h2>
      <p class="small muted">Hráč môže mať viac zameraní, súčet preto nesedí s počtom hráčov.</p>
      @if ($totals['participants'] === 0)
        <p class="small muted">Zatiaľ žiadne registrácie.</p>
      @else
        @include('admin.partials.bars', ['unit' => $PLAYERS, 'rows' => array_map(fn ($f) => [
          'label' => $f['label'],
          'value' => $f['total'],
          'note' => $f['unassigned'] ? 'z toho '.$f['unassigned'].' '.\App\Support\Sk::plural($f['unassigned'], $UNASSIGNED) : null,
        ], $d['focus'])])
      @endif
    </section>

    <section aria-labelledby="sizes-h" class="stack" data-testid="team-sizes">
      <h2 id="sizes-h">Veľkosť tímov</h2>
      <p class="small muted">Tím môže mať {{ $min }}–{{ $max }} hráčov. Plných tímov: {{ $health['full'] }}.</p>
      @if ($totals['teams'] === 0)
        <p class="small muted">Zatiaľ žiadne tímy.</p>
      @else
        @include('admin.partials.bars', ['unit' => $TEAMS, 'rows' => array_values(array_map(fn ($s) => [
          'label' => $s['size'].' '.\App\Support\Sk::plural($s['size'], $PLAYERS),
          'value' => $s['count'],
          'note' => $s['size'] < $min ? 'pod minimom' : ($s['size'] >= $max ? 'plný tím' : null),
        ], array_filter($health['sizes'], fn ($s) => $s['size'] > 0 || $s['count'] > 0)))])
      @endif
    </section>

    <section aria-labelledby="age-h" class="stack" data-testid="age-chart">
      <h2 id="age-h">Vek</h2>
      @if ($d['ages'] === null)
        <p class="small muted">Zatiaľ žiadne registrácie.</p>
      @else
        <p class="small muted">
          Najmladší <strong class="c-ink">{{ $d['ages']['min'] }}</strong> · medián <strong class="c-ink">{{ \App\Support\Sk::num($d['ages']['median']) }}</strong> · najstarší <strong class="c-ink">{{ $d['ages']['max'] }}</strong>
        </p>
        @include('admin.partials.bars', ['unit' => $PLAYERS, 'rows' => array_map(fn ($b) => ['label' => $b['label'].' r.', 'value' => $b['count']], $d['ages']['bands'])])
      @endif
    </section>

    <section aria-labelledby="schools-h" class="stack" data-testid="schools">
      <h2 id="schools-h">Školy</h2>
      @if ($totals['participants'] === 0)
        <p class="small muted">Zatiaľ žiadne registrácie.</p>
      @else
        @include('admin.partials.bars', ['unit' => $PLAYERS, 'rows' => array_map(fn ($s) => ['label' => $s['label'], 'value' => $s['count']], $d['schoolTypes'])])
        <div class="tablewrap">
          <table>
            <caption>Najčastejšie školy ({{ $d['schools']['distinct'] }} {{ \App\Support\Sk::plural($d['schools']['distinct'], $SCHOOLS) }} spolu)</caption>
            <thead class="sr-only"><tr><th scope="col">Škola</th><th scope="col">Hráči</th></tr></thead>
            <tbody>
              @foreach ($d['schools']['top'] as $s)
                <tr><td>{{ $s['name'] }}</td><td class="num px">{{ $s['count'] }}</td></tr>
              @endforeach
            </tbody>
          </table>
        </div>
      @endif
    </section>
  </div>

  <section aria-labelledby="signups-h" class="stack" data-testid="signups">
    <h2 id="signups-h">Registrácie v čase</h2>
    <p class="small muted">
      Prihlásení hráči {{ $signups['unit'] === 'day' ? 'podľa dňa' : 'podľa týždňa (posledných 26 týždňov)' }}. Za posledných 7 dní:
      <strong class="c-ink" data-testid="signups-7d">{{ $signups['last7Days'] }}</strong>
      @if ($peak && $peak['count'] > 0)
        · najviac {{ $peak['count'] }} {{ \App\Support\Sk::plural($peak['count'], $PLAYERS) }} ({{ $peak['label'] }})
      @endif
    </p>
    @if (count($signups['buckets']) === 0)
      <p class="small muted">Zatiaľ žiadne registrácie.</p>
    @else
      <figure class="stack">
        <div class="chart">
          <div class="axis" aria-hidden="true"><span>{{ $chartMax }}</span><span>0</span></div>
          <ol class="cols">
            @foreach ($signups['buckets'] as $b)
              <li title="{{ $b['label'] }}: {{ $b['count'] }} {{ \App\Support\Sk::plural($b['count'], $PLAYERS) }}">
                <span aria-hidden="true" data-h="{{ round($b['count'] / $chartMax * 100, 2) }}"></span>
                <span class="sr-only">{{ $b['label'] }}: {{ $b['count'] }}</span>
              </li>
            @endforeach
          </ol>
        </div>
        <div class="xaxis" aria-hidden="true">
          <span>{{ $signups['buckets'][0]['label'] }}</span>
          @if (count($signups['buckets']) > 1)<span>{{ $signups['buckets'][count($signups['buckets']) - 1]['label'] }}</span>@endif
        </div>
        <figcaption class="sr-only">Registrácie {{ $signups['unit'] === 'day' ? 'podľa dňa' : 'podľa týždňa' }}, spolu {{ array_sum(array_column($signups['buckets'], 'count')) }}.</figcaption>
      </figure>
    @endif
  </section>

  <section id="mladistvi" aria-labelledby="minors-h" class="stack" data-testid="minors">
    <h2 id="minors-h">Mladiství <span class="muted">({{ count($d['minors']) }})</span></h2>
    <p class="small muted prose">Pri príchode treba od každého podpísaný súhlas zákonného zástupcu – zoznam na kontrolu pri registrácii na mieste.</p>
    @if (count($d['minors']) === 0)
      <p class="small muted">Žiadni hráči pod {{ $adult }} rokov.</p>
    @else
      <div class="tablewrap">
        <table data-testid="minors-table">
          <thead><tr><th scope="col">Hráč</th><th scope="col">Vek</th><th scope="col">Tím</th><th scope="col">Zákonný zástupca</th><th scope="col">Kontakt</th><th scope="col">Súhlas vo formulári</th></tr></thead>
          <tbody>
            @foreach ($d['minors'] as $p)
              <tr>
                <td class="nowrap"><strong>{{ $p['firstName'] }} {{ $p['lastName'] }}</strong></td>
                <td>{{ $p['age'] }}</td>
                <td>@if ($p['teamName']){{ $p['teamName'] }}@else<span class="muted">nepriradený</span>@endif</td>
                <td>{{ $p['guardianName'] ?? '—' }}</td>
                <td class="pre">{{ $p['guardianContact'] ?? '—' }}</td>
                <td @class(['c-lime' => $p['guardianConsent'], 'c-pink' => ! $p['guardianConsent']])>{{ $p['guardianConsent'] ? 'áno' : 'chýba' }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </section>
</main>
@endsection
