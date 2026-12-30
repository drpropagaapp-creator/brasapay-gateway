import { computed, onBeforeUnmount, toValue, watchEffect } from 'vue';
import { PN_PRIMARY } from '@/lib/paynextBrand';
import { applyMemberAreaTheme, memberAreaThemeVars } from '@/lib/memberAreaTheme';

/** Cores da área de membros: as do vendedor, quando ele liga essa opção, ou o visual padrão. */
export function useMemberAreaTheme(theme) {
    const customVars = computed(() => memberAreaThemeVars(toValue(theme)));
    let undo = () => {};

    if (typeof document !== 'undefined') {
        watchEffect(() => {
            undo();
            undo = applyMemberAreaTheme(toValue(theme));
        });
        onBeforeUnmount(() => undo());
    }

    const primaryColor = computed(() => customVars.value?.['--ma-primary'] ?? PN_PRIMARY);
    const backgroundColor = computed(() => customVars.value?.['--ma-bg'] ?? null);

    return { customVars, primaryColor, backgroundColor };
}
