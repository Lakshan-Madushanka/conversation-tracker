<script setup lang="ts">
import { computed } from 'vue';
import MonthPicker from '@/components/finance/MonthPicker.vue';
import YearPicker from '@/components/finance/YearPicker.vue';
import type { FinancePeriod, FinanceSelection } from '@/types';

const props = defineProps<{
    period: FinancePeriod;
    selection: FinanceSelection;
}>();

const emit = defineEmits<{
    (event: 'change', selection: FinanceSelection): void;
}>();

const now = new Date();
const currentMonth = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
const currentYear = String(now.getFullYear());

function addMonths(key: string, delta: number): string {
    const [year, month] = key.split('-').map(Number);
    const date = new Date(Date.UTC(year, month - 1 + delta, 1));

    return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, '0')}`;
}

function earliestKey(first: string, second: string): string {
    return first < second ? first : second;
}

const monthValue = computed(() =>
    'month' in props.selection ? props.selection.month : currentMonth,
);

const fromMonthValue = computed(() =>
    'from_month' in props.selection ? props.selection.from_month : currentMonth,
);

const toMonthValue = computed(() =>
    'to_month' in props.selection ? props.selection.to_month : currentMonth,
);

const fromYearValue = computed(() =>
    'from_year' in props.selection ? props.selection.from_year : currentYear,
);

const toYearValue = computed(() =>
    'to_year' in props.selection ? props.selection.to_year : currentYear,
);

const weekFromMin = computed(() => addMonths(toMonthValue.value, -23));
const weekToMax = computed(() =>
    earliestKey(addMonths(fromMonthValue.value, 23), currentMonth),
);

const yearFromMin = computed(() => String(Number(toYearValue.value) - 9));
const yearToMax = computed(() =>
    String(Math.min(Number(fromYearValue.value) + 9, Number(currentYear))),
);

function changeDayMonth(value: string): void {
    emit('change', { month: value });
}

function changeFromMonth(value: string): void {
    emit('change', { from_month: value, to_month: toMonthValue.value });
}

function changeToMonth(value: string): void {
    emit('change', { from_month: fromMonthValue.value, to_month: value });
}

function changeFromYear(value: string): void {
    emit('change', { from_year: value, to_year: toYearValue.value });
}

function changeToYear(value: string): void {
    emit('change', { from_year: fromYearValue.value, to_year: value });
}
</script>

<template>
    <div class="flex flex-col gap-3 md:flex-row md:flex-wrap md:items-end">
        <div v-if="props.period === 'day'" class="grid gap-1.5">
            <span class="text-xs font-medium text-muted-foreground">
                Month
            </span>
            <MonthPicker
                :model-value="monthValue"
                :max="currentMonth"
                label="Month"
                @update:model-value="changeDayMonth"
            />
        </div>

        <template v-else-if="props.period === 'week'">
            <div class="grid gap-1.5">
                <span class="text-xs font-medium text-muted-foreground">
                    From month
                </span>
                <MonthPicker
                    :model-value="fromMonthValue"
                    :min="weekFromMin"
                    :max="toMonthValue"
                    label="From month"
                    @update:model-value="changeFromMonth"
                />
            </div>

            <div class="grid gap-1.5">
                <span class="text-xs font-medium text-muted-foreground">
                    To month
                </span>
                <MonthPicker
                    :model-value="toMonthValue"
                    :min="fromMonthValue"
                    :max="weekToMax"
                    label="To month"
                    @update:model-value="changeToMonth"
                />
            </div>
        </template>

        <template v-else>
            <div class="grid gap-1.5">
                <span class="text-xs font-medium text-muted-foreground">
                    From year
                </span>
                <YearPicker
                    :model-value="fromYearValue"
                    :min="yearFromMin"
                    :max="toYearValue"
                    label="From year"
                    @update:model-value="changeFromYear"
                />
            </div>

            <div class="grid gap-1.5">
                <span class="text-xs font-medium text-muted-foreground">
                    To year
                </span>
                <YearPicker
                    :model-value="toYearValue"
                    :min="fromYearValue"
                    :max="yearToMax"
                    label="To year"
                    @update:model-value="changeToYear"
                />
            </div>
        </template>
    </div>
</template>
