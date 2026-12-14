<script setup>
import AuthPageShellBrasa from '@/components/auth/AuthPageShellBrasa.vue';

defineProps({
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    variant: {
        type: String,
        default: 'seller',
        validator: (v) => ['seller', 'platform', 'neutral'].includes(v),
    },
    wide: { type: Boolean, default: false },
    /** Etapas mostradas no painel lateral do cadastro: [{ title, text }]. */
    steps: { type: Array, default: () => [] },
    currentStep: { type: Number, default: 1 },
    /** Link do topo do cartão: { text, label, href }. */
    topLink: { type: Object, default: null },
});
</script>

<template>
    <AuthPageShellBrasa
        :title="title"
        :subtitle="subtitle"
        :variant="variant"
        :wide="wide"
        :steps="steps"
        :current-step="currentStep"
        :top-link="topLink"
    >
        <slot />
        <template v-if="$slots.footer" #footer>
            <slot name="footer" />
        </template>
    </AuthPageShellBrasa>
</template>
