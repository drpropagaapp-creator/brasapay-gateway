@extends('mcp.partials.shell', ['title' => 'Entrar para conectar'])

@section('card')
    <div class="pair">
        <div class="dot ai">IA</div><div class="link"></div>
        <div class="dot bp"><img src="{{ asset('images/brasapay/icone.png') }}" alt=""></div>
    </div>
    <h1>Conectar {{ $clientName }} ao {{ config('getfy.app_name', 'BrasaPay') }}</h1>
    <p class="center">Entre com o mesmo e-mail e senha do seu painel. Depois do login você volta para esta tela e autoriza a conexão.</p>
    <div class="actions">
        <a class="btn primary" href="{{ url('/login') }}">Entrar com a minha conta</a>
        <a class="btn ghost" href="{{ url('/plataforma/login') }}">Sou administrador da plataforma</a>
    </div>
@endsection
