<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import LayoutInfoprodutor from '@/Layouts/LayoutInfoprodutor.vue';
import Button from '@/components/ui/Button.vue';
import AuroraPageHeader from '@/components/aurora/AuroraPageHeader.vue';

defineOptions({ layout: LayoutInfoprodutor });

const props = defineProps({
    campaign: { type: Object, default: null },
    defaults: { type: Object, default: () => ({ suggested_amounts: [20, 50, 100, 200] }) },
});

const isEdit = computed(() => Boolean(props.campaign?.id));

const form = useForm({
    title: props.campaign?.title || '',
    description: props.campaign?.description || '',
    image: null,
    goal_amount: props.campaign?.goal_amount != null ? String(props.campaign.goal_amount) : '',
    ends_at: props.campaign?.ends_at ? String(props.campaign.ends_at).slice(0, 16) : '',
    suggested_amounts: (props.campaign?.suggested_amounts || props.defaults.suggested_amounts || [20, 50, 100, 200]).join(', '),
});

function parseSuggested(raw) {
    return String(raw || '')
        .split(/[,\s]+/)
        .map((v) => Number(String(v).replace(',', '.')))
        .filter((n) => Number.isFinite(n) && n > 0);
}

function submit() {
    const payload = {
        title: form.title,
        description: form.description,
        image: form.image,
        goal_amount: form.goal_amount === '' ? null : form.goal_amount,
        ends_at: form.ends_at === '' ? null : form.ends_at,
        suggested_amounts: parseSuggested(form.suggested_amounts),
    };

    if (isEdit.value) {
        form.transform(() => payload).post(`/vakinhas/${props.campaign.id}`, { forceFormData: true });
        return;
    }

    form.transform(() => payload).post('/vakinhas', { forceFormData: true });
}
</script>

<template>
    <div class="mx-auto max-w-3xl space-y-6">
        <AuroraPageHeader
            :title="isEdit ? 'Editar Vakinha' : 'Nova Vakinha'"
            subtitle="Nome, descrição e imagem da ação. Meta, prazo e valores sugeridos são opcionais."
        />

        <form class="space-y-5 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-700 dark:bg-zinc-900" @submit.prevent="submit">
            <div>
                <label class="text-sm font-medium">Nome da ação</label>
                <input v-model="form.title" required maxlength="160" class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-800" />
                <p v-if="form.errors.title" class="mt-1 text-sm text-red-600">{{ form.errors.title }}</p>
            </div>
            <div>
                <label class="text-sm font-medium">Descrição</label>
                <textarea v-model="form.description" required rows="8" class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-800" />
                <p v-if="form.errors.description" class="mt-1 text-sm text-red-600">{{ form.errors.description }}</p>
            </div>
            <div>
                <label class="text-sm font-medium">Imagem da ação</label>
                <input
                    type="file"
                    accept="image/*"
                    class="mt-1 w-full text-sm"
                    :required="!isEdit"
                    @change="form.image = $event.target.files?.[0] || null"
                />
                <img v-if="campaign?.image_url" :src="campaign.image_url" alt="" class="mt-3 h-32 rounded-lg object-cover" />
                <p v-if="form.errors.image" class="mt-1 text-sm text-red-600">{{ form.errors.image }}</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="text-sm font-medium">Meta em R$ (opcional)</label>
                    <input v-model="form.goal_amount" type="number" min="0" step="0.01" class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-800" />
                    <p v-if="form.errors.goal_amount" class="mt-1 text-sm text-red-600">{{ form.errors.goal_amount }}</p>
                </div>
                <div>
                    <label class="text-sm font-medium">Prazo (opcional)</label>
                    <input v-model="form.ends_at" type="datetime-local" class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-800" />
                    <p v-if="form.errors.ends_at" class="mt-1 text-sm text-red-600">{{ form.errors.ends_at }}</p>
                </div>
            </div>
            <div>
                <label class="text-sm font-medium">Valores sugeridos</label>
                <input v-model="form.suggested_amounts" class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 dark:border-zinc-600 dark:bg-zinc-800" placeholder="20, 50, 100, 200" />
                <p class="mt-1 text-xs text-zinc-500">Separe por vírgula. O doador também pode informar outro valor.</p>
            </div>
            <div class="flex flex-wrap gap-3">
                <Button type="submit" :disabled="form.processing">{{ isEdit ? 'Salvar' : 'Publicar Vakinha' }}</Button>
                <Link :href="isEdit ? `/vakinhas/${campaign.id}` : '/vakinhas'" class="inline-flex items-center text-sm text-zinc-600 hover:underline">Cancelar</Link>
            </div>
        </form>
    </div>
</template>
