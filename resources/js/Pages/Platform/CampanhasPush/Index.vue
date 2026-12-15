<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import LayoutPlatform from '@/Layouts/LayoutPlatform.vue';
import Button from '@/components/ui/Button.vue';
import { BellRing, Clock, ImagePlus, Loader2, RefreshCw, Send, Smartphone, Trash2, X } from 'lucide-vue-next';

defineOptions({ layout: LayoutPlatform });

const props = defineProps({
    app_name: { type: String, default: 'BrasaPay' },
    app_icon: { type: String, default: null },
    push_ready: { type: Boolean, default: false },
    audiences: { type: Object, default: () => ({}) },
    account_managers: { type: Array, default: () => [] },
    devices: { type: Object, default: () => ({ app_android: 0, app_ios: 0, total: 0 }) },
    timezone: { type: String, default: 'America/Sao_Paulo' },
});

const TITLE_MAX = 120;
const BODY_MAX = 500;
// Acima disso o celular corta o texto na notificação fechada.
const TITLE_SOFT = 50;
const BODY_SOFT = 150;

const DESTINATIONS = [
    { label: 'Início do painel', url: '/dashboard' },
    { label: 'Vendas', url: '/vendas' },
    { label: 'Financeiro', url: '/financeiro' },
    { label: 'Produtos', url: '/produtos' },
];

const form = reactive({
    title: '',
    body: '',
    url: '/dashboard',
    image_url: '',
    audience: 'all_merchants',
    sales_from: '',
    sales_to: '',
    account_manager_id: '',
    merchant_ids: [],
    send_mode: 'now',
    scheduled_local: '',
});

const previewPlatform = ref('android');
const notice = ref(null); // { type: 'ok' | 'erro', text }
const sending = ref(false);
const testing = ref(false);
const uploading = ref(false);

/* ---------- Público e alcance ---------- */
const reach = ref(null);
const reachLoading = ref(false);
let reachTimer = null;
let reachSeq = 0;

function audienceFilters() {
    const f = {};
    if (form.audience === 'with_sales' || form.audience === 'without_sales') {
        f.sales_from = form.sales_from;
        f.sales_to = form.sales_to;
    }
    if (form.audience === 'account_manager') {
        f.account_manager_id = Number(form.account_manager_id) || null;
    }
    if (form.audience === 'selected') {
        f.merchant_ids = form.merchant_ids.map((m) => m.id);
    }
    return f;
}

const audienceIncomplete = computed(() => {
    if (form.audience === 'with_sales' || form.audience === 'without_sales') {
        return !form.sales_from || !form.sales_to;
    }
    if (form.audience === 'account_manager') return !form.account_manager_id;
    if (form.audience === 'selected') return form.merchant_ids.length === 0;
    return false;
});

async function loadReach() {
    const seq = ++reachSeq;
    if (audienceIncomplete.value) {
        reach.value = null;
        return;
    }
    reachLoading.value = true;
    try {
        const res = await window.axios.post('/plataforma/campanhas-push/alcance', {
            audience: form.audience,
            audience_filters: audienceFilters(),
        });
        if (seq === reachSeq) reach.value = res.data?.reach ?? null;
    } catch {
        if (seq === reachSeq) reach.value = null;
    } finally {
        if (seq === reachSeq) reachLoading.value = false;
    }
}

function scheduleReach() {
    clearTimeout(reachTimer);
    reachTimer = setTimeout(loadReach, 350);
}

watch(
    () => [form.audience, form.sales_from, form.sales_to, form.account_manager_id, form.merchant_ids.length],
    scheduleReach
);

/* ---------- Infoprodutores selecionados ---------- */
const merchantQuery = ref('');
const merchantResults = ref([]);
const merchantSearching = ref(false);
let merchantTimer = null;

watch(merchantQuery, (q) => {
    clearTimeout(merchantTimer);
    if (q.trim().length < 2) {
        merchantResults.value = [];
        return;
    }
    merchantTimer = setTimeout(async () => {
        merchantSearching.value = true;
        try {
            const res = await window.axios.get('/plataforma/campanhas-push/infoprodutores', { params: { q: q.trim() } });
            const chosen = new Set(form.merchant_ids.map((m) => m.id));
            merchantResults.value = (res.data?.data ?? []).filter((m) => !chosen.has(m.id));
        } catch {
            merchantResults.value = [];
        } finally {
            merchantSearching.value = false;
        }
    }, 300);
});

function addMerchant(m) {
    if (!form.merchant_ids.some((x) => x.id === m.id)) form.merchant_ids.push(m);
    merchantResults.value = merchantResults.value.filter((x) => x.id !== m.id);
    merchantQuery.value = '';
}

function removeMerchant(id) {
    form.merchant_ids = form.merchant_ids.filter((m) => m.id !== id);
}

/* ---------- Imagem ---------- */
async function onImageChange(e) {
    const file = e.target.files?.[0];
    e.target.value = '';
    if (!file) return;
    if (file.size > 1024 * 1024) {
        notice.value = { type: 'erro', text: 'A imagem precisa ter até 1 MB.' };
        return;
    }
    uploading.value = true;
    notice.value = null;
    try {
        const fd = new FormData();
        fd.append('file', file);
        const res = await window.axios.post('/plataforma/campanhas-push/imagem', fd, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        form.image_url = res.data?.url || '';
    } catch (err) {
        notice.value = { type: 'erro', text: errorText(err, 'Não foi possível enviar a imagem.') };
    } finally {
        uploading.value = false;
    }
}

/* ---------- Envio ---------- */
const quietHours = computed(() => {
    let hour;
    if (form.send_mode === 'scheduled') {
        if (!form.scheduled_local) return false;
        hour = Number(form.scheduled_local.slice(11, 13));
    } else {
        hour = Number(new Date().toLocaleString('en-US', { timeZone: props.timezone, hour: '2-digit', hour12: false }));
    }
    return hour >= 22 || hour < 8;
});

const canSubmit = computed(
    () =>
        form.title.trim() !== '' &&
        form.body.trim() !== '' &&
        !audienceIncomplete.value &&
        (form.send_mode === 'now' || form.scheduled_local !== '')
);

function errorText(err, fallback) {
    const data = err?.response?.data;
    if (data?.message) return data.message;
    const first = data?.errors ? Object.values(data.errors)[0] : null;
    if (Array.isArray(first) && first[0]) return first[0];
    return fallback;
}

async function sendTest() {
    if (!form.title.trim() || !form.body.trim()) {
        notice.value = { type: 'erro', text: 'Escreva o título e a mensagem antes de testar.' };
        return;
    }
    testing.value = true;
    notice.value = null;
    try {
        const res = await window.axios.post('/plataforma/campanhas-push/teste', {
            title: form.title,
            body: form.body,
            url: form.url || null,
            image_url: form.image_url || null,
        });
        notice.value = { type: 'ok', text: `${res.data?.message || 'Teste enviado.'} Confira o celular.` };
    } catch (err) {
        notice.value = { type: 'erro', text: errorText(err, 'Não foi possível enviar o teste.') };
    } finally {
        testing.value = false;
    }
}

async function submit() {
    if (!canSubmit.value) return;
    const people = reach.value?.people;
    const who = people != null ? `${people} pessoa(s) em ${reach.value.devices} aparelho(s)` : 'o público escolhido';
    const question =
        form.send_mode === 'scheduled'
            ? `Agendar este aviso para ${who}?`
            : `Enviar agora este aviso para ${who}? Depois de enviado não dá para desfazer.`;
    if (!window.confirm(question)) return;

    sending.value = true;
    notice.value = null;
    try {
        await window.axios.post('/plataforma/app/push/send', {
            title: form.title,
            body: form.body,
            url: form.url || null,
            image_url: form.image_url || null,
            audience: form.audience,
            audience_filters: audienceFilters(),
            send_mode: form.send_mode,
            scheduled_local: form.send_mode === 'scheduled' ? form.scheduled_local : null,
            timezone: props.timezone,
            confirm_global: true,
        });
        notice.value = {
            type: 'ok',
            text: form.send_mode === 'scheduled' ? 'Aviso agendado. Ele aparece no histórico abaixo.' : 'Aviso a caminho. Acompanhe o resultado no histórico abaixo.',
        };
        resetForm();
        await loadHistory(1);
    } catch (err) {
        notice.value = { type: 'erro', text: errorText(err, 'Não foi possível enviar.') };
    } finally {
        sending.value = false;
    }
}

function resetForm() {
    form.title = '';
    form.body = '';
    form.image_url = '';
    form.send_mode = 'now';
    form.scheduled_local = '';
}

function reuse(c) {
    form.title = c.title || '';
    form.body = c.body || '';
    form.url = c.target_url || '';
    form.image_url = c.image_url || '';
    if (c.audience && props.audiences[c.audience] && c.audience !== 'selected') {
        form.audience = c.audience;
        const f = c.audience_filters || {};
        form.sales_from = f.sales_from || '';
        form.sales_to = f.sales_to || '';
        form.account_manager_id = f.account_manager_id ? String(f.account_manager_id) : '';
    }
    form.send_mode = 'now';
    form.scheduled_local = '';
    notice.value = { type: 'ok', text: 'Texto copiado para o formulário. Revise e envie quando quiser.' };
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

/* ---------- Histórico ---------- */
const history = ref([]);
const historyMeta = ref({ current_page: 1, last_page: 1, total: 0 });
const historyLoading = ref(false);
let pollTimer = null;

async function loadHistory(page = historyMeta.value.current_page || 1) {
    historyLoading.value = true;
    try {
        const res = await window.axios.get('/plataforma/app/push/campaigns', { params: { page, per_page: 25 } });
        history.value = res.data?.data ?? [];
        historyMeta.value = res.data?.meta ?? { current_page: 1, last_page: 1, total: 0 };
    } catch {
        // mantém a lista anterior
    } finally {
        historyLoading.value = false;
    }
    schedulePoll();
}

function schedulePoll() {
    clearTimeout(pollTimer);
    const busy = history.value.some(
        (c) => c.status === 'processing' || (c.status === 'scheduled' && c.send_mode === 'now')
    );
    if (busy) pollTimer = setTimeout(() => loadHistory(), 5000);
}

async function cancelCampaign(c) {
    if (!window.confirm(`Cancelar o envio agendado "${c.title}"?`)) return;
    try {
        await window.axios.post(`/plataforma/app/push/campaigns/${c.id}/cancel`);
        await loadHistory();
    } catch (err) {
        notice.value = { type: 'erro', text: errorText(err, 'Não foi possível cancelar.') };
    }
}

async function deleteCampaign(c) {
    if (!window.confirm(`Tirar "${c.title}" do histórico? Quem já recebeu continua com o aviso.`)) return;
    try {
        await window.axios.delete(`/plataforma/app/push/campaigns/${c.id}`);
        await loadHistory();
    } catch (err) {
        notice.value = { type: 'erro', text: errorText(err, 'Não foi possível excluir.') };
    }
}

function failures(c) {
    return (Number(c.failed_count) || 0) + (Number(c.invalid_count) || 0) + (Number(c.expired_count) || 0);
}

function whenLabel(c) {
    const iso = c.completed_at || (c.status === 'scheduled' ? c.scheduled_at : null) || c.created_at;
    if (!iso) return '—';
    try {
        return new Date(iso).toLocaleString('pt-BR', {
            timeZone: props.timezone,
            day: '2-digit',
            month: '2-digit',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return iso;
    }
}

const STATUS_STYLE = {
    scheduled: 'bg-sky-100 text-sky-800 dark:bg-sky-950/50 dark:text-sky-200',
    processing: 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200',
    sent: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200',
    partially_sent: 'bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-200',
    failed: 'bg-red-100 text-red-800 dark:bg-red-950/50 dark:text-red-200',
    cancelled: 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300',
};

/* ---------- Prévia ---------- */
const previewTitle = computed(() => form.title.trim() || 'Título do aviso');
const previewBody = computed(() => form.body.trim() || 'O texto do aviso aparece aqui.');
const clockNow = ref('');
let clockTimer = null;
function tickClock() {
    clockNow.value = new Date().toLocaleTimeString('pt-BR', { timeZone: props.timezone, hour: '2-digit', minute: '2-digit' });
}

onMounted(() => {
    tickClock();
    clockTimer = setInterval(tickClock, 30000);
    loadReach();
    loadHistory(1);
});

onBeforeUnmount(() => {
    clearTimeout(reachTimer);
    clearTimeout(merchantTimer);
    clearTimeout(pollTimer);
    clearInterval(clockTimer);
});
</script>

<template>
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-zinc-900 dark:text-white">Campanhas push</h1>
                <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                    Escreva um aviso, veja como ele chega no celular e mande para os infoprodutores pelo app e pelo navegador.
                </p>
            </div>
            <a href="/plataforma/app" class="text-sm text-[var(--color-primary)] hover:underline">Configurar push</a>
        </div>

        <p
            v-if="!push_ready"
            class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-100"
        >
            O push ainda não está configurado. Configure em App → Notificações push antes de enviar.
        </p>

        <p
            v-if="notice"
            class="flex items-start justify-between gap-3 rounded-lg border px-3 py-2 text-sm"
            :class="
                notice.type === 'ok'
                    ? 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/50 dark:bg-emerald-950/40 dark:text-emerald-100'
                    : 'border-red-200 bg-red-50 text-red-900 dark:border-red-900/50 dark:bg-red-950/40 dark:text-red-100'
            "
            role="status"
        >
            <span>{{ notice.text }}</span>
            <button type="button" class="shrink-0 opacity-70 hover:opacity-100" aria-label="Fechar aviso" @click="notice = null">
                <X class="h-4 w-4" />
            </button>
        </p>

        <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
            <!-- Formulário -->
            <section class="space-y-5 rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-800/50">
                <div>
                    <div class="flex items-baseline justify-between">
                        <label for="cp-title" class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Título</label>
                        <span class="text-xs tabular-nums" :class="form.title.length > TITLE_SOFT ? 'text-amber-600' : 'text-zinc-400'">
                            {{ form.title.length }}/{{ TITLE_SOFT }}
                        </span>
                    </div>
                    <input
                        id="cp-title"
                        v-model="form.title"
                        :maxlength="TITLE_MAX"
                        placeholder="Ex.: Saque na hora liberado 🎉"
                        class="mt-1.5 block w-full rounded-xl border border-zinc-300 bg-white px-4 py-2.5 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                    />
                </div>

                <div>
                    <div class="flex items-baseline justify-between">
                        <label for="cp-body" class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Mensagem</label>
                        <span class="text-xs tabular-nums" :class="form.body.length > BODY_SOFT ? 'text-amber-600' : 'text-zinc-400'">
                            {{ form.body.length }}/{{ BODY_SOFT }}
                        </span>
                    </div>
                    <textarea
                        id="cp-body"
                        v-model="form.body"
                        rows="3"
                        :maxlength="BODY_MAX"
                        placeholder="Fale direto, em uma ou duas frases."
                        class="mt-1.5 block w-full rounded-xl border border-zinc-300 bg-white px-4 py-2.5 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                    />
                    <p v-if="form.title.length > TITLE_SOFT || form.body.length > BODY_SOFT" class="mt-1 text-xs text-amber-600">
                        Texto longo: o celular mostra só o começo até a pessoa abrir o aviso.
                    </p>
                </div>

                <div>
                    <label for="cp-url" class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Ao tocar, abrir</label>
                    <div class="mt-1.5 flex flex-wrap gap-2">
                        <button
                            v-for="d in DESTINATIONS"
                            :key="d.url"
                            type="button"
                            class="rounded-full border px-3 py-1 text-xs transition"
                            :class="
                                form.url === d.url
                                    ? 'border-[var(--color-primary)] bg-[var(--color-primary)] text-white'
                                    : 'border-zinc-300 text-zinc-600 hover:border-zinc-400 dark:border-zinc-600 dark:text-zinc-300'
                            "
                            @click="form.url = d.url"
                        >
                            {{ d.label }}
                        </button>
                    </div>
                    <input
                        id="cp-url"
                        v-model="form.url"
                        placeholder="/dashboard ou https://..."
                        class="mt-2 block w-full rounded-xl border border-zinc-300 bg-white px-4 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                    />
                </div>

                <div>
                    <span class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Imagem (opcional)</span>
                    <div class="mt-1.5 flex items-center gap-3">
                        <img v-if="form.image_url" :src="form.image_url" alt="" class="h-16 w-28 rounded-lg border border-zinc-200 object-cover dark:border-zinc-700" />
                        <label
                            class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-zinc-300 px-3 py-2 text-sm text-zinc-600 hover:border-zinc-400 dark:border-zinc-600 dark:text-zinc-300"
                        >
                            <Loader2 v-if="uploading" class="h-4 w-4 animate-spin" />
                            <ImagePlus v-else class="h-4 w-4" />
                            <span>{{ form.image_url ? 'Trocar imagem' : 'Escolher imagem' }}</span>
                            <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" :disabled="uploading" @change="onImageChange" />
                        </label>
                        <button v-if="form.image_url" type="button" class="text-xs text-zinc-500 hover:text-red-600" @click="form.image_url = ''">
                            Tirar
                        </button>
                    </div>
                    <p class="mt-1 text-xs text-zinc-500">
                        Formato deitado (2:1), até 1 MB. Aparece no Android e no navegador do computador. No iPhone, a imagem só aparece numa
                        próxima versão do app; o texto chega normalmente.
                    </p>
                </div>

                <div class="space-y-3">
                    <label for="cp-audience" class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Quem recebe</label>
                    <select
                        id="cp-audience"
                        v-model="form.audience"
                        class="block w-full rounded-xl border border-zinc-300 bg-white px-3 py-2.5 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                    >
                        <option v-for="(label, value) in audiences" :key="value" :value="value">{{ label }}</option>
                    </select>

                    <div v-if="form.audience === 'with_sales' || form.audience === 'without_sales'" class="grid gap-3 sm:grid-cols-2">
                        <label class="text-xs text-zinc-500">
                            De
                            <input v-model="form.sales_from" type="date" class="mt-1 block w-full rounded-xl border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white" />
                        </label>
                        <label class="text-xs text-zinc-500">
                            Até
                            <input v-model="form.sales_to" type="date" class="mt-1 block w-full rounded-xl border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white" />
                        </label>
                    </div>

                    <select
                        v-if="form.audience === 'account_manager'"
                        v-model="form.account_manager_id"
                        class="block w-full rounded-xl border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                    >
                        <option value="">Escolha o gerente</option>
                        <option v-for="m in account_managers" :key="m.id" :value="String(m.id)">{{ m.name }}</option>
                    </select>

                    <div v-if="form.audience === 'selected'" class="space-y-2">
                        <div v-if="form.merchant_ids.length" class="flex flex-wrap gap-2">
                            <span
                                v-for="m in form.merchant_ids"
                                :key="m.id"
                                class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-3 py-1 text-xs text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                            >
                                {{ m.name }}
                                <button type="button" :aria-label="`Tirar ${m.name}`" @click="removeMerchant(m.id)"><X class="h-3 w-3" /></button>
                            </span>
                        </div>
                        <input
                            v-model="merchantQuery"
                            placeholder="Buscar infoprodutor por nome, e-mail ou ID"
                            class="block w-full rounded-xl border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                        />
                        <ul v-if="merchantResults.length" class="max-h-48 overflow-y-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                            <li v-for="m in merchantResults" :key="m.id">
                                <button
                                    type="button"
                                    class="flex w-full justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800"
                                    @click="addMerchant(m)"
                                >
                                    <span class="truncate">{{ m.name }}</span>
                                    <span class="truncate text-xs text-zinc-500">{{ m.email }}</span>
                                </button>
                            </li>
                        </ul>
                        <p v-else-if="merchantSearching" class="text-xs text-zinc-500">Buscando...</p>
                    </div>
                </div>

                <div class="space-y-3">
                    <span class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Quando</span>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm"
                            :class="form.send_mode === 'now' ? 'border-[var(--color-primary)] text-[var(--color-primary)]' : 'border-zinc-300 text-zinc-600 dark:border-zinc-600 dark:text-zinc-300'"
                            @click="form.send_mode = 'now'"
                        >
                            <Send class="h-4 w-4" /> Agora
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm"
                            :class="form.send_mode === 'scheduled' ? 'border-[var(--color-primary)] text-[var(--color-primary)]' : 'border-zinc-300 text-zinc-600 dark:border-zinc-600 dark:text-zinc-300'"
                            @click="form.send_mode = 'scheduled'"
                        >
                            <Clock class="h-4 w-4" /> Agendar
                        </button>
                    </div>
                    <input
                        v-if="form.send_mode === 'scheduled'"
                        v-model="form.scheduled_local"
                        type="datetime-local"
                        class="block w-full rounded-xl border border-zinc-300 px-3 py-2 sm:w-72 dark:border-zinc-600 dark:bg-zinc-900 dark:text-white"
                    />
                    <p v-if="quietHours" class="text-xs text-amber-600">
                        Esse horário é entre 22h e 8h. Aviso de madrugada costuma incomodar e faz gente desligar as notificações.
                    </p>
                </div>

                <div class="flex flex-wrap gap-3 border-t border-zinc-100 pt-5 dark:border-zinc-700">
                    <Button type="button" variant="outline" class="inline-flex gap-2" :disabled="testing || !push_ready" @click="sendTest">
                        <Loader2 v-if="testing" class="h-4 w-4 animate-spin" />
                        <Smartphone v-else class="h-4 w-4" />
                        Enviar teste para mim
                    </Button>
                    <Button type="button" class="inline-flex gap-2" :disabled="sending || !canSubmit || !push_ready" @click="submit">
                        <Loader2 v-if="sending" class="h-4 w-4 animate-spin" />
                        <BellRing v-else class="h-4 w-4" />
                        {{ form.send_mode === 'scheduled' ? 'Agendar aviso' : 'Enviar aviso' }}
                    </Button>
                </div>
            </section>

            <!-- Prévia e alcance -->
            <aside class="space-y-4 lg:sticky lg:top-6 lg:self-start">
                <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-800/50">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Prévia</span>
                        <div class="flex rounded-lg bg-zinc-100 p-0.5 text-xs dark:bg-zinc-900">
                            <button
                                type="button"
                                class="rounded-md px-3 py-1"
                                :class="previewPlatform === 'android' ? 'bg-white shadow-sm dark:bg-zinc-700 dark:text-white' : 'text-zinc-500'"
                                @click="previewPlatform = 'android'"
                            >
                                Android
                            </button>
                            <button
                                type="button"
                                class="rounded-md px-3 py-1"
                                :class="previewPlatform === 'ios' ? 'bg-white shadow-sm dark:bg-zinc-700 dark:text-white' : 'text-zinc-500'"
                                @click="previewPlatform = 'ios'"
                            >
                                iPhone
                            </button>
                        </div>
                    </div>

                    <!-- Celular -->
                    <div class="mx-auto mt-4 w-[260px] rounded-[2.4rem] bg-zinc-900 p-2.5 shadow-lg">
                        <div
                            class="relative h-[460px] overflow-hidden rounded-[1.9rem] px-3 pt-3"
                            :class="previewPlatform === 'ios' ? 'bg-gradient-to-b from-indigo-400 via-purple-400 to-orange-300' : 'bg-gradient-to-b from-slate-700 to-slate-900'"
                        >
                            <div v-if="previewPlatform === 'ios'" class="mx-auto h-5 w-20 rounded-full bg-black"></div>
                            <div class="mt-2 text-center text-white">
                                <div class="text-5xl font-light tabular-nums drop-shadow-sm">{{ clockNow }}</div>
                            </div>

                            <!-- Android -->
                            <div v-if="previewPlatform === 'android'" class="mt-6 rounded-2xl bg-white/95 p-3 text-zinc-900 shadow">
                                <div class="flex items-center gap-1.5 text-[11px] text-zinc-500">
                                    <img v-if="app_icon" :src="app_icon" alt="" class="h-4 w-4 rounded-full" />
                                    <span v-else class="h-4 w-4 rounded-full bg-[var(--color-primary)]"></span>
                                    <span>{{ app_name }}</span>
                                    <span>• agora</span>
                                </div>
                                <div class="mt-1 line-clamp-1 text-[13px] font-semibold">{{ previewTitle }}</div>
                                <div class="line-clamp-2 text-[12px] leading-snug text-zinc-600">{{ previewBody }}</div>
                                <img v-if="form.image_url" :src="form.image_url" alt="" class="mt-2 aspect-[2/1] w-full rounded-lg object-cover" />
                            </div>

                            <!-- iPhone -->
                            <div v-else class="mt-6 rounded-2xl bg-white/70 p-3 text-zinc-900 shadow backdrop-blur">
                                <div class="flex gap-2.5">
                                    <img v-if="app_icon" :src="app_icon" alt="" class="h-9 w-9 shrink-0 rounded-lg" />
                                    <span v-else class="h-9 w-9 shrink-0 rounded-lg bg-[var(--color-primary)]"></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex justify-between gap-2">
                                            <span class="truncate text-[13px] font-semibold">{{ previewTitle }}</span>
                                            <span class="shrink-0 text-[11px] text-zinc-500">agora</span>
                                        </div>
                                        <div class="line-clamp-4 text-[12px] leading-snug">{{ previewBody }}</div>
                                    </div>
                                </div>
                            </div>
                            <p v-if="previewPlatform === 'ios' && form.image_url" class="mt-2 text-center text-[11px] text-white/90">
                                No iPhone a imagem ainda não aparece.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-800/50">
                    <div class="flex items-center justify-between">
                        <span class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Vão receber</span>
                        <Loader2 v-if="reachLoading" class="h-4 w-4 animate-spin text-zinc-400" />
                    </div>
                    <p v-if="audienceIncomplete" class="mt-2 text-sm text-zinc-500">Complete o público para ver a contagem.</p>
                    <template v-else-if="reach">
                        <p class="mt-2 text-2xl font-semibold tabular-nums text-zinc-900 dark:text-white">
                            {{ reach.people }} <span class="text-sm font-normal text-zinc-500">pessoa(s)</span>
                        </p>
                        <p class="text-xs text-zinc-500">em {{ reach.devices }} aparelho(s)</p>
                        <dl class="mt-3 grid grid-cols-3 gap-2 text-center">
                            <div class="rounded-lg bg-zinc-50 px-2 py-2 dark:bg-zinc-900">
                                <dt class="text-[11px] text-zinc-500">App Android</dt>
                                <dd class="font-semibold tabular-nums">{{ reach.app_android }}</dd>
                            </div>
                            <div class="rounded-lg bg-zinc-50 px-2 py-2 dark:bg-zinc-900">
                                <dt class="text-[11px] text-zinc-500">App iPhone</dt>
                                <dd class="font-semibold tabular-nums">{{ reach.app_ios }}</dd>
                            </div>
                            <div class="rounded-lg bg-zinc-50 px-2 py-2 dark:bg-zinc-900">
                                <dt class="text-[11px] text-zinc-500">Navegador</dt>
                                <dd class="font-semibold tabular-nums">{{ reach.browser }}</dd>
                            </div>
                        </dl>
                        <p v-if="reach.merchants !== null && reach.merchants > reach.people" class="mt-3 text-xs text-zinc-500">
                            {{ reach.merchants }} infoprodutor(es) neste público; só recebe quem ativou os avisos no app ou no navegador.
                        </p>
                        <p v-if="reach.devices === 0" class="mt-3 text-xs text-amber-600">Ninguém deste público tem os avisos ligados ainda.</p>
                    </template>
                </div>
            </aside>
        </div>

        <!-- Histórico -->
        <section class="rounded-xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-800/50">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-base font-semibold text-zinc-900 dark:text-white">Histórico</h2>
                <Button type="button" variant="outline" size="sm" class="inline-flex gap-2" :disabled="historyLoading" @click="loadHistory()">
                    <RefreshCw class="h-4 w-4" :class="historyLoading ? 'animate-spin' : ''" /> Atualizar
                </Button>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead>
                        <tr class="text-xs uppercase text-zinc-500">
                            <th class="py-2 pr-3">Aviso</th>
                            <th class="py-2 pr-3">Público</th>
                            <th class="py-2 pr-3">Quando</th>
                            <th class="py-2 pr-3">Situação</th>
                            <th class="py-2 pr-3 text-right">Receberam</th>
                            <th class="py-2 pr-3 text-right">Falharam</th>
                            <th class="py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in history" :key="c.id" class="border-t border-zinc-100 align-top dark:border-zinc-800">
                            <td class="max-w-xs py-3 pr-3">
                                <div class="flex gap-2">
                                    <img v-if="c.image_url" :src="c.image_url" alt="" class="h-10 w-16 shrink-0 rounded object-cover" />
                                    <div class="min-w-0">
                                        <div class="truncate font-medium">{{ c.title }}</div>
                                        <div class="line-clamp-2 text-xs text-zinc-500">{{ c.body }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 pr-3 text-xs">{{ c.audience_label }}</td>
                            <td class="whitespace-nowrap py-3 pr-3 text-xs">{{ whenLabel(c) }}</td>
                            <td class="py-3 pr-3">
                                <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs" :class="STATUS_STYLE[c.status] || STATUS_STYLE.cancelled">
                                    {{ c.status_label }}
                                </span>
                            </td>
                            <td class="py-3 pr-3 text-right tabular-nums">
                                <template v-if="c.eligible_count !== null && c.eligible_count !== undefined">{{ c.sent_count }} de {{ c.eligible_count }}</template>
                                <template v-else>—</template>
                            </td>
                            <td class="py-3 pr-3 text-right tabular-nums" :class="failures(c) > 0 ? 'text-red-600' : ''">
                                {{ c.eligible_count !== null && c.eligible_count !== undefined ? failures(c) : '—' }}
                            </td>
                            <td class="whitespace-nowrap py-3 text-right text-xs">
                                <button type="button" class="text-[var(--color-primary)] hover:underline" @click="reuse(c)">Usar de novo</button>
                                <button v-if="c.can_cancel" type="button" class="ml-3 text-red-600 hover:underline" @click="cancelCampaign(c)">Cancelar</button>
                                <button
                                    v-if="c.can_delete !== false"
                                    type="button"
                                    class="ml-3 text-zinc-400 hover:text-red-600"
                                    :aria-label="`Excluir ${c.title}`"
                                    @click="deleteCampaign(c)"
                                >
                                    <Trash2 class="inline h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!history.length && !historyLoading">
                            <td colspan="7" class="py-8 text-center text-zinc-500">Nenhuma campanha ainda.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div v-if="historyMeta.last_page > 1" class="mt-4 flex items-center justify-center gap-3">
                <Button type="button" variant="outline" size="sm" :disabled="historyMeta.current_page <= 1" @click="loadHistory(historyMeta.current_page - 1)">
                    Anterior
                </Button>
                <span class="text-sm tabular-nums">{{ historyMeta.current_page }} / {{ historyMeta.last_page }}</span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    :disabled="historyMeta.current_page >= historyMeta.last_page"
                    @click="loadHistory(historyMeta.current_page + 1)"
                >
                    Próxima
                </Button>
            </div>
        </section>
    </div>
</template>
