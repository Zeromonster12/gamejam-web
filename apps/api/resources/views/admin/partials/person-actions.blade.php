@php($options = array_filter($teamOptions, fn ($t) => $t['id'] !== $p['teamId']))
<div class="actions">
  <form method="post" action="/admin/participants/{{ $p['id'] }}/team" class="row" data-testid="move-form">
    @csrf
    @method('PUT')
    <label class="field">
      {{ $p['teamId'] ? 'Presunúť do' : 'Priradiť do tímu' }}
      <select name="teamId" required class="input">
        <option value="" disabled selected>— vyber —</option>
        @if ($p['teamId'])<option value="none">medzi nepriradených</option>@endif
        @foreach ($options as $t)
          <option value="{{ $t['id'] }}">{{ $t['label'] }}</option>
        @endforeach
      </select>
    </label>
    <button type="submit" class="btn">{{ $p['teamId'] ? 'Presunúť' : 'Priradiť' }}</button>
  </form>
  @if ($p['teamId'] && ! $p['isLeader'])
    <form method="post" action="/admin/participants/{{ $p['id'] }}/leader">
      @csrf
      <button type="submit" class="btn">Spraviť kapitánom</button>
    </form>
  @endif
  <form method="post" action="/admin/participants/{{ $p['id'] }}" class="push">
    @csrf
    @method('DELETE')
    @include('admin.partials.confirm', ['label' => 'Zmazať', 'confirmLabel' => 'Áno, zmazať hráča', 'testId' => 'delete-person'])
  </form>
</div>
