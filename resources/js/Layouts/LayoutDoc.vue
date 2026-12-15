<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from 'lucide-vue-next';

defineProps({
    showBack: { type: Boolean, default: true },
});

const page = usePage();

const docTitle = computed(() => page.props.pageTitle || 'Documentação');
const docSubtitle = computed(() => page.props.docSubtitle || '');
const publicMode = computed(() => Boolean(page.props.publicMode));
const currentPath = computed(() => String(page.url || '').split('?')[0]);

const links = [
    { href: '/docs/api-pagamentos', label: 'API de pagamentos', match: '/docs/api-pagamentos' },
    { href: '/docs/mcp', label: 'MCP para IA', match: '/docs/mcp' },
];

function isActive(link) {
    return currentPath.value === link.match || currentPath.value.startsWith(link.match + '/');
}

// BrasaPay: a documentação usa o visual claro da landing. Vindo do painel escuro,
// tira o modo escuro enquanto a página está aberta e devolve ao sair.
let previousDark = null;
onMounted(() => {
    previousDark = document.documentElement.classList.contains('dark');
    document.documentElement.classList.remove('dark');
});
onBeforeUnmount(() => {
    if (previousDark === true) document.documentElement.classList.add('dark');
});
</script>

<template>
    <div class="bp-root bp-docs doc-shell min-h-screen">
        <div class="doc-glow" aria-hidden="true" />
        <header class="doc-nav">
            <div class="doc-nav-in">
                <Link :href="publicMode ? '/' : '/dashboard'" class="doc-nav-logo" aria-label="BrasaPay — início">
                    <img src="/images/brasapay/logo-preta.png" alt="BrasaPay" />
                </Link>
                <span class="doc-nav-sep" aria-hidden="true" />
                <div class="doc-nav-title">
                    <p class="doc-nav-t">{{ docTitle }}</p>
                    <p v-if="docSubtitle" class="doc-nav-s">{{ docSubtitle }}</p>
                </div>

                <nav class="doc-nav-links" aria-label="Documentações">
                    <Link
                        v-for="link in links"
                        :key="link.href"
                        :href="link.href"
                        :class="{ 'is-on': isActive(link) }"
                    >
                        {{ link.label }}
                    </Link>
                </nav>

                <div class="doc-nav-cta">
                    <template v-if="publicMode">
                        <Link href="/login" class="doc-btn doc-btn-text">Entrar</Link>
                        <Link href="/cadastro" class="doc-btn doc-btn-primary">Abrir conta</Link>
                    </template>
                    <Link v-else-if="showBack" href="/aplicacoes-api" class="doc-btn doc-btn-ghost">
                        <ArrowLeft class="h-4 w-4" />
                        <span class="hidden md:inline">Voltar ao painel</span>
                    </Link>
                </div>
            </div>
        </header>
        <main class="relative mx-auto max-w-[1600px] px-4 pb-24 pt-6 sm:px-6">
            <slot />
        </main>
    </div>
</template>

<style scoped>
.doc-shell {
    position: relative;
    background: var(--bp-bg);
}
.doc-glow {
    pointer-events: none;
    position: absolute;
    inset: 0 0 auto 0;
    height: 620px;
    background:
        radial-gradient(760px 420px at 88% -8%, rgb(140 212 78 / 0.2), transparent 62%),
        radial-gradient(700px 420px at 4% 0%, rgb(10 113 121 / 0.14), transparent 60%);
}
.doc-nav {
    position: sticky;
    top: 12px;
    z-index: 30;
    padding: 12px 12px 0;
}
.doc-nav-in {
    margin: 0 auto;
    display: flex;
    max-width: 1600px;
    align-items: center;
    gap: 1rem;
    border-radius: 999px;
    border: 1px solid var(--bp-line);
    background: rgb(255 255 255 / 0.85);
    padding: 10px 12px 10px 22px;
    box-shadow: 0 14px 40px rgb(11 42 51 / 0.08);
    backdrop-filter: blur(18px) saturate(1.4);
}
.doc-nav-logo img {
    display: block;
    height: 28px;
    width: auto;
}
.doc-nav-sep {
    display: none;
    height: 28px;
    width: 1px;
    background: var(--bp-line-2);
}
.doc-nav-title {
    min-width: 0;
    display: none;
}
.doc-nav-t {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.88rem;
    font-weight: 500;
    color: var(--bp-ink);
}
.doc-nav-s {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 0.75rem;
    color: var(--bp-ink-4);
}
.doc-nav-links {
    display: none;
    flex: 1;
    justify-content: center;
    gap: 4px;
}
.doc-nav-links a {
    border-radius: 999px;
    padding: 8px 14px;
    font-size: 0.88rem;
    color: var(--bp-ink-3);
    transition: color 0.2s, background-color 0.2s;
}
.doc-nav-links a:hover {
    color: var(--bp-ink);
    background: var(--bp-chip);
}
.doc-nav-links a.is-on {
    background: var(--bp-ink);
    color: #fff;
    font-weight: 500;
}
.doc-nav-cta {
    margin-left: auto;
    display: flex;
    align-items: center;
    gap: 6px;
}
.doc-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    border-radius: 999px;
    padding: 9px 18px;
    font-size: 0.88rem;
    font-weight: 500;
    white-space: nowrap;
    transition: background-color 0.2s, color 0.2s, transform 0.2s var(--bp-ease);
}
.doc-btn-text {
    color: var(--bp-ink);
}
.doc-btn-text:hover {
    background: var(--bp-chip);
}
.doc-btn-primary {
    background: var(--bp-teal);
    color: #fff;
}
.doc-btn-primary:hover {
    background: var(--bp-teal-hover);
    transform: translateY(-1px);
}
.doc-btn-ghost {
    border: 1px solid var(--bp-line-2);
    color: var(--bp-ink-2);
}
.doc-btn-ghost:hover {
    background: var(--bp-chip);
}
@media (min-width: 640px) {
    .doc-nav-sep {
        display: block;
    }
    .doc-nav-title {
        display: block;
    }
}
@media (min-width: 1024px) {
    .doc-nav-links {
        display: flex;
    }
    .doc-nav-title {
        max-width: 220px;
    }
}
</style>
