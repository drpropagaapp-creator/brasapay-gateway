import { computed } from 'vue';
import { useAuthBranding } from '@/composables/useAuthBranding';

/** Classes dos formulários de autenticação no visual BrasaPay (campos em pílula, ação teal). Estilos em resources/css/brasa.css. */
const CLASSES = {
    inputClass: 'bp-input',
    labelClass: 'bp-label',
    linkClass: 'bp-link',
    mutedTextClass: 'bp-muted',
    alertErrorClass: 'bp-alert',
    submitButtonClass: 'bp-btn bp-btn--primary bp-btn--block',
    checkboxClass: 'bp-check',
    demoDividerClass: 'border-[#E3ECEC]',
};

export function useAuthFormStyles() {
    const { primary } = useAuthBranding();
    const fixed = (key) => computed(() => CLASSES[key]);
    const no = computed(() => false);

    return {
        authSkin: computed(() => 'default'),
        isSpotlight: no,
        isImmersive: no,
        primary,
        inputClass: fixed('inputClass'),
        labelClass: fixed('labelClass'),
        linkClass: fixed('linkClass'),
        mutedTextClass: fixed('mutedTextClass'),
        alertErrorClass: fixed('alertErrorClass'),
        submitButtonClass: fixed('submitButtonClass'),
        checkboxClass: fixed('checkboxClass'),
        demoDividerClass: fixed('demoDividerClass'),
    };
}
