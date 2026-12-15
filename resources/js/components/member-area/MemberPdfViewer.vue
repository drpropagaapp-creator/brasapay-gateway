<script setup>
/**
 * Leitor de PDF dentro da aula (área de membros / PWA).
 * Renderiza com pdf.js página a página, conforme a pessoa rola, para funcionar
 * igual no iPhone e no Android (onde o navegador não mostra PDF em iframe).
 */
import { ref, shallowRef, computed, watch, nextTick, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    url: { type: String, required: true },
    name: { type: String, default: 'Material' },
});

const emit = defineEmits(['download']);

const ZOOM_STEPS = [0.75, 1, 1.25, 1.5, 2, 2.5, 3];
const MAX_CANVAS_PIXELS = 12_000_000; // limite seguro para Safari no iPhone
const MAX_PAGE_WIDTH = 900; // em telas grandes a página não passa disso (em 100%)

const status = ref('loading'); // loading | ready | error
const progress = ref(0);
const errorMessage = ref('');
const pages = ref([]); // [{ n, ratio }]
const currentPage = ref(1);
const zoomIndex = ref(1);
const fullscreen = ref(false);
const containerWidth = ref(0);

const scroller = ref(null);
const pdfDoc = shallowRef(null);
const pageEls = new Map();
const rendered = new Map(); // n -> largura renderizada
const renderTasks = new Map();
let visibleObserver = null;
let pageObserver = null;
let resizeObserver = null;
let loadToken = 0;

const zoom = computed(() => ZOOM_STEPS[zoomIndex.value]);
const pageWidth = computed(() => Math.max(200, Math.floor(Math.min(containerWidth.value - 24, MAX_PAGE_WIDTH) * zoom.value)));
const zoomLabel = computed(() => `${Math.round(zoom.value * 100)}%`);

// Um único worker para todos os PDFs abertos. Importado com ?worker para o Vite gerar
// um arquivo .js comum (não depende do servidor conhecer o tipo .mjs).
let sharedWorker = null;

async function loadPdfjs() {
    const [pdfjs, { default: PdfWorker }] = await Promise.all([
        import('pdfjs-dist/legacy/build/pdf.mjs'),
        import('pdfjs-dist/legacy/build/pdf.worker.min.mjs?worker'),
    ]);
    if (!sharedWorker) {
        sharedWorker = new PdfWorker();
        pdfjs.GlobalWorkerOptions.workerPort = sharedWorker;
    }
    return pdfjs;
}

async function fetchPdfBytes(url, token) {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { Accept: 'application/pdf, application/json' },
    });
    const type = response.headers.get('content-type') || '';
    if (!response.ok || type.includes('application/json') || type.includes('text/html')) {
        let message = 'Não foi possível abrir este PDF aqui.';
        if (type.includes('application/json')) {
            const data = await response.json().catch(() => ({}));
            if (data?.message) message = String(data.message);
        }
        throw new Error(message);
    }
    const total = Number(response.headers.get('content-length')) || 0;
    if (!response.body || !total) {
        return new Uint8Array(await response.arrayBuffer());
    }
    const reader = response.body.getReader();
    const chunks = [];
    let received = 0;
    for (;;) {
        const { done, value } = await reader.read();
        if (done) break;
        if (token !== loadToken) {
            reader.cancel().catch(() => {});
            throw new Error('cancelado');
        }
        chunks.push(value);
        received += value.length;
        progress.value = Math.min(99, Math.round((received / total) * 100));
    }
    const bytes = new Uint8Array(received);
    let offset = 0;
    for (const c of chunks) {
        bytes.set(c, offset);
        offset += c.length;
    }
    return bytes;
}

async function load() {
    const token = ++loadToken;
    status.value = 'loading';
    progress.value = 0;
    errorMessage.value = '';
    teardownDoc();
    try {
        const [pdfjs, bytes] = await Promise.all([loadPdfjs(), fetchPdfBytes(props.url, token)]);
        if (token !== loadToken) return;
        const doc = await pdfjs.getDocument({ data: bytes, isEvalSupported: false }).promise;
        if (token !== loadToken) {
            doc.destroy();
            return;
        }
        pdfDoc.value = doc;
        const first = await doc.getPage(1);
        const vp = first.getViewport({ scale: 1 });
        const defaultRatio = vp.height / vp.width;
        const list = [];
        for (let n = 1; n <= doc.numPages; n++) list.push({ n, ratio: defaultRatio });
        pages.value = list;
        currentPage.value = 1;
        status.value = 'ready';
        progress.value = 100;
        await nextTick();
        measure();
        observePages();
    } catch (e) {
        if (token !== loadToken) return;
        status.value = 'error';
        errorMessage.value = e?.message && e.message !== 'cancelado' ? e.message : 'Não foi possível abrir este PDF aqui.';
    }
}

function setPageEl(n, el) {
    if (el) pageEls.set(n, el);
    else pageEls.delete(n);
}

function observePages() {
    visibleObserver?.disconnect();
    pageObserver?.disconnect();
    if (!scroller.value) return;
    visibleObserver = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (entry.isIntersecting) renderPage(Number(entry.target.dataset.page));
            }
        },
        { root: scroller.value, rootMargin: '600px 0px' },
    );
    pageObserver = new IntersectionObserver(
        (entries) => {
            const best = entries.filter((e) => e.isIntersecting).sort((a, b) => b.intersectionRatio - a.intersectionRatio)[0];
            if (best) currentPage.value = Number(best.target.dataset.page);
        },
        { root: scroller.value, threshold: [0.25, 0.5, 0.75] },
    );
    for (const el of pageEls.values()) {
        visibleObserver.observe(el);
        pageObserver.observe(el);
    }
}

async function renderPage(n) {
    const doc = pdfDoc.value;
    const el = pageEls.get(n);
    if (!doc || !el) return;
    const width = pageWidth.value;
    if (rendered.get(n) === width || renderTasks.has(n)) return;
    try {
        const page = await doc.getPage(n);
        const base = page.getViewport({ scale: 1 });
        const entry = pages.value[n - 1];
        if (entry && Math.abs(entry.ratio - base.height / base.width) > 0.001) {
            entry.ratio = base.height / base.width;
        }
        let dpr = Math.min(window.devicePixelRatio || 1, 2);
        const cssHeight = width * (base.height / base.width);
        while (width * dpr * cssHeight * dpr > MAX_CANVAS_PIXELS && dpr > 1) dpr -= 0.25;
        const viewport = page.getViewport({ scale: (width / base.width) * dpr });
        const canvas = document.createElement('canvas');
        canvas.width = Math.floor(viewport.width);
        canvas.height = Math.floor(viewport.height);
        canvas.style.width = '100%';
        canvas.style.height = '100%';
        canvas.style.display = 'block';
        const task = page.render({ canvasContext: canvas.getContext('2d'), viewport });
        renderTasks.set(n, task);
        await task.promise;
        renderTasks.delete(n);
        if (pdfDoc.value !== doc || pageWidth.value !== width) return;
        el.replaceChildren(canvas);
        rendered.set(n, width);
    } catch (e) {
        renderTasks.delete(n);
    }
}

function rerenderVisible() {
    rendered.clear();
    for (const t of renderTasks.values()) t.cancel?.();
    renderTasks.clear();
    if (!scroller.value) return;
    const box = scroller.value.getBoundingClientRect();
    for (const [n, el] of pageEls) {
        const r = el.getBoundingClientRect();
        if (r.bottom > box.top - 600 && r.top < box.bottom + 600) renderPage(n);
    }
}

function measure() {
    if (scroller.value) containerWidth.value = scroller.value.clientWidth;
}

function setZoom(delta) {
    const next = Math.min(ZOOM_STEPS.length - 1, Math.max(0, zoomIndex.value + delta));
    if (next === zoomIndex.value) return;
    const el = scroller.value;
    const before = el ? el.scrollTop / Math.max(1, el.scrollHeight) : 0;
    zoomIndex.value = next;
    nextTick(() => {
        if (el) el.scrollTop = before * el.scrollHeight;
        rerenderVisible();
    });
}

function goToPage(n) {
    const el = pageEls.get(n);
    if (el && scroller.value) {
        scroller.value.scrollTo({ top: el.offsetTop - 12, behavior: 'smooth' });
    }
}

function toggleFullscreen() {
    fullscreen.value = !fullscreen.value;
}

function onKey(e) {
    if (e.key === 'Escape' && fullscreen.value) fullscreen.value = false;
}

watch(fullscreen, (on) => {
    document.documentElement.style.overflow = on ? 'hidden' : '';
    nextTick(() => {
        measure();
        rerenderVisible();
    });
});

let resizeTimer = null;
watch(containerWidth, (w, old) => {
    if (!old || w === old) return;
    clearTimeout(resizeTimer);
    resizeTimer = setTimeout(rerenderVisible, 150);
});

watch(() => props.url, () => load());

function teardownDoc() {
    visibleObserver?.disconnect();
    pageObserver?.disconnect();
    for (const t of renderTasks.values()) t.cancel?.();
    renderTasks.clear();
    rendered.clear();
    pages.value = [];
    if (pdfDoc.value) {
        pdfDoc.value.destroy();
        pdfDoc.value = null;
    }
}

onMounted(() => {
    measure();
    if (typeof ResizeObserver !== 'undefined' && scroller.value) {
        resizeObserver = new ResizeObserver(measure);
        resizeObserver.observe(scroller.value);
    }
    window.addEventListener('keydown', onKey);
    load();
});

onBeforeUnmount(() => {
    loadToken++;
    clearTimeout(resizeTimer);
    resizeObserver?.disconnect();
    window.removeEventListener('keydown', onKey);
    if (fullscreen.value) document.documentElement.style.overflow = '';
    teardownDoc();
});
</script>

<template>
    <div
        class="pdf-viewer flex flex-col bg-zinc-900"
        :class="fullscreen ? 'fixed inset-0 z-[80]' : 'relative'"
    >
        <div class="flex items-center gap-2 border-b border-zinc-700 bg-zinc-900/95 px-3 py-2 text-sm text-zinc-200">
            <svg class="h-5 w-5 shrink-0 text-[var(--ma-primary)]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" /></svg>
            <span class="min-w-0 flex-1 truncate font-medium">{{ name }}</span>
            <span v-if="status === 'ready'" class="hidden shrink-0 tabular-nums text-zinc-400 sm:inline">
                Página {{ currentPage }} de {{ pages.length }}
            </span>
            <div v-if="status === 'ready'" class="flex shrink-0 items-center gap-1">
                <button type="button" class="pdf-btn" :disabled="zoomIndex === 0" aria-label="Diminuir zoom" @click="setZoom(-1)">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2.5" d="M5 12h14" /></svg>
                </button>
                <span class="w-11 text-center tabular-nums text-xs text-zinc-400">{{ zoomLabel }}</span>
                <button type="button" class="pdf-btn" :disabled="zoomIndex === ZOOM_STEPS.length - 1" aria-label="Aumentar zoom" @click="setZoom(1)">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-width="2.5" d="M12 5v14M5 12h14" /></svg>
                </button>
            </div>
            <button type="button" class="pdf-btn" aria-label="Baixar PDF" title="Baixar" @click="emit('download')">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
            </button>
            <button type="button" class="pdf-btn" :aria-label="fullscreen ? 'Sair da tela cheia' : 'Tela cheia'" :title="fullscreen ? 'Fechar' : 'Tela cheia'" @click="toggleFullscreen">
                <svg v-if="!fullscreen" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4h4M20 8V4h-4M4 16v4h4M20 16v4h-4" /></svg>
                <svg v-else class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 6l12 12M18 6L6 18" /></svg>
            </button>
        </div>

        <div
            ref="scroller"
            class="pdf-scroller relative overflow-auto bg-zinc-950/60"
            :class="fullscreen ? 'flex-1' : 'h-[72vh] max-h-[900px] min-h-[420px]'"
        >
            <div v-if="status === 'loading'" class="absolute inset-0 flex flex-col items-center justify-center gap-3 text-zinc-400">
                <div class="h-1.5 w-48 overflow-hidden rounded-full bg-zinc-800">
                    <div class="h-full rounded-full bg-[var(--ma-primary)] transition-[width] duration-200" :style="{ width: `${Math.max(6, progress)}%` }" />
                </div>
                <span class="text-sm">Abrindo o PDF{{ progress ? ` · ${progress}%` : '' }}</span>
            </div>

            <div v-else-if="status === 'error'" class="absolute inset-0 flex flex-col items-center justify-center gap-4 p-6 text-center text-zinc-300">
                <p class="max-w-sm text-sm">{{ errorMessage }}</p>
                <div class="flex flex-wrap justify-center gap-2">
                    <button type="button" class="rounded-lg border border-zinc-600 px-4 py-2 text-sm hover:bg-zinc-800" @click="load">Tentar de novo</button>
                    <button type="button" class="rounded-lg bg-[var(--ma-primary)] px-4 py-2 text-sm font-medium text-white hover:opacity-90" @click="emit('download')">Baixar o PDF</button>
                </div>
            </div>

            <div v-else class="flex flex-col items-center gap-3 px-3 py-3" :style="{ width: pageWidth + 24 > containerWidth ? `${pageWidth + 24}px` : '100%' }">
                <div
                    v-for="p in pages"
                    :key="p.n"
                    :ref="(el) => setPageEl(p.n, el)"
                    :data-page="p.n"
                    class="pdf-page relative shrink-0 overflow-hidden rounded-sm bg-white shadow-lg shadow-black/40"
                    :style="{ width: `${pageWidth}px`, height: `${Math.round(pageWidth * p.ratio)}px` }"
                />
            </div>
        </div>

        <div v-if="status === 'ready' && pages.length > 1" class="flex items-center justify-center gap-3 border-t border-zinc-700 bg-zinc-900/95 px-3 py-2 text-sm text-zinc-300 sm:hidden">
            <button type="button" class="pdf-btn" :disabled="currentPage <= 1" aria-label="Página anterior" @click="goToPage(currentPage - 1)">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" /></svg>
            </button>
            <span class="tabular-nums">Página {{ currentPage }} de {{ pages.length }}</span>
            <button type="button" class="pdf-btn" :disabled="currentPage >= pages.length" aria-label="Próxima página" @click="goToPage(currentPage + 1)">
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" /></svg>
            </button>
        </div>
    </div>
</template>

<style scoped>
.pdf-btn {
    display: inline-flex;
    height: 2.25rem;
    width: 2.25rem;
    align-items: center;
    justify-content: center;
    border-radius: 0.5rem;
    color: rgb(228 228 231);
    transition: background-color 0.15s;
}
.pdf-btn:hover:not(:disabled) {
    background: rgb(63 63 70 / 0.7);
}
.pdf-btn:disabled {
    opacity: 0.35;
}
.pdf-scroller {
    -webkit-overflow-scrolling: touch;
    overscroll-behavior: contain;
}
.pdf-page:empty::before {
    content: '';
    position: absolute;
    left: 50%;
    top: 50%;
    width: 28px;
    height: 28px;
    margin: -14px 0 0 -14px;
    border-radius: 9999px;
    border: 3px solid rgb(228 228 231);
    border-top-color: var(--ma-primary, #71717a);
    animation: pdf-spin 0.8s linear infinite;
}
@keyframes pdf-spin {
    to {
        transform: rotate(360deg);
    }
}
.pdf-viewer.fixed {
    padding-top: env(safe-area-inset-top);
    padding-bottom: env(safe-area-inset-bottom);
}
</style>
