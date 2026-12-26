<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import {
    AlertCircleIcon,
    CheckIcon,
    ChevronDownIcon,
    ChevronUpIcon,
    CopyIcon,
    LoaderCircleIcon,
    SparklesIcon,
    UploadIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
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
    buildAiQuestionPrompt,
    parseAndValidateAiQuestionResponses,
    type AiTopicUpdate,
    type MappedQuestionFields,
} from '@/lib/ai-session-template';

const props = defineProps<{
    open: boolean;
    uid: string;
}>();

const emit = defineEmits<{
    (event: 'update:open', value: boolean): void;
    (
        event: 'apply',
        fields: MappedQuestionFields,
        topicUpdate?: AiTopicUpdate,
    ): void;
    (
        event: 'applyMany',
        items: MappedQuestionFields[],
        topicUpdate?: AiTopicUpdate,
    ): void;
}>();

const generatedPrompt = ref('');
const promptOpen = ref(false);
const responseOpen = ref(true);
const copyStatus = ref<'idle' | 'copied' | 'failed'>('idle');
const copyMessage = ref('');
const responseText = ref('');
const uploadedFileName = ref('');
const fileInputRef = ref<HTMLInputElement | null>(null);
const isApplying = ref(false);
const errorMessage = ref('');

const LONG_RESPONSE_CHAR_THRESHOLD = 500;
const LONG_RESPONSE_LINE_THRESHOLD = 6;

const canGenerateFields = computed(
    () => responseText.value.trim().length > 0 && !isApplying.value,
);

const canCollapseResponse = computed(() => isLongResponse(responseText.value));
const responseCharacterCount = computed(() => responseText.value.length);

function clearResponse(): void {
    responseText.value = '';
    uploadedFileName.value = '';
    errorMessage.value = '';
    responseOpen.value = true;
}

function isLongResponse(value: string): boolean {
    return (
        value.length > LONG_RESPONSE_CHAR_THRESHOLD ||
        value.split(/\r?\n/).length > LONG_RESPONSE_LINE_THRESHOLD
    );
}

let responsePastePending = false;

function handleResponsePaste(): void {
    responsePastePending = true;
}

function handleResponseInput(event: Event): void {
    errorMessage.value = '';
    uploadedFileName.value = '';

    if (!responsePastePending) {
        return;
    }

    responsePastePending = false;

    const value = (event.target as HTMLTextAreaElement).value;
    responseOpen.value = !isLongResponse(value);
}

const promptTextareaId = computed(() => `ai-prompt-${props.uid}`);
const responseTextareaId = computed(() => `ai-response-${props.uid}`);

async function generateAndCopyPrompt(): Promise<void> {
    const prompt = buildAiQuestionPrompt();

    generatedPrompt.value = prompt;
    copyStatus.value = 'idle';
    copyMessage.value = '';

    try {
        if (
            typeof navigator === 'undefined' ||
            !navigator.clipboard ||
            typeof navigator.clipboard.writeText !== 'function'
        ) {
            throw new Error('Clipboard API unavailable');
        }

        await navigator.clipboard.writeText(prompt);
        copyStatus.value = 'copied';
        copyMessage.value =
            'Prompt copied to your clipboard. Paste it into your AI tool.';
    } catch {
        copyStatus.value = 'failed';
        promptOpen.value = true;
        copyMessage.value =
            'Could not copy automatically. Select the prompt text below and copy it manually.';
    }
}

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
        responseOpen.value = !isLongResponse(responseText.value);
    } catch {
        errorMessage.value =
            'Could not read the selected file. Please check the file and try again.';
    } finally {
        input.value = '';
    }
}

async function generateFields(): Promise<void> {
    if (!canGenerateFields.value) {
        return;
    }

    errorMessage.value = '';
    isApplying.value = true;

    try {
        await nextTick();
        const result = parseAndValidateAiQuestionResponses(responseText.value);

        if (!result.ok) {
            errorMessage.value = result.error;
            responseOpen.value = true;

            return;
        }

        if (result.data.length === 1) {
            emit('apply', result.data[0]!, result.topicUpdate);
            emit('update:open', false);
            toast.success('1 question populated from AI response.');
        } else {
            emit('applyMany', result.data, result.topicUpdate);
            emit('update:open', false);
            toast.success(
                `${result.data.length} questions populated from AI response.`,
            );
        }
    } finally {
        isApplying.value = false;
    }
}
</script>

<template>
    <Dialog :open="props.open" @update:open="emit('update:open', $event)">
        <DialogContent
            class="max-h-[85vh] overflow-y-auto sm:max-w-2xl"
            data-ai-template-dialog
        >
            <DialogHeader>
                <DialogTitle class="flex items-center gap-1.5">
                    <SparklesIcon class="size-4" aria-hidden="true" />
                    AI-Assisted Creation
                </DialogTitle>
                <DialogDescription>
                    Copy the prompt into ChatGPT, Gemini, or Claude, answer the
                    role-play question, then upload the downloaded
                    question-N.json or conversation.json file, or paste its
                    contents below.
                </DialogDescription>
            </DialogHeader>

            <div class="space-y-4">
                <div class="space-y-2">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <label
                            :for="promptTextareaId"
                            class="text-xs font-medium"
                        >
                            1. Generate and copy prompt
                        </label>

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            data-ai-generate-prompt
                            @click="generateAndCopyPrompt"
                        >
                            <CheckIcon
                                v-if="copyStatus === 'copied'"
                                aria-hidden="true"
                            />
                            <CopyIcon v-else aria-hidden="true" />
                            {{
                                copyStatus === 'copied'
                                    ? 'Copied — Copy Again'
                                    : 'Generate & Copy Prompt'
                            }}
                        </Button>
                    </div>

                    <Collapsible v-model:open="promptOpen" class="space-y-2">
                        <CollapsibleTrigger as-child>
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7 gap-1 px-2 text-xs text-muted-foreground"
                                data-ai-prompt-toggle
                            >
                                <ChevronUpIcon
                                    v-if="promptOpen"
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                <ChevronDownIcon
                                    v-else
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{ promptOpen ? 'Hide prompt' : 'View prompt' }}
                            </Button>
                        </CollapsibleTrigger>

                        <CollapsibleContent>
                            <Textarea
                                :id="promptTextareaId"
                                :model-value="generatedPrompt"
                                readonly
                                rows="5"
                                class="font-mono text-xs"
                                placeholder='Click "Generate &amp; Copy Prompt" to create the English role-play prompt…'
                                aria-label="Generated AI prompt"
                                data-ai-prompt-textarea
                            />
                        </CollapsibleContent>
                    </Collapsible>

                    <p
                        v-if="copyStatus === 'copied'"
                        role="status"
                        class="text-xs font-medium text-emerald-700 dark:text-emerald-400"
                        data-ai-copy-status
                    >
                        {{ copyMessage }}
                    </p>
                    <p
                        v-else-if="copyStatus === 'failed'"
                        role="alert"
                        class="text-xs font-medium text-amber-700 dark:text-amber-400"
                        data-ai-copy-status
                    >
                        {{ copyMessage }}
                    </p>
                </div>

                <div class="space-y-2">
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <label
                            :for="responseTextareaId"
                            class="text-xs font-medium"
                        >
                            2. Paste AI response or upload JSON
                        </label>

                        <input
                            ref="fileInputRef"
                            type="file"
                            accept=".json,application/json"
                            class="sr-only"
                            data-ai-upload-input
                            @change="handleFileUpload"
                        />

                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            data-ai-upload-button
                            @click="triggerFileUpload"
                        >
                            <UploadIcon aria-hidden="true" />
                            Upload JSON
                        </Button>
                    </div>

                    <p
                        v-if="uploadedFileName !== ''"
                        role="status"
                        class="text-xs text-muted-foreground"
                        data-ai-upload-status
                    >
                        Loaded
                        <span class="font-medium">{{ uploadedFileName }}</span
                        >. Click &ldquo;Generate Fields&rdquo; to apply.
                    </p>

                    <Collapsible v-model:open="responseOpen" class="space-y-2">
                        <div
                            v-if="canCollapseResponse && !responseOpen"
                            role="status"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-success-border bg-success-muted px-3 py-2 text-xs text-success-foreground"
                            data-ai-response-summary
                        >
                            <span class="flex items-center gap-1.5 font-medium">
                                <CheckIcon
                                    class="size-3.5 shrink-0 text-success"
                                    aria-hidden="true"
                                />
                                Response ready — {{ responseCharacterCount }}
                                characters. Collapsed so the buttons stay in
                                view.
                            </span>
                            <span class="flex items-center gap-1">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="h-7 gap-1"
                                    data-ai-response-toggle
                                    @click="responseOpen = true"
                                >
                                    <ChevronDownIcon
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />
                                    Show response
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    class="h-7 text-muted-foreground"
                                    data-ai-response-clear
                                    @click="clearResponse"
                                >
                                    Clear
                                </Button>
                            </span>
                        </div>

                        <CollapsibleTrigger
                            v-if="canCollapseResponse && responseOpen"
                            as-child
                        >
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-7 gap-1 px-2 text-xs text-muted-foreground"
                                data-ai-response-toggle
                            >
                                <ChevronUpIcon
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                Collapse pasted response
                            </Button>
                        </CollapsibleTrigger>

                        <CollapsibleContent>
                            <Textarea
                                :id="responseTextareaId"
                                v-model="responseText"
                                rows="6"
                                class="font-mono text-xs"
                                placeholder="Paste the contents of question-N.json or conversation.json…"
                                aria-label="AI JSON response"
                                data-ai-response-textarea
                                @paste="handleResponsePaste"
                                @input="handleResponseInput"
                            />
                        </CollapsibleContent>
                    </Collapsible>

                    <Alert
                        v-if="errorMessage !== ''"
                        variant="destructive"
                        role="alert"
                        data-ai-response-error
                    >
                        <AlertCircleIcon class="size-4" aria-hidden="true" />
                        <AlertDescription>{{ errorMessage }}</AlertDescription>
                    </Alert>
                </div>
            </div>

            <DialogFooter>
                <DialogClose as-child>
                    <Button type="button" variant="outline">Cancel</Button>
                </DialogClose>

                <Button
                    type="button"
                    :disabled="!canGenerateFields"
                    data-ai-generate-fields
                    @click="generateFields"
                >
                    <LoaderCircleIcon
                        v-if="isApplying"
                        class="animate-spin"
                        aria-hidden="true"
                    />
                    <SparklesIcon v-else aria-hidden="true" />
                    {{ isApplying ? 'Generating fields…' : 'Generate Fields' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
