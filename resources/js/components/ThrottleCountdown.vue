<script setup lang="ts">
defineProps<{
    /** Whether the wait is still running. */
    active: boolean;
    /** The visible seconds, kept out of the accessibility tree. */
    label: string;
}>();
</script>

<template>
    <!--
        The server already announced the message once. The ticking number is a
        convenience, so it is hidden from assistive technology and never a live
        region; a re-render does not talk over the form.
    -->
    <p v-if="active" aria-hidden="true" class="text-xs text-muted-foreground">
        {{ label }}
    </p>
</template>
