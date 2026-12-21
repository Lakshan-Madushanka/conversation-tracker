import type { VariantProps } from 'class-variance-authority'
import { cva } from 'class-variance-authority'

export { default as Alert } from './Alert.vue'
export { default as AlertAction } from './AlertAction.vue'
export { default as AlertDescription } from './AlertDescription.vue'
export { default as AlertTitle } from './AlertTitle.vue'

export const alertVariants = cva(
  'group/alert relative grid w-full gap-1 rounded-lg border px-3.5 py-3 text-left text-sm transition-colors has-data-[slot=alert-action]:pr-12 has-[>svg]:grid-cols-[auto_1fr] has-[>svg]:gap-x-3 *:[svg]:row-span-2 *:[svg]:translate-y-0.5 *:[svg]:shrink-0 *:[svg]:text-current *:[svg:not([class*=size-])]:size-4',
  {
    variants: {
      variant: {
        default:
          'border-border bg-card text-card-foreground *:data-[slot=alert-description]:text-muted-foreground',
        info:
          'border-info-border bg-info-muted text-info-foreground *:[svg]:text-info *:data-[slot=alert-description]:text-info-foreground/90',
        success:
          'border-success-border bg-success-muted text-success-foreground *:[svg]:text-success *:data-[slot=alert-description]:text-success-foreground/90',
        warning:
          'border-warning-border bg-warning-muted text-warning-foreground *:[svg]:text-warning *:data-[slot=alert-description]:text-warning-foreground/90',
        error:
          'border-destructive-border bg-destructive-muted text-destructive *:[svg]:text-destructive *:data-[slot=alert-description]:text-destructive/90',
        destructive:
          'border-destructive-border bg-destructive-muted text-destructive *:[svg]:text-destructive *:data-[slot=alert-description]:text-destructive/90',
      },
    },
    defaultVariants: {
      variant: 'default',
    },
  },
)

export type AlertVariants = VariantProps<typeof alertVariants>
