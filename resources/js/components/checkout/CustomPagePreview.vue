<script setup>
import { computed } from 'vue';
import { buildUpsellSrcdoc, pageNonce, upsellPageData } from '@/lib/upsellCustomPage';

/** Prévia da página própria em HTML (upsell e downsell), montada como o comprador recebe. */
const props = defineProps({
    html: { type: String, required: true },
    offers: { type: Array, default: () => [] },
});

/** Tempo de exemplo: na compra vale o prazo real do link. */
const PREVIEW_SECONDS = 1800;
const srcdoc = computed(() => buildUpsellSrcdoc(props.html, pageNonce(), upsellPageData(props.offers, PREVIEW_SECONDS)));
</script>

<template>
    <div class="flex h-full min-h-[70vh] flex-col">
        <p class="px-4 py-3 text-sm font-medium text-zinc-600 dark:text-zinc-400">
            Prévia da sua página em HTML. É ela que o comprador vê; os botões de compra não funcionam aqui.
        </p>
        <iframe
            :srcdoc="srcdoc"
            title="Prévia da página"
            sandbox="allow-scripts"
            class="min-h-0 w-full flex-1 border-0 bg-white"
        />
    </div>
</template>
