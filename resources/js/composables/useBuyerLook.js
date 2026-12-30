import { computed, onMounted } from 'vue';
import { checkoutTheme, fontStyle } from '@/lib/checkoutTheme';
import { loadFonts } from '@/lib/landingFonts';

/** Cores e fonte do checkout nas telas depois da compra. Sem escolha do vendedor, nada muda. */
export function useBuyerLook(appearance) {
    const theme = computed(() => checkoutTheme(appearance()));
    const pageStyle = computed(() => ({
        ...fontStyle(appearance()?.font),
        ...(theme.value ? { ...theme.value.vars, backgroundColor: theme.value.background } : {}),
    }));
    const buttonStyle = computed(() => (theme.value ? { backgroundColor: theme.value.button, color: '#ffffff' } : {}));
    onMounted(() => loadFonts([appearance()?.font]));

    return { pageStyle, buttonStyle };
}
