<script setup lang="ts" generic="T">
import { computed, watch } from 'vue';
import type { HTMLAttributes } from 'vue';
import { useDragAndDrop } from '@formkit/drag-and-drop/vue';
import { cn } from 'cn';

/**
 * A vertical drag-to-reorder list over @formkit/drag-and-drop.
 *
 * Rows are identified by a caller-supplied unique key because the library
 * tracks the dragged row by value equality while a drag is running, and two
 * rows may otherwise carry equal content (two identical feature lines).
 */
const props = defineProps<{
    modelValue: T[];
    itemKey: (item: T) => string;
    class?: HTMLAttributes['class'];
}>();

const emit = defineEmits<{ 'update:modelValue': [value: T[]] }>();

const [parent, keys] = useDragAndDrop(props.modelValue.map(props.itemKey), {
    dragHandle: '[data-reorder-handle]',
});

watch(keys, (orderedKeys) => {
    const byKey = new Map(
        props.modelValue.map((item) => [props.itemKey(item), item]),
    );
    const next = orderedKeys
        .map((key) => byKey.get(key))
        .filter((item): item is T => item !== undefined);

    if (next.length === orderedKeys.length && next.length > 0) {
        emit('update:modelValue', next);
    }
});

watch(
    () => props.modelValue,
    (items) => {
        const next = items.map(props.itemKey);

        if (next.join('\u0000') !== keys.value.join('\u0000')) {
            keys.value = next;
        }
    },
);

const orderedItems = computed(() => {
    const byKey = new Map(
        props.modelValue.map((item) => [props.itemKey(item), item]),
    );

    return keys.value
        .map((key) => byKey.get(key))
        .filter((item): item is T => item !== undefined);
});
</script>

<template>
    <ul
        ref="parent"
        data-slot="reorder"
        :class="cn('flex flex-col gap-2', props.class)"
    >
        <li
            v-for="(item, index) in orderedItems"
            :key="props.itemKey(item)"
            :data-value="props.itemKey(item)"
            class="touch-none"
        >
            <slot :item="item" :index="index" />
        </li>
    </ul>
</template>
