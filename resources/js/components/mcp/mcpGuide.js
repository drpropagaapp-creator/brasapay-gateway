/**
 * Passo a passo para conectar cada IA ao MCP do BrasaPay pelo login (OAuth), sem chave.
 * Usado no painel (Integrações › MCP) e na documentação pública (/docs/mcp).
 * Os passos usam **negrito** em markdown simples; renderize com mcpRich().
 */

export const MCP_NAME = 'brasapay';

export function mcpAis(serverUrl) {
    const url = serverUrl || 'https://brasapay.com.br/mcp';
    return [
        {
            id: 'chatgpt',
            label: 'ChatGPT',
            steps: [
                'Abra **Configurações › Apps e conectores › Configurações avançadas** e ligue o **Modo de desenvolvedor**. Ele existe nos planos pagos do ChatGPT.',
                'Volte em **Apps e conectores** e clique em **Criar**. Em nome, escreva **BrasaPay**, cole o endereço abaixo, escolha a autenticação **OAuth** e confirme que confia no aplicativo.',
                'Clique em **Conectar**. Abre a tela de login do BrasaPay.',
                'Numa conversa nova, ative o BrasaPay no botão **+** e faça a sua pergunta.',
            ],
            extras: [],
        },
        {
            id: 'claude',
            label: 'Claude',
            steps: [
                'No site ou no aplicativo do Claude, abra **Configurações › Conectores**.',
                'Clique em **Adicionar conector personalizado**. Em nome, escreva **BrasaPay** e cole o endereço abaixo.',
                'Clique em **Conectar**. Abre a tela de login do BrasaPay.',
                'Numa conversa, faça a sua pergunta.',
            ],
            extras: [
                {
                    label: 'Usa o Claude Code? Rode no terminal e depois digite /mcp para entrar:',
                    code: `claude mcp add --transport http ${MCP_NAME} ${url}`,
                },
            ],
        },
        {
            id: 'codex',
            label: 'Codex',
            steps: [
                'No aplicativo do Codex, abra **Settings › MCP servers** e clique em **Add server**.',
                'Em nome, escreva **brasapay**, escolha **Streamable HTTP** e cole o endereço abaixo. Salve e clique em **Restart**.',
                'Clique em **Authenticate**. Abre a tela de login do BrasaPay.',
                'Numa tarefa nova, faça a sua pergunta.',
            ],
            extras: [
                {
                    label: 'Prefere o terminal? Rode os dois comandos:',
                    code: `codex mcp add ${MCP_NAME} --url ${url}\ncodex mcp login ${MCP_NAME}`,
                },
            ],
        },
        {
            id: 'cursor',
            label: 'Cursor / VS Code',
            steps: [
                'No Cursor, abra **Settings › MCP** e clique em **Add new MCP server**. No VS Code, rode o comando **MCP: Add Server** e escolha **HTTP**.',
                'Em nome, escreva **brasapay** e cole o endereço abaixo.',
                'Na primeira pergunta, o editor abre no navegador a tela de login do BrasaPay.',
                'Volte ao editor e faça a sua pergunta.',
            ],
            extras: [
                {
                    label: 'No Cursor, o servidor fica assim no mcp.json:',
                    code: JSON.stringify({ mcpServers: { [MCP_NAME]: { url } } }, null, 2),
                },
            ],
        },
    ];
}

export const MCP_PROMPTS = [
    'Quanto vendi hoje?',
    'Faça um relatório das vendas dos últimos 7 dias por produto.',
    'Liste meus produtos com preço e status.',
    'Crie o cupom BEMVINDO de 10% no produto X.',
    'Qual é o meu saldo disponível para saque?',
    'Use a imagem que anexei como capa do produto X.',
    'No curso X, crie a aula Apostila com os PDFs que anexei.',
    'Monte a landing page do produto X com benefícios, garantia e perguntas frequentes. Me mostre o texto antes de publicar.',
    'Crie uma página de upsell caprichada para oferecer o produto Z a quem comprou o produto X.',
];

export const MCP_CAN = [
    'Ler produtos, ofertas, cupons, order bumps e o funil de upsell e downsell',
    'Ler o resumo e a lista de vendas, sem CPF, telefone, e-mail ou IP do comprador',
    'Criar e editar produto, oferta, cupom, order bump, upsell e downsell',
    'Subir a capa do produto e as imagens da área de membros, por anexo na conversa ou por link público',
    'Personalizar o checkout: cores, banners, cronômetro, depoimentos, vídeo, pop-up de saída e botão de suporte',
    'Montar a landing page por blocos e a página de upsell com design próprio',
    'Editar a área de membros: seções, módulos, aulas com um ou mais PDFs, liberação por data, turmas e certificado',
    'Listar alunos, liberar ou tirar acesso a um produto e ver o progresso',
    'Consultar o saldo, os saques e as disputas MED',
    'Pedir saque ou reembolso em duas etapas: mostra o resumo e só confirma com o seu código de verificação',
];

export const MCP_CANNOT = [
    'Confirmar saque ou reembolso sozinha, sem o seu código de verificação',
    'Cobrar clientes ou ver e mudar chaves de pagamento, pixels, scripts e gateways do checkout',
    'Ver dados de outra conta ou dados pessoais dos compradores',
    'Subir vídeo do computador: vídeo entra por link do YouTube, Vimeo, VTurb ou outro player',
    'Mudar o preço de um produto aprovado, ativar upsell ou apagar conteúdo sem você confirmar antes',
];

/** Converte **negrito** em <strong> escapando o resto (texto fixo do próprio guia). */
export function mcpRich(text) {
    const esc = String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
    return esc.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
}

export function claudeDesktopConfig(serverUrl, token) {
    return JSON.stringify(
        {
            mcpServers: {
                [MCP_NAME]: {
                    url: serverUrl,
                    headers: { Authorization: `Bearer ${token || 'mcp_live_SEU_TOKEN'}` },
                },
            },
        },
        null,
        2,
    );
}

export function claudeCodeTokenCommand(serverUrl, token) {
    return `claude mcp add --transport http ${MCP_NAME} ${serverUrl} \\\n  --header "Authorization: Bearer ${token || 'mcp_live_SEU_TOKEN'}"`;
}
