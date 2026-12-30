<script setup>
import { PN_PRIMARY } from '@/lib/paynextBrand';
import { checkoutTheme, fontStyle } from '@/lib/checkoutTheme';
import { loadFonts } from '@/lib/landingFonts';
import { ref, computed, watch, onMounted, onUnmounted, toRef, provide } from 'vue';
import { getMetaEntries } from '@/lib/metaTracking/browserPixel.js';
import { Head } from '@inertiajs/vue3';
import { AlertCircle, CheckCircle2 } from 'lucide-vue-next';
import { useCheckoutLocale } from '@/composables/useCheckoutLocale';
import CheckoutTimer from '@/components/checkout/CheckoutTimer.vue';
import CheckoutBanners from '@/components/checkout/CheckoutBanners.vue';
import CheckoutYoutube from '@/components/checkout/CheckoutYoutube.vue';
import CheckoutVturb from '@/components/checkout/CheckoutVturb.vue';
import CheckoutIframeVideo from '@/components/checkout/CheckoutIframeVideo.vue';
import LandingBlocks from '@/components/checkout/landing/LandingBlocks.vue';
import CheckoutSummary from '@/components/checkout/CheckoutSummary.vue';
import CheckoutForm from '@/components/checkout/CheckoutForm.vue';
import CheckoutSidebar from '@/components/checkout/CheckoutSidebar.vue';
import CheckoutReviews from '@/components/checkout/CheckoutReviews.vue';
import CheckoutPurchaseSummary from '@/components/checkout/CheckoutPurchaseSummary.vue';
import CheckoutLegalFooter from '@/components/checkout/CheckoutLegalFooter.vue';
import { usePlatformBranding } from '@/composables/usePlatformBranding';
import SalesNotification from '@/components/checkout/SalesNotification.vue';
import SupportButton from '@/components/checkout/SupportButton.vue';
import ExitPopup from '@/components/checkout/ExitPopup.vue';
import ConversionPixels from '@/components/checkout/ConversionPixels.vue';
import { runCheckoutMetaTracking } from '@/composables/useMetaCheckoutTracking';
import { trackMetricsEvent } from '@/lib/metricsTracking.js';

defineOptions({ layout: null });

const PREVIEW_MESSAGE_TYPE = 'checkout-builder-preview-config';
const PREVIEW_READY_TYPE = 'checkout-builder-preview-ready';
const PREVIEW_STORAGE_KEY = 'checkout-builder-live-preview-v1';

const props = defineProps({
    product: { type: Object, required: true },
    config: { type: Object, default: () => ({}) },
    checkout_session_token: { type: String, default: '' },
    available_payment_methods: { type: Array, default: () => [] },
    flash: { type: Object, default: () => ({}) },
    exit_popup_coupon: { type: Object, default: null },
    suggested_locale: { type: String, default: 'pt_BR' },
    suggested_currency: { type: String, default: 'BRL' },
    suggested_country_code: { type: String, default: null },
    checkout_translations: { type: Object, default: () => ({}) },
    currencies: { type: Array, default: () => [] },
    order_bumps: { type: Array, default: () => [] },
    conversion_pixels: { type: Object, default: () => ({}) },
    /** Payee code Efí para tokenização de cartão (quando método card está disponível com gateway efi). */
    card_payee_code: { type: String, default: '' },
    /** Se o gateway Efí está em homologação (token deve ser gerado com setEnvironment('sandbox')). */
    card_efi_sandbox: { type: Boolean, default: false },
    /** Publishable Key Stripe (quando método cartão está disponível com gateway stripe). */
    card_stripe_publishable_key: { type: String, default: '' },
    /** Se o gateway Stripe está em ambiente de teste. */
    card_stripe_sandbox: { type: Boolean, default: false },
    /** Se o Stripe Link está habilitado no Card Element. */
    card_stripe_link_enabled: { type: Boolean, default: true },
    card_installments_enabled: { type: Boolean, default: false },
    card_max_installments: { type: Number, default: 1 },
    /** Public Key Mercado Pago (quando método cartão está disponível com gateway mercadopago). */
    card_mercadopago_public_key: { type: String, default: '' },
    /** Se o gateway Mercado Pago está em sandbox. */
    card_mercadopago_sandbox: { type: Boolean, default: false },
    /** Chaves por gateway slug para gateways de plugin (checkout_payload_keys na definição). Ex.: { 'meu-gateway': { publishable_key: '...' } } */
    card_gateway_keys: { type: Object, default: () => ({}) },
    paypal_client_id: { type: String, default: '' },
    paypal_sandbox: { type: Boolean, default: false },
    linaopenx_pix_auto: { type: Object, default: () => ({ participants: [] }) },
    subscription_plan: { type: Object, default: null },
    /** Definido no servidor quando a URL traz `?preview=1` (preview no iframe do Builder). */
    checkout_builder_preview: { type: Boolean, default: false },
    turnstile: { type: Object, default: () => ({ enabled: false, site_key: '', mode: 'pix_boleto' }) },
    /** Código de afiliado (`?ref=`) propagado ao checkout. */
    affiliate_ref: { type: String, default: '' },
    /** Quando true, loga motivos de tracking Meta no console do browser. */
    meta_tracking_debug: { type: Boolean, default: false },
    /** Aviso legal da plataforma no rodapé do quadro. Vazio = Termos · Privacidade. */
    platform_checkout_notice: { type: [String, Object], default: null },
});

const previewConfig = ref(null);
const previewEpoch = ref(0);
const conversionPixelsRef = ref(null);
provide('checkoutConversionPixelsRef', conversionPixelsRef);

const isBuilderPreview = computed(() => {
    if (props.checkout_builder_preview) return true;
    if (typeof window === 'undefined') return false;
    try {
        return new URLSearchParams(window.location.search).get('preview') === '1';
    } catch (_) {
        return false;
    }
});

function applyPreviewConfig(config) {
    if (config == null || typeof config !== 'object') return;
    try {
        const next = JSON.stringify(config);
        const prev = previewConfig.value != null ? JSON.stringify(previewConfig.value) : '';
        if (next === prev) return;
    } catch (_) {}
    previewConfig.value = config;
    previewEpoch.value += 1;
}

function announcePreviewReady() {
    if (!isBuilderPreview.value || typeof window === 'undefined') return;
    if (window.parent === window) return;
    try {
        window.parent.postMessage({ type: PREVIEW_READY_TYPE }, '*');
    } catch (_) {}
}

function onPreviewMessage(event) {
    if (!isBuilderPreview.value) return;
    // O checkout pode ser embutido por qualquer site (frame-ancestors *): aceitar a
    // janela pai de outra origem deixaria um site terceiro injetar HTML na prévia.
    // O Builder sempre abre a prévia na mesma origem.
    if (event.origin !== window.location.origin || event.source !== window.parent) return;
    if (event?.data?.type !== PREVIEW_MESSAGE_TYPE || event.data.config == null) return;
    applyPreviewConfig(event.data.config);
}

function readPreviewFromStorage() {
    try {
        const raw = localStorage.getItem(PREVIEW_STORAGE_KEY);
        if (!raw) return;
        const parsed = JSON.parse(raw);
        if (parsed?.config == null) return;
        applyPreviewConfig(parsed.config);
    } catch (_) {}
}

let previewPollTimer = null;

/** Listener no setup (não só no onMounted) para não perder postMessage se o parent disparar no @load do iframe antes do mount. */
if (typeof window !== 'undefined') {
    if (isBuilderPreview.value) {
        window.addEventListener('message', onPreviewMessage);
        window.__applyCheckoutBuilderPreview = applyPreviewConfig;
        readPreviewFromStorage();
    }
    if (props.meta_tracking_debug) {
        window.__GETFY_META_TRACKING_DEBUG__ = true;
    }
}

/** Config ao vivo do Builder (postMessage / localStorage / bridge); antes da primeira mensagem usa o config do servidor. */
const effectiveConfig = computed(() => {
    if (previewConfig.value != null) {
        return previewConfig.value;
    }
    return props.config;
});

/** Chave visual: força remount controlado só no modo preview quando o config muda. */
const previewRemountKey = computed(() => {
    if (!isBuilderPreview.value) return 'checkout';
    try {
        return `p-${previewEpoch.value}-${JSON.stringify({
            a: effectiveConfig.value?.appearance,
            t: effectiveConfig.value?.timer,
            n: effectiveConfig.value?.sales_notification,
            f: effectiveConfig.value?.customer_fields,
            s: effectiveConfig.value?.summary,
            y: effectiveConfig.value?.youtube_url,
            yp: effectiveConfig.value?.youtube_position,
            sb: effectiveConfig.value?.support_button,
            ft: effectiveConfig.value?.footer,
            ep: effectiveConfig.value?.exit_popup?.enabled,
            rv: effectiveConfig.value?.reviews,
            tp: effectiveConfig.value?.template,
            lp: effectiveConfig.value?.landing,
            vt: effectiveConfig.value?.vturb_embed,
            vi: effectiveConfig.value?.video_iframe_url,
        })}`;
    } catch (_) {
        return `p-${previewEpoch.value}`;
    }
});

onMounted(() => {
    if (!isBuilderPreview.value) return;
    announcePreviewReady();
    readPreviewFromStorage();
    previewPollTimer = window.setInterval(readPreviewFromStorage, 200);
    [40, 160, 400].forEach((ms) => setTimeout(() => announcePreviewReady(), ms));
});
onUnmounted(() => {
    if (typeof window !== 'undefined' && isBuilderPreview.value) {
        window.removeEventListener('message', onPreviewMessage);
        if (window.__applyCheckoutBuilderPreview === applyPreviewConfig) {
            delete window.__applyCheckoutBuilderPreview;
        }
    }
    if (previewPollTimer) {
        clearInterval(previewPollTimer);
        previewPollTimer = null;
    }
});

const {
    locale,
    setLocale,
    currency: displayCurrency,
    setCurrency,
    t,
    currencies: currencyList,
    priceInCurrency,
    formatPrice,
    supportedLocales,
} = useCheckoutLocale({
    translations: toRef(props, 'checkout_translations'),
    currencies: toRef(props, 'currencies'),
    suggestedLocale: toRef(props, 'suggested_locale'),
    suggestedCurrency: toRef(props, 'suggested_currency'),
    suggestedCountryCode: toRef(props, 'suggested_country_code'),
    storageKey: props.product?.checkout_slug || 'default',
});

const localeLabels = { pt_BR: 'PT', en: 'EN', es: 'ES', it: 'IT' };

function noticeForLocale(notice, loc) {
    if (!notice) return '';
    if (typeof notice === 'string') return notice;
    return notice[loc] || notice.pt_BR || notice.en || notice.es || notice.it || '';
}

const platformNoticeForLocale = computed(() => noticeForLocale(props.platform_checkout_notice, locale.value));
const { branding, appName } = usePlatformBranding();
const platformLogoUrl = computed(() =>
    String(branding.value?.app_logo || branding.value?.app_logo_icon || '').trim()
);
const appearance = computed(() => effectiveConfig.value?.appearance ?? {});
/** Cores do vendedor quando ele liga essa opção; senão, o visual padrão. */
const customTheme = computed(() => checkoutTheme(appearance.value));
const backgroundColor = computed(() => customTheme.value?.background ?? 'transparent');
const primaryColor = computed(() => customTheme.value?.primary ?? PN_PRIMARY);
/** Fonte escolhida pelo vendedor para a página toda. */
const pageFont = computed(() => fontStyle(appearance.value.font));
const banners = computed(() => appearance.value.banners ?? []);
const sideBannersFiltered = computed(() => (appearance.value.side_banners ?? []).filter(Boolean));
const timerConfig = computed(() => effectiveConfig.value?.timer ?? {});
onMounted(() => {
    watch(() => [appearance.value.font, timerConfig.value.font], (names) => loadFonts(names), { immediate: true });
});
const salesNotificationConfig = computed(() => effectiveConfig.value?.sales_notification ?? {});
const storageKey = computed(() => props.product?.checkout_slug || 'default');

/** Template do checkout: original (2 colunas), focus (coluna única) ou landing (página de vendas + checkout). */
const activeTemplate = computed(() => {
    const t = effectiveConfig.value?.template;
    return t === 'focus' || t === 'landing' ? t : 'original';
});
const isLandingTemplate = computed(() => activeTemplate.value === 'landing');
const isSingleColumn = computed(() => activeTemplate.value !== 'original');

const landingConfig = computed(() => effectiveConfig.value?.landing ?? {});
const landingHeadline = computed(() => (landingConfig.value.headline || '').trim() || props.product?.name || '');
const landingSubheadline = computed(() => (landingConfig.value.subheadline || '').trim());
const landingCtaText = computed(() => (landingConfig.value.cta_text || '').trim() || 'Quero garantir o meu');
const landingHeroImage = computed(() => landingConfig.value.hero_image || null);
const landingBenefitsTitle = computed(() => (landingConfig.value.benefits_title || '').trim() || 'O que você vai receber');
const landingImages = computed(() => (Array.isArray(landingConfig.value.images) ? landingConfig.value.images : []).filter(Boolean));
const landingCustomHtml = computed(() => String(landingConfig.value.custom_html || '').trim());

/** VTurb tem precedência sobre YouTube quando o embed está preenchido. */
const vturbEmbed = computed(() => String(effectiveConfig.value?.vturb_embed || '').trim());
const hasVturb = computed(() => vturbEmbed.value.includes('converteai.net'));
const iframeVideoUrl = computed(() => String(effectiveConfig.value?.video_iframe_url || '').trim());
const hasIframeVideo = computed(() => !hasVturb.value && iframeVideoUrl.value !== '');
const videoPosition = computed(() => effectiveConfig.value?.youtube_position ?? 'top');
const landingBenefits = computed(() =>
    String(landingConfig.value.benefits || '')
        .split('\n')
        .map((line) => line.trim())
        .filter(Boolean)
);
const LANDING_SECTION_ORDER = [
    'headline', 'subheadline', 'cta', 'video', 'hero_image',
    'images', 'custom_html', 'benefits', 'reviews', 'cta_final',
];

/** Ordem + visibilidade configuradas no Builder (ids novos entram no final). */
const landingSectionsNormalized = computed(() => {
    const raw = Array.isArray(landingConfig.value.sections) ? landingConfig.value.sections : [];
    const seen = new Set();
    const ordered = [];
    raw.forEach((s) => {
        const id = s?.id;
        if (!LANDING_SECTION_ORDER.includes(id) || seen.has(id)) return;
        seen.add(id);
        ordered.push({ id, visible: s?.visible !== false });
    });
    LANDING_SECTION_ORDER.forEach((id) => {
        if (!seen.has(id)) ordered.push({ id, visible: true });
    });
    return ordered;
});

const landingReviewsSectionVisible = computed(
    () => landingSectionsNormalized.value.find((s) => s.id === 'reviews')?.visible !== false
);

const showLandingReviews = computed(
    () => isLandingTemplate.value
        && landingConfig.value.show_reviews !== false
        && landingReviewsSectionVisible.value
        && (effectiveConfig.value?.reviews ?? []).length > 0
);

function landingSectionHasContent(id) {
    switch (id) {
        case 'headline': return !!landingHeadline.value;
        case 'subheadline': return !!landingSubheadline.value;
        case 'cta':
        case 'cta_final': return !!landingCtaText.value;
        case 'video': return hasVturb.value || hasIframeVideo.value || !!effectiveConfig.value?.youtube_url;
        case 'hero_image': return !!landingHeroImage.value;
        case 'images': return landingImages.value.length > 0;
        case 'custom_html': return !!landingCustomHtml.value;
        case 'benefits': return landingBenefits.value.length > 0;
        case 'reviews': return showLandingReviews.value;
        default: return false;
    }
}

/** Landing por blocos: o bloco "checkout" marca onde entra o formulário oficial. */
const landingBlocksMode = computed(
    () => isLandingTemplate.value && landingConfig.value?.mode === 'blocks' && Array.isArray(landingConfig.value?.blocks)
);
const landingBlocksSplit = computed(() => {
    const blocks = landingBlocksMode.value ? landingConfig.value.blocks : [];
    const anchor = blocks.findIndex((b) => b?.type === 'checkout');
    if (anchor === -1) return { before: blocks, after: [] };
    return { before: blocks.slice(0, anchor), after: blocks.slice(anchor + 1) };
});

/** Bloco de ponta a ponta no topo encosta na borda; o recorte evita rolagem lateral pela barra do navegador. */
const landingHasScreenBlock = computed(
    () => landingBlocksMode.value && landingConfig.value.blocks.some((b) => b?.style?.width === 'screen')
);
const landingStartsAtEdge = computed(() => landingBlocksSplit.value.before[0]?.style?.width === 'screen');

/** Ids visíveis e com conteúdo, na ordem escolhida — é o que a landing renderiza. */
const landingVisibleSections = computed(() =>
    landingSectionsNormalized.value
        .filter((s) => s.visible && landingSectionHasContent(s.id))
        .map((s) => s.id)
);

/** Na landing as avaliações ficam na seção de vendas; evita duplicar na sidebar abaixo do formulário. */
const sidebarConfig = computed(() => {
    if (showLandingReviews.value) {
        return { ...effectiveConfig.value, reviews: [] };
    }
    return effectiveConfig.value;
});

function scrollToCheckout() {
    if (typeof document === 'undefined') return;
    document.getElementById('checkout-purchase-area')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

const seo = computed(() => effectiveConfig.value?.seo ?? {});
/** Título da aba do navegador e para compartilhamento (Open Graph). Vem do "Título para compartilhamento" no Builder. */
const pageTitle = computed(() => (seo.value.title || '').trim() || props.product?.name || 'Checkout');

watch(pageTitle, (title) => {
    if (typeof document !== 'undefined' && title) {
        document.title = title;
    }
}, { immediate: true });

const pageDescription = computed(() => seo.value.description || props.product?.description || '');
const ogImage = computed(() => {
    const url = seo.value.og_image || props.product?.image_url;
    if (!url) return null;
    if (typeof window !== 'undefined' && url.startsWith('/')) {
        return `${window.location.origin}${url}`;
    }
    return url;
});
const faviconHref = computed(() => seo.value.favicon || '/favicon.ico');

const productImageUrlForNotification = computed(() => {
    const url = props.product?.image_url;
    if (!url) return '';
    if (typeof window !== 'undefined' && url.startsWith('/')) {
        return `${window.location.origin}${url}`;
    }
    return url;
});

const exitPopupAcceptedCoupon = ref('');
function onExitPopupAccept(code) {
    exitPopupAcceptedCoupon.value = code || '';
}

const appliedCoupon = ref(null);
function onCouponApplied(data) {
    appliedCoupon.value = data;
}
function onCouponCleared() {
    appliedCoupon.value = null;
}

const selectedOrderBumpIds = ref([]);
const selectedOrderBumpsList = computed(() => {
    const ids = new Set(selectedOrderBumpIds.value);
    return (props.order_bumps || []).filter((b) => ids.has(b.id));
});
const orderBumpsTotalBrl = computed(() =>
    selectedOrderBumpsList.value.reduce((sum, b) => sum + (Number(b.amount_brl) || 0), 0)
);

const shippingAmountBrl = ref(0);
function onShippingAmountUpdate(amount) {
    shippingAmountBrl.value = Number(amount) || 0;
}
/** Taxa de serviço do processador no cartão (Cakto), paga pelo comprador: {fixed, percent} ou null. */
const serviceFee = ref(null);
function onServiceFeeUpdate(fee) {
    serviceFee.value = fee && typeof fee === 'object' ? fee : null;
}
const requiresShipping = computed(() => Boolean(props.product?.requires_shipping));
watch(
    requiresShipping,
    (needs) => {
        if (needs && displayCurrency.value !== 'BRL') {
            setCurrency('BRL');
        }
    },
    { immediate: true }
);
const checkoutTotalBrl = computed(() => {
    const base = appliedCoupon.value?.final_price ?? props.product?.price_brl ?? props.product?.price ?? 0;
    return Number(base) + orderBumpsTotalBrl.value + (requiresShipping.value ? shippingAmountBrl.value : 0);
});

const conversionPixels = computed(() => props.conversion_pixels || {});

const checkoutTotalInCurrency = computed(() => priceInCurrency(checkoutTotalBrl.value));

let checkoutMetaTrackingDone = false;

async function startCheckoutMetaTracking() {
    if (checkoutMetaTrackingDone || props.checkout_builder_preview) return;
    if (!props.checkout_session_token) return;

    // Tracking interno (paralelo; nunca bloqueia Meta/UTMify).
    try {
        trackMetricsEvent({
            event_name: 'checkout_view',
            event_id: `chk-view:${props.checkout_session_token}`,
            product_id: props.product?.id,
            tenant_id: props.product?.tenant_id,
            offer_id: props.offer?.id,
            plan_id: props.subscription_plan?.id,
            affiliate_ref: props.affiliate_ref || undefined,
            properties: { checkout_session_token: props.checkout_session_token },
        });
    } catch (_) {}

    const result = await runCheckoutMetaTracking({
        pixels: conversionPixels.value,
        checkoutSessionToken: props.checkout_session_token,
        value: checkoutTotalInCurrency.value,
        currency: displayCurrency.value,
        contentKey: props.product?.checkout_slug || '',
        contentName: props.product?.name || '',
    });

    if (result?.ok) {
        checkoutMetaTrackingDone = true;
    }
}

function onConversionPixelsMetaReady() {
    startCheckoutMetaTracking();
}

function onConversionPixelsReady() {
    if (getMetaEntries(conversionPixels.value).length === 0) {
        startCheckoutMetaTracking();
    }
}
</script>

<template>
    <ConversionPixels
        ref="conversionPixelsRef"
        :pixels="conversionPixels"
        @ready="onConversionPixelsReady"
        @meta-ready="onConversionPixelsMetaReady"
    />
    <Head>
        <title>{{ pageTitle }}</title>
        <meta v-if="pageDescription" name="description" :content="pageDescription" />
        <meta property="og:title" :content="pageTitle" />
        <meta v-if="pageDescription" property="og:description" :content="pageDescription" />
        <meta v-if="ogImage" property="og:image" :content="ogImage" />
        <link rel="icon" :href="faviconHref" />
    </Head>
    <div
        id="getfy-checkout-root"
        :key="previewRemountKey"
        data-checkout="page"
        class="min-h-screen transition-colors duration-300"
        :style="{ ...pageFont, ...(customTheme?.vars ?? {}), backgroundColor, overflowX: landingHasScreenBlock ? 'clip' : undefined }"
    >
        <CheckoutTimer :config="timerConfig" :theme="customTheme" :storage-key="storageKey" :t="t" />

        <div
            class="mx-auto max-w-6xl px-4 pb-6 sm:px-6 sm:pb-8 lg:pb-10"
            :class="landingStartsAtEdge && !banners.length ? 'pt-0' : (banners.length ? 'pt-2' : 'pt-3')"
            data-checkout="layout-inner"
        >
            <!-- Flash -->
            <div
                v-if="flash?.error"
                class="mb-6 flex items-center gap-3 rounded-2xl border border-red-200/80 bg-red-50/95 px-4 py-3.5 text-sm font-medium text-red-800 shadow-sm backdrop-blur sm:px-5"
                data-checkout="flash-error"
                role="alert"
            >
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-600">
                    <AlertCircle class="h-4 w-4" />
                </span>
                {{ flash.error }}
            </div>
            <div
                v-if="flash?.success"
                class="mb-6 flex items-center gap-3 rounded-2xl border border-emerald-200/80 bg-emerald-50/95 px-4 py-3.5 text-sm font-medium text-emerald-800 shadow-sm backdrop-blur sm:px-5"
                data-checkout="flash-success"
                role="status"
            >
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600">
                    <CheckCircle2 class="h-4 w-4" />
                </span>
                {{ flash.success }}
            </div>
            <div
                v-if="flash?.info"
                class="mb-6 flex items-center gap-3 rounded-2xl border border-sky-200/80 bg-sky-50/95 px-4 py-3.5 text-sm font-medium text-sky-800 shadow-sm backdrop-blur sm:px-5"
                data-checkout="flash-info"
                role="status"
            >
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-sky-100 text-sky-600">
                    <CheckCircle2 class="h-4 w-4" />
                </span>
                {{ flash.info }}
            </div>

            <CheckoutBanners v-if="banners.length" :urls="banners" />
            <CheckoutVturb
                v-if="!isLandingTemplate && hasVturb && videoPosition !== 'bottom'"
                :embed-code="vturbEmbed"
            />
            <CheckoutIframeVideo
                v-if="!isLandingTemplate && hasIframeVideo && videoPosition !== 'bottom'"
                :url="iframeVideoUrl"
            />
            <CheckoutYoutube
                v-if="!isLandingTemplate && !hasVturb && !hasIframeVideo && videoPosition !== 'bottom'"
                :url="effectiveConfig?.youtube_url"
            />

            <!-- Template Landing Page: seção de vendas antes do checkout -->
            <!-- Landing: elementos na ordem configurada no Builder (com mostrar/ocultar por elemento) -->
            <LandingBlocks
                v-if="landingBlocksMode && landingBlocksSplit.before.length"
                :blocks="landingBlocksSplit.before"
                :vturb-embed="vturbEmbed"
                :product-name="product?.name || ''"
                class="mb-10"
                data-checkout="landing-blocks-before"
            />
            <section
                v-if="isLandingTemplate && !landingBlocksMode && landingVisibleSections.length"
                class="mb-12 space-y-8"
                data-checkout="landing-hero"
            >
                <template v-for="secId in landingVisibleSections" :key="secId">
                    <div v-if="secId === 'headline'" class="mx-auto max-w-3xl text-center">
                        <h1 class="text-3xl font-extrabold leading-tight tracking-tight text-gray-900 sm:text-4xl lg:text-[44px]">
                            {{ landingHeadline }}
                        </h1>
                    </div>

                    <p
                        v-else-if="secId === 'subheadline'"
                        class="mx-auto -mt-3 max-w-2xl text-center text-lg leading-relaxed text-gray-600"
                    >
                        {{ landingSubheadline }}
                    </p>

                    <div v-else-if="secId === 'cta'" class="mx-auto max-w-3xl text-center">
                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-2xl px-8 py-4 text-lg font-bold text-white shadow-xl transition hover:opacity-90 focus:outline-none focus:ring-4 focus:ring-black/10"
                            :style="{ backgroundColor: primaryColor }"
                            data-checkout="landing-cta"
                            @click="scrollToCheckout"
                        >
                            {{ landingCtaText }}
                        </button>
                        <p class="mt-3 text-xs text-gray-500">Pagamento 100% seguro · Acesso imediato após a confirmação</p>
                    </div>

                    <template v-else-if="secId === 'video'">
                        <CheckoutVturb
                            v-if="hasVturb"
                            :embed-code="vturbEmbed"
                            class="mx-auto max-w-4xl"
                        />
                        <CheckoutIframeVideo
                            v-else-if="hasIframeVideo"
                            :url="iframeVideoUrl"
                            class="mx-auto max-w-4xl"
                        />
                        <CheckoutYoutube
                            v-else
                            :url="effectiveConfig?.youtube_url"
                            class="mx-auto max-w-4xl"
                        />
                    </template>

                    <img
                        v-else-if="secId === 'hero_image'"
                        :src="landingHeroImage"
                        :alt="landingHeadline"
                        class="mx-auto w-full max-w-4xl rounded-3xl object-cover shadow-2xl"
                        data-checkout="landing-hero-image"
                        @error="(e) => e?.target && (e.target.style.display = 'none')"
                    />

                    <div v-else-if="secId === 'images'" class="mx-auto max-w-4xl space-y-6" data-checkout="landing-images">
                        <img
                            v-for="(img, i) in landingImages"
                            :key="i"
                            :src="img"
                            alt=""
                            class="w-full rounded-3xl object-cover shadow-xl"
                            @error="(e) => e?.target && (e.target.style.display = 'none')"
                        />
                    </div>

                    <div
                        v-else-if="secId === 'custom_html'"
                        class="checkout-landing-html mx-auto max-w-3xl rounded-3xl border border-white/20 bg-white/95 p-6 shadow-xl shadow-black/5 backdrop-blur sm:p-8"
                        data-checkout="landing-custom-html"
                        v-html="landingCustomHtml"
                    />

                    <div
                        v-else-if="secId === 'benefits'"
                        class="mx-auto max-w-3xl rounded-3xl border border-white/20 bg-white/95 p-6 shadow-xl shadow-black/5 backdrop-blur sm:p-8"
                        data-checkout="landing-benefits"
                    >
                        <h2 class="text-xl font-bold tracking-tight text-gray-900">{{ landingBenefitsTitle }}</h2>
                        <ul class="mt-5 grid gap-3 sm:grid-cols-2">
                            <li
                                v-for="(benefit, i) in landingBenefits"
                                :key="i"
                                class="flex items-start gap-2.5"
                            >
                                <CheckCircle2 class="mt-0.5 h-5 w-5 shrink-0" :style="{ color: primaryColor }" aria-hidden="true" />
                                <span class="text-sm leading-relaxed text-gray-700">{{ benefit }}</span>
                            </li>
                        </ul>
                    </div>

                    <div v-else-if="secId === 'reviews'" class="mx-auto max-w-3xl" data-checkout="landing-reviews">
                        <CheckoutReviews :reviews="effectiveConfig?.reviews || []" :primary-color="primaryColor" />
                    </div>

                    <div v-else-if="secId === 'cta_final'" class="text-center">
                        <button
                            type="button"
                            class="inline-flex items-center justify-center rounded-2xl px-8 py-4 text-lg font-bold text-white shadow-xl transition hover:opacity-90 focus:outline-none focus:ring-4 focus:ring-black/10"
                            :style="{ backgroundColor: primaryColor }"
                            @click="scrollToCheckout"
                        >
                            {{ landingCtaText }}
                        </button>
                    </div>
                </template>
            </section>

            <div
                id="checkout-purchase-area"
                :class="isSingleColumn
                    ? 'mx-auto flex w-full max-w-2xl scroll-mt-8 flex-col gap-8'
                    : 'flex flex-col gap-8 lg:flex-row lg:gap-10'"
                data-checkout="layout-columns"
            >
                <!-- Coluna principal -->
                <div :class="isSingleColumn ? 'w-full' : 'w-full lg:w-2/3'" data-checkout="column-primary">
                    <div
                        class="overflow-visible rounded-3xl border border-white/20 bg-white/95 p-6 shadow-xl shadow-black/5 backdrop-blur sm:p-8"
                        data-checkout="card-main"
                    >
                        <CheckoutSummary
                            :product="product"
                            :subscription-plan="subscription_plan"
                            :config="effectiveConfig"
                            :primary-color="primaryColor"
                            :applied-coupon="appliedCoupon"
                            :t="t"
                            :display-currency="displayCurrency"
                            :price-in-currency="priceInCurrency"
                            :format-price="formatPrice"
                            :locale="locale"
                            :supported-locales="supportedLocales"
                            :currency-list="currencyList"
                            :locale-labels="localeLabels"
                            @set-locale="setLocale"
                            @set-currency="setCurrency"
                        />
                        <hr class="my-8 border-0 border-t border-gray-100" data-checkout="divider-summary-form" />
                        <CheckoutForm
                            :product-id="product.id"
                            :product-offer-id="product.product_offer_id ?? null"
                            :subscription-plan-id="product.subscription_plan_id ?? null"
                            :affiliate-ref="affiliate_ref || ''"
                            :checkout-session-token="checkout_session_token || ''"
                            :content-key="product?.checkout_slug || ''"
                            :content-name="product?.name || ''"
                            :tenant-id="product?.tenant_id"
                            :turnstile="turnstile || {}"
                            :checkout-builder-preview="isBuilderPreview"
                            :order-bumps="order_bumps || []"
                            v-model:order-bump-ids="selectedOrderBumpIds"
                            :primary-color="primaryColor"
                            :order-bump-color="customTheme?.orderBump"
                            :button-color="customTheme?.button"
                            :config="effectiveConfig"
                            :available-payment-methods="available_payment_methods"
                            :prefill-coupon="exitPopupAcceptedCoupon"
                            :t="t"
                            :display-currency="displayCurrency"
                            :format-price="formatPrice"
                            :price-in-currency="priceInCurrency"
                            :suggested-country-code="props.suggested_country_code"
                            :card-payee-code="card_payee_code || ''"
                            :card-efi-sandbox="card_efi_sandbox"
                            :card-stripe-publishable-key="card_stripe_publishable_key || ''"
                            :card-stripe-sandbox="card_stripe_sandbox"
                            :card-stripe-link-enabled="card_stripe_link_enabled"
                            :card-installments-enabled="card_installments_enabled"
                            :card-max-installments="card_max_installments || 1"
                            :card-mercadopago-public-key="card_mercadopago_public_key || ''"
                            :card-mercadopago-sandbox="card_mercadopago_sandbox"
                            :card-gateway-keys="card_gateway_keys || {}"
                            :paypal-client-id="paypal_client_id || ''"
                            :paypal-sandbox="paypal_sandbox"
                            :linaopenx-pix-auto="linaopenx_pix_auto || { participants: [] }"
                            :checkout-locale="locale"
                            :checkout-total-brl="checkoutTotalBrl"
                            :conversion-pixels="conversion_pixels"
                            :requires-shipping="requiresShipping"
                            :product-subtotal-brl="
                                appliedCoupon?.final_price ?? product?.price_brl ?? product?.price ?? 0
                            "
                            :platform-checkout-notice="platformNoticeForLocale"
                            @update:shipping-amount="onShippingAmountUpdate"
                            @update:service-fee="onServiceFeeUpdate"
                            @coupon-applied="onCouponApplied"
                            @coupon-cleared="onCouponCleared"
                        >
                            <template #before-submit>
                                <CheckoutPurchaseSummary
                                    compact
                                    :product="product"
                                    :subscription-plan="subscription_plan"
                                    :applied-coupon="appliedCoupon"
                                    :selected-order-bumps="selectedOrderBumpsList"
                                    :order-bumps-total-brl="orderBumpsTotalBrl"
                                    :requires-shipping="requiresShipping"
                                    :shipping-amount-brl="shippingAmountBrl"
                                    :service-fee="serviceFee"
                                    :t="t"
                                    :display-currency="displayCurrency"
                                    :price-in-currency="priceInCurrency"
                                    :format-price="formatPrice"
                                    :primary-color="primaryColor"
                                />
                            </template>
                        </CheckoutForm>
                    </div>
                    <div
                        class="mt-4 overflow-hidden rounded-3xl border border-white/20 bg-white/95 p-6 shadow-xl shadow-black/5 backdrop-blur lg:hidden"
                        data-checkout="card-legal-footer"
                    >
                        <CheckoutLegalFooter
                            :logo-url="platformLogoUrl"
                            :app-name="appName"
                            :notice="platformNoticeForLocale"
                            :t="t"
                            :secure-purchase-text="t('checkout.secure_purchase')"
                        />
                    </div>
                </div>

                <!-- Coluna lateral: resumo + banners (nos templates de coluna única vira um bloco abaixo do formulário) -->
                <div :class="isSingleColumn ? 'w-full [&>div]:lg:!static [&>div]:lg:!w-full' : 'contents'">
                    <CheckoutSidebar
                        :product="product"
                        :subscription-plan="subscription_plan"
                        :config="sidebarConfig"
                        :applied-coupon="appliedCoupon"
                        :selected-order-bumps="selectedOrderBumpsList"
                        :order-bumps-total-brl="orderBumpsTotalBrl"
                        :requires-shipping="requiresShipping"
                        :shipping-amount-brl="shippingAmountBrl"
                        :service-fee="serviceFee"
                        :t="t"
                        :display-currency="displayCurrency"
                        :price-in-currency="priceInCurrency"
                        :format-price="formatPrice"
                    />
                </div>
            </div>

            <LandingBlocks
                v-if="landingBlocksMode && landingBlocksSplit.after.length"
                :blocks="landingBlocksSplit.after"
                :vturb-embed="vturbEmbed"
                :product-name="product?.name || ''"
                class="mt-10"
                data-checkout="landing-blocks-after"
            />

            <!-- Banners laterais: no mobile aparecem no final da página -->
            <div
                v-if="sideBannersFiltered.length"
                class="mt-8 lg:hidden"
                data-checkout="banners-side-mobile"
            >
                <CheckoutBanners
                    :urls="sideBannersFiltered"
                    placement="side"
                    class-img="w-full h-auto object-cover rounded-2xl shadow-lg"
                />
            </div>

            <!-- Vídeo YouTube em baixo da página (quando a posição for "bottom") -->
            <CheckoutVturb
                v-if="!isLandingTemplate && hasVturb && videoPosition === 'bottom'"
                :embed-code="vturbEmbed"
                class="mt-8"
            />
            <CheckoutIframeVideo
                v-if="!isLandingTemplate && hasIframeVideo && videoPosition === 'bottom'"
                :url="iframeVideoUrl"
                class="mt-8"
            />
            <CheckoutYoutube
                v-if="!isLandingTemplate && !hasVturb && !hasIframeVideo && videoPosition === 'bottom'"
                :url="effectiveConfig?.youtube_url"
                class="mt-8"
            />
        </div>

        <SalesNotification
            :config="salesNotificationConfig"
            :product-name="product?.name"
            :product-image-url="productImageUrlForNotification"
        />

        <SupportButton :config="effectiveConfig?.support_button" :primary-color="primaryColor" />
        <ExitPopup
            :config="effectiveConfig"
            :primary-color="primaryColor"
            :font-style="pageFont"
            :exit-popup-coupon="exit_popup_coupon"
            :storage-key="storageKey"
            :t="t"
            @accept="onExitPopupAccept"
        />
    </div>
</template>

<style>
/* Tipografia do bloco de HTML personalizado da landing (conteúdo v-html sem classes) */
.checkout-landing-html {
    color: #374151;
    font-size: 0.9375rem;
    line-height: 1.7;
}
.checkout-landing-html h1,
.checkout-landing-html h2,
.checkout-landing-html h3,
.checkout-landing-html h4,
.checkout-landing-html h5 {
    color: #111827;
    font-weight: 700;
    letter-spacing: -0.01em;
    margin: 1.25em 0 0.5em;
    line-height: 1.25;
}
.checkout-landing-html h1 { font-size: 1.75rem; }
.checkout-landing-html h2 { font-size: 1.375rem; }
.checkout-landing-html h3 { font-size: 1.125rem; }
.checkout-landing-html > :first-child { margin-top: 0; }
.checkout-landing-html > :last-child { margin-bottom: 0; }
.checkout-landing-html p { margin: 0.75em 0; }
.checkout-landing-html ul,
.checkout-landing-html ol {
    margin: 0.75em 0;
    padding-left: 1.5em;
}
.checkout-landing-html ul { list-style: disc; }
.checkout-landing-html ol { list-style: decimal; }
.checkout-landing-html li { margin: 0.375em 0; }
.checkout-landing-html a {
    color: #151718; /* Paynext DS: link em tinta no vidro claro */
    text-decoration: underline;
}
.checkout-landing-html img {
    max-width: 100%;
    height: auto;
    border-radius: 1rem;
    margin: 1em 0;
}
.checkout-landing-html blockquote {
    border-left: 3px solid #e5e7eb;
    padding-left: 1em;
    margin: 1em 0;
    color: #6b7280;
    font-style: italic;
}
.checkout-landing-html hr {
    border: 0;
    border-top: 1px solid #e5e7eb;
    margin: 1.5em 0;
}
.checkout-landing-html table {
    width: 100%;
    border-collapse: collapse;
    margin: 1em 0;
    font-size: 0.875rem;
}
.checkout-landing-html th,
.checkout-landing-html td {
    border: 1px solid #e5e7eb;
    padding: 0.5em 0.75em;
    text-align: left;
}
.checkout-landing-html th {
    background: #f9fafb;
    font-weight: 600;
}
.checkout-landing-html pre {
    background: #f3f4f6;
    border-radius: 0.75rem;
    padding: 1em;
    overflow-x: auto;
    font-size: 0.8125rem;
}
</style>
