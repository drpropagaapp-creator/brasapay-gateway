<script setup>
import { KeyRound, Lock } from 'lucide-vue-next';

defineProps({
    keys: { type: Array, default: () => [] },
});

function formatDate(iso) {
    if (!iso) return '—';
    const d = new Date(iso);
    return Number.isNaN(d.getTime()) ? '—' : d.toLocaleString('pt-BR');
}
</script>

<template>
    <section class="overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-800/50">
        <div class="border-b border-zinc-200 px-6 py-4 dark:border-zinc-700">
            <h2 class="flex items-center gap-2 text-sm font-semibold uppercase tracking-wide text-zinc-500">
                <KeyRound class="h-4 w-4" />
                Chaves de API em uso
            </h2>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                Consulta somente leitura. A secret permanece visível apenas para o infoprodutor.
            </p>
        </div>

        <div v-if="!keys.length" class="px-6 py-12 text-center text-sm text-zinc-500">
            Este infoprodutor ainda não possui chaves de API em uso.
        </div>

        <div v-else class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-zinc-200 bg-zinc-50/80 text-xs uppercase tracking-wider text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/50 dark:text-zinc-400">
                    <tr>
                        <th class="px-5 py-3 font-medium">Nome</th>
                        <th class="px-5 py-3 font-medium">Chave pública</th>
                        <th class="px-5 py-3 font-medium">Secret</th>
                        <th class="px-5 py-3 font-medium">Permissões</th>
                        <th class="px-5 py-3 font-medium">Status</th>
                        <th class="px-5 py-3 font-medium">Último uso</th>
                        <th class="px-5 py-3 font-medium">Criada em</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    <tr v-for="keyRow in keys" :key="keyRow.id" class="hover:bg-zinc-50/50 dark:hover:bg-zinc-800/30">
                        <td class="px-5 py-4">
                            <p class="font-medium text-zinc-900 dark:text-white">{{ keyRow.name }}</p>
                            <p class="mt-0.5 text-xs text-zinc-500">{{ keyRow.application_name }}</p>
                        </td>
                        <td class="px-5 py-4">
                            <code class="font-mono text-xs text-zinc-700 dark:text-zinc-300">{{ keyRow.public_key_masked }}</code>
                        </td>
                        <td class="px-5 py-4">
                            <span class="inline-flex items-center gap-1.5 text-xs text-zinc-500">
                                <Lock class="h-3.5 w-3.5" />
                                Oculta
                            </span>
                        </td>
                        <td class="px-5 py-4">
                            <div class="flex flex-wrap gap-1">
                                <span
                                    v-for="label in keyRow.scope_labels || []"
                                    :key="label"
                                    class="rounded-md bg-zinc-100 px-2 py-0.5 text-xs text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200"
                                >
                                    {{ label }}
                                </span>
                            </div>
                        </td>
                        <td class="px-5 py-4">
                            <span class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700 dark:text-emerald-400">
                                <span class="h-2 w-2 rounded-full bg-emerald-500" />
                                Em uso
                            </span>
                        </td>
                        <td class="px-5 py-4 text-zinc-600 dark:text-zinc-400">{{ formatDate(keyRow.last_used_at) }}</td>
                        <td class="px-5 py-4 text-zinc-600 dark:text-zinc-400">{{ formatDate(keyRow.created_at) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
