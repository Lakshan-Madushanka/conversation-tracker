<script setup lang="ts">
import { computed, ref } from 'vue';
import { CalendarIcon, ChevronDownIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';

const props = defineProps<{
    modelValue: string;
    min: string;
    max: string;
    /** Names the control for assistive technology, e.g. "To year". */
    label: string;
    id?: string;
    disabled?: boolean;
}>();

const emit = defineEmits<{
    (event: 'update:modelValue', value: string): void;
}>();

const open = ref(false);

const years = computed<number[]>(() => {
    const low = Number.parseInt(props.min, 10);
    const high = Number.parseInt(props.max, 10);

    if (!Number.isFinite(low) || !Number.isFinite(high) || high < low) {
        return [];
    }

    return Array.from({ length: high - low + 1 }, (_, index) => low + index);
});

function isSelected(year: number): boolean {
    return String(year) === props.modelValue;
}

function chooseYear(year: number): void {
    emit('update:modelValue', String(year));
    open.value = false;
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                :id="props.id"
                type="button"
                variant="outline"
                class="h-11 w-full justify-between gap-2 md:h-8 md:w-auto"
                :disabled="props.disabled"
                :aria-label="`${props.label}: ${props.modelValue}`"
            >
                <CalendarIcon aria-hidden="true" />
                <span>{{ props.modelValue }}</span>
                <ChevronDownIcon
                    class="ml-auto text-muted-foreground"
                    aria-hidden="true"
                />
            </Button>
        </PopoverTrigger>

        <PopoverContent
            class="w-60 p-3"
            align="start"
            :aria-label="`${props.label} picker`"
        >
            <div class="grid grid-cols-3 gap-1">
                <Button
                    v-for="year in years"
                    :key="year"
                    type="button"
                    :variant="isSelected(year) ? 'default' : 'ghost'"
                    size="sm"
                    class="h-11 tabular-nums md:h-8"
                    :aria-pressed="isSelected(year)"
                    @click="chooseYear(year)"
                >
                    {{ year }}
                </Button>
            </div>
        </PopoverContent>
    </Popover>
</template>
