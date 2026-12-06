<script setup lang="ts">
defineProps<{
    /** Ties the message to its input through aria-describedby. */
    id: string;
    message?: string;
}>();
</script>

<template>
    <p v-if="message" :id="id" class="text-sm text-destructive">
        {{ message }}
    </p>
</template>
