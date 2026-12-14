<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import LayoutDoc from '@/Layouts/LayoutDoc.vue';
import DocSection from '@/components/docs/DocSection.vue';
import DocCode from '@/components/docs/DocCode.vue';
import DocTable from '@/components/docs/DocTable.vue';
import DocCallout from '@/components/docs/DocCallout.vue';
import { Check, ChevronDown, Copy, Lock, ShieldCheck, Sparkles } from 'lucide-vue-next';
import {
    MCP_CAN,
    MCP_CANNOT,
    MCP_PROMPTS,
    claudeCodeTokenCommand,
    claudeDesktopConfig,
    mcpAis,
    mcpRich,
} from '@/components/mcp/mcpGuide.js';

defineOptions({ layout: LayoutDoc });

const props = defineProps({
    serverUrl: { type: String, default: 'https://brasapay.com.br/mcp' },
    toolGroups: { type: Array, default: () => [] },
});

const ais = computed(() => mcpAis(props.serverUrl));
const aiId = ref('chatgpt');
const ai = computed(() => ais.value.find((a) => a.id === aiId.value) || ais.value[0]);
const copied = ref('');
const openTool = ref('');
const toolCount = computed(() => props.toolGroups.reduce((n, g) => n + g.tools.length, 0));
const siteBase = computed(() => props.serverUrl.replace(/\/mcp\/?$/, ''));

const nav = [
    { id: 'visao-geral', label: 'Visão geral' },
    { id: 'como-funciona', label: 'Como funciona' },
    { id: 'conectar', label: 'Como conectar' },
    { id: 'passo-a-passo', label: 'Passo a passo por IA' },
    { id: 'login', label: 'Telas do login' },
    { id: 'seguranca', label: 'O que a IA pode fazer' },
    { id: 'desenvolvedores', label: 'Para desenvolvedores' },
    { id: 'ferramentas', label: 'Ferramentas' },
];

const compareColumns = [
    { key: 'item', label: '' },
    { key: 'login', label: 'Login (recomendado)' },
    { key: 'token', label: 'Token de desenvolvedor' },
];
const compareRows = [
    { item: 'Para quem', login: 'ChatGPT, Claude, Codex, Cursor, VS Code', token: 'Automações e ferramentas sem tela de login' },
    { item: 'Como entra', login: 'E-mail e senha do BrasaPay + Autorizar', token: 'Cabeçalho Authorization: Bearer mcp_live_…' },
    { item: 'Onde gera', login: 'Nada a gerar', token: 'Painel › Integrações › MCP › Para desenvolvedores' },
    { item: 'Validade', login: 'Renova sozinho; cai após 30 dias sem uso', token: 'Até você gerar outro ou desconectar' },
    { item: 'Como desliga', login: 'Integrações › MCP › Desconectar tudo', token: 'Gerar outro ou Desconectar tudo' },
];

const oauthColumns = [
    { key: 'what', label: 'Endereço' },
    { key: 'url', label: 'URL' },
];
const oauthRows = computed(() => [
    { what: 'Servidor MCP (Streamable HTTP, JSON-RPC)', url: props.serverUrl },
    { what: 'Recurso protegido (RFC 9728)', url: `${siteBase.value}/.well-known/oauth-protected-resource` },
    { what: 'Servidor de autorização (RFC 8414)', url: `${siteBase.value}/.well-known/oauth-authorization-server` },
    { what: 'Registro dinâmico de cliente', url: `${siteBase.value}/oauth/register` },
    { what: 'Autorização (PKCE S256)', url: `${siteBase.value}/oauth/authorize` },
    { what: 'Token', url: `${siteBase.value}/oauth/token` },
]);

const initExample = computed(() => `curl -X POST '${props.serverUrl}' \\
  -H 'Content-Type: application/json' \\
  -H 'Authorization: Bearer mcp_live_SEU_TOKEN' \\
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call",
       "params":{"name":"sales.summary","arguments":{}}}'`);

async function copy(value, key) {
    try {
        await navigator.clipboard.writeText(value);
        copied.value = key;
        window.setTimeout(() => {
            if (copied.value === key) copied.value = '';
        }, 2000);
    } catch (_) {
        /* sem permissão de cópia: o texto continua selecionável */
    }
}

const activeId = ref('visao-geral');
const contentRef = ref(null);
function scrollTo(id) {
    document.getElementById(id)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}
onMounted(() =>
    nextTick(() => {
        if (!contentRef.value || typeof IntersectionObserver === 'undefined') return;
        const obs = new IntersectionObserver(
            (entries) => entries.forEach((e) => e.isIntersecting && (activeId.value = e.target.id)),
            { rootMargin: '-90px 0px -70% 0px' },
        );
        nav.forEach((n) => {
            const el = document.getElementById(n.id);
            if (el) obs.observe(el);
        });
    }),
);
</script>

<template>
    <div class="flex flex-col lg:flex-row lg:gap-12">
        <aside class="hidden w-60 shrink-0 lg:block">
            <nav class="sticky top-28 space-y-0.5" aria-label="Nesta página">
                <p class="mb-3 px-3 text-xs font-medium uppercase tracking-wider text-zinc-500">BrasaPay MCP</p>
                <button
                    v-for="item in nav"
                    :key="item.id"
                    type="button"
                    class="mcpd-nav"
                    :class="{ 'is-on': activeId === item.id }"
                    @click="scrollTo(item.id)"
                >
                    {{ item.label }}
                </button>
            </nav>
        </aside>

        <div ref="contentRef" class="min-w-0 max-w-4xl flex-1">
            <!-- Topo -->
            <section id="visao-geral" class="scroll-mt-28 pt-4">
                <span class="mcpd-badge">Beta · {{ toolCount }} ferramentas</span>
                <h1 class="mcpd-h1">Converse com a sua conta BrasaPay pela IA</h1>
                <p class="mcpd-lead">
                    O BrasaPay MCP liga o ChatGPT, o Claude, o Codex, o Cursor e o VS Code à sua conta. Pergunte quanto
                    vendeu, peça um relatório, crie um cupom ou monte uma aula conversando. É um servidor na internet:
                    não precisa instalar nada.
                </p>
                <div class="mcpd-url">
                    <span class="mcpd-url__k">Endereço</span>
                    <code>{{ serverUrl }}</code>
                    <button type="button" class="mcpd-url__btn" @click="copy(serverUrl, 'url')">
                        <Check v-if="copied === 'url'" class="h-4 w-4" />
                        <Copy v-else class="h-4 w-4" />
                        {{ copied === 'url' ? 'Copiado' : 'Copiar' }}
                    </button>
                </div>
                <div class="mt-5 flex flex-wrap gap-2">
                    <Link href="/integracoes/mcp" class="mcpd-btn mcpd-btn--primary">Conectar pelo painel</Link>
                    <Link href="/cadastro" class="mcpd-btn">Ainda não tenho conta</Link>
                </div>
            </section>

            <DocSection id="como-funciona" title="Como funciona">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="mcpd-card">
                        <p class="mcpd-card__k">Ler</p>
                        <p class="mcpd-card__t">Pergunte à vontade</p>
                        <p class="mcpd-card__d">Vendas, produtos, alunos, saldo e saques. A IA busca na hora e responde com os números da sua conta.</p>
                    </div>
                    <div class="mcpd-card">
                        <p class="mcpd-card__k">Alterar</p>
                        <p class="mcpd-card__t">Prévia antes de gravar</p>
                        <p class="mcpd-card__d">Para criar ou mudar algo, a IA primeiro mostra o que vai acontecer. Só grava depois que você confirma na conversa.</p>
                    </div>
                </div>
                <ol class="mcpd-flow">
                    <li><span>1</span>Você pede na conversa: “crie o cupom BEMVINDO de 10%”.</li>
                    <li><span>2</span>A IA monta a mudança e mostra a prévia.</li>
                    <li><span>3</span>Você confirma na conversa.</li>
                    <li><span>4</span>A IA grava e conta o que mudou. Tudo fica no histórico da conta.</li>
                </ol>
            </DocSection>

            <DocSection id="conectar" title="Como conectar">
                <ol class="mcpd-steps">
                    <li><strong>Copie o endereço</strong> <code>{{ serverUrl }}</code></li>
                    <li><strong>Adicione na sua IA</strong> como conector ou servidor MCP (veja o passo a passo abaixo).</li>
                    <li><strong>Entre com a sua conta BrasaPay</strong> e clique em Autorizar. Não tem chave nem código para colar.</li>
                </ol>
            </DocSection>

            <DocSection id="passo-a-passo" title="Passo a passo por IA">
                <div class="flex flex-wrap gap-2" role="tablist">
                    <button
                        v-for="item in ais"
                        :key="item.id"
                        type="button"
                        role="tab"
                        :aria-selected="aiId === item.id"
                        class="mcpd-tab"
                        :class="{ 'is-on': aiId === item.id }"
                        @click="aiId = item.id"
                    >
                        {{ item.label }}
                    </button>
                </div>
                <div class="mcpd-card mt-4">
                    <ol class="space-y-3">
                        <li v-for="(s, i) in ai.steps" :key="ai.id + i" class="flex gap-3 text-[0.95rem] text-zinc-300">
                            <span class="mcpd-num">{{ i + 1 }}</span>
                            <span class="mcpd-rich" v-html="mcpRich(s)" />
                        </li>
                    </ol>
                    <template v-for="(ex, i) in ai.extras" :key="ai.id + 'x' + i">
                        <p class="mt-5 text-sm text-zinc-400">{{ ex.label }}</p>
                        <DocCode :label="ai.label">{{ ex.code }}</DocCode>
                    </template>
                </div>
            </DocSection>

            <DocSection id="login" title="Telas do login">
                <p class="text-zinc-400">Depois de adicionar o endereço, a IA abre estas telas do próprio BrasaPay. A IA nunca vê a sua senha.</p>
                <div class="mt-6 grid gap-4 sm:grid-cols-2">
                    <div class="mcpd-mock">
                        <p class="mcpd-mock__cap">1 · Entrar</p>
                        <div class="mcpd-mock__card">
                            <img src="/images/brasapay/icone.png" alt="" class="h-8 w-8" />
                            <p class="mt-2 font-medium">Conectar ChatGPT ao BrasaPay</p>
                            <div class="mcpd-mock__btn">Entrar com a minha conta</div>
                        </div>
                    </div>
                    <div class="mcpd-mock">
                        <p class="mcpd-mock__cap">2 · Autorizar</p>
                        <div class="mcpd-mock__card">
                            <ShieldCheck class="h-8 w-8 text-emerald-600" />
                            <p class="mt-2 font-medium">ChatGPT quer acessar a sua conta</p>
                            <p class="mt-1 text-xs text-zinc-500">Lista o que a IA pode e não pode fazer.</p>
                            <div class="mcpd-mock__btn">Autorizar</div>
                        </div>
                    </div>
                </div>
                <DocCallout type="info" title="Verificação em duas etapas">
                    Se a sua conta usa verificação em duas etapas, o código é pedido no login, como no painel.
                </DocCallout>
            </DocSection>

            <DocSection id="seguranca" title="O que a IA pode fazer">
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="mcpd-card">
                        <p class="mcpd-card__t">Pode</p>
                        <ul class="mt-3 space-y-2.5">
                            <li v-for="item in MCP_CAN" :key="item" class="flex gap-2 text-sm text-zinc-300">
                                <Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /> {{ item }}
                            </li>
                        </ul>
                    </div>
                    <div class="mcpd-card">
                        <p class="mcpd-card__t">Nunca faz</p>
                        <ul class="mt-3 space-y-2.5">
                            <li v-for="item in MCP_CANNOT" :key="item" class="flex gap-2 text-sm text-zinc-300">
                                <Lock class="mt-0.5 h-4 w-4 shrink-0 text-zinc-500" /> {{ item }}
                            </li>
                        </ul>
                    </div>
                </div>
                <p class="mt-6 text-sm font-medium text-zinc-200">Experimente perguntar</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span v-for="p in MCP_PROMPTS" :key="p" class="mcpd-chip">
                        <Sparkles class="h-3.5 w-3.5" /> {{ p }}
                    </span>
                </div>
            </DocSection>

            <DocSection id="desenvolvedores" title="Para desenvolvedores">
                <p class="text-zinc-400">
                    O login atende quase todo mundo. Para automações que não abrem tela de login, use o token de
                    desenvolvedor, gerado no painel em Integrações › MCP.
                </p>
                <DocTable :columns="compareColumns" :rows="compareRows" />
                <p class="text-sm text-zinc-400">Com token, no Claude Code:</p>
                <DocCode label="bash">{{ claudeCodeTokenCommand(serverUrl, '') }}</DocCode>
                <p class="text-sm text-zinc-400">No Claude Desktop (<code>claude_desktop_config.json</code>) ou no Cursor (<code>mcp.json</code>):</p>
                <DocCode label="json">{{ claudeDesktopConfig(serverUrl, '') }}</DocCode>
                <p class="text-sm text-zinc-400">Chamando direto (JSON-RPC 2.0, MCP 2025-03-26):</p>
                <DocCode label="curl">{{ initExample }}</DocCode>
                <DocCallout type="warning" title="Trate o token como uma senha">
                    Ele aparece uma vez só. Gerar outro desliga o anterior na hora. Também aceitamos o cabeçalho
                    <code>X-MCP-Token</code>.
                </DocCallout>
                <h3 class="mcpd-h3">Endereços do login (OAuth 2.1)</h3>
                <DocTable :columns="oauthColumns" :rows="oauthRows">
                    <template #cell="{ column, value }">
                        <code v-if="column.key === 'url'" class="break-all text-xs">{{ value }}</code>
                        <span v-else>{{ value }}</span>
                    </template>
                </DocTable>
            </DocSection>

            <DocSection id="ferramentas" title="Ferramentas">
                <p class="text-zinc-400">
                    Lista gerada do próprio servidor: é exatamente o que a IA recebe. Nomes com <code>preview</code> só
                    mostram a prévia; os com <code>apply</code> ou <code>confirm</code> gravam depois da sua confirmação.
                </p>
                <div v-for="group in toolGroups" :key="group.title" class="mt-8">
                    <h3 class="mcpd-h3">{{ group.title }}</h3>
                    <div class="mcpd-tools">
                        <div v-for="tool in group.tools" :key="tool.name" class="mcpd-tool">
                            <button
                                type="button"
                                class="mcpd-tool__head"
                                :aria-expanded="openTool === tool.name"
                                @click="openTool = openTool === tool.name ? '' : tool.name"
                            >
                                <code class="mcpd-tool__name">{{ tool.name }}</code>
                                <span class="mcpd-tool__desc">{{ tool.description }}</span>
                                <ChevronDown
                                    v-if="tool.params.length"
                                    class="h-4 w-4 shrink-0 text-zinc-500 transition"
                                    :class="openTool === tool.name ? 'rotate-180' : ''"
                                />
                            </button>
                            <ul v-if="openTool === tool.name && tool.params.length" class="mcpd-tool__params">
                                <li v-for="p in tool.params" :key="p.name">
                                    <code>{{ p.name }}</code>
                                    <span class="mcpd-type">{{ p.type }}</span>
                                    <span v-if="p.required" class="mcpd-req">obrigatório</span>
                                    <span v-if="p.description" class="text-zinc-400"> · {{ p.description }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
                <p v-if="!toolGroups.length" class="mt-4 text-zinc-500">A lista aparece quando a página é aberta no site.</p>
            </DocSection>

            <div class="mcpd-end">
                <p class="mcpd-card__t">Também tem a API de pagamentos</p>
                <p class="mcpd-card__d">Para sistemas que cobram por Pix, consultam saldo e pedem saque direto pela API.</p>
                <Link href="/docs/api-pagamentos" class="mcpd-btn mcpd-btn--primary mt-4">Ver a API de pagamentos</Link>
            </div>
        </div>
    </div>
</template>

<style scoped>
.mcpd-nav {
    display: block;
    width: 100%;
    border-radius: 10px;
    padding: 7px 12px;
    text-align: left;
    font-size: 0.88rem;
    color: var(--bp-ink-3);
    transition: background-color 0.2s, color 0.2s;
}
.mcpd-nav:hover {
    background: var(--bp-chip);
    color: var(--bp-ink);
}
.mcpd-nav.is-on {
    background: var(--bp-teal-soft);
    color: var(--bp-teal);
    font-weight: 500;
}
.mcpd-badge {
    display: inline-block;
    border-radius: 999px;
    background: var(--bp-teal-soft);
    padding: 5px 12px;
    font-size: 0.78rem;
    font-weight: 500;
    color: var(--bp-teal);
}
.mcpd-h1 {
    margin-top: 1rem;
    font-size: clamp(2rem, 4vw, 3rem);
    font-weight: 500;
    line-height: 1.08;
    letter-spacing: -0.03em;
    color: var(--bp-ink);
}
.mcpd-lead {
    margin-top: 1rem;
    max-width: 44rem;
    font-size: 1.05rem;
    line-height: 1.65;
    color: var(--bp-ink-2);
}
.mcpd-url {
    margin-top: 1.5rem;
    display: flex;
    align-items: center;
    gap: 12px;
    max-width: 36rem;
    border: 1px solid var(--bp-line);
    border-radius: 999px;
    background: #fff;
    padding: 6px 6px 6px 18px;
    box-shadow: 0 14px 40px -28px rgb(7 33 40 / 0.4);
}
.mcpd-url__k {
    font-size: 0.72rem;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: var(--bp-ink-4);
}
.mcpd-url code {
    min-width: 0;
    flex: 1;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-weight: 500;
    color: var(--bp-ink);
}
.mcpd-url__btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 999px;
    background: var(--bp-teal);
    padding: 9px 16px;
    font-size: 0.85rem;
    font-weight: 500;
    color: #fff;
}
.mcpd-url__btn:hover {
    background: var(--bp-teal-hover);
}
.mcpd-btn {
    display: inline-flex;
    align-items: center;
    border-radius: 999px;
    border: 1px solid var(--bp-line-2);
    background: #fff;
    padding: 11px 20px;
    font-size: 0.92rem;
    font-weight: 500;
    color: var(--bp-ink);
    transition: background-color 0.2s, transform 0.2s var(--bp-ease);
}
.mcpd-btn:hover {
    transform: translateY(-1px);
}
.mcpd-btn--primary {
    border-color: var(--bp-teal);
    background: var(--bp-teal);
    color: #fff;
}
.mcpd-btn--primary:hover {
    background: var(--bp-teal-hover);
}
.mcpd-card {
    border: 1px solid var(--bp-line);
    border-radius: 20px;
    background: #fff;
    padding: 22px;
}
.mcpd-card__k {
    font-size: 0.72rem;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.08em;
    color: var(--bp-teal);
}
.mcpd-card__t {
    margin-top: 4px;
    font-size: 1.05rem;
    font-weight: 500;
    color: var(--bp-ink);
}
.mcpd-card__d {
    margin-top: 6px;
    font-size: 0.92rem;
    line-height: 1.55;
    color: var(--bp-ink-3);
}
.mcpd-flow {
    margin-top: 1.25rem;
    display: grid;
    gap: 10px;
}
.mcpd-flow li,
.mcpd-steps li {
    display: flex;
    align-items: baseline;
    gap: 12px;
    font-size: 0.95rem;
    color: var(--bp-ink-2);
}
.mcpd-flow span,
.mcpd-num {
    display: inline-flex;
    height: 24px;
    width: 24px;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 999px;
    background: var(--bp-ink);
    font-size: 0.78rem;
    font-weight: 500;
    color: #fff;
}
.mcpd-steps {
    counter-reset: s;
    display: grid;
    gap: 14px;
}
.mcpd-steps li {
    counter-increment: s;
    flex-wrap: wrap;
    border: 1px solid var(--bp-line);
    border-radius: 16px;
    background: #fff;
    padding: 16px 18px;
}
.mcpd-steps li::before {
    content: counter(s);
    display: inline-flex;
    height: 26px;
    width: 26px;
    align-items: center;
    justify-content: center;
    border-radius: 999px;
    background: var(--bp-teal);
    font-size: 0.8rem;
    font-weight: 500;
    color: #fff;
}
.mcpd-steps strong,
.mcpd-rich :deep(strong) {
    font-weight: 500;
    color: var(--bp-ink);
}
.mcpd-steps code,
.mcpd-tool__params code,
p code {
    border-radius: 6px;
    background: var(--bp-chip);
    padding: 1px 6px;
    font-size: 0.85em;
    color: var(--bp-teal);
}
.mcpd-tab {
    border-radius: 999px;
    border: 1px solid var(--bp-line-2);
    background: #fff;
    padding: 8px 18px;
    font-size: 0.9rem;
    color: var(--bp-ink-2);
    transition: all 0.2s;
}
.mcpd-tab:hover {
    border-color: var(--bp-ink-4);
}
.mcpd-tab.is-on {
    border-color: var(--bp-ink);
    background: var(--bp-ink);
    color: #fff;
}
.mcpd-mock {
    border-radius: 20px;
    background: linear-gradient(160deg, var(--bp-teal), var(--bp-deep));
    padding: 14px;
}
.mcpd-mock__cap {
    margin-bottom: 10px;
    font-size: 0.72rem;
    font-weight: 500;
    text-transform: uppercase;
    letter-spacing: 0.06em;
    color: rgb(255 255 255 / 0.75);
}
.mcpd-mock__card {
    border-radius: 14px;
    background: #fff;
    padding: 18px;
    color: var(--bp-ink);
}
.mcpd-mock__btn {
    margin-top: 14px;
    border-radius: 10px;
    background: var(--bp-teal);
    padding: 9px;
    text-align: center;
    font-size: 0.85rem;
    font-weight: 500;
    color: #fff;
}
.mcpd-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 999px;
    background: #fff;
    border: 1px solid var(--bp-line);
    padding: 7px 14px;
    font-size: 0.88rem;
    color: var(--bp-ink-2);
}
.mcpd-chip :deep(svg) {
    color: var(--bp-teal);
}
.mcpd-h3 {
    margin: 2rem 0 0.75rem;
    font-size: 1.05rem;
    font-weight: 500;
    color: var(--bp-ink);
}
.mcpd-tools {
    overflow: hidden;
    border: 1px solid var(--bp-line);
    border-radius: 16px;
    background: #fff;
}
.mcpd-tool + .mcpd-tool {
    border-top: 1px solid var(--bp-line);
}
.mcpd-tool__head {
    display: flex;
    width: 100%;
    align-items: flex-start;
    gap: 14px;
    padding: 12px 16px;
    text-align: left;
}
.mcpd-tool__head:hover {
    background: #f8fbfb;
}
.mcpd-tool__name {
    flex-shrink: 0;
    min-width: 13rem;
    font-size: 0.82rem;
    font-weight: 500;
    color: var(--bp-teal);
}
.mcpd-tool__desc {
    flex: 1;
    font-size: 0.86rem;
    line-height: 1.5;
    color: var(--bp-ink-3);
}
.mcpd-tool__params {
    display: grid;
    gap: 6px;
    border-top: 1px dashed var(--bp-line);
    background: #fbfdfd;
    padding: 12px 16px 14px;
    font-size: 0.84rem;
}
.mcpd-type {
    margin-left: 6px;
    font-size: 0.75rem;
    color: var(--bp-ink-4);
}
.mcpd-req {
    margin-left: 6px;
    border-radius: 999px;
    background: #fef6e0;
    padding: 1px 7px;
    font-size: 0.7rem;
    color: #92400e;
}
.mcpd-end {
    margin-top: 4rem;
    border-radius: 24px;
    background: linear-gradient(135deg, var(--bp-teal-soft), #fff 60%);
    border: 1px solid var(--bp-line);
    padding: 28px;
}
@media (max-width: 640px) {
    .mcpd-tool__head {
        flex-direction: column;
        gap: 4px;
    }
    .mcpd-tool__name {
        min-width: 0;
    }
}
</style>
