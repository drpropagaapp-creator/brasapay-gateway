import { computed, reactive, ref, watch } from 'vue';
import { groupItems, isHidden, isRemoved, readPage, renderPage } from '@/lib/customPageContent';

/**
 * Campos da página própria em HTML. `html` é a referência com o código salvo: editar um campo
 * reescreve só aquele trecho, e colar outro código refaz os campos.
 */
export function useCustomPage(html) {
    const base = ref('');
    const items = ref([]);
    const actions = ref([]);
    const edits = reactive({});
    const removals = reactive({});
    const visibleIds = ref(null);
    let written = null;

    watch(html, (value) => {
        const code = value ?? '';
        if (code === written) return;
        written = code;
        Object.keys(edits).forEach((id) => delete edits[id]);
        Object.keys(removals).forEach((id) => delete removals[id]);
        visibleIds.value = null;
        ({ items: items.value, actions: actions.value } = readPage(code));
        base.value = code;
    }, { immediate: true });

    const groups = computed(() => groupItems(
        items.value.filter((item) => item.kind === 'data' || !visibleIds.value || visibleIds.value.has(item.id)),
    ));
    const valueOf = (item) => edits[item.id] ?? item.value;

    /** Botões que a página tinha e que ficaram todos excluídos: 'accept' e 'decline'. */
    const missingActions = computed(() => ['accept', 'decline'].filter((kind) => {
        const buttons = actions.value.filter((action) => action.kind === kind);

        return buttons.length > 0 && buttons.every((action) => isHidden(action.parents, removals));
    }));

    function write() {
        written = renderPage(base.value, items.value, edits, { removals });
        html.value = written;
    }

    function change(item, value) {
        edits[item.id] = value ?? '';
        write();
    }

    function setRemoved(element, removed) {
        removals[element.id] = removed;
        write();
    }

    return reactive({
        base, items, edits, removals, groups, visibleIds, missingActions, valueOf, change, setRemoved,
        removed: (element) => !!element && isRemoved(element, removals),
    });
}
