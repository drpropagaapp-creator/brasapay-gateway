@extends('mcp.partials.shell', ['title' => 'Não foi possível conectar'])

@section('card')
    <h1>Não foi possível conectar</h1>
    <p class="center">{{ $message }}</p>
    <div class="actions">
        <a class="btn primary" href="{{ url('/integracoes/mcp') }}">Abrir o passo a passo</a>
    </div>
@endsection
