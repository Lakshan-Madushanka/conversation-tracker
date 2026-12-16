<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    CalendarIcon,
    ChevronDownIcon,
    ChevronLeftIcon,
    ChevronRightIcon,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';

const props = defineProps<{
    modelValue: string;
    min?: string;
    max?: string;
    /** Names the control for assistive technology, e.g. "From month". */
    label: string;
    id?: string;
    disabled?: boolean;
}>();

const emit = defineEmits<{
    (event: 'update:modelValue', value: string): void;
}>();

const open = ref(false);

const monthNames = Array.from({ length: 12 }, (_, index) =>
    new Intl.DateTimeFormat(undefined, {
        month: 'short',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2020, index, 1))),
);

const monthYearFormat = new Intl.DateTimeFormat(undefined, {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

function parseMonthKey(value?: string): { year: number; month: number } | null {
    if (value === undefined) {
        return null;
    }

    const match = /^(\d{4})-(\d{2})$/.exec(value);

    if (match === null) {
        return null;
    }

    const year = Number(match[1]);
    const month = Number(match[2]);

    if (month < 1 || month > 12) {
        return null;
    }

    return { year, month };
}

function monthKey(year: number, month: number): string {
    return `${year}-${String(month).padStart(2, '0')}`;
}

const selected = computed(() => parseMonthKey(props.modelValue));
const minYear = computed(() => parseMonthKey(props.min)?.year ?? null);
const maxYear = computed(() => parseMonthKey(props.max)?.year ?? null);

const viewedYear = ref(
    selected.value?.year ?? maxYear.value ?? new Date().getFullYear(),
);

function clampYear(year: number): number {
    let clamped = year;

    if (minYear.value !== null && clamped < minYear.value) {
        clamped = minYear.value;
    }

    if (maxYear.value !== null && clamped > maxYear.value) {
        clamped = maxYear.value;
    }

    return clamped;
}

watch(
    () => props.modelValue,
    () => {
        if (selected.value !== null) {
            viewedYear.value = clampYear(selected.value.year);
        }
    },
);

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    viewedYear.value = clampYear(selected.value?.year ?? viewedYear.value);
});

const canGoPreviousYear = computed(
    () => minYear.value === null || viewedYear.value > minYear.value,
);

const canGoNextYear = computed(
    () => maxYear.value === null || viewedYear.value < maxYear.value,
);

const selectedLabel = computed(() => {
    if (selected.value === null) {
        return props.modelValue;
    }

    return monthYearFormat.format(
        new Date(Date.UTC(selected.value.year, selected.value.month - 1, 1)),
    );
});

function isDisabled(year: number, month: number): boolean {
    const key = monthKey(year, month);

    return (
        (props.min !== undefined && key < props.min) ||
        (props.max !== undefined && key > props.max)
    );
}

function isSelected(year: number, month: number): boolean {
    return monthKey(year, month) === props.modelValue;
}

function goToPreviousYear(): void {
    viewedYear.value -= 1;
}

function goToNextYear(): void {
    viewedYear.value += 1;
}

function chooseMonth(year: number, month: number): void {
    if (isDisabled(year, month)) {
        return;
    }

    emit('update:modelValue', monthKey(year, month));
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
                :aria-label="`${props.label}: ${selectedLabel}`"
            >
                <CalendarIcon aria-hidden="true" />
                <span>{{ selectedLabel }}</span>
                <ChevronDownIcon
                    class="ml-auto text-muted-foreground"
                    aria-hidden="true"
                />
            </Button>
        </PopoverTrigger>

        <PopoverContent
            class="w-64 p-3"
            align="start"
            :aria-label="`${props.label} picker`"
        >
            <div class="flex items-center justify-between gap-1">
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="!canGoPreviousYear"
                    aria-label="Previous year"
                    @click="goToPreviousYear"
                >
                    <ChevronLeftIcon aria-hidden="true" />
                </Button>
                <span
                    class="text-sm font-medium tabular-nums"
                    aria-live="polite"
                >
                    {{ viewedYear }}
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon-sm"
                    :disabled="!canGoNextYear"
                    aria-label="Next year"
                    @click="goToNextYear"
                >
                    <ChevronRightIcon aria-hidden="true" />
                </Button>
            </div>

            <div class="grid grid-cols-3 gap-1">
                <Button
                    v-for="(name, index) in monthNames"
                    :key="name"
                    type="button"
                    :variant="
                        isSelected(viewedYear, index + 1) ? 'default' : 'ghost'
                    "
                    size="sm"
                    class="h-11 md:h-8"
                    :disabled="isDisabled(viewedYear, index + 1)"
                    :aria-pressed="isSelected(viewedYear, index + 1)"
                    :aria-label="`${name} ${viewedYear}`"
                    @click="chooseMonth(viewedYear, index + 1)"
                >
                    {{ name }}
                </Button>
            </div>
        </PopoverContent>
    </Popover>
</template>
