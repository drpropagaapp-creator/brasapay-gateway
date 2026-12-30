<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted, nextTick, toRaw } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import { useSidebar } from '@/composables/useSidebar';
import { useI18n } from '@/composables/useI18n';
import Button from '@/components/ui/Button.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { notificationColors, timerColors } from '@/lib/checkoutTheme';
import { FONT_NAMES } from '@/lib/landingFonts';
import ImageUpload from '@/components/checkout/ImageUpload.vue';
import LandingBlocksEditor from '@/components/checkout/landing/LandingBlocksEditor.vue';
import LandingVersionsPanel from '@/components/checkout/landing/LandingVersionsPanel.vue';
import {
    ChevronDown,
    ChevronRight,
    DollarSign,
    Palette,
    Clock,
    Bell,
    Video,
    ExternalLink,
    Save,
    UserRound,
    CreditCard,
    Phone,
    Monitor,
    Smartphone,
} from 'lucide-vue-next';

defineOptions({ layout: LayoutInfoprodutor });

const props = defineProps({
    produto: { type: Object, required: true },
    config: { type: Object, default: () => ({}) },
    checkout_scope: {
        type: Object,
        default: () => ({ type: 'main', offer_id: null, plan_id: null, checkout_slug: null, label: '' }),
    },
    cupons: { type: Array, default: () => [] },
});

const activeTab = ref('geral');

/** Elementos da landing (ordem + visibilidade). Mesma lista do backend. */
const LANDING_SECTION_DEFS = [
    { id: 'headline', label: 'Título principal' },
    { id: 'subheadline', label: 'Subtítulo' },
    { id: 'cta', label: 'Botão de chamada (CTA)' },
    { id: 'video', label: 'Vídeo (YouTube/VTurb/Player próprio)' },
    { id: 'hero_image', label: 'Imagem de destaque' },
    { id: 'images', label: 'Imagens em sequência' },
    { id: 'custom_html', label: 'HTML personalizado' },
    { id: 'benefits', label: 'Benefícios' },
    { id: 'reviews', label: 'Avaliações' },
    { id: 'cta_final', label: 'Botão final (CTA)' },
];

function normalizeLandingSections(raw) {
    const validIds = new Set(LANDING_SECTION_DEFS.map((s) => s.id));
    const seen = new Set();
    const result = [];
    if (Array.isArray(raw)) {
        raw.forEach((s) => {
            const id = s?.id;
            if (!validIds.has(id) || seen.has(id)) return;
            seen.add(id);
            result.push({ id, visible: s?.visible !== false });
        });
    }
    LANDING_SECTION_DEFS.forEach((def) => {
        if (!seen.has(def.id)) result.push({ id: def.id, visible: true });
    });
    return result;
}

function landingSectionLabel(id) {
    return LANDING_SECTION_DEFS.find((s) => s.id === id)?.label ?? id;
}

const sectionsOpen = ref({
    price: true,
    customer_fields: true,
    appearance: true,
    timer: true,
    notification: true,
    video: true,
    redirect: true,
    seo: true,
    support_button: true,
    exit_popup: true,
});

const brandColorFields = [
    { key: 'primary_color', label: 'Principal' },
    { key: 'background_color', label: 'Fundo' },
    { key: 'button_color', label: 'Botão de pagar' },
    { key: 'order_bump_color', label: 'Ofertas extras' },
];
const timerColorFields = [
    { key: 'background_color', label: 'Fundo' },
    { key: 'text_color', label: 'Texto' },
    { key: 'time_color', label: 'Números' },
];
const notificationColorFields = [
    { key: 'background_color', label: 'Fundo' },
    { key: 'text_color', label: 'Texto' },
];
const savedTimerColors = timerColors(props.config?.timer);
const savedNotificationColors = notificationColors({ ...props.config?.sales_notification, custom_enabled: true });

function toggleSection(key) {
    sectionsOpen.value[key] = !sectionsOpen.value[key];
}

const configForm = reactive({
    summary: {
        previous_price: props.config?.summary?.previous_price ?? null,
        discount_text: props.config?.summary?.discount_text ?? '',
        show_description: props.config?.summary?.show_description !== false,
    },
    appearance: {
        custom_enabled: Boolean(props.config?.appearance?.custom_enabled),
        background_color: props.config?.appearance?.background_color ?? '#E3E3E3',
        primary_color: props.config?.appearance?.primary_color ?? '#0ea5e9',
        button_color: props.config?.appearance?.button_color ?? props.config?.appearance?.primary_color ?? '#0ea5e9',
        order_bump_color: props.config?.appearance?.order_bump_color ?? '#F59E0B',
        font: props.config?.appearance?.font ?? '',
        banners: Array.isArray(props.config?.appearance?.banners)
            ? props.config.appearance.banners.map((item) => normalizeBanner(item))
            : [],
        side_banners: Array.isArray(props.config?.appearance?.side_banners)
            ? props.config.appearance.side_banners.map((item) => normalizeBanner(item))
            : [],
    },
    timer: {
        enabled: props.config?.timer?.enabled ?? false,
        text: props.config?.timer?.text ?? 'Esta oferta expira em:',
        minutes: props.config?.timer?.minutes ?? 15,
        custom_enabled: savedTimerColors.custom,
        background_color: savedTimerColors.background,
        text_color: savedTimerColors.text,
        time_color: savedTimerColors.time,
        font: props.config?.timer?.font ?? '',
        font_size: props.config?.timer?.font_size ?? 'medium',
        sticky: props.config?.timer?.sticky !== false,
    },
    sales_notification: {
        enabled: props.config?.sales_notification?.enabled ?? false,
        title: props.config?.sales_notification?.title ?? 'acabou de comprar',
        names_per_line: props.config?.sales_notification?.names_per_line ?? 1,
        names: props.config?.sales_notification?.names ?? '',
        product_label: props.config?.sales_notification?.product_label ?? props.produto?.name ?? '',
        display_seconds: props.config?.sales_notification?.display_seconds ?? 5,
        interval_seconds: props.config?.sales_notification?.interval_seconds ?? 10,
        custom_enabled: Boolean(props.config?.sales_notification?.custom_enabled),
        background_color: savedNotificationColors.background,
        text_color: savedNotificationColors.text,
    },
    customer_fields: {
        name: props.config?.customer_fields?.name !== false,
        cpf: props.config?.customer_fields?.cpf === true,
        phone: props.config?.customer_fields?.phone === true,
        coupon: props.config?.customer_fields?.coupon === true,
    },
    template: props.config?.template ?? 'original',
    landing: {
        headline: props.config?.landing?.headline ?? '',
        subheadline: props.config?.landing?.subheadline ?? '',
        cta_text: props.config?.landing?.cta_text ?? 'Quero garantir o meu',
        hero_image: props.config?.landing?.hero_image ?? null,
        images: Array.isArray(props.config?.landing?.images)
            ? [...props.config.landing.images]
            : [],
        custom_html: props.config?.landing?.custom_html ?? '',
        benefits_title: props.config?.landing?.benefits_title ?? 'O que você vai receber',
        benefits: props.config?.landing?.benefits ?? '',
        show_reviews: props.config?.landing?.show_reviews !== false,
        sections: normalizeLandingSections(props.config?.landing?.sections),
        mode: props.config?.landing?.mode === 'blocks' ? 'blocks' : 'sections',
        blocks: Array.isArray(props.config?.landing?.blocks) ? JSON.parse(JSON.stringify(props.config.landing.blocks)) : [],
    },
    youtube_url: props.config?.youtube_url ?? null,
    vturb_embed: props.config?.vturb_embed ?? '',
    video_iframe_url: props.config?.video_iframe_url ?? '',
    youtube_position: props.config?.youtube_position ?? 'top',
    redirect_after_purchase: props.config?.redirect_after_purchase ?? '',
    back_redirect: {
        enabled: props.config?.back_redirect?.enabled ?? false,
        url: props.config?.back_redirect?.url ?? '',
    },
    seo: {
        title: props.config?.seo?.title ?? '',
        description: props.config?.seo?.description ?? '',
        og_image: props.config?.seo?.og_image ?? null,
        favicon: props.config?.seo?.favicon ?? null,
    },
    support_button: {
        enabled: props.config?.support_button?.enabled ?? false,
        text: props.config?.support_button?.text ?? 'Suporte',
        icon: props.config?.support_button?.icon ?? 'whatsapp',
        position: props.config?.support_button?.position ?? 'bottom-right',
        url: props.config?.support_button?.url ?? '',
        color: props.config?.support_button?.color ?? '#25D366',
    },
    footer: {
        enabled: props.config?.footer?.enabled ?? false,
        logo_url: props.config?.footer?.logo_url ?? '',
        support_email: props.config?.footer?.support_email ?? '',
        text: props.config?.footer?.text ?? '',
    },
    exit_popup: {
        enabled: props.config?.exit_popup?.enabled ?? false,
        triggers: {
            back_button: props.config?.exit_popup?.triggers?.back_button ?? true,
            tab_switch: props.config?.exit_popup?.triggers?.tab_switch ?? true,
            mouse_leave_top: props.config?.exit_popup?.triggers?.mouse_leave_top ?? false,
            timer_seconds: props.config?.exit_popup?.triggers?.timer_seconds ?? null,
        },
        coupon_id: props.config?.exit_popup?.coupon_id ?? null,
        image: props.config?.exit_popup?.image ?? null,
        frequency_per_session: props.config?.exit_popup?.frequency_per_session ?? 1,
        title: props.config?.exit_popup?.title ?? 'Espere! Temos um desconto para você',
        description: props.config?.exit_popup?.description ?? 'Use o cupom abaixo na próxima etapa',
        button_accept: props.config?.exit_popup?.button_accept ?? 'Quero o desconto',
        button_decline: props.config?.exit_popup?.button_decline ?? 'Não, obrigado',
    },
    reviews: Array.isArray(props.config?.reviews)
        ? props.config.reviews.map((r) => ({
              photo: r.photo ?? '',
              author: r.author ?? '',
              description: r.description ?? '',
              stars: Math.min(5, Math.max(1, Number(r.stars) || 5)),
              verified_badge: Boolean(r.verified_badge),
              testimonial_image: r.testimonial_image ?? '',
          }))
        : [],
});

const form = useForm({
    config: props.config ?? {},
    offer_id: null,
    plan_id: null,
});

function submit() {
    const config = JSON.parse(JSON.stringify(configForm));
    // Rodapé personalizado desativado: infoprodutor não edita; logo da plataforma é fixa no checkout
    config.footer = {
        enabled: false,
        logo_url: '',
        support_email: '',
        text: '',
    };
    // Preservar upsell/downsell (configurados na aba do produto, não no Builder)
    if (props.config?.upsell) config.upsell = props.config.upsell;
    if (props.config?.downsell) config.downsell = props.config.downsell;
    form.config = config;
    form.offer_id = props.checkout_scope?.offer_id ?? null;
    form.plan_id = props.checkout_scope?.plan_id ?? null;
    form.put(`/produtos/${props.produto.id}/checkout-config`);
}

function moveLandingSection(index, direction) {
    const target = index + direction;
    const arr = configForm.landing.sections;
    if (target < 0 || target >= arr.length) return;
    const [item] = arr.splice(index, 1);
    arr.splice(target, 0, item);
}

function normalizeBanner(item) {
    if (item && typeof item === 'object') {
        return {
            image: item.image || item.url || '',
            link: item.link || '',
            open_in_new_tab: Boolean(item.open_in_new_tab),
        };
    }
    return {
        image: typeof item === 'string' ? item : '',
        link: '',
        open_in_new_tab: false,
    };
}

function addBanner(type) {
    const arr = type === 'main' ? configForm.appearance.banners : configForm.appearance.side_banners;
    arr.push(normalizeBanner(''));
}

function removeBanner(type, index) {
    const arr = type === 'main' ? configForm.appearance.banners : configForm.appearance.side_banners;
    arr.splice(index, 1);
}

function defaultReview() {
    return {
        photo: '',
        author: '',
        description: '',
        stars: 5,
        verified_badge: false,
        testimonial_image: '',
    };
}

function addReview() {
    configForm.reviews.push(defaultReview());
}

function removeReview(index) {
    configForm.reviews.splice(index, 1);
}

const previewUrl = computed(() => {
    if (typeof window === 'undefined') return null;
    const scope = props.checkout_scope || {};
    const scopedSlug = (scope.checkout_slug || '').trim();
    const productSlug = (props.produto?.checkout_slug || '').trim();

    const slug = scopedSlug || productSlug;
    if (!slug) return null;

    const url = new URL(`${window.location.origin}/c/${slug}`);
    if (scope.type === 'offer' && scope.offer_id != null && !scopedSlug) {
        url.searchParams.set('offer_id', String(scope.offer_id));
    }
    if (scope.type === 'plan' && scope.plan_id != null && !scopedSlug) {
        url.searchParams.set('plan_id', String(scope.plan_id));
    }
    return url.toString();
});
const previewIframeUrl = computed(() => {
    if (!previewUrl.value) return null;
    const url = new URL(previewUrl.value);
    url.searchParams.set('preview', '1');
    return url.toString();
});

const PREVIEW_MESSAGE_TYPE = 'checkout-builder-preview-config';
const PREVIEW_READY_TYPE = 'checkout-builder-preview-ready';
const PREVIEW_STORAGE_KEY = 'checkout-builder-live-preview-v1';
const previewIframeRef = ref(null);
const previewDebounceMs = 80;

function clonePreviewConfig() {
    const config = JSON.parse(JSON.stringify(toRaw(configForm)));
    if (props.config?.upsell) config.upsell = props.config.upsell;
    if (props.config?.downsell) config.downsell = props.config.downsell;
    return config;
}

function persistPreviewConfig(config) {
    try {
        localStorage.setItem(
            PREVIEW_STORAGE_KEY,
            JSON.stringify({ t: Date.now(), config })
        );
    } catch (_) {}
}

function applyPreviewToIframeWindow(win, config) {
    if (!win) return false;
    let applied = false;

    try {
        if (typeof win.__applyCheckoutBuilderPreview === 'function') {
            win.__applyCheckoutBuilderPreview(config);
            applied = true;
        }
    } catch (_) {}

    try {
        win.postMessage({ type: PREVIEW_MESSAGE_TYPE, config }, '*');
        applied = true;
    } catch (_) {}

    return applied;
}

function sendPreviewConfig() {
    const iframeEl = previewIframeRef.value;
    const win = iframeEl?.contentWindow;
    if (!previewIframeUrl.value) return;
    const config = clonePreviewConfig();
    persistPreviewConfig(config);
    if (!win) return;
    applyPreviewToIframeWindow(win, config);
}

let previewDebounceTimer = null;
function schedulePreviewUpdate() {
    if (previewDebounceTimer) clearTimeout(previewDebounceTimer);
    previewDebounceTimer = setTimeout(() => {
        previewDebounceTimer = null;
        sendPreviewConfig();
    }, previewDebounceMs);
}

watch(
    () => JSON.stringify(configForm),
    () => schedulePreviewUpdate()
);

function onPreviewBridgeMessage(event) {
    if (event?.data?.type !== PREVIEW_READY_TYPE) return;
    if (event.source !== previewIframeRef.value?.contentWindow) return;
    sendPreviewConfig();
    [40, 160, 400].forEach((ms) => setTimeout(() => sendPreviewConfig(), ms));
}

const { setExpanded } = useSidebar();
const { t } = useI18n();
function onPreviewIframeLoad() {
    sendPreviewConfig();
    [30, 120, 400, 1000, 2000].forEach((ms) => setTimeout(() => sendPreviewConfig(), ms));
}

onMounted(() => {
    setExpanded(false);
    window.addEventListener('message', onPreviewBridgeMessage);
    schedulePreviewUpdate();
    nextTick(() => sendPreviewConfig());
});

onUnmounted(() => {
    window.removeEventListener('message', onPreviewBridgeMessage);
    if (previewDebounceTimer) clearTimeout(previewDebounceTimer);
    try {
        localStorage.removeItem(PREVIEW_STORAGE_KEY);
    } catch (_) {}
});

const previewViewMode = ref('desktop');
const uploadUrl = computed(() => `/produtos/${props.produto?.id}/checkout-upload`);

/** Carrega uma versão publicada no editor (só vai ao ar ao salvar). */
function restoreLandingVersion(landing) {
    if (!landing || typeof landing !== 'object') return;
    const copy = JSON.parse(JSON.stringify(landing));
    Object.assign(configForm.landing, {
        ...copy,
        images: Array.isArray(copy.images) ? copy.images : [],
        sections: normalizeLandingSections(copy.sections),
        mode: copy.mode === 'blocks' ? 'blocks' : 'sections',
        blocks: Array.isArray(copy.blocks) ? copy.blocks : [],
    });
}

/** Templates de checkout disponíveis. Pode ser estendido por plugins (registro de templates). */
const availableCheckoutTemplates = [
    { id: 'original', name: 'Original', description: 'Layout padrão do checkout (resumo, formulário e sidebar).' },
    { id: 'focus', name: 'Focado', description: 'Coluna única centrada, sem distrações — direto ao pagamento.' },
    { id: 'landing', name: 'Landing Page', description: 'Página de vendas completa: hero com chamada, benefícios, avaliações e o checkout no final.' },
];

const inputClass =
    'block w-full rounded-xl border-2 border-zinc-200 bg-white px-4 py-2.5 text-zinc-900 placeholder-zinc-400 transition focus:border-[var(--color-primary)] focus:outline-none focus:ring-2 focus:ring-[var(--color-primary)]/20 dark:border-zinc-600 dark:bg-zinc-800 dark:text-white dark:placeholder-zinc-500';
</script>

<template>
    <div class="flex min-h-0 flex-col gap-6 lg:h-[calc(100dvh-4.5rem)]">
        <div class="shrink-0">
            <nav class="text-sm text-zinc-500 dark:text-zinc-400" aria-label="Breadcrumb">
                <Link href="/produtos" class="hover:text-zinc-700 dark:hover:text-zinc-300">Produtos</Link>
                <span class="mx-1">/</span>
                <Link :href="`/produtos/${produto.id}/edit`" class="hover:text-zinc-700 dark:hover:text-zinc-300">
                    {{ produto.name }}
                </Link>
                <span class="mx-1">/</span>
                <span class="text-zinc-900 dark:text-white">{{ t('checkout_builder.edit_checkout', 'Editar checkout') }}{{ checkout_scope?.label ? ` — ${checkout_scope.label}` : '' }}</span>
            </nav>
        </div>

        <div class="flex min-h-0 flex-1 flex-col gap-6 lg:flex-row">
            <!-- Sidebar esquerda: rolagem apenas aqui -->
            <div
                class="min-h-0 w-full flex-1 space-y-4 lg:w-[380px] lg:flex-none lg:shrink-0 lg:overflow-y-auto lg:overscroll-y-contain"
                @input="schedulePreviewUpdate"
                @change="schedulePreviewUpdate"
                @click="schedulePreviewUpdate"
            >
                <!-- Tabs -->
                <div
                    class="flex flex-wrap gap-1 rounded-xl border border-zinc-200 bg-white p-1 dark:border-zinc-700 dark:bg-zinc-800"
                >
                    <button
                        type="button"
                        :class="[
                            'min-w-0 flex-1 basis-[calc(50%-0.25rem)] rounded-lg px-2 py-2 text-xs font-medium transition sm:basis-auto sm:px-3 sm:text-sm',
                            activeTab === 'geral'
                                ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900'
                                : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-700',
                        ]"
                        @click="activeTab = 'geral'"
                    >
                        {{ t('checkout_builder.tab_general', 'Geral') }}
                    </button>
                    <button
                        type="button"
                        :class="[
                            'min-w-0 flex-1 basis-[calc(50%-0.25rem)] rounded-lg px-2 py-2 text-xs font-medium transition sm:basis-auto sm:px-3 sm:text-sm',
                            activeTab === 'recursos'
                                ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900'
                                : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-700',
                        ]"
                        @click="activeTab = 'recursos'"
                    >
                        {{ t('checkout_builder.tab_features', 'Recursos') }}
                    </button>
                    <button
                        type="button"
                        :class="[
                            'min-w-0 flex-1 basis-[calc(50%-0.25rem)] rounded-lg px-2 py-2 text-xs font-medium transition sm:basis-auto sm:px-3 sm:text-sm',
                            activeTab === 'template'
                                ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900'
                                : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-700',
                        ]"
                        @click="activeTab = 'template'"
                    >
                        {{ t('checkout_builder.tab_template', 'Template') }}
                    </button>
                    <button
                        type="button"
                        :class="[
                            'min-w-0 flex-1 basis-[calc(50%-0.25rem)] rounded-lg px-2 py-2 text-xs font-medium transition sm:basis-auto sm:px-3 sm:text-sm',
                            activeTab === 'social'
                                ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900'
                                : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-700',
                        ]"
                        @click="activeTab = 'social'"
                    >
                        {{ t('checkout_builder.tab_social', 'Social') }}
                    </button>
                </div>

                <!-- Aba Geral -->
                <div v-show="activeTab === 'geral'" class="space-y-4">
                <!-- Preço / Desconto -->
                <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                        @click="toggleSection('price')"
                    >
                        <span class="flex items-center gap-2">
                            <DollarSign class="h-5 w-5 text-zinc-500" />
                            {{ t('checkout_builder.price_discount', 'Preço / Desconto') }}
                        </span>
                        <ChevronDown v-if="sectionsOpen.price" class="h-5 w-5 shrink-0" />
                        <ChevronRight v-else class="h-5 w-5 shrink-0" />
                    </button>
                    <div v-show="sectionsOpen.price" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                        <div class="space-y-4">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                    Preço anterior
                                </label>
                                <input
                                    v-model.number="configForm.summary.previous_price"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    :class="inputClass"
                                    placeholder="0.00"
                                />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                    Texto de desconto (ex.: 50% OFF)
                                </label>
                                <input
                                    v-model="configForm.summary.discount_text"
                                    type="text"
                                    :class="inputClass"
                                    placeholder="50% OFF"
                                />
                            </div>
                            <Toggle
                                v-model="configForm.summary.show_description"
                                label="Exibir descrição do produto no resumo"
                            />
                        </div>
                    </div>
                </div>

                <!-- Campos do formulário -->
                <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                        @click="toggleSection('customer_fields')"
                    >
                        <span class="flex items-center gap-2">
                            <UserRound class="h-5 w-5 text-zinc-500" />
                            {{ t('checkout_builder.form_fields', 'Campos do formulário') }}
                        </span>
                        <ChevronDown v-if="sectionsOpen.customer_fields" class="h-5 w-5 shrink-0" />
                        <ChevronRight v-else class="h-5 w-5 shrink-0" />
                    </button>
                    <div v-show="sectionsOpen.customer_fields" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                        <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">
                            Escolha quais campos exibir no checkout. E-mail é sempre obrigatório.
                        </p>
                        <div class="space-y-4">
                            <div class="flex items-center justify-between rounded-xl border border-zinc-100 bg-zinc-50/50 px-4 py-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                                <span class="flex items-center gap-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                    <UserRound class="h-4 w-4 text-zinc-500" />
                                    Nome
                                </span>
                                <Toggle v-model="configForm.customer_fields.name" />
                            </div>
                            <div class="flex items-center justify-between rounded-xl border border-zinc-100 bg-zinc-50/50 px-4 py-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                                <span class="flex items-center gap-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                    <CreditCard class="h-4 w-4 text-zinc-500" />
                                    CPF
                                </span>
                                <Toggle v-model="configForm.customer_fields.cpf" />
                            </div>
                            <div class="flex items-center justify-between rounded-xl border border-zinc-100 bg-zinc-50/50 px-4 py-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                                <span class="flex items-center gap-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                    <Phone class="h-4 w-4 text-zinc-500" />
                                    Telefone (com código do país)
                                </span>
                                <Toggle v-model="configForm.customer_fields.phone" />
                            </div>
                            <div class="flex items-center justify-between rounded-xl border border-zinc-100 bg-zinc-50/50 px-4 py-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                                <span class="flex items-center gap-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                    Cupom / desconto
                                </span>
                                <Toggle v-model="configForm.customer_fields.coupon" />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Aparência -->
                <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                        @click="toggleSection('appearance')"
                    >
                        <span class="flex items-center gap-2">
                            <Palette class="h-5 w-5 text-zinc-500" />
                            Aparência
                        </span>
                        <ChevronDown v-if="sectionsOpen.appearance" class="h-5 w-5 shrink-0" />
                        <ChevronRight v-else class="h-5 w-5 shrink-0" />
                    </button>
                    <div v-show="sectionsOpen.appearance" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                        <div class="space-y-4">
                            <p class="rounded-[20px] bg-[var(--bg-subtle)] px-4 py-3 text-xs font-light text-[var(--text-secondary)]">
                                O checkout usa o visual padrão da plataforma. Se quiser, troque pelas cores da sua marca.
                            </p>
                            <Toggle v-model="configForm.appearance.custom_enabled" label="Usar as cores da minha marca" />
                            <div v-if="configForm.appearance.custom_enabled" class="grid grid-cols-2 items-end gap-3 sm:grid-cols-4">
                                <div v-for="field in brandColorFields" :key="field.key">
                                    <label :for="`appearance-${field.key}`" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">{{ field.label }}</label>
                                    <input :id="`appearance-${field.key}`" v-model="configForm.appearance[field.key]" type="color" class="h-10 w-full cursor-pointer rounded-lg border border-zinc-300 dark:border-zinc-600" />
                                </div>
                            </div>
                            <div>
                                    <label for="appearance-font" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Fonte</label>
                                    <select id="appearance-font" v-model="configForm.appearance.font" :class="inputClass">
                                        <option value="">Padrão da plataforma</option>
                                        <option v-for="name in FONT_NAMES" :key="name" :value="name">{{ name }}</option>
                                    </select>
                                </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                    Banners principais
                                </label>
                                <div class="space-y-4">
                                    <div
                                        v-for="(banner, i) in configForm.appearance.banners"
                                        :key="'b-' + i"
                                        class="flex flex-col gap-2"
                                    >
                                        <ImageUpload
                                            :model-value="banner.image"
                                            :upload-url="uploadUrl"
                                            :label="'Banner ' + (i + 1)"
                                            recommended-size="1200×400 px"
                                            @update:model-value="banner.image = $event"
                                        />
                                        <div>
                                            <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Link ao clicar</label>
                                            <input
                                                v-model="banner.link"
                                                type="url"
                                                placeholder="https://"
                                                :class="inputClass"
                                            />
                                        </div>
                                        <div v-if="banner.link">
                                            <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Abrir link</label>
                                            <select
                                                :value="banner.open_in_new_tab ? 'blank' : 'same'"
                                                :class="inputClass"
                                                @change="banner.open_in_new_tab = $event.target.value === 'blank'"
                                            >
                                                <option value="same">Na mesma tela</option>
                                                <option value="blank">Em outra aba</option>
                                            </select>
                                        </div>
                                        <Button type="button" variant="outline" size="sm" class="self-start" @click="removeBanner('main', i)">Remover banner</Button>
                                    </div>
                                    <Button type="button" variant="secondary" size="sm" @click="addBanner('main')">+ Banner</Button>
                                </div>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">
                                    Banners laterais
                                </label>
                                <div class="space-y-4">
                                    <div
                                        v-for="(banner, i) in configForm.appearance.side_banners"
                                        :key="'s-' + i"
                                        class="flex flex-col gap-2"
                                    >
                                        <ImageUpload
                                            :model-value="banner.image"
                                            :upload-url="uploadUrl"
                                            :label="'Banner lateral ' + (i + 1)"
                                            recommended-size="400×600 px"
                                            @update:model-value="banner.image = $event"
                                        />
                                        <div>
                                            <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Link ao clicar</label>
                                            <input
                                                v-model="banner.link"
                                                type="url"
                                                placeholder="https://"
                                                :class="inputClass"
                                            />
                                        </div>
                                        <div v-if="banner.link">
                                            <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Abrir link</label>
                                            <select
                                                :value="banner.open_in_new_tab ? 'blank' : 'same'"
                                                :class="inputClass"
                                                @change="banner.open_in_new_tab = $event.target.value === 'blank'"
                                            >
                                                <option value="same">Na mesma tela</option>
                                                <option value="blank">Em outra aba</option>
                                            </select>
                                        </div>
                                        <Button type="button" variant="outline" size="sm" class="self-start" @click="removeBanner('side', i)">Remover banner</Button>
                                    </div>
                                    <Button type="button" variant="secondary" size="sm" @click="addBanner('side')">+ Banner lateral</Button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Cronômetro -->
                <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                        @click="toggleSection('timer')"
                    >
                        <span class="flex items-center gap-2">
                            <Clock class="h-5 w-5 text-zinc-500" />
                            Cronômetro
                        </span>
                        <ChevronDown v-if="sectionsOpen.timer" class="h-5 w-5 shrink-0" />
                        <ChevronRight v-else class="h-5 w-5 shrink-0" />
                    </button>
                    <div v-show="sectionsOpen.timer" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                        <div class="space-y-4">
                            <Toggle v-model="configForm.timer.enabled" label="Ativar cronômetro" />
                            <div v-show="configForm.timer.enabled" class="space-y-4">
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Texto</label>
                                    <input v-model="configForm.timer.text" type="text" :class="inputClass" />
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Tempo (minutos)</label>
                                    <input v-model.number="configForm.timer.minutes" type="number" min="1" max="999" :class="inputClass" />
                                </div>
                                <Toggle v-model="configForm.timer.sticky" label="Fixar no topo ao rolar" />
                                <Toggle v-model="configForm.timer.custom_enabled" label="Escolher as cores do cronômetro" />
                                <div v-if="configForm.timer.custom_enabled" class="grid grid-cols-2 items-end gap-3 sm:grid-cols-3">
                                    <div v-for="field in timerColorFields" :key="field.key">
                                        <label :for="`timer-${field.key}`" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">{{ field.label }}</label>
                                        <input :id="`timer-${field.key}`" v-model="configForm.timer[field.key]" type="color" class="h-10 w-full cursor-pointer rounded-lg border border-zinc-300 dark:border-zinc-600" />
                                    </div>
                                </div>
                                <div>
                                    <label for="timer-font" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Fonte</label>
                                    <select id="timer-font" v-model="configForm.timer.font" :class="inputClass">
                                        <option value="">Igual ao checkout</option>
                                        <option v-for="name in FONT_NAMES" :key="name" :value="name">{{ name }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label for="timer-size" class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Tamanho</label>
                                    <select id="timer-size" v-model="configForm.timer.font_size" :class="inputClass">
                                        <option value="small">Pequeno</option>
                                        <option value="medium">Médio</option>
                                        <option value="large">Grande</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Notificações -->
                <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                        @click="toggleSection('notification')"
                    >
                        <span class="flex items-center gap-2">
                            <Bell class="h-5 w-5 text-zinc-500" />
                            Notificações
                        </span>
                        <ChevronDown v-if="sectionsOpen.notification" class="h-5 w-5 shrink-0" />
                        <ChevronRight v-else class="h-5 w-5 shrink-0" />
                    </button>
                    <div v-show="sectionsOpen.notification" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                        <div class="space-y-4">
                            <Toggle v-model="configForm.sales_notification.enabled" label="Ativar notificações" />
                            <div v-show="configForm.sales_notification.enabled" class="space-y-4">
                                <Toggle v-model="configForm.sales_notification.custom_enabled" label="Escolher as cores da notificação" />
                                <div v-if="configForm.sales_notification.custom_enabled" class="grid grid-cols-2 items-end gap-3 sm:grid-cols-3">
                                    <div v-for="field in notificationColorFields" :key="field.key">
                                        <label :for="`notification-${field.key}`" class="mb-1.5 block text-xs font-medium text-zinc-600 dark:text-zinc-400">{{ field.label }}</label>
                                        <input :id="`notification-${field.key}`" v-model="configForm.sales_notification[field.key]" type="color" class="h-10 w-full cursor-pointer rounded-lg border border-zinc-300 dark:border-zinc-600" />
                                    </div>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Texto após o nome (ex.: acabou de comprar)</label>
                                    <input v-model="configForm.sales_notification.title" type="text" :class="inputClass" placeholder="acabou de comprar" />
                                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Exibido como: <strong>Nome, [este texto]</strong></p>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Nomes (um por linha)</label>
                                    <textarea v-model="configForm.sales_notification.names" rows="4" :class="inputClass" placeholder="Maria&#10;João&#10;Ana" />
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Texto do produto na notificação (descrição)</label>
                                    <input v-model="configForm.sales_notification.product_label" type="text" :class="inputClass" :placeholder="produto.name" />
                                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Por padrão usa o nome do produto.</p>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Tempo de exibição (s)</label>
                                        <input v-model.number="configForm.sales_notification.display_seconds" type="number" min="0" step="0.5" :class="inputClass" />
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Intervalo (s)</label>
                                        <input v-model.number="configForm.sales_notification.interval_seconds" type="number" min="0" step="0.5" :class="inputClass" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Vídeo YouTube -->
                <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                        @click="toggleSection('video')"
                    >
                        <span class="flex items-center gap-2">
                            <Video class="h-5 w-5 text-zinc-500" />
                            Vídeo YouTube
                        </span>
                        <ChevronDown v-if="sectionsOpen.video" class="h-5 w-5 shrink-0" />
                        <ChevronRight v-else class="h-5 w-5 shrink-0" />
                    </button>
                    <div v-show="sectionsOpen.video" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                        <div class="space-y-4">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">URL do vídeo (YouTube)</label>
                                <input v-model="configForm.youtube_url" type="url" :class="inputClass" placeholder="https://www.youtube.com/watch?v=..." />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Ou player VTurb (código de incorporação)</label>
                                <textarea
                                    v-model="configForm.vturb_embed"
                                    rows="5"
                                    :class="[inputClass, 'font-mono text-xs']"
                                    placeholder="Cole aqui o código de incorporação do VTurb, ex:&#10;&lt;vturb-smartplayer id=&quot;vid-...&quot;&gt;&lt;/vturb-smartplayer&gt;&#10;&lt;script&gt; ... scripts.converteai.net ... player.js ... &lt;/script&gt;"
                                />
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    No VTurb: seu vídeo → Incorporar → copie o código. Se preenchido, o player VTurb é exibido no lugar do YouTube. Só scripts oficiais do converteai.net são carregados.
                                </p>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Ou player próprio (link ou código iframe)</label>
                                <textarea
                                    v-model="configForm.video_iframe_url"
                                    rows="3"
                                    :class="[inputClass, 'font-mono text-xs']"
                                    placeholder="https://drpropaga-vsl.vercel.app/p/xxxxxxxx&#10;ou cole o código &lt;iframe src=&quot;...&quot;&gt;&lt;/iframe&gt;"
                                />
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    Cole o link direto ou o código de incorporação do seu player. Só o endereço (https) é guardado. Se o VTurb estiver preenchido, ele tem prioridade; o player próprio tem prioridade sobre o YouTube.
                                </p>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Posição do vídeo</label>
                                <select v-model="configForm.youtube_position" :class="inputClass">
                                    <option value="top">No topo da página</option>
                                    <option value="bottom">Em baixo da página</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Redirecionamento -->
                <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                    <button
                        type="button"
                        class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                        @click="toggleSection('redirect')"
                    >
                        <span class="flex items-center gap-2">Redirecionamento</span>
                        <ChevronDown v-if="sectionsOpen.redirect" class="h-5 w-5 shrink-0" />
                        <ChevronRight v-else class="h-5 w-5 shrink-0" />
                    </button>
                    <div v-show="sectionsOpen.redirect" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                        <div class="space-y-4">
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Redirecionar após compra (URL)</label>
                                <input v-model="configForm.redirect_after_purchase" type="url" :class="inputClass" placeholder="https://... ou /obrigado" />
                            </div>
                            <Toggle v-model="configForm.back_redirect.enabled" label="Ativar back redirect" />
                            <div v-show="configForm.back_redirect.enabled">
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">URL ao clicar voltar</label>
                                <input v-model="configForm.back_redirect.url" type="url" :class="inputClass" placeholder="https://..." />
                            </div>
                        </div>
                    </div>
                </div>
                </div>

                <!-- Aba Recursos -->
                <div v-show="activeTab === 'recursos'" class="space-y-4">
                    <!-- SEO e Compartilhamento -->
                    <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                            @click="toggleSection('seo')"
                        >
                            <span class="flex items-center gap-2">SEO e Compartilhamento</span>
                            <ChevronDown v-if="sectionsOpen.seo" class="h-5 w-5 shrink-0" />
                            <ChevronRight v-else class="h-5 w-5 shrink-0" />
                        </button>
                        <div v-show="sectionsOpen.seo" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                            <div class="space-y-4">
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Título para compartilhamento</label>
                                    <input v-model="configForm.seo.title" type="text" :class="inputClass" placeholder="Ex.: Nome do produto - Checkout" />
                                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Aparece na aba do navegador e ao compartilhar o link (redes sociais). Vazio = nome do produto.</p>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Descrição</label>
                                    <textarea v-model="configForm.seo.description" rows="2" :class="inputClass" placeholder="Descrição para redes sociais" />
                                </div>
                                <div>
                                    <ImageUpload
                                        v-model="configForm.seo.og_image"
                                        :upload-url="uploadUrl"
                                        label="Imagem Open Graph (compartilhamento)"
                                        recommended-size="1200×630 px"
                                    />
                                </div>
                                <div>
                                    <ImageUpload
                                        v-model="configForm.seo.favicon"
                                        :upload-url="uploadUrl"
                                        label="Favicon"
                                        recommended-size="32×32 px ou 48×48 px (quadrado)"
                                    />
                                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Vazio = favicon da plataforma</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Botão de suporte -->
                    <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                            @click="toggleSection('support_button')"
                        >
                            <span class="flex items-center gap-2">Botão de suporte</span>
                            <ChevronDown v-if="sectionsOpen.support_button" class="h-5 w-5 shrink-0" />
                            <ChevronRight v-else class="h-5 w-5 shrink-0" />
                        </button>
                        <div v-show="sectionsOpen.support_button" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                            <div class="space-y-4">
                                <Toggle v-model="configForm.support_button.enabled" label="Ativar botão de suporte" />
                                <template v-if="configForm.support_button.enabled">
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Texto do botão</label>
                                        <input v-model="configForm.support_button.text" type="text" :class="inputClass" placeholder="Suporte" />
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Ícone</label>
                                        <select v-model="configForm.support_button.icon" :class="inputClass">
                                            <option value="whatsapp">WhatsApp</option>
                                            <option value="message-circle">Mensagem</option>
                                            <option value="headset">Headset</option>
                                            <option value="help-circle">Ajuda</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Cor do botão</label>
                                        <div class="flex gap-2">
                                            <input
                                                v-model="configForm.support_button.color"
                                                type="color"
                                                class="h-10 w-14 cursor-pointer rounded-lg border border-zinc-200 p-0.5 dark:border-zinc-600"
                                            />
                                            <input
                                                v-model="configForm.support_button.color"
                                                type="text"
                                                :class="inputClass + ' flex-1'"
                                            />
                                        </div>
                                        <p class="mt-1 text-xs text-zinc-500">Padrão: verde WhatsApp</p>
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Posição</label>
                                        <select v-model="configForm.support_button.position" :class="inputClass">
                                            <option value="bottom-right">Inferior direito</option>
                                            <option value="bottom-left">Inferior esquerdo</option>
                                            <option value="top-right">Superior direito</option>
                                            <option value="top-left">Superior esquerdo</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">URL de redirecionamento</label>
                                        <input v-model="configForm.support_button.url" type="url" :class="inputClass" placeholder="https://..." />
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                    <!-- Exit popup -->
                    <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-2 px-4 py-3 text-left font-semibold text-zinc-900 dark:text-white"
                            @click="toggleSection('exit_popup')"
                        >
                            <span class="flex items-center gap-2">Exit popup</span>
                            <ChevronDown v-if="sectionsOpen.exit_popup" class="h-5 w-5 shrink-0" />
                            <ChevronRight v-else class="h-5 w-5 shrink-0" />
                        </button>
                        <div v-show="sectionsOpen.exit_popup" class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                            <div class="space-y-4">
                                <Toggle v-model="configForm.exit_popup.enabled" label="Ativar exit popup" />
                                <template v-if="configForm.exit_popup.enabled">
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Gatilhos</label>
                                        <div class="space-y-2 rounded-xl border border-zinc-100 bg-zinc-50/50 p-3 dark:border-zinc-700 dark:bg-zinc-800/50">
                                            <label class="flex items-center gap-2">
                                                <input v-model="configForm.exit_popup.triggers.back_button" type="checkbox" class="rounded border-zinc-300" />
                                                <span class="text-sm">Botão voltar do navegador</span>
                                            </label>
                                            <label class="flex items-center gap-2">
                                                <input v-model="configForm.exit_popup.triggers.tab_switch" type="checkbox" class="rounded border-zinc-300" />
                                                <span class="text-sm">Troca de aba</span>
                                            </label>
                                            <label class="flex items-center gap-2">
                                                <input v-model="configForm.exit_popup.triggers.mouse_leave_top" type="checkbox" class="rounded border-zinc-300" />
                                                <span class="text-sm">Mouse saindo pelo topo</span>
                                            </label>
                                            <div class="flex items-center gap-2 pt-1">
                                                <label class="text-sm">Timer (segundos):</label>
                                                <input
                                                    v-model.number="configForm.exit_popup.triggers.timer_seconds"
                                                    type="number"
                                                    min="0"
                                                    :class="inputClass + ' w-20'"
                                                    placeholder="0"
                                                />
                                                <span class="text-xs text-zinc-500">0 = desativado</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Cupom de desconto</label>
                                        <select v-model="configForm.exit_popup.coupon_id" :class="inputClass">
                                            <option :value="null">Nenhum</option>
                                            <option v-for="c in cupons" :key="c.id" :value="c.id">
                                                {{ c.code }} ({{ c.type === 'percent' ? c.value + '%' : 'R$ ' + c.value }})
                                            </option>
                                        </select>
                                    </div>
                                    <div>
                                        <ImageUpload
                                            v-model="configForm.exit_popup.image"
                                            :upload-url="uploadUrl"
                                            label="Imagem do popup (opcional)"
                                            recommended-size="600×400 px"
                                        />
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Frequência (vezes por sessão)</label>
                                        <input v-model.number="configForm.exit_popup.frequency_per_session" type="number" min="1" :class="inputClass" />
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Título</label>
                                        <input v-model="configForm.exit_popup.title" type="text" :class="inputClass" />
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Descrição</label>
                                        <textarea v-model="configForm.exit_popup.description" rows="2" :class="inputClass" />
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Texto do botão aceitar</label>
                                        <input v-model="configForm.exit_popup.button_accept" type="text" :class="inputClass" />
                                    </div>
                                    <div>
                                        <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Texto do botão recusar</label>
                                        <input v-model="configForm.exit_popup.button_decline" type="text" :class="inputClass" />
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Aba Template: lista de templates (Original + futuros via plugins) -->
                <div v-show="activeTab === 'template'" class="space-y-4">
                    <div class="rounded-2xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-800">
                        <p class="mb-5 text-sm font-medium text-zinc-700 dark:text-zinc-300">Escolha o template do checkout</p>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <button
                                v-for="tpl in availableCheckoutTemplates"
                                :key="tpl.id"
                                type="button"
                                :class="[
                                    'flex flex-col items-start gap-2 rounded-xl border-2 p-4 text-left transition',
                                    configForm.template === tpl.id
                                        ? 'border-zinc-900 bg-zinc-50 dark:border-zinc-100 dark:bg-zinc-700/50'
                                        : 'border-zinc-200 hover:border-zinc-300 hover:bg-zinc-50/50 dark:border-zinc-600 dark:hover:border-zinc-500 dark:hover:bg-zinc-700/30',
                                ]"
                                @click="configForm.template = tpl.id"
                            >
                                <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ tpl.name }}</span>
                                <span v-if="tpl.description" class="text-xs text-zinc-500 dark:text-zinc-400">{{ tpl.description }}</span>
                                <span
                                    v-if="configForm.template === tpl.id"
                                    class="mt-1 text-xs font-medium text-emerald-600 dark:text-emerald-400"
                                >
                                    Em uso
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Conteúdo da Landing Page (só quando o template landing está selecionado) -->
                    <div
                        v-if="configForm.template === 'landing'"
                        class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800"
                    >
                        <div class="px-4 py-3 font-semibold text-zinc-900 dark:text-white">Conteúdo da landing page</div>
                        <div class="flex gap-1 border-t border-zinc-200 px-4 pt-3 dark:border-zinc-700" role="tablist" aria-label="Modo de edição da landing">
                            <button
                                v-for="m in [{ id: 'sections', label: 'Seções simples' }, { id: 'blocks', label: 'Editor por blocos' }]"
                                :key="m.id"
                                type="button"
                                role="tab"
                                :aria-selected="configForm.landing.mode === m.id"
                                :class="['rounded-lg px-3 py-1.5 text-xs font-medium', configForm.landing.mode === m.id ? 'bg-[var(--color-primary)] text-white' : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200']"
                                @click="configForm.landing.mode = m.id"
                            >
                                {{ m.label }}
                            </button>
                        </div>
                        <div v-if="configForm.landing.mode === 'blocks'" class="space-y-3 px-4 py-4">
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                                Monte a página com blocos. O preview ao lado mostra o resultado; use o seletor de dispositivo para conferir o mobile.
                            </p>
                            <LandingBlocksEditor v-model="configForm.landing.blocks" :upload-url="uploadUrl" />
                            <LandingVersionsPanel :product-id="produto.id" :scope="checkout_scope || {}" @restore="restoreLandingVersion" />
                        </div>
                        <div v-else class="space-y-4 px-4 py-4">
                            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                                A página abre com esta seção de vendas e o formulário de pagamento fica no final. O botão de chamada rola até o checkout.
                            </p>

                            <!-- Ordem e visibilidade dos elementos -->
                            <div class="rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
                                <p class="mb-1 text-sm font-medium text-zinc-700 dark:text-zinc-300">Ordem dos elementos</p>
                                <p class="mb-3 text-xs text-zinc-500 dark:text-zinc-400">
                                    Use as setas para posicionar cada elemento e o olho para mostrar/ocultar. O preview atualiza na hora.
                                </p>
                                <ul class="space-y-1.5">
                                    <li
                                        v-for="(sec, idx) in configForm.landing.sections"
                                        :key="sec.id"
                                        class="flex items-center gap-2 rounded-lg border px-2.5 py-2"
                                        :class="sec.visible
                                            ? 'border-zinc-200 bg-white dark:border-zinc-600 dark:bg-zinc-800'
                                            : 'border-dashed border-zinc-200 bg-zinc-50 opacity-60 dark:border-zinc-700 dark:bg-zinc-800/40'"
                                    >
                                        <div class="flex flex-col">
                                            <button
                                                type="button"
                                                class="flex h-4 w-5 items-center justify-center rounded text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 disabled:opacity-30 dark:hover:bg-zinc-700 dark:hover:text-zinc-200"
                                                :disabled="idx === 0"
                                                aria-label="Mover para cima"
                                                @click="moveLandingSection(idx, -1)"
                                            >
                                                <ChevronDown class="h-3.5 w-3.5 rotate-180" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                class="flex h-4 w-5 items-center justify-center rounded text-zinc-400 hover:bg-zinc-100 hover:text-zinc-700 disabled:opacity-30 dark:hover:bg-zinc-700 dark:hover:text-zinc-200"
                                                :disabled="idx === configForm.landing.sections.length - 1"
                                                aria-label="Mover para baixo"
                                                @click="moveLandingSection(idx, 1)"
                                            >
                                                <ChevronDown class="h-3.5 w-3.5" aria-hidden="true" />
                                            </button>
                                        </div>
                                        <span class="min-w-0 flex-1 truncate text-[13px] font-medium text-zinc-700 dark:text-zinc-300">
                                            {{ landingSectionLabel(sec.id) }}
                                        </span>
                                        <Toggle v-model="sec.visible" />
                                    </li>
                                </ul>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Título principal (headline)</label>
                                <input v-model="configForm.landing.headline" type="text" :class="inputClass" maxlength="200" :placeholder="produto?.name || 'Ex: Domine o tráfego pago em 30 dias'" />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Subtítulo</label>
                                <textarea v-model="configForm.landing.subheadline" rows="2" :class="inputClass" maxlength="500" placeholder="Ex: O método completo, passo a passo, para você vender todos os dias." />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Texto do botão (CTA)</label>
                                <input v-model="configForm.landing.cta_text" type="text" :class="inputClass" maxlength="80" placeholder="Quero garantir o meu" />
                            </div>
                            <ImageUpload
                                v-model="configForm.landing.hero_image"
                                :upload-url="uploadUrl"
                                label="Imagem de destaque (hero)"
                                recommended-size="1200×675 px (16:9)"
                            />
                            <div class="rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
                                <div class="mb-2 flex items-center justify-between">
                                    <span class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Imagens da landing (em sequência)</span>
                                    <Button type="button" variant="outline" size="sm" @click="configForm.landing.images.push('')">
                                        + Adicionar imagem
                                    </Button>
                                </div>
                                <p class="mb-3 text-xs text-zinc-500 dark:text-zinc-400">
                                    Aparecem empilhadas abaixo da imagem de destaque, na ordem — monte a página como uma landing (seções, provas, mockups…).
                                </p>
                                <div v-if="configForm.landing.images.length" class="space-y-3">
                                    <div
                                        v-for="(img, idx) in configForm.landing.images"
                                        :key="'lp-img-' + idx"
                                        class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"
                                    >
                                        <div class="mb-2 flex items-center justify-between">
                                            <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">Imagem {{ idx + 1 }}</span>
                                            <Button type="button" variant="outline" size="icon" @click="configForm.landing.images.splice(idx, 1)">×</Button>
                                        </div>
                                        <ImageUpload
                                            v-model="configForm.landing.images[idx]"
                                            :upload-url="uploadUrl"
                                            label=""
                                            recommended-size="1200 px de largura"
                                        />
                                    </div>
                                </div>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">HTML personalizado (opcional)</label>
                                <textarea
                                    v-model="configForm.landing.custom_html"
                                    rows="8"
                                    :class="[inputClass, 'font-mono text-xs']"
                                    placeholder="<h2>Para quem é este produto</h2>&#10;<p>Escreva livremente com HTML: títulos, listas, imagens, tabelas…</p>&#10;<img src=&quot;https://...&quot; alt=&quot;&quot; />"
                                />
                                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    Aparece entre as imagens e os benefícios. Tags permitidas: títulos, parágrafos, listas, links, imagens, tabelas e destaque — scripts e iframes são removidos automaticamente por segurança.
                                </p>
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Título da seção de benefícios</label>
                                <input v-model="configForm.landing.benefits_title" type="text" :class="inputClass" maxlength="120" placeholder="O que você vai receber" />
                            </div>
                            <div>
                                <label class="mb-1.5 block text-sm font-medium text-zinc-700 dark:text-zinc-300">Benefícios (um por linha)</label>
                                <textarea
                                    v-model="configForm.landing.benefits"
                                    rows="5"
                                    :class="inputClass"
                                    placeholder="Acesso vitalício ao curso completo&#10;Suporte direto no WhatsApp&#10;Bônus: planilha de resultados&#10;Garantia de 7 dias"
                                />
                            </div>
                            <label class="flex cursor-pointer items-center justify-between gap-3">
                                <span class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Mostrar avaliações na landing (da aba Social)</span>
                                <Toggle v-model="configForm.landing.show_reviews" />
                            </label>
                            <p class="text-xs text-zinc-500 dark:text-zinc-400">
                                Dica: o vídeo do YouTube (aba Geral) aparece logo abaixo do título, e o cronômetro/banners continuam funcionando normalmente.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Aba Social -->
                <div v-show="activeTab === 'social'" class="space-y-4">
                    <div class="rounded-2xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
                        <div class="px-4 py-3 font-semibold text-zinc-900 dark:text-white">Provas sociais (avaliações)</div>
                        <div class="border-t border-zinc-200 px-4 py-4 dark:border-zinc-700">
                            <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-400">
                                Adicione depoimentos de clientes para exibir no checkout.
                            </p>
                            <div class="space-y-4">
                                <div
                                    v-for="(review, idx) in configForm.reviews"
                                    :key="'r-' + idx"
                                    class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700"
                                >
                                    <div class="mb-3 flex items-center justify-between">
                                        <span class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Avaliação {{ idx + 1 }}</span>
                                        <Button type="button" variant="outline" size="icon" @click="removeReview(idx)">×</Button>
                                    </div>
                                    <div class="space-y-3">
                                        <ImageUpload
                                            v-model="review.photo"
                                            :upload-url="uploadUrl"
                                            label="Foto do cliente"
                                            recommended-size="200×200 px (quadrado)"
                                        />
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-zinc-500">Autor</label>
                                            <input v-model="review.author" type="text" :class="inputClass" placeholder="Nome" />
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-zinc-500">Descrição</label>
                                            <textarea v-model="review.description" rows="2" :class="inputClass" placeholder="Depoimento" />
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-zinc-500">Estrelas (1-5)</label>
                                            <select v-model.number="review.stars" :class="inputClass">
                                                <option :value="1">1</option>
                                                <option :value="2">2</option>
                                                <option :value="3">3</option>
                                                <option :value="4">4</option>
                                                <option :value="5">5</option>
                                            </select>
                                        </div>
                                        <div class="flex items-center justify-between">
                                            <span class="text-xs font-medium text-zinc-500">Badge cliente verificado</span>
                                            <Toggle v-model="review.verified_badge" />
                                        </div>
                                        <ImageUpload
                                            v-model="review.testimonial_image"
                                            :upload-url="uploadUrl"
                                            label="Imagem do depoimento (print, feedback)"
                                            recommended-size="800×600 px"
                                        />
                                    </div>
                                </div>
                                <Button type="button" variant="secondary" size="sm" @click="addReview">+ Adicionar avaliação</Button>
                            </div>
                        </div>
                    </div>
                </div>

                <Button type="button" class="w-full max-lg:!sticky max-lg:bottom-24 max-lg:z-10 max-lg:shadow-lg" :disabled="form.processing" @click="submit">
                    <Save class="h-4 w-4" />
                    Salvar checkout
                </Button>
            </div>

            <!-- Área direita: preview (oculto no mobile para liberar rolagem do painel de configuração) -->
            <div class="hidden min-h-0 flex-1 flex-col overflow-hidden rounded-2xl border border-zinc-200 bg-zinc-50/50 dark:border-zinc-700 dark:bg-zinc-800/50 lg:flex">
                <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-b border-zinc-200 px-4 py-2 dark:border-zinc-700">
                    <div>
                        <p class="text-sm font-medium text-zinc-700 dark:text-zinc-300">Preview em tempo real</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Alterações no painel à esquerda aparecem aqui automaticamente.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <div class="flex rounded-lg border border-zinc-200 bg-white p-0.5 dark:border-zinc-600 dark:bg-zinc-700">
                            <button
                                type="button"
                                :class="[
                                    'rounded-md p-1.5 transition',
                                    previewViewMode === 'desktop'
                                        ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900'
                                        : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-600',
                                ]"
                                aria-label="Preview desktop"
                                title="Desktop"
                                @click="previewViewMode = 'desktop'"
                            >
                                <Monitor class="h-4 w-4" />
                            </button>
                            <button
                                type="button"
                                :class="[
                                    'rounded-md p-1.5 transition',
                                    previewViewMode === 'mobile'
                                        ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900'
                                        : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-600',
                                ]"
                                aria-label="Preview mobile"
                                title="Mobile"
                                @click="previewViewMode = 'mobile'"
                            >
                                <Smartphone class="h-4 w-4" />
                            </button>
                        </div>
                        <a
                            v-if="previewUrl"
                            :href="previewUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="rounded-lg border border-zinc-200 bg-white p-1.5 text-zinc-600 transition hover:border-zinc-300 hover:bg-zinc-50 hover:text-zinc-800 dark:border-zinc-600 dark:bg-zinc-700 dark:text-zinc-400 dark:hover:border-zinc-500 dark:hover:bg-zinc-600 dark:hover:text-zinc-200"
                            aria-label="Visualizar checkout em nova aba"
                            title="Visualizar checkout"
                        >
                            <ExternalLink class="h-4 w-4" />
                        </a>
                    </div>
                </div>
                <div class="relative min-h-0 flex-1 overflow-hidden p-4">
                    <div
                        v-if="previewIframeUrl"
                        class="flex h-full justify-center overflow-hidden"
                        :class="previewViewMode === 'mobile' ? 'items-center' : 'items-start'"
                    >
                        <div
                            :class="[
                                'rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-600 overflow-hidden',
                                previewViewMode === 'mobile'
                                    ? 'h-full w-[375px] max-h-full shrink-0 flex flex-col'
                                    : 'h-full w-full min-w-0',
                            ]"
                        >
                            <iframe
                                ref="previewIframeRef"
                                :src="previewIframeUrl"
                                title="Preview do checkout"
                                :class="[
                                    'rounded-xl border-0 bg-white flex-1 min-h-0',
                                    previewViewMode === 'mobile' ? 'w-full' : 'h-full w-full',
                                ]"
                                @load="onPreviewIframeLoad"
                            />
                        </div>
                    </div>
                    <div
                        v-else
                        class="flex h-full min-h-[200px] items-center justify-center rounded-xl border border-zinc-200 bg-zinc-100/80 text-sm text-zinc-500 dark:border-zinc-600 dark:bg-zinc-800/80 dark:text-zinc-400"
                    >
                        Configure o slug do checkout do produto para ver o preview.
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
