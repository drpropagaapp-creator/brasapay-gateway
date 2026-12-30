<script setup>
import { RotateCcw, Trash2 } from 'lucide-vue-next';

/** Excluir um bloco da página própria, ou trazer de volta. */
defineProps({
    removed: { type: Boolean, default: false },
    /** O que será excluído, para leitores de tela: "Título", "seção Dúvidas". */
    name: { type: String, required: true },
});
defineEmits(['toggle']);
</script>

<template>
    <button
        type="button"
        class="inline-flex min-h-9 shrink-0 items-center gap-1.5 rounded-lg px-2 text-xs font-medium text-zinc-600 transition hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-700"
        :class="!removed && 'hover:text-red-600 dark:hover:text-red-400'"
        :aria-label="`${removed ? 'Trazer de volta' : 'Excluir'}: ${name}`"
        @click="$emit('toggle', !removed)"
    >
        <RotateCcw v-if="removed" class="h-3.5 w-3.5" />
        <Trash2 v-else class="h-3.5 w-3.5" />
        {{ removed ? 'Trazer de volta' : 'Excluir' }}
    </button>
</template>
