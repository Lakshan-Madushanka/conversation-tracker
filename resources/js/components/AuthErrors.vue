<script setup lang="ts">
import { CircleAlertIcon } from '@lucide/vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

defineProps<{
    /** The form's field errors, shown together so a screen reader reads them once. */
    errors: Record<string, string>;
}>();
</script>

<template>
    <Alert v-if="Object.keys(errors).length > 0" variant="destructive">
        <CircleAlertIcon aria-hidden="true" />
        <AlertTitle>Please check the form</AlertTitle>
        <AlertDescription>
            <ul class="mt-1 list-disc space-y-1 pl-4">
                <li v-for="(message, field) in errors" :key="field">
                    {{ message }}
                </li>
            </ul>
        </AlertDescription>
    </Alert>
</template>
