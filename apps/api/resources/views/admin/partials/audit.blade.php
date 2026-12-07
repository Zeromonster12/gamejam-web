@if (count($entries) === 0)
  <p class="small muted" data-testid="{{ $testId }}">Zatiaľ žiadne záznamy.</p>
@else
  <div class="tablewrap">
    <table data-testid="{{ $testId }}">
      <thead>
        <tr><th scope="col">Čas</th><th scope="col">Akcia</th><th scope="col">Kto</th><th scope="col">Zariadenie</th></tr>
      </thead>
      <tbody>
        @foreach ($entries as $a)
          <tr data-action="{{ $a['action'] }}">
            <td class="nowrap muted">{{ \Illuminate\Support\Carbon::parse($a['createdAt'])->setTimezone('Europe/Bratislava')->format('j. n. Y H:i:s') }}</td>
            <td>{{ $a['label'] }}</td>
            <td>{{ $a['user'] ?? '—' }}</td>
            <td class="muted">{{ $a['ip'] }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
@endif
