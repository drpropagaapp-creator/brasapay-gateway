<script setup>
import { ref, computed, watch, watchEffect, onMounted, nextTick } from 'vue';
import { useForm, Link, usePage } from '@inertiajs/vue3';
import { User, Building2, ChevronLeft } from 'lucide-vue-next';
import AuthTurnstileField from '@/components/auth/AuthTurnstileField.vue';
import AuthPageShell from '@/components/auth/AuthPageShell.vue';
import LegalFooterLinks from '@/components/legal/LegalFooterLinks.vue';
import { useAuthBranding } from '@/composables/useAuthBranding';
import { isValidWhatsappPhoneInput, maskWhatsappPhone } from '@/utils/whatsappPhone';

const page = usePage();
const { primary, appName } = useAuthBranding();

const props = defineProps({
    revenue_ranges: { type: Array, default: () => [] },
    coproducer_invite: { type: String, default: '' },
    referral_ref: { type: String, default: '' },
    upgrade_from_customer: { type: Boolean, default: false },
    registration_turnstile: { type: Object, default: () => ({ enabled: false, site_key: '' }) },
});

const step = ref(1);
const totalSteps = 5;
const emailCheckMsg = ref('');
const cepLoading = ref(false);
/** Aviso informativo após consulta ViaCEP (não bloqueia; endereço pode ser manual). */
const cepLookupHint = ref('');
let cepFetchTimer = null;
let cepAbortController = null;
/** Erro de validação apenas do passo atual (avanço Continuar / Enter). */
const wizardStepError = ref('');

const errorStepByField = {
    name: 1,
    email: 1,
    phone: 1,
    birth_date: 1,
    document: 2,
    company_name: 2,
    legal_representative_cpf: 2,
    address_zip: 3,
    address_street: 3,
    address_number: 3,
    address_complement: 3,
    address_neighborhood: 3,
    address_city: 3,
    address_state: 3,
    monthly_revenue_range: 4,
    password: 5,
    password_confirmation: 5,
    accept_terms_privacy: 5,
    turnstile_token: 5,
};

function firstServerErrorMessage(errors) {
    const value = Object.values(errors || {}).find((msg) => String(msg || '').trim() !== '');
    return value ? String(value) : '';
}

function revealServerErrors(errors) {
    const keys = Object.keys(errors || {});
    const stepForError = keys.map((key) => errorStepByField[key]).find((n) => n);
    if (stepForError) {
        step.value = stepForError;
    }
    const message = firstServerErrorMessage(errors);
    if (message) {
        nextTick(() => {
            wizardStepError.value = message;
        });
    }
}

const cnpjLookupLoading = ref(false);
const cnpjSituacaoWarning = ref('');
const cnpjOfficialRazaoHint = ref('');
let cnpjLookupTimer = null;
let cnpjLookupSeq = 0;

function digitsOnly(s) {
    return String(s || '').replace(/\D/g, '');
}

/** Mesma lógica que `App\Support\BrazilianDocuments` (dígitos verificadores). */
function isValidCpfJs(d) {
    const cpf = digitsOnly(d);
    if (cpf.length !== 11 || /^(\d)\1{10}$/.test(cpf)) {
        return false;
    }
    for (let t = 9; t < 11; t++) {
        let sum = 0;
        for (let i = 0; i < t; i++) {
            sum += parseInt(cpf[i], 10) * (t + 1 - i);
        }
        let r = (sum * 10) % 11;
        if (r === 10) {
            r = 0;
        }
        if (r !== parseInt(cpf[t], 10)) {
            return false;
        }
    }
    return true;
}

function isValidCnpjJs(d) {
    const cnpj = digitsOnly(d);
    if (cnpj.length !== 14 || /^(\d)\1{13}$/.test(cnpj)) {
        return false;
    }
    const w1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    let sum = 0;
    for (let i = 0; i < 12; i++) {
        sum += parseInt(cnpj[i], 10) * w1[i];
    }
    let r = sum % 11;
    const dv1 = r < 2 ? 0 : 11 - r;
    if (dv1 !== parseInt(cnpj[12], 10)) {
        return false;
    }
    const w2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    sum = 0;
    for (let i = 0; i < 13; i++) {
        sum += parseInt(cnpj[i], 10) * w2[i];
    }
    r = sum % 11;
    const dv2 = r < 2 ? 0 : 11 - r;
    return dv2 === parseInt(cnpj[13], 10);
}

/**
 * Data de nascimento digitada (DD/MM/AAAA), sem o calendário nativo, que no celular é
 * difícil de usar para datas antigas. Guarda em form.birth_date como AAAA-MM-DD só quando é uma data real.
 */
const birthDateText = ref('');

function maskBirthDate(value) {
    const d = digitsOnly(value).slice(0, 8);
    if (d.length <= 2) {
        return d;
    }
    if (d.length <= 4) {
        return `${d.slice(0, 2)}/${d.slice(2)}`;
    }
    return `${d.slice(0, 2)}/${d.slice(2, 4)}/${d.slice(4)}`;
}

function birthTextToIso(text) {
    const d = digitsOnly(text);
    if (d.length !== 8) {
        return '';
    }
    const day = Number(d.slice(0, 2));
    const month = Number(d.slice(2, 4));
    const year = Number(d.slice(4, 8));
    const now = new Date().getFullYear();
    if (year < 1900 || year > now || month < 1 || month > 12 || day < 1) {
        return '';
    }
    const check = new Date(year, month - 1, day);
    if (check.getMonth() !== month - 1 || check.getDate() !== day) {
        return '';
    }
    return `${d.slice(4, 8)}-${d.slice(2, 4)}-${d.slice(0, 2)}`;
}

function onBirthDateInput(event) {
    const masked = maskBirthDate(event.target.value);
    birthDateText.value = masked;
    event.target.value = masked;
    form.birth_date = birthTextToIso(masked);
}

function isAdultBirthDate(dateStr) {
    if (!dateStr) {
        return false;
    }
    const d = new Date(`${dateStr}T12:00:00`);
    if (Number.isNaN(d.getTime())) {
        return false;
    }
    const limit = new Date();
    limit.setFullYear(limit.getFullYear() - 18);
    return d <= limit;
}

function isValidEmailFormat(email) {
    const e = String(email || '').trim();
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e);
}

/**
 * Valida só o passo atual. Retorna true se pode avançar ou enviar.
 * Passo 1 consulta o e-mail no servidor (evita avançar sem blur no campo).
 */
async function validateCurrentStep() {
    wizardStepError.value = '';
    const s = step.value;

    if (s === 1) {
        if (!String(form.name || '').trim()) {
            wizardStepError.value = 'Informe seu nome completo.';
            return false;
        }
        if (!isValidEmailFormat(form.email)) {
            wizardStepError.value = 'Informe um e-mail válido.';
            return false;
        }
        if (!isValidWhatsappPhoneInput(form.phone)) {
            wizardStepError.value = 'Informe um WhatsApp válido com DDI (ex.: +351...) ou DDD brasileiro.';
            return false;
        }
        if (!form.birth_date) {
            wizardStepError.value = digitsOnly(birthDateText.value).length === 8
                ? 'Data de nascimento inválida. Use o formato DD/MM/AAAA.'
                : 'Informe a data de nascimento (DD/MM/AAAA).';
            return false;
        }
        if (!isAdultBirthDate(form.birth_date)) {
            wizardStepError.value = 'É necessário ter pelo menos 18 anos.';
            return false;
        }
        const email = String(form.email || '').trim();
        try {
            const res = await window.axios.post('/cadastro/validar-email', { email });
            if (!res.data?.available) {
                const msg = res.data?.message || 'Este e-mail não está disponível.';
                emailCheckMsg.value = msg;
                wizardStepError.value = msg;
                return false;
            }
            emailCheckMsg.value = '';
        } catch {
            /* não bloqueia se a checagem falhar (rede); o backend valida no POST final */
        }
        return true;
    }

    if (s === 2) {
        const doc = digitsOnly(form.document);
        if (form.person_type === 'pf') {
            if (!isValidCpfJs(doc)) {
                wizardStepError.value = 'CPF inválido. Confira os números.';
                return false;
            }
        } else {
            if (!isValidCnpjJs(doc)) {
                wizardStepError.value = 'CNPJ inválido. Confira os números.';
                return false;
            }
            if (!String(form.company_name || '').trim()) {
                wizardStepError.value = 'Informe a razão social.';
                return false;
            }
            const rep = digitsOnly(form.legal_representative_cpf);
            if (!isValidCpfJs(rep)) {
                wizardStepError.value = 'CPF do representante legal inválido.';
                return false;
            }
        }
        try {
            const payload = {
                person_type: form.person_type,
                document: doc,
                legal_representative_cpf: form.person_type === 'pj' ? digitsOnly(form.legal_representative_cpf) : null,
            };
            const res = await window.axios.post('/cadastro/validar-documento', payload);
            if (!res.data?.available) {
                wizardStepError.value = res.data?.message || 'Documento não disponível para cadastro.';
                return false;
            }
        } catch (e) {
            const msg = e.response?.data?.message;
            if (msg) {
                wizardStepError.value = msg;
                return false;
            }
            /* rede: não bloqueia; o servidor valida de novo no POST */
        }
        return true;
    }

    if (s === 3) {
        const cep = digitsOnly(form.address_zip);
        if (cep.length !== 8) {
            wizardStepError.value = 'Informe o CEP com 8 dígitos.';
            return false;
        }
        if (!String(form.address_street || '').trim()) {
            wizardStepError.value = 'Informe o logradouro.';
            return false;
        }
        if (!String(form.address_number || '').trim()) {
            wizardStepError.value = 'Informe o número.';
            return false;
        }
        if (!String(form.address_neighborhood || '').trim()) {
            wizardStepError.value = 'Informe o bairro.';
            return false;
        }
        if (!String(form.address_city || '').trim()) {
            wizardStepError.value = 'Informe a cidade.';
            return false;
        }
        const uf = String(form.address_state || '').trim().toUpperCase();
        if (uf.length !== 2) {
            wizardStepError.value = 'Informe a UF com 2 letras.';
            return false;
        }
        return true;
    }

    if (s === 4) {
        if (!form.monthly_revenue_range) {
            wizardStepError.value = 'Selecione uma faixa de faturamento mensal.';
            return false;
        }
        return true;
    }

    if (s === 5) {
        const pwd = String(form.password || '');
        const conf = String(form.password_confirmation || '');
        if (pwd.length < 8) {
            wizardStepError.value = 'A senha deve ter no mínimo 8 caracteres.';
            return false;
        }
        if (pwd !== conf) {
            wizardStepError.value = 'A confirmação da senha não confere.';
            return false;
        }
        if (!form.accept_terms_privacy) {
            wizardStepError.value = 'Você precisa aceitar os Termos de Uso e a Política de Privacidade.';
            return false;
        }
        if (turnstileRequired.value && !String(turnstileToken.value || '').trim()) {
            wizardStepError.value = 'Aguarde a verificação de segurança ou recarregue a página.';
            return false;
        }
        return true;
    }

    return true;
}

const turnstileToken = ref('');
const turnstileMountKey = ref(0);
const turnstileRequired = computed(
    () => Boolean(props.registration_turnstile?.enabled && props.registration_turnstile?.site_key)
);

watch(step, (next, prev) => {
    wizardStepError.value = '';
    if (prev === totalSteps && next !== totalSteps) {
        turnstileToken.value = '';
    }
});

const form = useForm({
    person_type: 'pf',
    name: '',
    email: '',
    phone: '',
    coproducer_invite: props.coproducer_invite || '',
    ref: props.referral_ref || '',
    birth_date: '',
    document: '',
    company_name: '',
    legal_representative_cpf: '',
    cnpj_suggested_razao_social: '',
    address_zip: '',
    address_street: '',
    address_number: '',
    address_complement: '',
    address_neighborhood: '',
    address_city: '',
    address_state: '',
    monthly_revenue_range: '',
    password: '',
    password_confirmation: '',
    accept_terms_privacy: false,
    turnstile_token: '',
    website: '',
});

if (/^\d{4}-\d{2}-\d{2}$/.test(String(form.birth_date || ''))) {
    const [y, m, d] = String(form.birth_date).split('-');
    birthDateText.value = `${d}/${m}/${y}`;
}

const flashError = computed(() => String(page.props.flash?.error || '').trim());

const firstFormError = computed(() => firstServerErrorMessage(form.errors));

/** Aviso sempre visível na etapa atual: validação local, erro de campo ou flash (ex.: rate limit). */
const registrationAlert = computed(
    () => wizardStepError.value || firstFormError.value || flashError.value
);

onMounted(() => {
    if (!props.upgrade_from_customer) return;
    const u = page.props.auth?.user;
    if (!u) return;
    if (!String(form.name || '').trim()) {
        form.name = u.name || '';
    }
    if (!String(form.email || '').trim()) {
        form.email = u.email || '';
    }
});

const stepTitle = computed(() => {
    const titles = {
        1: 'Dados básicos',
        2: form.person_type === 'pf' ? 'CPF' : 'CNPJ e empresa',
        3: 'Endereço',
        4: 'Faturamento mensal',
        5: 'Senha',
    };
    return titles[step.value] ?? '';
});

const progressPct = computed(() => (step.value / totalSteps) * 100);

watch(
    () => form.email,
    () => {
        emailCheckMsg.value = '';
    }
);

async function checkEmailBlur() {
    const email = (form.email || '').trim();
    if (!email || !email.includes('@')) return;
    try {
        const res = await window.axios.post('/cadastro/validar-email', { email });
        emailCheckMsg.value = res.data?.available
            ? ''
            : (res.data?.message || 'Este e-mail não está disponível.');
    } catch {
        emailCheckMsg.value = '';
    }
}

function resetCnpjLookupUi() {
    cnpjLookupLoading.value = false;
    cnpjSituacaoWarning.value = '';
    cnpjOfficialRazaoHint.value = '';
    form.cnpj_suggested_razao_social = '';
}

async function lookupCnpjFromWizard(cnpj) {
    const seq = ++cnpjLookupSeq;
    cnpjLookupLoading.value = true;
    cnpjSituacaoWarning.value = '';
    cnpjOfficialRazaoHint.value = '';
    try {
        const res = await window.axios.post('/cadastro/consultar-cnpj', { document: cnpj });
        if (seq !== cnpjLookupSeq) {
            return;
        }
        if (!res.data?.ok) {
            form.cnpj_suggested_razao_social = '';
            return;
        }
        const razao = String(res.data.razao_social || '').trim();
        form.cnpj_suggested_razao_social = razao;
        if (razao && !String(form.company_name || '').trim()) {
            form.company_name = razao;
        } else if (razao && String(form.company_name || '').trim() && String(form.company_name).trim() !== razao) {
            cnpjOfficialRazaoHint.value = `Na Receita: ${razao}`;
        }
        if (res.data.situacao_irregular && res.data.situacao_message) {
            cnpjSituacaoWarning.value = res.data.situacao_message;
        }
    } catch (e) {
        if (seq !== cnpjLookupSeq) {
            return;
        }
        if (e.response?.status === 422) {
            return;
        }
        form.cnpj_suggested_razao_social = '';
    } finally {
        if (seq === cnpjLookupSeq) {
            cnpjLookupLoading.value = false;
        }
    }
}

watch(
    () => [form.person_type, digitsOnly(form.document)],
    ([type, doc]) => {
        if (cnpjLookupTimer) {
            clearTimeout(cnpjLookupTimer);
            cnpjLookupTimer = null;
        }
        if (type !== 'pj') {
            resetCnpjLookupUi();
            return;
        }
        if (!isValidCnpjJs(doc)) {
            resetCnpjLookupUi();
            return;
        }
        cnpjLookupTimer = setTimeout(() => {
            lookupCnpjFromWizard(doc);
        }, 400);
    }
);

async function fetchCep() {
    const raw = digitsOnly(form.address_zip);
    if (raw.length !== 8) {
        cepLookupHint.value = '';
        return;
    }
    cepAbortController?.abort();
    const controller = new AbortController();
    cepAbortController = controller;
    cepLoading.value = true;
    cepLookupHint.value = '';
    try {
        // Pelo nosso servidor: a CSP do painel (e do app das lojas) não deixa chamar o ViaCEP direto.
        const res = await window.axios.post(
            '/cadastro/consultar-cep',
            { cep: raw },
            { signal: controller.signal, timeout: 15000 }
        );
        if (controller !== cepAbortController) {
            return;
        }
        const d = res.data?.ok ? res.data.address : null;
        if (!d) {
            cepLookupHint.value =
                'CEP não encontrado na base dos Correios. Confira os dígitos ou preencha o endereço manualmente.';
            return;
        }
        form.address_street = d.street != null ? String(d.street) : '';
        form.address_neighborhood = d.neighborhood != null ? String(d.neighborhood) : '';
        form.address_city = d.city != null ? String(d.city) : '';
        form.address_state = d.uf ? String(d.uf).toUpperCase().slice(0, 2) : '';
        const hasStreet = !!(d.street && String(d.street).trim());
        const hasNbhd = !!(d.neighborhood && String(d.neighborhood).trim());
        const hasCity = !!(d.city && String(d.city).trim());
        if (!hasStreet || !hasNbhd || !hasCity) {
            cepLookupHint.value =
                'Alguns dados não vieram na consulta. Complete logradouro, bairro e cidade manualmente, se necessário.';
        } else {
            cepLookupHint.value = 'Endereço preenchido automaticamente. Ajuste se precisar.';
        }
    } catch (e) {
        if (e.name === 'AbortError' || e.name === 'CanceledError' || controller !== cepAbortController) {
            return;
        }
        cepLookupHint.value =
            'Não foi possível consultar o CEP agora. Preencha o endereço manualmente ou tente de novo em instantes.';
    } finally {
        cepLoading.value = false;
    }
}

watch(
    () => digitsOnly(form.address_zip),
    (digits) => {
        if (digits.length !== 8) {
            cepLookupHint.value = '';
            clearTimeout(cepFetchTimer);
            return;
        }
        clearTimeout(cepFetchTimer);
        cepFetchTimer = setTimeout(() => {
            fetchCep();
        }, 400);
    }
);

function maskCpfCnpj(v) {
    const d = String(v).replace(/\D/g, '');
    if (form.person_type === 'pf') {
        return d
            .slice(0, 11)
            .replace(/(\d{3})(\d)/, '$1.$2')
            .replace(/(\d{3})(\d)/, '$1.$2')
            .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
    }
    return d
        .slice(0, 14)
        .replace(/^(\d{2})(\d)/, '$1.$2')
        .replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3')
        .replace(/\.(\d{3})(\d)/, '.$1/$2')
        .replace(/(\d{4})(\d)/, '$1-$2');
}

function maskCpf(v) {
    const d = String(v).replace(/\D/g, '').slice(0, 11);
    return d
        .replace(/(\d{3})(\d)/, '$1.$2')
        .replace(/(\d{3})(\d)/, '$1.$2')
        .replace(/(\d{3})(\d{1,2})$/, '$1-$2');
}

function maskCep(v) {
    const d = String(v).replace(/\D/g, '').slice(0, 8);
    return d.length > 5 ? `${d.slice(0, 5)}-${d.slice(5)}` : d;
}

function maskPhone(v) {
    return maskWhatsappPhone(v);
}

function prevStep() {
    if (step.value > 1) step.value -= 1;
}

const tagline = 'Abra grátis e comece a receber por Pix, cartão e boleto.';

/** Etapas mostradas no painel lateral (acendem conforme o cadastro avança). */
const panelSteps = computed(() => [
    { title: 'Seus dados', text: 'Nome, e-mail e WhatsApp' },
    { title: form.person_type === 'pf' ? 'Seu CPF' : 'Dados da empresa', text: form.person_type === 'pf' ? 'Documento do titular' : 'CNPJ e representante' },
    { title: 'Endereço', text: 'Onde você ou a empresa fica' },
    { title: 'Faturamento', text: 'Quanto o negócio vende por mês' },
    { title: 'Senha e acesso', text: 'Proteja sua conta' },
]);

const showPassword = ref(false);
/** Só visual: indica a força da senha enquanto a pessoa digita (a regra continua no servidor). */
const passwordStrength = computed(() => {
    const p = String(form.password || '');
    if (!p) return 0;
    let n = 0;
    if (p.length >= 8) n++;
    if (/[A-Z]/.test(p) && /[a-z]/.test(p)) n++;
    if (/\d/.test(p)) n++;
    if (/[^A-Za-z0-9]/.test(p) || p.length >= 12) n++;
    return Math.max(1, n);
});
const passwordStrengthLabel = computed(
    () => ['Use 8 ou mais caracteres, com letras e números.', 'Senha fraca.', 'Senha razoável.', 'Senha boa.', 'Senha forte.'][passwordStrength.value]
);

watchEffect(() => {
    const p = primary.value;
    if (typeof document !== 'undefined') {
        document.documentElement.style.setProperty('--color-primary', p);
    }
});

/* Ao trocar de etapa, volta para o topo do formulário (no celular a etapa 3 é longa). */
watch(step, () => {
    nextTick(() => {
        const el = document.querySelector('.rw-progress');
        if (el && el.getBoundingClientRect().top < 0) {
            el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
});

const passwordsMatch = computed(
    () => String(form.password_confirmation || '').length > 0 && form.password === form.password_confirmation
);

function nextStep() {
    if (step.value < totalSteps) {
        step.value += 1;
    }
}

/** HTML5 `required` em etapas ocultas bloqueava o submit antes de chegar na etapa da senha. */
async function onWizardSubmit() {
    if (step.value === totalSteps) {
        if (!(await validateCurrentStep())) {
            return;
        }
        submitRegistration();
        return;
    }
    if (!(await validateCurrentStep())) {
        return;
    }
    nextStep();
}

/** Enter nos passos 1–4 avança (com validação); no passo 5 o Enter submete o formulário. */
async function onWizardKeydownEnter(e) {
    if (step.value >= totalSteps) {
        return;
    }
    if (e.target.tagName === 'TEXTAREA') {
        return;
    }
    const tag = (e.target.tagName || '').toLowerCase();
    if (tag === 'button' || e.target.closest?.('button')) {
        return;
    }
    e.preventDefault();
    if (!(await validateCurrentStep())) {
        return;
    }
    nextStep();
}

function submitRegistration() {
    wizardStepError.value = '';
    form.turnstile_token = turnstileToken.value;
    form
        .transform((data) => ({
            ...data,
            turnstile_token: turnstileToken.value || data.turnstile_token || '',
            coproducer_invite: data.coproducer_invite || null,
            ref: data.ref || null,
            document: String(data.document || '').replace(/\D/g, ''),
            legal_representative_cpf: data.person_type === 'pj' ? String(data.legal_representative_cpf || '').replace(/\D/g, '') : null,
            cnpj_suggested_razao_social: data.person_type === 'pj' ? (data.cnpj_suggested_razao_social || null) : null,
            address_zip: String(data.address_zip || '').replace(/\D/g, ''),
            address_state: String(data.address_state || '').toUpperCase().slice(0, 2),
        }))
        .post('/cadastro', {
            preserveScroll: true,
            onError: (errors) => {
                if (errors?.turnstile_token) {
                    turnstileToken.value = '';
                    turnstileMountKey.value += 1;
                }
                revealServerErrors(errors);
            },
            onFinish: () => {
                const msg = String(page.props.flash?.error || '').trim();
                if (msg && !wizardStepError.value && !firstServerErrorMessage(form.errors)) {
                    wizardStepError.value = msg;
                }
            },
        });
}
</script>

<template>
    <AuthPageShell
        title="Crie sua conta grátis."
        :subtitle="tagline"
        variant="seller"
        wide
        :steps="panelSteps"
        :current-step="step"
        :top-link="{ text: 'Já tem conta?', label: 'Entrar', href: '/login' }"
    >
        <div class="rw-progress" aria-hidden="true">
            <i v-for="n in totalSteps" :key="n" :class="{ 'is-done': n < step, 'is-on': n === step }"></i>
        </div>
        <p class="rw-stepline">
            Etapa {{ step }} de {{ totalSteps }} <span>· {{ stepTitle }}</span>
        </p>

        <form class="mt-6" novalidate @submit.prevent="onWizardSubmit" @keydown.enter="onWizardKeydownEnter">
            <div class="absolute -left-[9999px] h-0 w-0 overflow-hidden opacity-0" aria-hidden="true">
                <label for="registration-website">Website</label>
                <input
                    id="registration-website"
                    v-model="form.website"
                    type="text"
                    name="website"
                    tabindex="-1"
                    autocomplete="off"
                />
            </div>

            <!-- Etapa 1 -->
            <div v-show="step === 1" class="rw-step">
                <div class="rw-seg" role="radiogroup" aria-label="Tipo de conta" :class="{ 'is-pj': form.person_type === 'pj' }">
                    <i class="rw-seg-ind" aria-hidden="true"></i>
                    <button type="button" role="radio" :aria-checked="form.person_type === 'pf'" :class="{ 'is-on': form.person_type === 'pf' }" @click="form.person_type = 'pf'">
                        <User class="h-4 w-4" /> Pessoa física
                    </button>
                    <button type="button" role="radio" :aria-checked="form.person_type === 'pj'" :class="{ 'is-on': form.person_type === 'pj' }" @click="form.person_type = 'pj'">
                        <Building2 class="h-4 w-4" /> Pessoa jurídica
                    </button>
                </div>
                <div>
                    <label class="bp-label" for="rw-name">Nome completo</label>
                    <input id="rw-name" v-model="form.name" type="text" required autocomplete="name" class="bp-input" placeholder="Como no seu documento" />
                    <p v-if="form.errors.name" class="bp-error">{{ form.errors.name }}</p>
                </div>
                <div>
                    <label class="bp-label" for="rw-email">E-mail</label>
                    <input
                        id="rw-email"
                        v-model="form.email"
                        type="email"
                        required
                        autocomplete="email"
                        class="bp-input"
                        placeholder="voce@seunegocio.com.br"
                        @blur="checkEmailBlur"
                    />
                    <p class="bp-hint">Ao continuar, verificamos se o e-mail já está em uso.</p>
                    <p v-if="emailCheckMsg" class="bp-error" style="color: #93370d">{{ emailCheckMsg }}</p>
                    <p v-if="form.errors.email" class="bp-error">{{ form.errors.email }}</p>
                </div>
                <div class="rw-2col">
                    <div>
                        <label class="bp-label" for="rw-phone">WhatsApp</label>
                        <input
                            id="rw-phone"
                            :value="form.phone"
                            type="tel"
                            inputmode="tel"
                            required
                            autocomplete="tel"
                            placeholder="(11) 99999-9999"
                            class="bp-input"
                            @input="form.phone = maskPhone($event.target.value)"
                        />
                        <p v-if="form.errors.phone" class="bp-error">{{ form.errors.phone }}</p>
                    </div>
                    <div>
                        <label class="bp-label" for="rw-birth">Data de nascimento</label>
                        <input
                            id="rw-birth"
                            :value="birthDateText"
                            type="text"
                            inputmode="numeric"
                            autocomplete="bday"
                            maxlength="10"
                            placeholder="DD/MM/AAAA"
                            required
                            class="bp-input"
                            @input="onBirthDateInput"
                        />
                        <p v-if="form.errors.birth_date" class="bp-error">{{ form.errors.birth_date }}</p>
                    </div>
                </div>
                <p class="bp-hint -mt-2">WhatsApp do Brasil com DDD ou internacional com +DDI. A data de nascimento é usada só para validação cadastral.</p>
            </div>

            <!-- Etapa 2 -->
            <div v-show="step === 2" class="rw-step">
                <div>
                    <label class="bp-label" for="rw-doc">{{ form.person_type === 'pf' ? 'CPF' : 'CNPJ' }}</label>
                    <input
                        id="rw-doc"
                        :value="form.document"
                        type="text"
                        inputmode="numeric"
                        required
                        class="bp-input"
                        :placeholder="form.person_type === 'pf' ? '000.000.000-00' : '00.000.000/0000-00'"
                        @input="form.document = maskCpfCnpj($event.target.value)"
                    />
                    <p v-if="form.errors.document" class="bp-error">{{ form.errors.document }}</p>
                </div>
                <template v-if="form.person_type === 'pj'">
                    <p v-if="cnpjLookupLoading" class="bp-hint rw-loading">Consultando CNPJ na Receita…</p>
                    <div v-if="cnpjSituacaoWarning" class="bp-alert">{{ cnpjSituacaoWarning }}</div>
                    <div>
                        <label class="bp-label" for="rw-company">Razão social</label>
                        <input id="rw-company" v-model="form.company_name" type="text" class="bp-input" />
                        <p v-if="cnpjOfficialRazaoHint" class="bp-hint">{{ cnpjOfficialRazaoHint }}</p>
                        <p v-if="form.errors.company_name" class="bp-error">{{ form.errors.company_name }}</p>
                    </div>
                    <div>
                        <label class="bp-label" for="rw-rep">CPF do representante legal</label>
                        <input
                            id="rw-rep"
                            :value="form.legal_representative_cpf"
                            type="text"
                            inputmode="numeric"
                            class="bp-input"
                            placeholder="000.000.000-00"
                            @input="form.legal_representative_cpf = maskCpf($event.target.value)"
                        />
                        <p v-if="form.errors.legal_representative_cpf" class="bp-error">{{ form.errors.legal_representative_cpf }}</p>
                    </div>
                </template>
                <div v-else class="bp-alert bp-alert--info">
                    Usamos o CPF para confirmar sua identidade e liberar os saques na sua conta.
                </div>
            </div>

            <!-- Etapa 3 -->
            <div v-show="step === 3" class="rw-step">
                <div>
                    <label class="bp-label" for="rw-cep">CEP</label>
                    <div class="bp-field-pw">
                        <input
                            id="rw-cep"
                            :value="form.address_zip"
                            type="text"
                            inputmode="numeric"
                            class="bp-input bp-input--pw"
                            placeholder="00000-000"
                            autocomplete="postal-code"
                            @input="form.address_zip = maskCep($event.target.value)"
                            @blur="fetchCep"
                        />
                        <button
                            v-if="digitsOnly(form.address_zip).length === 8"
                            type="button"
                            class="bp-pw-toggle"
                            :disabled="cepLoading"
                            @click="fetchCep"
                        >
                            {{ cepLoading ? 'Buscando…' : 'Buscar' }}
                        </button>
                    </div>
                    <p v-if="cepLoading" class="bp-hint rw-loading">Buscando endereço…</p>
                    <p v-else-if="cepLookupHint" class="bp-hint">{{ cepLookupHint }}</p>
                    <p v-if="form.errors.address_zip" class="bp-error">{{ form.errors.address_zip }}</p>
                </div>
                <div>
                    <label class="bp-label" for="rw-street">Logradouro</label>
                    <input id="rw-street" v-model="form.address_street" type="text" class="bp-input" autocomplete="address-line1" />
                    <p v-if="form.errors.address_street" class="bp-error">{{ form.errors.address_street }}</p>
                </div>
                <div class="rw-2col">
                    <div>
                        <label class="bp-label" for="rw-num">Número</label>
                        <input id="rw-num" v-model="form.address_number" type="text" class="bp-input" />
                    </div>
                    <div>
                        <label class="bp-label" for="rw-comp">Complemento</label>
                        <input id="rw-comp" v-model="form.address_complement" type="text" class="bp-input" placeholder="Opcional" />
                    </div>
                </div>
                <div>
                    <label class="bp-label" for="rw-nb">Bairro</label>
                    <input id="rw-nb" v-model="form.address_neighborhood" type="text" class="bp-input" />
                </div>
                <div class="rw-2col rw-2col--city">
                    <div>
                        <label class="bp-label" for="rw-city">Cidade</label>
                        <input id="rw-city" v-model="form.address_city" type="text" class="bp-input" />
                    </div>
                    <div>
                        <label class="bp-label" for="rw-uf">UF</label>
                        <input id="rw-uf" v-model="form.address_state" maxlength="2" type="text" class="bp-input uppercase" />
                    </div>
                </div>
            </div>

            <!-- Etapa 4 -->
            <div v-show="step === 4" class="rw-step">
                <p class="bp-muted -mt-1">Escolha a faixa mais próxima do quanto o seu negócio fatura por mês. Isso ajuda a personalizar sua experiência.</p>
                <div class="rw-options" role="radiogroup" aria-label="Faturamento mensal estimado">
                    <label
                        v-for="(opt, i) in revenue_ranges"
                        :key="opt.value"
                        class="rw-option"
                        :class="{ 'is-on': form.monthly_revenue_range === opt.value }"
                        :style="{ '--d': `${i * 0.05}s` }"
                    >
                        <input v-model="form.monthly_revenue_range" type="radio" class="sr-only" :value="opt.value" />
                        <span>{{ opt.label }}</span>
                        <span class="rw-radio" aria-hidden="true"><i></i></span>
                    </label>
                </div>
                <p v-if="form.errors.monthly_revenue_range" class="bp-error">{{ form.errors.monthly_revenue_range }}</p>
            </div>

            <!-- Etapa 5 -->
            <div v-show="step === 5" class="rw-step">
                <div>
                    <label class="bp-label" for="rw-pw">Senha</label>
                    <div class="bp-field-pw">
                        <input
                            id="rw-pw"
                            v-model="form.password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            autocomplete="new-password"
                            class="bp-input bp-input--pw"
                            placeholder="Crie uma senha forte"
                        />
                        <button type="button" class="bp-pw-toggle" @click="showPassword = !showPassword">{{ showPassword ? 'Ocultar' : 'Mostrar' }}</button>
                    </div>
                    <div class="rw-strength" :data-level="passwordStrength" aria-hidden="true"><i></i><i></i><i></i><i></i></div>
                    <p class="bp-hint">{{ passwordStrengthLabel }}</p>
                    <p v-if="form.errors.password" class="bp-error">{{ form.errors.password }}</p>
                </div>
                <div>
                    <label class="bp-label" for="rw-pw2">Confirmar senha</label>
                    <input
                        id="rw-pw2"
                        v-model="form.password_confirmation"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        autocomplete="new-password"
                        class="bp-input"
                        placeholder="Repita a senha"
                    />
                    <p v-if="form.password_confirmation" class="bp-hint" :style="{ color: passwordsMatch ? 'var(--bp-green-ink)' : '#93370d' }">
                        {{ passwordsMatch ? '✓ As senhas conferem.' : 'As senhas ainda não conferem.' }}
                    </p>
                </div>
                <label class="rw-terms">
                    <input v-model="form.accept_terms_privacy" type="checkbox" class="bp-check" />
                    <span>
                        Li e aceito os
                        <a href="/termos-de-uso" target="_blank" rel="noopener" class="bp-link">Termos de uso</a>
                        e a
                        <a href="/politica-privacidade" target="_blank" rel="noopener" class="bp-link">Política de privacidade</a>.
                    </span>
                </label>
                <p v-if="form.errors.accept_terms_privacy" class="bp-error">
                    {{ form.errors.accept_terms_privacy }}
                </p>
            </div>

            <div v-if="step === totalSteps && turnstileRequired" class="pt-4">
                <AuthTurnstileField
                    :key="turnstileMountKey"
                    :config="registration_turnstile"
                    v-model="turnstileToken"
                    :error="form.errors.turnstile_token"
                />
            </div>

            <p v-if="registrationAlert" class="bp-alert mt-5" role="alert">
                {{ registrationAlert }}
            </p>

            <div class="rw-actions">
                <button v-if="step > 1" type="button" class="bp-btn bp-btn--ghost" @click="prevStep">
                    <ChevronLeft class="h-4 w-4" />
                    Voltar
                </button>
                <button
                    type="submit"
                    class="bp-btn bp-btn--primary rw-next"
                    :disabled="form.processing || (step === totalSteps && turnstileRequired && !turnstileToken)"
                >
                    {{ step === totalSteps
                        ? (form.processing
                            ? 'Criando sua conta…'
                            : (turnstileRequired && !turnstileToken ? 'Aguardando verificação…' : 'Criar minha conta'))
                        : 'Continuar' }}
                    <span v-if="!form.processing" class="bp-arrow" aria-hidden="true">→</span>
                </button>
            </div>
        </form>

        <template #footer>
            <LegalFooterLinks class="mt-4" />
        </template>
    </AuthPageShell>
</template>

<style scoped>
.rw-progress {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 6px;
}
.rw-progress i {
    position: relative;
    height: 6px;
    border-radius: 999px;
    background: var(--bp-line);
    overflow: hidden;
}
.rw-progress i::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    background: linear-gradient(90deg, var(--bp-teal), var(--bp-lime));
    transform: scaleX(0);
    transform-origin: left;
    transition: transform 0.7s var(--bp-ease);
}
.rw-progress i.is-done::after,
.rw-progress i.is-on::after {
    transform: scaleX(1);
}
.rw-progress i.is-on::after {
    background: var(--bp-teal);
}
.rw-stepline {
    margin: 10px 0 0;
    font-size: 13px;
    font-weight: 500;
    color: var(--bp-teal);
}
.rw-stepline span {
    color: var(--bp-ink-4);
    font-weight: 400;
}
.rw-step {
    display: flex;
    flex-direction: column;
    gap: 18px;
    animation: rw-in 0.6s var(--bp-ease) both;
}
@keyframes rw-in {
    from {
        opacity: 0;
        transform: translate3d(24px, 0, 0);
    }
    to {
        opacity: 1;
        transform: none;
    }
}
.rw-2col {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}
.rw-2col--city {
    grid-template-columns: 1fr 90px;
}
@media (max-width: 520px) {
    .rw-2col:not(.rw-2col--city) {
        grid-template-columns: 1fr;
    }
}
.rw-seg {
    position: relative;
    display: grid;
    grid-template-columns: 1fr 1fr;
    padding: 4px;
    border-radius: 999px;
    background: var(--bp-chip);
}
.rw-seg-ind {
    position: absolute;
    left: 4px;
    top: 4px;
    bottom: 4px;
    width: calc(50% - 4px);
    border-radius: 999px;
    background: var(--bp-ink);
    transition: transform 0.5s var(--bp-ease);
}
.rw-seg.is-pj .rw-seg-ind {
    transform: translateX(100%);
}
.rw-seg button {
    position: relative;
    z-index: 1;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 44px;
    border: 0;
    background: none;
    border-radius: 999px;
    font-family: inherit;
    font-size: 14px;
    color: var(--bp-ink-3);
    cursor: pointer;
    transition: color 0.3s;
}
.rw-seg button.is-on {
    color: #fff;
    font-weight: 500;
}
.rw-loading::before {
    content: '';
    display: inline-block;
    width: 12px;
    height: 12px;
    margin-right: 8px;
    vertical-align: -1px;
    border-radius: 50%;
    border: 2px solid var(--bp-line-2);
    border-top-color: var(--bp-teal);
    animation: bp-spin 0.8s linear infinite;
}
.rw-options {
    display: grid;
    gap: 10px;
}
.rw-option {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    min-height: 56px;
    padding: 0 18px 0 22px;
    border-radius: 999px;
    border: 1px solid var(--bp-line-2);
    background: #fff;
    font-size: 15px;
    cursor: pointer;
    animation: bp-rise 0.6s var(--bp-ease) both;
    animation-delay: var(--d);
    transition:
        border-color 0.25s,
        background-color 0.25s,
        transform 0.3s var(--bp-ease),
        box-shadow 0.3s;
}
.rw-option:hover {
    border-color: #b9cfd1;
    transform: translateY(-1px);
}
.rw-option.is-on {
    border-color: var(--bp-teal);
    background: #f2f9f8;
    box-shadow: 0 0 0 4px rgba(10, 113, 121, 0.1);
}
.rw-radio {
    width: 22px;
    height: 22px;
    flex: none;
    border-radius: 50%;
    border: 2px solid #b9cfd1;
    display: grid;
    place-items: center;
    transition: border-color 0.25s;
}
.rw-radio i {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: var(--bp-teal);
    transform: scale(0);
    transition: transform 0.35s var(--bp-ease);
}
.rw-option.is-on .rw-radio {
    border-color: var(--bp-teal);
}
.rw-option.is-on .rw-radio i {
    transform: scale(1);
}
.rw-strength {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 6px;
    margin-top: 10px;
}
.rw-strength i {
    height: 5px;
    border-radius: 999px;
    background: var(--bp-line);
    transition: background-color 0.4s;
}
.rw-strength[data-level='1'] i:nth-child(-n + 1) {
    background: #e5484d;
}
.rw-strength[data-level='2'] i:nth-child(-n + 2) {
    background: #f5a524;
}
.rw-strength[data-level='3'] i:nth-child(-n + 3) {
    background: var(--bp-lime);
}
.rw-strength[data-level='4'] i {
    background: var(--bp-teal);
}
.rw-terms {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 14px 16px;
    border-radius: 18px;
    background: var(--bp-bg);
    font-size: 14px;
    line-height: 1.5;
    color: var(--bp-ink-3);
    cursor: pointer;
}
.rw-terms .bp-check {
    margin-top: 2px;
}
.rw-actions {
    display: flex;
    gap: 10px;
    margin-top: 26px;
}
.rw-next {
    flex: 1;
}
</style>
