import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import { Alert, alertVariants } from '@/components/ui/alert';
import type { AlertVariants } from '@/components/ui/alert';

type Variant = NonNullable<AlertVariants['variant']>;

/**
 * The severity tints the notification surfaces rely on, alongside the neutral
 * and destructive variants. Every variant maps to shadcn/ui semantic design
 * tokens so light and dark themes stay consistent.
 */
const variants: Array<[Variant, RegExp[]]> = [
    ['default', [/border-border/, /bg-card/, /text-card-foreground/]],
    [
        'info',
        [/border-info-border/, /bg-info-muted/, /text-info-foreground/],
    ],
    [
        'destructive',
        [
            /border-destructive-border/,
            /bg-destructive-muted/,
            /text-destructive/,
        ],
    ],
    [
        'success',
        [
            /border-success-border/,
            /bg-success-muted/,
            /text-success-foreground/,
        ],
    ],
    [
        'warning',
        [
            /border-warning-border/,
            /bg-warning-muted/,
            /text-warning-foreground/,
        ],
    ],
    [
        'error',
        [
            /border-destructive-border/,
            /bg-destructive-muted/,
            /text-destructive/,
        ],
    ],
];

describe('the alert variants', () => {
    it.each(variants)(
        'styles %s with its own semantic tokens',
        (variant, patterns) => {
            const classes = mount(Alert, { props: { variant } }).attributes(
                'class',
            );

            for (const pattern of patterns) {
                expect(classes).toMatch(pattern);
            }

            expect(classes).toContain('rounded-lg');
        },
    );

    it('falls back to the plain card when no variant is given', () => {
        expect(mount(Alert).attributes('class')).toMatch(
            /bg-card text-card-foreground/,
        );
        expect(alertVariants()).toMatch(/bg-card text-card-foreground/);
    });
});
