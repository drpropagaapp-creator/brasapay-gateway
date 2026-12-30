<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, toRaw, watch } from 'vue';
import { previewPage } from '@/lib/customPageContent';
import { buildUpsellSrcdoc, pageNonce, upsellPageData } from '@/lib/upsellCustomPage';

/**
 * Prévia da página própria em HTML (upsell e downsell), montada como o comprador recebe.
 * Textos e imagens mudam na hora, sem recarregar; código novo e textos usados pelo JavaScript recarregam.
 * A versão nova carrega por trás e só aparece pronta, para a prévia não piscar em branco.
 */
const props = defineProps({
    page: { type: Object, required: true },
    offers: { type: Array, default: () => [] },
});
const emit = defineEmits(['pick']);

/** Tempo de exemplo: na compra vale o prazo real do link. */
const PREVIEW_SECONDS = 1800;
const RELOAD_DELAY = 700;
/** Tempo para as animações de entrada terminarem antes de a versão nova aparecer. */
const SETTLE_DELAY = 900;

/** No máximo dois: o que aparece e o próximo, ainda carregando. */
const frames = shallowRef([]);
const shownId = ref(0);
const elements = new Map();
let lastId = 0;
let scrollTop = 0;
let timer = null;
let sent = {};

const setElement = (id, el) => (el ? elements.set(id, el) : elements.delete(id));
const send = (type, data, id = shownId.value) => elements.get(id)?.contentWindow?.postMessage({ type: `brasapay-previa-${type}`, ...data }, '*');

function reload() {
    clearTimeout(timer);
    const html = previewPage(props.page.base, props.page.items, toRaw(props.page.edits), toRaw(props.page.removals));
    lastId += 1;
    frames.value = [
        ...frames.value.filter((f) => f.id === shownId.value),
        { id: lastId, srcdoc: buildUpsellSrcdoc(html, pageNonce(), upsellPageData(props.offers, PREVIEW_SECONDS)) },
    ];
}

/** A nova carregou por trás: vai para o mesmo ponto da página, espera assentar e só então aparece. */
function onLoad(id) {
    if (!shownId.value) return reveal(id);
    send('rolar', { top: scrollTop }, id);
    setTimeout(reveal, SETTLE_DELAY, id);
}

/** Troca a versão antiga pela nova, já no mesmo ponto da página e com o que foi digitado nesse meio-tempo. */
function reveal(id) {
    if (id === shownId.value || !frames.value.some((f) => f.id === id)) return;
    shownId.value = id;
    sent = {};
    sendEdits();
    if (scrollTop) send('rolar', { top: scrollTop });
    frames.value = frames.value.filter((f) => f.id >= id);
}

function sendEdits() {
    for (const item of props.page.items) {
        if (item.kind === 'data' || !(item.id in props.page.edits) || sent[item.id] === props.page.edits[item.id]) continue;
        sent[item.id] = props.page.edits[item.id];
        send('trocar', { id: item.id, value: sent[item.id] });
    }
    for (const [id, value] of Object.entries(props.page.removals)) {
        if (sent[`e${id}`] === value) continue;
        sent[`e${id}`] = value;
        send('excluir', { id, value });
    }
}

const dataEdits = computed(() => props.page.items.filter((i) => i.kind === 'data')
    .map((i) => `${props.page.edits[i.id] ?? ''}${props.page.removed(i.target) ? '\u0001' : ''}`).join('\u0000'));

watch(() => props.page.base, () => {
    clearTimeout(timer);
    // Espera a pessoa parar de digitar no código; na primeira vez mostra logo.
    timer = setTimeout(reload, frames.value.length ? RELOAD_DELAY : 0);
}, { immediate: true });
watch(dataEdits, () => {
    clearTimeout(timer);
    timer = setTimeout(reload, RELOAD_DELAY);
});
watch(() => [{ ...props.page.edits }, { ...props.page.removals }], sendEdits);

function onMessage(event) {
    const id = [...elements].find(([, el]) => el.contentWindow === event.source)?.[0];
    if (!id) return;
    const data = event.data;
    if (data?.type === 'brasapay-previa-pronta' && Array.isArray(data.ids)) {
        props.page.visibleIds = new Set(data.ids);
        // Na abertura não há versão antiga para manter na tela.
        if (!shownId.value) reveal(id);
    } else if (id !== shownId.value) {
        // Ainda carregando por trás.
    } else if (data?.type === 'brasapay-previa-rolagem') {
        scrollTop = Number(data.top) || 0;
    } else if (data?.type === 'brasapay-previa-clique') {
        emit('pick', String(data.id));
    }
}

onMounted(() => window.addEventListener('message', onMessage));
onBeforeUnmount(() => {
    clearTimeout(timer);
    window.removeEventListener('message', onMessage);
});

defineExpose({ show: (id) => send('mostrar', { id }) });
</script>

<template>
    <div class="flex h-full min-h-[70vh] flex-col">
        <p class="px-4 py-3 text-sm font-medium text-zinc-600 dark:text-zinc-400">
            Prévia da sua página. É ela que o comprador vê; os botões de compra não funcionam aqui.
        </p>
        <!-- A próxima versão fica por baixo, não transparente: escondida, o navegador não a desenha. -->
        <div class="relative isolate min-h-0 flex-1 bg-white">
            <iframe
                v-for="item in frames"
                :key="item.id"
                :ref="(el) => setElement(item.id, el)"
                :srcdoc="item.srcdoc"
                title="Prévia da página"
                sandbox="allow-scripts"
                :class="['absolute inset-0 h-full w-full border-0', item.id === shownId ? 'z-10' : 'pointer-events-none']"
                :aria-hidden="item.id !== shownId"
                @load="onLoad(item.id)"
            />
        </div>
    </div>
</template>
