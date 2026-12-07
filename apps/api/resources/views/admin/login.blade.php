@extends('admin.layout', ['title' => 'Prihlásenie'])

@section('body')
<main class="login">
  <div class="window">
    <p class="kicker">{{ config('gamejam.event_name') }}</p>
    <h1>Admin login</h1>
    <form method="post" action="/admin/login" novalidate>
      @csrf
      <label for="email">E-mail</label>
      <input id="email" name="email" type="email" required autocomplete="username" maxlength="254" class="input"
        value="{{ $email ?? '' }}" @isset($error) aria-invalid="true" aria-describedby="login-error" @endisset>
      <label for="password">Heslo</label>
      <input id="password" name="password" type="password" required autocomplete="current-password" maxlength="256" class="input"
        @isset($error) aria-invalid="true" aria-describedby="login-error" @endisset>
      @isset($error)
        <p id="login-error" role="alert" class="small c-pink" data-testid="login-error">{{ $error }}</p>
      @endisset
      <p><button type="submit" class="btn primary">Prihlásiť</button></p>
    </form>
  </div>
</main>
@endsection
