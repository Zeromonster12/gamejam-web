@extends('admin.layout', ['title' => 'Admin'])

@php
  $retentionLabel = \App\Support\Legal::monthsLabel((int) config('gamejam.data_retention_months_after_event'));
  $deadline = $retention['deadline']->copy()->setTimezone('Europe/Bratislava')->format('j. n. Y');
  $max = (int) config('gamejam.team.max');
  $limits = config('gamejam.fields.teamName');
  $openTeam = session('open');
@endphp

@section('body')
<main class="wrap">
  <header class="top">
    <div>
      <p class="kicker">{{ config('gamejam.event_name') }}</p>
      <h1>Admin panel</h1>
      <p class="small muted">
        Registrácia je <strong @class(['c-lime' => $registrationOpen, 'c-pink' => ! $registrationOpen])>{{ $registrationOpen ? 'otvorená' : 'uzavretá' }}</strong>.
        Prihlásený: {{ auth()->user()->name }}
      </p>
    </div>
    <nav aria-label="Admin akcie" class="nav">
      <a href="/admin/prehlad" class="btn" data-testid="insights-link">Prehľad a alergie</a>
      <a href="/admin/export" class="btn" data-testid="export-all">Export CSV</a>
      <a href="/admin/export?type=diet" class="btn">Export strava/alergie</a>
      <form method="post" action="/admin/logout">
        @csrf
        <button type="submit" class="btn" data-testid="logout">Odhlásiť</button>
      </form>
    </nav>
  </header>

  @if ($retention['over'])
    <div role="alert" class="alert" data-testid="retention-banner">
      <p class="px c-pink">Uplynula lehota uchovávania údajov</p>
      <p>Formulár sľubuje vymazanie údajov najneskôr {{ $retentionLabel }} po evente (do {{ $deadline }}). Stiahni, čo ešte potrebuješ, a v Danger zone nižšie vymaž všetky dáta.</p>
    </div>
  @else
    <p class="small muted" data-testid="retention-info">Lehota uchovávania údajov: do {{ $deadline }} ({{ $retentionLabel }} po evente) – potom vymaž dáta v Danger zone.</p>
  @endif

  <section aria-labelledby="stats-h">
    <h2 id="stats-h" class="sr-only">Prehľad</h2>
    <dl class="stats" data-testid="stats">
      @include('admin.partials.stat', ['label' => 'Tímy', 'value' => $stats['teams'], 'testId' => 'stat-teams'])
      @include('admin.partials.stat', ['label' => 'Hráči', 'value' => $stats['participants'], 'testId' => 'stat-participants'])
      @include('admin.partials.stat', ['label' => 'Nepriradení sólisti', 'value' => $stats['unassigned'], 'accent' => true, 'testId' => 'stat-unassigned', 'href' => '#solo'])
      @include('admin.partials.stat', ['label' => 'Mladiství (súhlas zástupcu)', 'value' => $stats['minors'], 'testId' => 'stat-minors', 'href' => '/admin/prehlad#mladistvi'])
      @include('admin.partials.stat', ['label' => 'S alergiami', 'value' => $stats['allergies'], 'testId' => 'stat-allergies', 'href' => '/admin/prehlad#alergie'])
    </dl>
  </section>

  <section id="solo" aria-labelledby="solo-h" class="stack" data-testid="solo-section">
    <h2 id="solo-h">Sólisti / nepriradení <span class="muted">({{ count($solo) }})</span></h2>
    @if (count($solo) === 0)
      <p class="small muted">Všetci hráči sú v tímoch.</p>
    @else
      <form method="post" action="/admin/teams" id="create-team-form" class="create" data-testid="create-team-form">
        @csrf
        <p class="small">Zaškrtni hráčov nižšie (max. {{ $max }}) a vytvor z nich nový tím, alebo každého priraď do existujúceho tímu.</p>
        <div class="row">
          <label class="field">
            Názov nového tímu
            <input name="name" required minlength="{{ $limits['min'] }}" maxlength="{{ $limits['max'] }}" class="input">
          </label>
          <button type="submit" class="btn primary">Vytvoriť tím z vybraných</button>
        </div>
      </form>
      <ul class="cards two">
        @foreach ($solo as $p)
          <li class="card" data-testid="solo-card" data-email="{{ $p['email'] ?? '' }}" data-participant-id="{{ $p['id'] }}">
            <div class="pick">
              <input type="checkbox" name="participantIds[]" value="{{ $p['id'] }}" form="create-team-form"
                aria-label="Vybrať {{ $p['firstName'] }} {{ $p['lastName'] }} do nového tímu">
              @include('admin.partials.person', ['p' => $p])
            </div>
            @include('admin.partials.person-actions', ['p' => $p])
          </li>
        @endforeach
      </ul>
    @endif
  </section>

  <section id="teams" aria-labelledby="teams-h" class="stack">
    <div class="row">
      <h2 id="teams-h">Tímy <span class="muted">({{ count($teams) }})</span></h2>
      @if (count($teams) > 0)
        <div class="nav push">
          <button type="button" class="btn" data-toggle-all="open" data-testid="expand-all">Rozbaliť všetko</button>
          <button type="button" class="btn" data-toggle-all="close" data-testid="collapse-all">Zbaliť všetko</button>
        </div>
      @endif
    </div>
    @if (count($teams) === 0)
      <p class="small muted">Zatiaľ žiadne tímy.</p>
    @endif
    <div class="stack" id="team-list">
      @foreach ($teams as $team)
        @include('admin.partials.team', ['team' => $team, 'open' => $openTeam === $team['id']])
      @endforeach
    </div>
  </section>

  <section aria-labelledby="audit-h" class="stack" data-testid="audit-log">
    <h2 id="audit-h">Audit log</h2>
    <h3>Akcie organizátorov <span class="muted">(posledných {{ count($audit['actions']) }})</span></h3>
    @include('admin.partials.audit', ['entries' => $audit['actions'], 'testId' => 'audit-actions'])
    <h3>Neúspešné prihlásenia</h3>
    <p class="small" data-testid="audit-failed-24h">
      Za posledných 24 h:
      <strong @class(['c-pink' => $audit['failedLast24h']['attempts'] > 0])>{{ $audit['failedLast24h']['attempts'] }}</strong>
      neúspešných pokusov z {{ $audit['failedLast24h']['sources'] }} zariadení.
    </p>
    @include('admin.partials.audit', ['entries' => $audit['failures'], 'testId' => 'audit-failures'])
  </section>

  <section id="danger" aria-labelledby="danger-h" class="danger-zone">
    <h2 id="danger-h">Danger zone</h2>
    <p class="small muted prose">Po skončení eventu (a vyhodnotení) vymaž všetky osobné údaje – registrácie, tímy, hráčov aj záznamy o prihláseniach. Akcia je nevratná. Najprv si stiahni export, ak ho ešte potrebuješ.</p>
    <form method="post" action="/admin/wipe" class="row" data-testid="wipe-form">
      @csrf
      <label class="field">
        <span>Pre potvrdenie napíš <strong class="c-ink">VYMAZAŤ</strong></span>
        <input name="confirmText" autocomplete="off" required class="input">
      </label>
      <button type="submit" class="btn danger">Vymazať všetky dáta</button>
    </form>
  </section>
</main>
@endsection
