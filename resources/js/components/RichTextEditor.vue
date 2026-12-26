<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { EditorContent, useEditor } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import { Placeholder } from '@tiptap/extensions';
import { BoldIcon, ItalicIcon, ListIcon, ListOrderedIcon } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { normalizeInlineHtml } from '@/lib/rich-text';

/**
 * The one rich text box used across the app. It supports bold, italic,
 * bulleted and numbered lists, and line breaks — nothing else — and pasted
 * content is reduced to that set by the editor schema.
 *
 * The inline variant is used for a mistake correction: a single line that keeps
 * only bold and italic, where Enter confirms instead of starting a new line.
 */
const props = withDefaults(
    defineProps<{
        modelValue: string;
        /** Used for the toolbar label and for screen readers. */
        label: string;
        id?: string;
        placeholder?: string;
        variant?: 'full' | 'inline';
        /** AI Mode: the words are the AI's, so they read as they stand. */
        locked?: boolean;
    }>(),
    { id: undefined, placeholder: '', variant: 'full', locked: false },
);

const emit = defineEmits<{
    (event: 'update:modelValue', value: string): void;
}>();

const isInline = computed(() => props.variant === 'inline');

/** Tiptap does not re-render on its own, so the toolbar reflects state here. */
const active = reactive({
    bold: false,
    italic: false,
    bulletList: false,
    orderedList: false,
});

const editor = useEditor({
    extensions: [
        StarterKit.configure({
            // Nothing outside the small supported formatting set.
            blockquote: false,
            code: false,
            codeBlock: false,
            heading: false,
            horizontalRule: false,
            link: false,
            strike: false,
            underline: false,
            // A correction is one line: it holds no lists and no line breaks.
            ...(isInline.value
                ? {
                      bulletList: false,
                      orderedList: false,
                      listItem: false,
                      hardBreak: false,
                  }
                : {}),
        }),
        Placeholder.configure({
            placeholder: () => props.placeholder,
        }),
    ],
    content: props.modelValue,
    editable: !props.locked,
    editorProps: {
        attributes: {
            id: props.id ?? '',
            'aria-label': props.label,
            'aria-multiline': isInline.value ? 'false' : 'true',
            'aria-readonly': props.locked ? 'true' : 'false',
            tabindex: '0',
            class: isInline.value
                ? 'min-h-9 px-3 py-2 text-sm outline-none'
                : 'min-h-28 px-3 py-2 text-sm outline-none',
        },
        handleKeyDown: (_view, event) => {
            // Enter confirms a correction instead of starting a new line.
            if (isInline.value && event.key === 'Enter') {
                event.preventDefault();
                (event.target as HTMLElement | null)?.blur();

                return true;
            }

            return false;
        },
        handlePaste: (view, event) => {
            if (!isInline.value) {
                return false;
            }

            const text = event.clipboardData?.getData('text/plain');

            if (!text) {
                return false;
            }

            event.preventDefault();
            view.dispatch(
                view.state.tr.insertText(text.replaceAll(/\s*\n+\s*/gu, ' ')),
            );

            return true;
        },
    },
    onCreate: () => syncActiveFormats(),
    onSelectionUpdate: () => syncActiveFormats(),
    onTransaction: () => syncActiveFormats(),
    onUpdate: ({ editor }) =>
        emit('update:modelValue', htmlFromEditor(editor.getHTML())),
});

function htmlFromEditor(html: string): string {
    return isInline.value ? normalizeInlineHtml(html) : html;
}

// Tiptap bakes these attributes in when the editor is created, so a reused
// instance keeps the id of the card it first opened on. The guided steps reuse
// one editor across cards, and labels, speak buttons and focus all point at the
// id, so it follows the card the step is now on.
watch(
    () => [props.id, props.label] as const,
    () => {
        const dom = editor.value?.view.dom;

        if (!dom) {
            return;
        }

        dom.setAttribute('id', props.id ?? '');
        dom.setAttribute('aria-label', props.label);
    },
);

function syncActiveFormats(): void {
    const instance = editor.value;

    if (!instance) {
        return;
    }

    active.bold = instance.isActive('bold');
    active.italic = instance.isActive('italic');
    active.bulletList = instance.isActive('bulletList');
    active.orderedList = instance.isActive('orderedList');
}

/** Keep a locked box readable and focusable, but not writable. */
function syncLocked(): void {
    const instance = editor.value;

    if (!instance) {
        return;
    }

    instance.setEditable(!props.locked, false);
    instance.view.dom.setAttribute(
        'aria-readonly',
        props.locked ? 'true' : 'false',
    );
}

watch([() => props.locked, editor], syncLocked, { immediate: true });

watch(
    () => props.modelValue,
    (value) => {
        const instance = editor.value;

        if (
            !instance ||
            htmlFromEditor(value) === htmlFromEditor(instance.getHTML())
        ) {
            return;
        }

        instance.commands.setContent(value === '' ? '<p></p>' : value, {
            emitUpdate: false,
        });
    },
);

function toggleBold(): void {
    editor.value?.chain().focus().toggleBold().run();
}

function toggleItalic(): void {
    editor.value?.chain().focus().toggleItalic().run();
}

function toggleBulletList(): void {
    editor.value?.chain().focus().toggleBulletList().run();
}

function toggleOrderedList(): void {
    editor.value?.chain().focus().toggleOrderedList().run();
}
</script>

<template>
    <div
        class="rich-text-editor overflow-hidden rounded-lg border border-input transition-colors focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/50 dark:bg-input/30"
        :class="props.locked ? 'bg-muted/20' : 'bg-transparent'"
    >
        <!-- The inline variant has no toolbar: a correction is short and
            formatting is available via keyboard shortcuts. -->
        <div
            v-if="!isInline && !props.locked"
            role="toolbar"
            :aria-label="`${label} formatting`"
            class="flex flex-wrap items-center gap-0.5 border-b border-input/60 bg-muted/40 p-1"
        >
            <Button
                type="button"
                :variant="active.bold ? 'secondary' : 'ghost'"
                size="icon"
                class="size-9"
                :disabled="!editor"
                aria-label="Bold"
                :aria-pressed="active.bold"
                @mousedown.prevent="toggleBold"
            >
                <BoldIcon aria-hidden="true" />
            </Button>

            <Button
                type="button"
                :variant="active.italic ? 'secondary' : 'ghost'"
                size="icon"
                class="size-9"
                :disabled="!editor"
                aria-label="Italic"
                :aria-pressed="active.italic"
                @mousedown.prevent="toggleItalic"
            >
                <ItalicIcon aria-hidden="true" />
            </Button>

            <Button
                type="button"
                :variant="active.bulletList ? 'secondary' : 'ghost'"
                size="icon"
                class="size-9"
                :disabled="!editor"
                aria-label="Bulleted list"
                :aria-pressed="active.bulletList"
                @mousedown.prevent="toggleBulletList"
            >
                <ListIcon aria-hidden="true" />
            </Button>

            <Button
                type="button"
                :variant="active.orderedList ? 'secondary' : 'ghost'"
                size="icon"
                class="size-9"
                :disabled="!editor"
                aria-label="Numbered list"
                :aria-pressed="active.orderedList"
                @mousedown.prevent="toggleOrderedList"
            >
                <ListOrderedIcon aria-hidden="true" />
            </Button>
        </div>

        <EditorContent
            :editor="editor"
            :class="
                isInline
                    ? '[&_.ProseMirror]:break-words [&_p]:my-0'
                    : '[&_.ProseMirror]:break-words [&_li]:my-0.5 [&_ol]:my-1 [&_ol]:list-decimal [&_ol]:pl-5 [&_p]:my-1 [&_p:first-child]:mt-0 [&_p:has(+ul)]:mt-3 [&_p:last-child]:mb-0 [&_ul]:my-1 [&_ul]:list-disc [&_ul]:pl-5'
            "
        />
    </div>
</template>

<style>
.rich-text-editor .tiptap p.is-editor-empty:first-child::before {
    content: attr(data-placeholder);
    color: var(--muted-foreground);
    float: left;
    height: 0;
    pointer-events: none;
}
</style>
