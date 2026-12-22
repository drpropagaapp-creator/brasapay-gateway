<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import Button from '@/components/ui/Button.vue';
import AuroraPageHeader from '@/components/aurora/AuroraPageHeader.vue';
import LessonDescriptionEditor from '@/components/member-builder/LessonDescriptionEditor.vue';
import { ImagePlus } from 'lucide-vue-next';

defineOptions({ layout: LayoutInfoprodutor });

const props = defineProps({
    campaign: { type: Object, default: null },
    defaults: { type: Object, default: () => ({ suggested_amounts: [20, 50, 100, 200] }) },
});

const isEdit = computed(() => Boolean(props.campaign?.id));
const step = ref(1);
const localError = ref('');
const imagePreview = ref(props.campaign?.image_url || '');
const fileInput = ref(null);
let objectUrl = '';

const defaultAmounts = (props.campaign?.suggested_amounts || props.defaults.suggested_amounts || [20, 50, 100, 200]).map(Number);

const form = useForm({
    title: props.campaign?.title || '',
    description: props.campaign?.description || '',
    image: null,
    goal_amount: props.campaign?.goal_amount != null ? String(props.campaign.goal_amount).replace('.', ',') : '',
    ends_at: props.campaign?.ends_at ? String(props.campaign.ends_at).slice(0, 16) : '',
    suggested_amounts: defaultAmounts,
    require_cpf: props.campaign?.require_cpf !== false,
});

const customAmount = ref('');
const totalSteps = 3;
const progress = computed(() => `${(step.value / totalSteps) * 100}%`);

function parseMoney(raw) {
    const value = String(raw || '').trim();
    if (value === '') return null;
    let normalized = value.replace(/[R$\s]/g, '');
    if (normalized.includes(',') && normalized.includes('.')) {
        normalized = normalized.replace(/\./g, '').replace(',', '.');
    } else if (normalized.includes(',')) {
        normalized = normalized.replace(',', '.');
    }
    const amount = Number(normalized);
    return Number.isFinite(amount) ? amount : NaN;
}

function descriptionText(raw) {
    return String(raw || '')
        .replace(/<[^>]+>/g, ' ')
        .replace(/&nbsp;/g, ' ')
        .replace(/\s+/g, ' ')
        .trim();
}

function formatBRL(value) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value) || 0);
}

function toggleAmount(value) {
    const amount = Number(value);
    const current = [...form.suggested_amounts];
    const index = current.findIndex((item) => Number(item) === amount);
    if (index >= 0) {
        if (current.length === 1) return;
        current.splice(index, 1);
    } else if (current.length < 8) {
        current.push(amount);
        current.sort((a, b) => a - b);
    }
    form.suggested_amounts = current;
}

function addCustomAmount() {
    const amount = parseMoney(customAmount.value);
    if (!Number.isFinite(amount) || amount <= 0) {
        localError.value = 'Informe um valor sugerido válido.';
        return;
    }
    if (!form.suggested_amounts.some((item) => Number(item) === amount) && form.suggested_amounts.length < 8) {
        form.suggested_amounts = [...form.suggested_amounts, amount].sort((a, b) => a - b);
    }
    customAmount.value = '';
    localError.value = '';
}

function onImageChange(event) {
    const file = event.target.files?.[0] || null;
    form.image = file;
    if (objectUrl) {
        URL.revokeObjectURL(objectUrl);
        objectUrl = '';
    }
    if (file) {
        objectUrl = URL.createObjectURL(file);
        imagePreview.value = objectUrl;
    }
}

function validateStep(current) {
    localError.value = '';
    if (current === 1) {
        if (!String(form.title || '').trim()) {
            localError.value = 'Dê um nome para a sua Vakinha.';
            return false;
        }
        const goal = parseMoney(form.goal_amount);
        if (form.goal_amount !== '' && (!Number.isFinite(goal) || goal <= 0)) {
            localError.value = 'Informe uma meta válida ou deixe o campo em branco.';
            return false;
        }
        return true;
    }
    if (current === 2) {
        if (!descriptionText(form.description)) {
            localError.value = 'Conte a história da sua Vakinha.';
            return false;
        }
        return true;
    }
    if (current === 3 && !isEdit.value && !form.image) {
        localError.value = 'Escolha uma imagem para a Vakinha.';
        return false;
    }
    return true;
}

function nextStep() {
    if (!validateStep(step.value)) return;
    if (step.value < totalSteps) step.value += 1;
}

function prevStep() {
    localError.value = '';
    if (step.value > 1) step.value -= 1;
}

function submit() {
    if (!validateStep(1) || !validateStep(2) || !validateStep(3)) {
        if (!String(form.title || '').trim() || (form.goal_amount !== '' && !Number.isFinite(parseMoney(form.goal_amount)))) {
            step.value = 1;
        } else if (!descriptionText(form.description)) {
            step.value = 2;
        } else {
            step.value = 3;
        }
        return;
    }

    const goal = parseMoney(form.goal_amount);
    const payload = {
        title: form.title,
        description: form.description,
        image: form.image,
        goal_amount: goal == null || Number.isNaN(goal) ? null : goal,
        ends_at: form.ends_at === '' ? null : form.ends_at,
        suggested_amounts: form.suggested_amounts,
        require_cpf: form.require_cpf ? 1 : 0,
    };

    if (isEdit.value) {
        form.transform(() => payload).post(`/vakinhas/${props.campaign.id}`, { forceFormData: true });
        return;
    }

    form.transform(() => payload).post('/vakinhas', { forceFormData: true });
}

watch(
    () => form.errors,
    (errors) => {
        if (errors.title || errors.goal_amount || errors.ends_at || errors.suggested_amounts) step.value = 1;
        else if (errors.description) step.value = 2;
        else if (errors.image) step.value = 3;
    },
    { deep: true }
);

onBeforeUnmount(() => {
    if (objectUrl) URL.revokeObjectURL(objectUrl);
});
</script>

<template>
    <div class="mx-auto max-w-2xl space-y-6">
        <AuroraPageHeader
            :title="isEdit ? 'Editar Vakinha' : 'Nova Vakinha'"
            subtitle="Três passos: nome e meta, história e imagem. Depois você compartilha o link."
        />

        <div class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="mb-6">
                <div class="h-1.5 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-800">
                    <div class="h-full rounded-full bg-[var(--color-primary)] transition-all" :style="{ width: progress }" />
                </div>
                <p class="mt-2 text-right text-xs text-zinc-500">Passo {{ step }} de {{ totalSteps }}</p>
            </div>

            <form class="space-y-5" @submit.prevent="step < totalSteps ? nextStep() : submit()">
                <section v-if="step === 1" class="space-y-5">
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-900 dark:text-white">Comece a criar sua Vakinha</h2>
                        <p class="mt-1 text-sm text-zinc-500">O nome e a meta aparecem na página pública para os doadores.</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Dê um nome para sua Vakinha</label>
                        <input
                            v-model="form.title"
                            maxlength="160"
                            placeholder="Ex.: Ajuda para comprar uma casa"
                            class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-800"
                        />
                        <p v-if="form.errors.title" class="mt-1 text-sm text-red-600">{{ form.errors.title }}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium">De quanto você precisa? (opcional)</label>
                        <input
                            v-model="form.goal_amount"
                            inputmode="decimal"
                            placeholder="Ex.: R$ 10.000,00"
                            class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-800"
                        />
                        <p v-if="form.errors.goal_amount" class="mt-1 text-sm text-red-600">{{ form.errors.goal_amount }}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Prazo (opcional)</label>
                        <input v-model="form.ends_at" type="datetime-local" class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-800" />
                        <p v-if="form.errors.ends_at" class="mt-1 text-sm text-red-600">{{ form.errors.ends_at }}</p>
                    </div>
                    <div>
                        <label class="text-sm font-medium">Valores sugeridos para doação</label>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <button
                                v-for="value in [20, 50, 100, 200]"
                                :key="value"
                                type="button"
                                class="rounded-full border px-3 py-1.5 text-sm"
                                :class="form.suggested_amounts.some((item) => Number(item) === value)
                                    ? 'border-transparent bg-[var(--color-primary)] text-white'
                                    : 'border-zinc-200 text-zinc-700 dark:border-zinc-600 dark:text-zinc-200'"
                                @click="toggleAmount(value)"
                            >
                                {{ formatBRL(value) }}
                            </button>
                        </div>
                        <div class="mt-3 flex gap-2">
                            <input
                                v-model="customAmount"
                                inputmode="decimal"
                                placeholder="Outro valor"
                                class="w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-800"
                                @keydown.enter.prevent="addCustomAmount"
                            />
                            <Button type="button" variant="secondary" @click="addCustomAmount">Adicionar</Button>
                        </div>
                        <p class="mt-2 text-xs text-zinc-500">
                            Selecionados: {{ form.suggested_amounts.map((value) => formatBRL(value)).join(', ') }}
                        </p>
                    </div>
                    <label class="flex items-start gap-2 text-sm text-zinc-700 dark:text-zinc-200">
                        <input v-model="form.require_cpf" type="checkbox" class="mt-1" />
                        <span>
                            Pedir CPF do doador
                            <span class="mt-0.5 block text-xs text-zinc-500">Desmarque para o campo de CPF não aparecer na página da Vakinha.</span>
                        </span>
                    </label>
                </section>

                <section v-else-if="step === 2" class="space-y-4">
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-900 dark:text-white">Conte sua história</h2>
                        <p class="mt-1 text-sm text-zinc-500">Explique o motivo da Vakinha, como o valor será usado e por que a ajuda importa.</p>
                    </div>
                    <LessonDescriptionEditor
                        v-model="form.description"
                        placeholder="Ex.: Eu sou o João e criei essa Vakinha para arrecadar o valor do tratamento..."
                    />
                    <p v-if="form.errors.description" class="text-sm text-red-600">{{ form.errors.description }}</p>
                </section>

                <section v-else class="space-y-4">
                    <div>
                        <h2 class="text-xl font-semibold text-zinc-900 dark:text-white">Imagens falam por você</h2>
                        <p class="mt-1 text-sm text-zinc-500">Uma boa foto ajuda o doador a se conectar com a sua história. Tamanho máximo: 5 MB.</p>
                    </div>
                    <button
                        type="button"
                        class="flex min-h-[220px] w-full flex-col items-center justify-center overflow-hidden rounded-2xl border border-dashed border-zinc-300 bg-zinc-50 dark:border-zinc-600 dark:bg-zinc-800"
                        @click="fileInput?.click()"
                    >
                        <img v-if="imagePreview" :src="imagePreview" alt="Prévia da capa" class="h-56 w-full object-cover" />
                        <div v-else class="flex flex-col items-center gap-2 px-4 py-10 text-zinc-500">
                            <ImagePlus class="h-10 w-10" />
                            <span class="text-sm font-medium">Escolher imagem</span>
                            <span class="text-xs">JPG, PNG, WEBP ou GIF</span>
                        </div>
                    </button>
                    <input
                        ref="fileInput"
                        type="file"
                        accept="image/jpeg,image/png,image/webp,image/gif"
                        class="hidden"
                        @change="onImageChange"
                    />
                    <p v-if="imagePreview" class="text-center text-xs text-zinc-500">Clique na imagem para trocar a capa.</p>
                    <p v-if="form.errors.image" class="text-sm text-red-600">{{ form.errors.image }}</p>
                </section>

                <p v-if="localError" class="text-sm text-red-600">{{ localError }}</p>

                <div class="flex flex-wrap items-center gap-3 pt-2">
                    <Button v-if="step > 1" type="button" variant="secondary" @click="prevStep">Voltar</Button>
                    <Button type="submit" :disabled="form.processing">
                        {{ step < totalSteps ? 'Continuar' : (isEdit ? 'Salvar' : 'Publicar Vakinha') }}
                    </Button>
                    <Link :href="isEdit ? `/vakinhas/${campaign.id}` : '/vakinhas'" class="text-sm text-zinc-600 hover:underline">Cancelar</Link>
                </div>
            </form>
        </div>
    </div>
</template>
