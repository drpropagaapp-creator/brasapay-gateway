<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import Button from '@/components/ui/Button.vue';
import {
    ArrowLeft,
    BookOpen,
    Check,
    ChevronDown,
    Copy,
    ExternalLink,
    Info,
    KeyRound,
    Lock,
    RefreshCw,
    ShieldCheck,
    Sparkles,
} from 'lucide-vue-next';
import {
    MCP_CAN,
    MCP_CANNOT,
    MCP_PROMPTS,
    claudeCodeTokenCommand,
    claudeDesktopConfig,
    mcpAis,
    mcpRich,
    MCP_NAME,
} from '@/components/mcp/mcpGuide.js';

defineOptions({ layout: LayoutInfoprodutor });

const props = defineProps({
    mcp: { type: Object, default: null },
    is_team: { type: Boolean, default: false },
    docs_url: { type: String, default: '/docs/mcp' },
});

const serverUrl = computed(() => props.mcp?.server_url || '');
const ais = computed(() => mcpAis(serverUrl.value));
const aiId = ref('chatgpt');
const ai = computed(() => ais.value.find((a) => a.id === aiId.value) || ais.value[0]);
const apps = computed(() => (Array.isArray(props.mcp?.apps) ? props.mcp.apps : []));
const tokenActive = computed(() => Boolean(props.mcp?.token_active));
const connected = computed(() => Boolean(props.mcp?.connected));

const copied = ref('');
const errorMessage = ref('');
const saving = ref(false);
const revealedToken = ref('');
const devOpen = ref(false);
const devTab = ref('claude-code');

const devSnippet = computed(() => {
    const token = revealedToken.value;
    if (devTab.value === 'claude-desktop') return claudeDesktopConfig(serverUrl.value, token);
    if (devTab.value === 'cursor') {
        return JSON.stringify(
            {
                mcpServers: {
                    [MCP_NAME]: {
                        url: serverUrl.value,
                        headers: { Authorization: `Bearer ${token || 'mcp_live_SEU_TOKEN'}` },
                    },
                },
            },
            null,
            2,
        );
    }
    return claudeCodeTokenCommand(serverUrl.value, token);
});

function formatDate(iso) {
    if (!iso) return 'ainda não usou';
    try {
        return new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
    } catch (_) {
        return iso;
    }
}

async function copy(value, key) {
    if (!value) return;
    try {
        await navigator.clipboard.writeText(value);
        copied.value = key;
        window.setTimeout(() => {
            if (copied.value === key) copied.value = '';
        }, 2000);
    } catch (_) {
        errorMessage.value = 'Não foi possível copiar. Selecione o texto e copie manualmente.';
    }
}

function reload() {
    router.reload({ only: ['mcp'] });
}

async function createToken(isRotate) {
    if (isRotate && !window.confirm('Gerar um token novo? O token atual para de funcionar na hora. As IAs conectadas pelo login continuam funcionando.')) {
        return;
    }
    saving.value = true;
    errorMessage.value = '';
    try {
        const { data } = await axios.post(isRotate ? '/integracoes/mcp/rotate' : '/integracoes/mcp');
        revealedToken.value = data.token || '';
        reload();
    } catch (err) {
        errorMessage.value = err.response?.data?.message || 'Não foi possível gerar o token.';
    } finally {
        saving.value = false;
    }
}

async function disconnectAll() {
    if (!window.confirm('Desconectar todas as IAs desta conta? ChatGPT, Claude e qualquer outra param na hora, e o token de desenvolvedor é apagado. Você pode conectar de novo quando quiser.')) {
        return;
    }
    saving.value = true;
    errorMessage.value = '';
    try {
        await axios.delete('/integracoes/mcp');
        revealedToken.value = '';
        reload();
    } catch (err) {
        errorMessage.value = err.response?.data?.message || 'Não foi possível desconectar.';
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div class="mx-auto max-w-4xl space-y-6 pb-12">
        <Link
            href="/integracoes"
            class="inline-flex items-center gap-1.5 text-sm text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200"
        >
            <ArrowLeft class="h-4 w-4" /> Integrações
        </Link>

        <!-- Cabeçalho -->
        <header class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex items-start gap-4">
                <img src="/images/integrations/mcp.svg" alt="" class="h-12 w-12 shrink-0 rounded-xl bg-zinc-100 p-2 dark:bg-zinc-800" />
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-xl font-semibold text-zinc-900 dark:text-white">BrasaPay MCP</h1>
                        <span class="rounded-full bg-zinc-900 px-2 py-0.5 text-xs font-medium text-white dark:bg-white dark:text-zinc-900">Beta</span>
                    </div>
                    <p class="mt-1 max-w-2xl text-sm text-zinc-600 dark:text-zinc-400">
                        Conecte o ChatGPT, o Claude ou o Codex à sua conta e pergunte quanto vendeu, peça um relatório
                        ou monte produtos e cupons conversando, sem abrir o painel.
                    </p>
                </div>
            </div>
            <a
                :href="docs_url"
                target="_blank"
                rel="noopener"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-zinc-200 px-3 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800"
            >
                <BookOpen class="h-4 w-4" /> Documentação <ExternalLink class="h-3.5 w-3.5 opacity-60" />
            </a>
        </header>

        <p v-if="errorMessage" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-200">
            {{ errorMessage }}
        </p>

        <!-- IAs conectadas -->
        <section
            v-if="connected"
            class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-5 dark:border-emerald-900/60 dark:bg-emerald-950/20"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <span class="h-2.5 w-2.5 rounded-full bg-emerald-500" />
                    <h2 class="text-sm font-semibold text-emerald-900 dark:text-emerald-200">Sua conta está conectada</h2>
                </div>
                <Button v-if="!is_team" variant="outline" size="sm" :disabled="saving" @click="disconnectAll">
                    Desconectar tudo
                </Button>
            </div>
            <ul class="mt-3 space-y-1.5 text-sm text-emerald-900/90 dark:text-emerald-100/90">
                <li v-for="app in apps" :key="app.name + app.connected_at">
                    <strong>{{ app.name }}</strong> pelo login · último uso: {{ formatDate(app.last_used_at) }}
                </li>
                <li v-if="tokenActive">
                    <strong>Token de desenvolvedor</strong> {{ mcp?.masked_token }} · último uso: {{ formatDate(mcp?.last_used_at) }}
                </li>
            </ul>
        </section>

        <!-- Passo a passo -->
        <section class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm sm:p-7 dark:border-zinc-800 dark:bg-zinc-900">
            <h2 class="text-lg font-semibold text-zinc-900 dark:text-white">Conecte sua IA ao BrasaPay</h2>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                Você entra com o seu login do BrasaPay, sem chave e sem código.
            </p>

            <ol class="mt-6 space-y-8">
                <!-- 1 -->
                <li class="mcp-step">
                    <span class="mcp-step__n">1</span>
                    <div class="min-w-0 flex-1">
                        <h3 class="mcp-step__t text-zinc-900 dark:text-white">Qual IA você usa?</h3>
                        <div class="mt-3 flex flex-wrap gap-2" role="tablist">
                            <button
                                v-for="item in ais"
                                :key="item.id"
                                type="button"
                                role="tab"
                                :aria-selected="aiId === item.id"
                                class="rounded-full border px-4 py-1.5 text-sm font-medium transition"
                                :class="aiId === item.id
                                    ? 'border-zinc-900 bg-zinc-900 text-white dark:border-white dark:bg-white dark:text-zinc-900'
                                    : 'border-zinc-200 text-zinc-700 hover:border-zinc-300 hover:bg-zinc-50 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800'"
                                @click="aiId = item.id"
                            >
                                {{ item.label }}
                            </button>
                        </div>
                    </div>
                </li>

                <!-- 2 -->
                <li class="mcp-step">
                    <span class="mcp-step__n">2</span>
                    <div class="min-w-0 flex-1">
                        <h3 class="mcp-step__t text-zinc-900 dark:text-white">Siga os passos no {{ ai.label }}</h3>
                        <ol class="mt-3 space-y-2.5">
                            <li v-for="(s, i) in ai.steps" :key="ai.id + i" class="flex gap-3 text-sm text-zinc-700 dark:text-zinc-300">
                                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-xs font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ i + 1 }}</span>
                                <span class="mcp-rich" v-html="mcpRich(s)" />
                            </li>
                        </ol>

                        <p class="mt-5 text-xs font-medium uppercase tracking-wide text-zinc-500 dark:text-zinc-400">Endereço</p>
                        <div class="mt-1.5 flex items-center gap-2 rounded-xl border border-zinc-200 bg-zinc-50 p-1.5 pl-4 dark:border-zinc-700 dark:bg-zinc-800/60">
                            <code class="min-w-0 flex-1 truncate text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ serverUrl }}</code>
                            <Button variant="primary" size="sm" @click="copy(serverUrl, 'url')">
                                <Check v-if="copied === 'url'" class="h-4 w-4" />
                                <Copy v-else class="h-4 w-4" />
                                {{ copied === 'url' ? 'Copiado' : 'Copiar' }}
                            </Button>
                        </div>

                        <div v-for="(ex, i) in ai.extras" :key="ai.id + 'x' + i" class="mt-4">
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ ex.label }}</p>
                            <div class="mcp-code mt-1.5">
                                <pre>{{ ex.code }}</pre>
                                <button type="button" class="mcp-code__copy" @click="copy(ex.code, ai.id + 'x' + i)">
                                    <Check v-if="copied === ai.id + 'x' + i" class="h-3.5 w-3.5" />
                                    <Copy v-else class="h-3.5 w-3.5" />
                                    {{ copied === ai.id + 'x' + i ? 'Copiado' : 'Copiar' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </li>

                <!-- 3 -->
                <li class="mcp-step">
                    <span class="mcp-step__n">3</span>
                    <div class="min-w-0 flex-1">
                        <h3 class="mcp-step__t text-zinc-900 dark:text-white">Entre com a sua conta BrasaPay</h3>
                        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                            A IA abre a tela de login do BrasaPay. Entre com o mesmo e-mail e senha do painel e clique em
                            <strong class="text-zinc-800 dark:text-zinc-200">Autorizar</strong>. Pronto: a IA já pode responder.
                        </p>
                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <div class="mcp-mock">
                                <p class="mcp-mock__cap">1 · Login</p>
                                <div class="mcp-mock__card">
                                    <img src="/images/brasapay/icone.png" alt="" class="h-7 w-7" />
                                    <p class="mt-2 text-sm font-semibold text-zinc-900">Entrar no BrasaPay</p>
                                    <div class="mcp-mock__field">seu@email.com</div>
                                    <div class="mcp-mock__field">••••••••</div>
                                    <div class="mcp-mock__btn">Entrar</div>
                                </div>
                            </div>
                            <div class="mcp-mock">
                                <p class="mcp-mock__cap">2 · Autorizar</p>
                                <div class="mcp-mock__card">
                                    <ShieldCheck class="h-7 w-7 text-emerald-600" />
                                    <p class="mt-2 text-sm font-semibold text-zinc-900">{{ ai.label }} quer acessar sua conta</p>
                                    <p class="mt-1 text-[11px] leading-snug text-zinc-500">Catálogo, vendas, área de membros e saldo. Saque só com o seu código.</p>
                                    <div class="mcp-mock__btn">Autorizar</div>
                                </div>
                            </div>
                        </div>
                        <p class="mt-3 flex items-start gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                            <Lock class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                            Se a sua conta tem verificação em duas etapas, o código também é pedido. A IA nunca vê a sua senha.
                        </p>
                    </div>
                </li>

                <!-- 4 -->
                <li class="mcp-step">
                    <span class="mcp-step__n">4</span>
                    <div class="min-w-0 flex-1">
                        <h3 class="mcp-step__t text-zinc-900 dark:text-white">Experimente perguntar</h3>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button
                                v-for="(p, i) in MCP_PROMPTS"
                                :key="p"
                                type="button"
                                class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200 bg-zinc-50 px-3 py-1.5 text-sm text-zinc-700 hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-200 dark:hover:bg-zinc-800"
                                title="Copiar pergunta"
                                @click="copy(p, 'p' + i)"
                            >
                                <Check v-if="copied === 'p' + i" class="h-3.5 w-3.5 text-emerald-600" />
                                <Sparkles v-else class="h-3.5 w-3.5 text-zinc-500 dark:text-zinc-400" />
                                {{ p }}
                            </button>
                        </div>
                        <p class="mt-4 flex items-start gap-2 rounded-xl bg-zinc-50 p-3 text-sm text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">
                            <Info class="mt-0.5 h-4 w-4 shrink-0 text-zinc-500 dark:text-zinc-400" />
                            <span>
                                A IA lê à vontade. Para criar ou alterar algo, ela primeiro mostra uma prévia do que vai mudar
                                e só grava depois que você confirma na conversa.
                            </span>
                        </p>
                    </div>
                </li>
            </ol>
        </section>

        <!-- Pode / não pode -->
        <section class="grid gap-4 md:grid-cols-2">
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">O que a IA pode fazer</h3>
                <ul class="mt-3 space-y-2">
                    <li v-for="item in MCP_CAN" :key="item" class="flex gap-2 text-sm text-zinc-600 dark:text-zinc-400">
                        <Check class="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" /> {{ item }}
                    </li>
                </ul>
            </div>
            <div class="rounded-2xl border border-zinc-200 bg-white p-5 dark:border-zinc-800 dark:bg-zinc-900">
                <h3 class="text-sm font-semibold text-zinc-900 dark:text-white">O que a IA nunca faz</h3>
                <ul class="mt-3 space-y-2">
                    <li v-for="item in MCP_CANNOT" :key="item" class="flex gap-2 text-sm text-zinc-600 dark:text-zinc-400">
                        <Lock class="mt-0.5 h-4 w-4 shrink-0 text-zinc-400" /> {{ item }}
                    </li>
                </ul>
            </div>
        </section>

        <!-- Desenvolvedores -->
        <section v-if="!is_team" class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
            <button
                type="button"
                class="flex w-full items-center justify-between gap-3 p-5 text-left"
                :aria-expanded="devOpen"
                @click="devOpen = !devOpen"
            >
                <span class="flex items-center gap-3">
                    <KeyRound class="h-5 w-5 text-zinc-500" />
                    <span>
                        <span class="block text-sm font-semibold text-zinc-900 dark:text-white">Para desenvolvedores: conectar com token</span>
                        <span class="block text-xs text-zinc-500 dark:text-zinc-400">Para automações e ferramentas que não abrem a tela de login.</span>
                    </span>
                </span>
                <ChevronDown class="h-5 w-5 text-zinc-400 transition" :class="devOpen ? 'rotate-180' : ''" />
            </button>
            <div v-show="devOpen" class="space-y-4 border-t border-zinc-200 p-5 dark:border-zinc-800">
                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    O token dá o mesmo acesso do login, sem expirar. Use só onde o login não funciona e guarde como uma senha.
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <Button v-if="!tokenActive" variant="primary" :disabled="saving" @click="createToken(false)">
                        <KeyRound class="h-4 w-4" /> {{ saving ? 'Gerando...' : 'Gerar token' }}
                    </Button>
                    <template v-else>
                        <span class="rounded-lg bg-zinc-100 px-3 py-2 font-mono text-sm text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200">{{ mcp?.masked_token }}</span>
                        <Button variant="outline" size="sm" :disabled="saving" @click="createToken(true)">
                            <RefreshCw class="h-4 w-4" /> Gerar outro
                        </Button>
                    </template>
                </div>

                <div v-if="revealedToken" class="rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900/60 dark:bg-amber-950/30">
                    <p class="text-sm font-semibold text-amber-900 dark:text-amber-200">Copie agora: este token não aparece de novo.</p>
                    <div class="mt-2 flex items-center gap-2">
                        <code class="min-w-0 flex-1 break-all text-sm text-zinc-900 dark:text-zinc-100">{{ revealedToken }}</code>
                        <Button variant="outline" size="sm" @click="copy(revealedToken, 'token')">
                            <Check v-if="copied === 'token'" class="h-4 w-4" />
                            <Copy v-else class="h-4 w-4" />
                            {{ copied === 'token' ? 'Copiado' : 'Copiar' }}
                        </Button>
                    </div>
                </div>

                <div>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="tab in [{ id: 'claude-code', label: 'Claude Code' }, { id: 'claude-desktop', label: 'Claude Desktop' }, { id: 'cursor', label: 'Cursor' }]"
                            :key="tab.id"
                            type="button"
                            class="rounded-lg px-3 py-1.5 text-sm font-medium"
                            :class="devTab === tab.id
                                ? 'bg-zinc-900 text-white dark:bg-white dark:text-zinc-900'
                                : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800'"
                            @click="devTab = tab.id"
                        >
                            {{ tab.label }}
                        </button>
                    </div>
                    <div class="mcp-code mt-2">
                        <pre>{{ devSnippet }}</pre>
                        <button type="button" class="mcp-code__copy" @click="copy(devSnippet, 'dev')">
                            <Check v-if="copied === 'dev'" class="h-3.5 w-3.5" />
                            <Copy v-else class="h-3.5 w-3.5" />
                            {{ copied === 'dev' ? 'Copiado' : 'Copiar' }}
                        </button>
                    </div>
                    <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                        O token vai no cabeçalho <code>Authorization: Bearer</code> (ou <code>X-MCP-Token</code>). Gerar outro desliga o anterior na hora.
                    </p>
                </div>
            </div>
        </section>
        <p v-else class="text-sm text-zinc-500 dark:text-zinc-400">
            Você entra como membro da equipe. Se aparecer um aviso no login, peça ao titular da conta para ligar o MCP aqui em Integrações.
        </p>
    </div>
</template>

<style scoped>
.mcp-step {
    display: flex;
    gap: 1rem;
}
.mcp-step__n {
    display: flex;
    height: 2rem;
    width: 2rem;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    border-radius: 9999px;
    background: var(--color-primary);
    color: #18181b;
    font-size: 0.875rem;
    font-weight: 700;
}
.mcp-step__t {
    padding-top: 0.3rem;
    font-size: 0.95rem;
    font-weight: 600;
}
.mcp-rich :deep(strong) {
    font-weight: 600;
}
.mcp-code {
    position: relative;
    border-radius: 0.75rem;
    background: #18181b;
    color: #e4e4e7;
}
.mcp-code pre {
    overflow-x: auto;
    padding: 0.9rem 1rem;
    padding-right: 6rem;
    font-size: 0.8rem;
    line-height: 1.55;
    white-space: pre;
}
.mcp-code__copy {
    position: absolute;
    top: 0.5rem;
    right: 0.5rem;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    border-radius: 0.5rem;
    background: rgb(255 255 255 / 0.1);
    padding: 0.3rem 0.6rem;
    font-size: 0.75rem;
    color: #fff;
}
.mcp-code__copy:hover {
    background: rgb(255 255 255 / 0.18);
}
.mcp-mock {
    border-radius: 0.9rem;
    background: linear-gradient(160deg, #0a7179, #072128);
    padding: 0.75rem;
}
.mcp-mock__cap {
    margin-bottom: 0.5rem;
    font-size: 0.7rem;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: rgb(255 255 255 / 0.7);
}
.mcp-mock__card {
    border-radius: 0.7rem;
    background: #fff;
    padding: 0.9rem;
}
.mcp-mock__field {
    margin-top: 0.45rem;
    border: 1px solid #e4e4e7;
    border-radius: 0.45rem;
    padding: 0.3rem 0.55rem;
    font-size: 0.7rem;
    color: #a1a1aa;
}
.mcp-mock__btn {
    margin-top: 0.6rem;
    border-radius: 0.45rem;
    background: #0a7179;
    padding: 0.35rem;
    text-align: center;
    font-size: 0.75rem;
    font-weight: 600;
    color: #fff;
}
</style>
