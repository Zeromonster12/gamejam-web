@php
  $adult = (int) config('gamejam.ages.adult');
  $min = (int) config('gamejam.team.min');
  $max = (int) config('gamejam.team.max');
  $size = count($team['members']);
  $minors = count(array_filter($team['members'], fn ($p) => $p['age'] < $adult));
  $allergies = count(array_filter($team['members'], fn ($p) => (bool) $p['allergies']));
  $limits = config('gamejam.fields.teamName');
@endphp
<details class="team" id="team-{{ $team['id'] }}" data-testid="team-card" data-team-name="{{ $team['name'] }}" @if ($open) open @endif>
  <summary data-testid="team-summary">
    <span class="arrow" aria-hidden="true">▶</span>
    <h3 class="tname">{{ $team['name'] }}</h3>
    <span class="badges">
      <span @class(['badge', 'b-lime' => $team['origin'] === 'admin', 'b-violet' => $team['origin'] !== 'admin'])>
        {{ $team['origin'] === 'admin' ? 'vytvoril admin' : 'registrácia' }}
      </span>
      <span @class(['badge', 'b-pink' => $size < $min, 'b-lime' => $size >= $max])><span data-testid="team-size">{{ $size }}/{{ $max }}</span> hráčov</span>
      @if ($minors)<span class="badge b-pink">&lt;{{ $adult }}: {{ $minors }}</span>@endif
      @if ($allergies)<span class="badge b-gold">alergie: {{ $allergies }}</span>@endif
      @if ($team['notes'])<span class="badge">poznámka</span>@endif
    </span>
    <span class="preview" data-testid="team-members-preview">
      @if ($size === 0)
        bez členov
      @else
        {{ implode(' · ', array_map(fn ($p) => $p['firstName'].' '.$p['lastName'].($p['isLeader'] ? ' (kapitán)' : ''), $team['members'])) }}
      @endif
    </span>
  </summary>

  <div class="tbody">
    @if ($size === 0)<p class="small muted">Tím nemá žiadnych členov.</p>@endif
    <ul class="cards lg-two">
      @foreach ($team['members'] as $p)
        <li class="card" data-testid="member-card" data-email="{{ $p['email'] ?? '' }}" data-participant-id="{{ $p['id'] }}">
          @include('admin.partials.person', ['p' => $p])
          @include('admin.partials.person-actions', ['p' => $p])
        </li>
      @endforeach
    </ul>

    <div class="split">
      <form method="post" action="/admin/teams/{{ $team['id'] }}/notes" class="stack">
        @csrf
        @method('PUT')
        <label class="field">
          Poznámky organizátorov
          <textarea name="notes" maxlength="2000" rows="3" class="input">{{ $team['notes'] }}</textarea>
        </label>
        <p><button type="submit" class="btn">Uložiť poznámku</button></p>
      </form>

      <div class="stack">
        <form method="post" action="/admin/teams/{{ $team['id'] }}/name" class="row">
          @csrf
          @method('PUT')
          <label class="field">
            Premenovať tím
            <input name="name" value="{{ $team['name'] }}" required minlength="{{ $limits['min'] }}" maxlength="{{ $limits['max'] }}" class="input">
          </label>
          <button type="submit" class="btn">Premenovať</button>
        </form>

        <form method="post" action="/admin/teams/{{ $team['id'] }}" class="stack" data-testid="delete-team-form">
          @csrf
          @method('DELETE')
          <fieldset>
            <legend>Zmazať tím – čo s členmi?</legend>
            <label class="radio"><input type="radio" name="members" value="unassign" checked> presunúť medzi nepriradených</label>
            <label class="radio"><input type="radio" name="members" value="delete"> zmazať aj členov (ich osobné údaje)</label>
          </fieldset>
          <div>@include('admin.partials.confirm', ['label' => 'Zmazať tím', 'confirmLabel' => 'Áno, zmazať tím', 'testId' => 'delete-team'])</div>
        </form>
      </div>
    </div>
  </div>
</details>
