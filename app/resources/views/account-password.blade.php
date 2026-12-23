<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $token ? 'Nueva contraseña' : 'Recuperar contraseña' }} · SoloDiscos</title>
    <link rel="stylesheet" href="{{ asset('style.css') }}">
    <link rel="stylesheet" href="{{ asset('storefront.css') }}">
</head>
<body class="storefront">
    <main>
        <section class="auth panel">
            <a class="brand" href="{{ route($settings['login']) }}">solodiscos.cl</a>
            <h1>{{ $token ? 'Nueva contraseña' : 'Recuperar contraseña' }}</h1>
            <p>{{ $token ? 'Elige una nueva contraseña para tu '.$settings['label'].'.' : 'Introduce el correo de tu '.$settings['label'].'.' }}</p>
            @if(session('status')) <p class="notice" role="status">{{ session('status') }}</p> @endif
            @if($errors->any()) <div class="errors" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div> @endif
            <form method="post" action="{{ route($settings['prefix'].($token ? '.update' : '.email')) }}">
                @csrf
                <label>Correo electrónico<input name="email" type="email" required value="{{ old('email',$email) }}" autocomplete="username"></label>
                @if($token)
                    <input type="hidden" name="token" value="{{ $token }}">
                    <label>Nueva contraseña<input name="password" type="password" required minlength="{{ $settings['minimum'] }}" maxlength="128" autocomplete="new-password"></label>
                    <label>Repetir contraseña<input name="password_confirmation" type="password" required minlength="{{ $settings['minimum'] }}" maxlength="128" autocomplete="new-password"></label>
                    <p class="muted">Usa al menos {{ $settings['minimum'] }} caracteres.</p>
                @endif
                <button class="button">{{ $token ? 'Guardar contraseña' : 'Enviar enlace de recuperación' }}</button>
            </form>
            <p><a href="{{ route($settings['login']) }}">Volver al ingreso</a></p>
            @if($token)<p><a href="{{ route($settings['prefix'].'.request') }}">Solicitar otro enlace</a></p>@endif
        </section>
    </main>
</body>
</html>
