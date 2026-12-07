<span class="confirm">
  <button type="button" class="btn ghost" data-arm data-testid="{{ $testId }}">{{ $label }}</button>
  <span data-armed hidden class="armed">
    <span class="px small c-pink">Naozaj?</span>
    <button type="submit" name="confirm" value="yes" class="btn danger" data-testid="{{ $testId }}-confirm">{{ $confirmLabel }}</button>
    <button type="button" class="btn ghost" data-disarm>Zrušiť</button>
  </span>
</span>
