<script setup>
import { nextTick, ref } from 'vue';
import { ChevronDown, ChevronRight } from 'lucide-vue-next';
import ImageUpload from '@/components/checkout/ImageUpload.vue';
import RemoveToggle from '@/components/checkout/RemoveToggle.vue';

/** Campos com os textos e as imagens da página própria em HTML (ver useCustomPage). */
const props = defineProps({
    page: { type: Object, required: true },
    uploadUrl: { type: String, required: true },
});
const emit = defineEmits(['focus-item']);

const openGroup = ref(props.page.groups[0]?.key ?? null);
let fromPreview = false;

function onFocus(item) {
    if (!fromPreview) emit('focus-item', item.id);
}

/** Clique na prévia: abre a seção e põe o cursor no campo certo. */
async function focusItem(id) {
    const group = props.page.groups.find((g) => g.blocks.some((b) => b.items.some((i) => i.id === id)));
    if (!group) return;
    openGroup.value = group.key;
    await nextTick();
    const field = document.getElementById(`campo-${id}`);
    if (!field) return;
    fromPreview = true;
    field.scrollIntoView({ block: 'center' });
    field.focus({ preventScroll: true });
    fromPreview = false;
}

defineExpose({ focusItem });

const cardName = { details: 'Pergunta e resposta', figure: 'Foto com texto', li: 'Item' };
const MISSING = {
    accept: 'Sua página ficou sem botão de compra. Traga um de volta para o comprador poder aceitar a oferta.',
    decline: 'Sua página ficou sem o botão de recusar. Traga um de volta para o comprador poder seguir sem a oferta.',
};

/** Tirar a imagem é excluir o bloco dela: assim dá para trazer de volta. */
function changeImage(block, url) {
    if (url) props.page.change(block.items[0], url);
    else props.page.setRemoved(block.target, true);
}

const rowsFor = (text) => Math.min(6, Math.max(1, Math.ceil(text.length / 34)));
const inputClass =
    'block w-full resize-y rounded-xl border-2 border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-900 transition focus:border-[var(--color-primary)] focus:outline-none focus:ring-2 focus:ring-[var(--color-primary)]/20 dark:border-zinc-600 dark:bg-zinc-800 dark:text-white';
</script>

<template>
    <div class="space-y-3">
        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            Clique em um texto da prévia para achar o campo dele. O preço vem do cadastro do produto.
        </p>
        <p
            v-for="kind in page.missingActions"
            :key="kind"
            role="alert"
            class="rounded-xl bg-amber-100 px-3 py-2 text-sm text-amber-900 dark:bg-amber-500/20 dark:text-amber-100"
        >
            {{ MISSING[kind] }}
        </p>
        <div v-for="group in page.groups" :key="group.key" class="rounded-xl border border-zinc-200 dark:border-zinc-600">
            <div class="flex items-center gap-1 pr-2">
                <button
                    type="button"
                    class="flex min-w-0 flex-1 items-center gap-2 px-3 py-2.5 text-left text-sm font-medium text-zinc-900 disabled:opacity-60 dark:text-white"
                    :disabled="page.removed(group.target)"
                    :aria-expanded="openGroup === group.key && !page.removed(group.target)"
                    @click="openGroup = openGroup === group.key ? null : group.key"
                >
                    <ChevronDown v-if="openGroup === group.key && !page.removed(group.target)" class="h-4 w-4 shrink-0" />
                    <ChevronRight v-else class="h-4 w-4 shrink-0" />
                    <span :class="['line-clamp-2', page.removed(group.target) && 'line-through']">{{ group.title }}</span>
                </button>
                <RemoveToggle
                    v-if="group.target"
                    :removed="page.removed(group.target)"
                    :name="`seção ${group.title}`"
                    @toggle="page.setRemoved(group.target, $event)"
                />
            </div>
            <div v-if="openGroup === group.key && !page.removed(group.target)" class="space-y-4 border-t border-zinc-200 px-3 py-3 dark:border-zinc-600">
                <div
                    v-for="part in group.parts"
                    :key="part.key"
                    :class="part.card && 'space-y-3 rounded-xl border border-dashed border-zinc-300 px-3 py-2 dark:border-zinc-600'"
                >
                    <div v-if="part.card" class="flex items-center justify-between gap-2">
                        <span :class="['line-clamp-1 text-xs font-semibold text-zinc-700 dark:text-zinc-200', page.removed(part.card) && 'line-through opacity-60']">
                            {{ page.removed(part.card) ? page.valueOf(part.blocks.at(-1).items[0]) : cardName[part.card.tag] }}
                        </span>
                        <RemoveToggle :removed="page.removed(part.card)" :name="cardName[part.card.tag]" @toggle="page.setRemoved(part.card, $event)" />
                    </div>
                    <template v-if="!page.removed(part.card)">
                        <div v-for="block in part.blocks" :key="block.key">
                            <div class="mb-1 flex min-h-9 items-center justify-between gap-2">
                                <label
                                    :for="`campo-${block.items[0].id}`"
                                    :class="['line-clamp-1 text-xs font-medium text-zinc-600 dark:text-zinc-400', page.removed(block.target) && 'line-through']"
                                >
                                    {{ block.items[0].kind === 'image' && block.label !== 'Imagem' ? `Imagem: ${block.label}` : block.label }}
                                </label>
                                <RemoveToggle
                                    v-if="block.target && block.target !== group.target"
                                    :removed="page.removed(block.target)"
                                    :name="block.label"
                                    @toggle="page.setRemoved(block.target, $event)"
                                />
                            </div>
                            <p v-if="page.removed(block.target)" class="line-clamp-1 text-sm text-zinc-500 line-through dark:text-zinc-400">
                                {{ block.items[0].kind === 'image' ? 'Imagem excluída' : block.items.map((item) => page.valueOf(item)).join(' ') }}
                            </p>
                            <div v-else-if="block.items[0].kind === 'image'" :id="`campo-${block.items[0].id}`" tabindex="-1" class="outline-none">
                                <ImageUpload
                                    :model-value="page.valueOf(block.items[0])"
                                    :upload-url="uploadUrl"
                                    label=""
                                    @update:model-value="changeImage(block, $event)"
                                />
                            </div>
                            <div v-else class="space-y-1.5">
                                <textarea
                                    v-for="(item, index) in block.items"
                                    :id="`campo-${item.id}`"
                                    :key="item.id"
                                    :value="page.valueOf(item)"
                                    :rows="rowsFor(item.value)"
                                    :class="inputClass"
                                    :aria-label="index ? `${block.label}, parte ${index + 1}` : undefined"
                                    @focus="onFocus(item)"
                                    @input="page.change(item, $event.target.value)"
                                />
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>
