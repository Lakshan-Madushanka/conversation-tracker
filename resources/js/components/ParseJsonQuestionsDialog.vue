<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    AlertCircleIcon,
    BracesIcon,
    ChevronDownIcon,
    ChevronUpIcon,
    UploadIcon,
} from '@lucide/vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import {
    filterDuplicateQuestions,
    parseAndValidateQuestionImportJson,
    resolveImportedTopic,
    type QuestionJsonImportResult,
} from '@/lib/ai-session-template';

const props = withDefaults(
    defineProps<{
        open: boolean;
        uid: string;
        /** `many` parses a session export; `single` accepts one question. */
        mode?: 'many' | 'single';
        /** The question_html values already in the session, for duplicate checks. */
        existingQuestionHtmls?: readonly string[];
        /** The session topic, filled only when it is still empty. */
        currentTopic?: string;
    }>(),
    {
        mode: 'many',
        existingQuestionHtmls: () => [],
        currentTopic: '',
    },
);

const emit = defineEmits<{
    (event: 'update:open', value: boolean): void;
    (event: 'apply', result: QuestionJsonImportResult): void;
}>();

const inputOpen = ref(true);
const formatOpen = ref(false);
const responseText = ref('');
const uploadedFileName = ref('');
const fileInputRef = ref<HTMLInputElement | null>(null);
const errorMessage = ref('');

const isSingle = computed(() => props.mode === 'single');
const canParse = computed(() => responseText.value.trim().length > 0);
const textareaId = computed(() => `parse-json-input-${props.uid}`);

const formatExample = computed(() =>
    JSON.stringify(
        {
            topic: 'Airport check-in',
            topic_tag: 'new',
            questions: [
                {
                    question_html: 'What would you like to do first?',
                    answer_html: 'I would like to check in my bag.',
                    feedback_html:
                        'Good start. Use "check in" as a phrasal verb.',
                    feedback: {
                        mistake: [],
                        vocabulary: [],
                        phrase: [],
                        grammar_note: [],
                        natural_version:
                            'I would like to check in my bag first.',
                    },
                },
            ],
        },
        null,
        4,
    ),
);

watch(
    () => props.open,
    (open) => {
        errorMessage.value = '';
        inputOpen.value = true;
        formatOpen.value = false;

        if (!open) {
            responseText.value = '';
            uploadedFileName.value = '';
        }
    },
);

watch(responseText, () => {
    errorMessage.value = '';
});

function triggerFileUpload(): void {
    fileInputRef.value?.click();
}

async function handleFileUpload(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (!file) {
        return;
    }

    errorMessage.value = '';
    uploadedFileName.value = '';

    try {
        responseText.value = await file.text();
        uploadedFileName.value = file.name;
        inputOpen.value = true;
    } catch {
        errorMessage.value =
            'Could not read the selected file. Please check the file and try again.';
    } finally {
        input.value = '';
    }
}

function parseJson(): void {
    if (!canParse.value) {
        return;
    }

    errorMessage.value = '';

    const result = parseAndValidateQuestionImportJson(
        responseText.value,
        isSingle.value,
    );

    if (!result.ok) {
        errorMessage.value = result.error;

        return;
    }

    const topicResult = resolveImportedTopic(
        props.currentTopic,
        result.topicUpdate,
    );

    if (!topicResult.ok) {
        errorMessage.value = topicResult.error;

        return;
    }

    const filtered = filterDuplicateQuestions(
        result.data,
        props.existingQuestionHtmls,
    );

    if (filtered.items.length === 0) {
        errorMessage.value = isSingle.value
            ? 'This question already exists in this session, so nothing was added.'
            : 'Every question in this JSON already exists in this session, so nothing was added.';

        return;
    }

    const payload: QuestionJsonImportResult = {
        items: filtered.items,
        skippedDuplicates: filtered.skippedDuplicates,
        ...(topicResult.topicUpdate !== undefined
            ? { topicUpdate: topicResult.topicUpdate }
            : {}),
    };

    emit('apply', payload);
    responseText.value = '';
    uploadedFileName.value = '';
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="props.open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="max-h-[85vh] overflow-y-auto sm:max-w-2xl"
            data-parse-json-dialog
        >
            <DialogHeader>
                <DialogTitle class="flex items-center gap-1.5">
                    <BracesIcon class="size-4" aria-hidden="true" />
                    {{
                        isSingle
                            ? 'Parse Question from JSON'
                            : 'Parse from JSON'
                    }}
                </DialogTitle>
                <DialogDescription>
                    {{
                        isSingle
                            ? 'Paste or upload one question as JSON. Existing questions are skipped automatically.'
                            : 'Paste or upload questions as JSON. Existing questions are skipped automatically and the topic is filled only when the session has none.'
                    }}
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4">
                <Collapsible v-model:open="inputOpen" class="space-y-2">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <CollapsibleTrigger as-child>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7 gap-1 px-2 text-xs text-muted-foreground"
                                data-parse-json-input-toggle
                            >
                                <ChevronUpIcon
                                    v-if="inputOpen"
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <ChevronDownIcon
                                    v-else
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{
                                    inputOpen
                                        ? 'Hide JSON input'
                                        : 'Show JSON input'
                                }}
                            </Button>
                        </CollapsibleTrigger>

                        <div class="flex items-center gap-2">
                            <input
                                ref="fileInputRef"
                                type="file"
                                accept=".json,application/json"
                                class="sr-only"
                                data-parse-json-upload-input
                                @change="handleFileUpload"
                            />

                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                data-parse-json-upload-button
                                @click="triggerFileUpload"
                            >
                                <UploadIcon aria-hidden="true" />
                                Upload JSON
                            </Button>
                        </div>
                    </div>

                    <p
                        v-if="uploadedFileName !== ''"
                        role="status"
                        class="text-xs text-muted-foreground"
                        data-parse-json-upload-status
                    >
                        Loaded
                        <span class="font-medium">{{ uploadedFileName }}</span
                        >. Click &ldquo;Parse JSON&rdquo; to apply.
                    </p>

                    <CollapsibleContent class="space-y-1.5">
                        <label :for="textareaId" class="text-xs font-medium">
                            JSON
                        </label>
                        <Textarea
                            :id="textareaId"
                            v-model="responseText"
                            rows="8"
                            class="max-h-64 overflow-y-auto font-mono text-xs"
                            :placeholder="
                                isSingle
                                    ? 'Paste one question as a JSON object or session export…'
                                    : 'Paste the JSON export with one or more questions…'
                            "
                            aria-label="JSON input"
                            data-parse-json-textarea
                            @input="uploadedFileName = ''"
                        />
                    </CollapsibleContent>
                </Collapsible>

                <Collapsible v-model:open="formatOpen" class="space-y-2">
                    <CollapsibleTrigger as-child>
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="h-7 gap-1 px-2 text-xs text-muted-foreground"
                            data-parse-json-format-toggle
                        >
                            <ChevronUpIcon
                                v-if="formatOpen"
                                class="size-3.5"
                                aria-hidden="true"
                            />
                            <ChevronDownIcon
                                v-else
                                class="size-3.5"
                                aria-hidden="true"
                            />
                            {{
                                formatOpen
                                    ? 'Hide expected JSON format'
                                    : 'View expected JSON format'
                            }}
                        </Button>
                    </CollapsibleTrigger>

                    <CollapsibleContent class="space-y-2">
                        <p class="text-xs text-muted-foreground">
                            {{
                                isSingle
                                    ? 'Use the session export shape with exactly one question, or paste just the question object from inside "questions".'
                                    : 'Use the same export shape as AI Template: topic, topic_tag, and a questions array.'
                            }}
                        </p>
                        <pre
                            class="max-h-60 overflow-auto rounded-md border bg-muted/40 p-3 font-mono text-xs whitespace-pre"
                            data-parse-json-format
                            >{{ formatExample }}</pre>
                    </CollapsibleContent>
                </Collapsible>

                <Alert
                    v-if="errorMessage !== ''"
                    variant="destructive"
                    role="alert"
                    data-parse-json-error
                >
                    <AlertCircleIcon class="size-4" aria-hidden="true" />
                    <AlertDescription>{{ errorMessage }}</AlertDescription>
                </Alert>
            </div>

            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="outline">Cancel</Button>
                </DialogClose>

                <Button
                    type="button"
                    :disabled="!canParse"
                    data-parse-json-submit
                    @click="parseJson"
                >
                    <BracesIcon aria-hidden="true" />
                    Parse JSON
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
