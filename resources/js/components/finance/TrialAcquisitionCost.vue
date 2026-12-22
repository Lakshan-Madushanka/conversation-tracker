<script setup lang="ts">
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatCurrency, formatDollarCurrency } from '@/lib/format';

defineProps<{
    cents: number;
    currency: string;
    dollars?: string;
    credits?: string;
}>();
</script>

<template>
    <Card>
        <CardHeader>
            <CardTitle>Trial AI cost</CardTitle>
        </CardHeader>
        <CardContent>
            <p class="text-2xl font-semibold tabular-nums">
                {{
                    dollars
                        ? formatDollarCurrency(dollars, currency)
                        : formatCurrency(cents, currency)
                }}
            </p>
            <p class="mt-1 text-xs text-muted-foreground">
                Provider cost for trials, included in outcome. Today’s usage
                updates on refresh.
            </p>
            <p
                v-if="credits !== undefined"
                class="mt-1 text-xs text-muted-foreground"
            >
                {{
                    new Intl.NumberFormat(undefined, {
                        maximumFractionDigits: 6,
                    }).format(Number(credits))
                }}
                trial credits used
            </p>
        </CardContent>
    </Card>
</template>
