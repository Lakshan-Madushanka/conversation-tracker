import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vite-plus/test';
import { Alert, alertVariants } from '@/components/ui/alert';
import type { AlertVariants } from '@/components/ui/alert';

type Variant = NonNullable<AlertVariants['variant']>;

/**
 * The severity tints the notification surfaces rely on, alongside the two
 * variants the app already used. A missing tint would quietly make an error read
 * like a note, and a changed one would restyle every pinned alert at once.
 */
const variants: Array<[Variant, RegExp[]]> = [
    ['default', [/bg-card/, /text-card-foreground/]],
    ['destructive', [/bg-card/, /text-destructive/]],
    [
        'success',
        [
            /border-emerald-200/,
            /bg-emerald-50/,
            /text-emerald-700/,
            /dark:bg-emerald-950/,
            /dark:text-emerald-300/,
        ],
    ],
    [
        'warning',
        [
            /border-amber-200/,
            /bg-amber-50/,
            /text-amber-700/,
            /dark:bg-amber-950/,
            /dark:text-amber-300/,
        ],
    ],
    [
        'error',
        [
            /border-rose-200/,
            /bg-rose-50/,
            /text-destructive/,
            /dark:bg-rose-950/,
            /dark:text-rose-300/,
        ],
    ],
];

describe('the alert variants', () => {
    it.each(variants)(
        'styles %s with its own tint and foreground',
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
