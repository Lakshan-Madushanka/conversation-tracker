<script lang="ts" setup>
// Sonner ships its own stylesheet, which is what fixes the toaster to the
// corner asked for and gives every toast its shape. Without it the list falls
// into the page flow, so keep this import with the component that needs it.
import 'vue-sonner/style.css'

import type { ToasterProps } from 'vue-sonner'

import {
  CircleCheckIcon,
  InfoIcon,
  Loader2Icon,
  OctagonXIcon,
  TriangleAlertIcon,
  XIcon,
} from '@lucide/vue'
import { reactiveOmit } from '@vueuse/core'
import { cn } from 'cn'
import { Toaster as Sonner } from 'vue-sonner'

const props = defineProps<ToasterProps>()
const delegatedProps = reactiveOmit(props, 'class', 'toastOptions')
</script>

<template>
  <Sonner
    :class="cn('toaster group', props.class)"
    :style="{
      '--normal-bg': 'var(--popover)',
      '--normal-text': 'var(--popover-foreground)',
      '--normal-border': 'var(--border)',
      '--success-bg': 'var(--success-muted)',
      '--success-border': 'var(--success-border)',
      '--success-text': 'var(--success-foreground)',
      '--info-bg': 'var(--info-muted)',
      '--info-border': 'var(--info-border)',
      '--info-text': 'var(--info-foreground)',
      '--warning-bg': 'var(--warning-muted)',
      '--warning-border': 'var(--warning-border)',
      '--warning-text': 'var(--warning-foreground)',
      '--error-bg': 'var(--destructive-muted)',
      '--error-border': 'var(--destructive-border)',
      '--error-text': 'var(--destructive)',
      '--border-radius': 'var(--radius-lg)',
      '--gray2': 'hsl(var(--popover) / 0.9)',
      '--gray3': 'var(--border)',
      '--gray4': 'var(--border)',
      '--gray5': 'var(--border)',
      '--gray12': 'var(--popover-foreground)',
    }"
    :toast-options="props.toastOptions ?? {
      classes: {
        toast: 'rounded-xl shadow-lg border',
        title: 'font-medium text-sm',
        description: 'text-xs opacity-90',
        closeButton: 'cursor-pointer border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
      },
    }"
    v-bind="delegatedProps"
  >
    <template #success-icon>
      <CircleCheckIcon class="size-4 text-success" />
    </template>
    <template #info-icon>
      <InfoIcon class="size-4 text-info" />
    </template>
    <template #warning-icon>
      <TriangleAlertIcon class="size-4 text-warning" />
    </template>
    <template #error-icon>
      <OctagonXIcon class="size-4 text-destructive" />
    </template>
    <template #loading-icon>
      <div>
        <Loader2Icon class="size-4 animate-spin text-muted-foreground" />
      </div>
    </template>
    <template #close-icon>
      <XIcon class="size-4" />
    </template>
  </Sonner>
</template>
