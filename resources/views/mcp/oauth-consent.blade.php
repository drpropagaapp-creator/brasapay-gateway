@extends('mcp.partials.shell', ['title' => 'Autorizar conexão'])

@section('card')
    <div class="pair">
        <div class="dot ai">IA</div><div class="link"></div>
        <div class="dot bp"><img src="{{ asset('images/brasapay/icone.png') }}" alt=""></div>
    </div>
    @if (! empty($platform))
        <h1>{{ $clientName }} quer acesso de administrador da plataforma</h1>
        <ul class="list">
            <li>Indicadores, vendas e vendedores de todas as contas</li>
            <li>Saques, aprovações, KYC e disputas MED</li>
            <li>Ações que mexem em dinheiro ou em contas só acontecem depois da prévia e da sua confirmação</li>
        </ul>
        <p class="note">Tudo fica na auditoria da plataforma. O acesso expira se ficar 7 dias sem uso.</p>
    @else
        <h1>{{ $clientName }} quer acessar a sua conta</h1>
        <ul class="list">
            <li>Ver produtos, ofertas, cupons, funil e área de membros</li>
            <li>Ver vendas, saldo, saques e disputas, sem dados pessoais dos compradores</li>
            <li>Criar e editar produtos, cupons e aulas, sempre com prévia e a sua confirmação</li>
            <li>Pedir saque ou reembolso só depois de mostrar o resumo e você confirmar com o seu código de verificação</li>
            <li class="no">Não pode cobrar clientes nem ver chaves de pagamento</li>
        </ul>
        <p class="note">Você pode desconectar quando quiser em Integrações › MCP.</p>
    @endif
    <form method="post" action="{{ url('/oauth/authorize') }}">
        @csrf
        <div class="actions">
            <button class="btn primary" type="submit" name="decision" value="approve">Autorizar</button>
            <button class="btn ghost" type="submit" name="decision" value="deny">Agora não</button>
        </div>
    </form>
@endsection
