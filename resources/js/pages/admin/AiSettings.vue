<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router, useForm, useHttp, usePage } from '@inertiajs/vue3';
import { CheckIcon, ChevronDownIcon, CpuIcon, PlusIcon } from '@lucide/vue';
import type { AcceptableValue } from 'reka-ui';
import { toast } from 'vue-sonner';
import PageHeader from '@/components/PageHeader.vue';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Command,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
} from '@/components/ui/command';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatAiRate, shortDate } from '@/lib/format';
import { index as aiSettingsIndex } from '@/routes/admin/aiSettings';
import {
    applyDefault as applyFeatureDefaults,
    update as updateFeatureSetting,
} from '@/routes/admin/aiSettings/features';
import {
    store as storeModel,
    test as testModel,
} from '@/routes/admin/aiSettings/models';
import { index as providerModelsIndex } from '@/routes/admin/aiSettings/providers/models';
import { store as storeModelRate } from '@/routes/admin/aiSettings/models/rates';
import { update as updateModelStatus } from '@/routes/admin/aiSettings/models/status';
import { update as updateAvatarDefault } from '@/routes/admin/avatar/default';

defineOptions({ layout: AppLayout });

/** One priced rate row as the screen shows it. */
interface AiModelRow {
    id: number;
    provider: string;
    model: string;
    display_name: string | null;
    input_rate: string;
    output_rate: string;
    cached_input_rate: string | null;
    is_active: boolean;
    effective_from: string;
}

/** A provider+model pair with its newest rate and the history behind it. */
interface AiModelPair {
    key: string;
    provider: string;
    model: string;
    display_name: string | null;
    active: boolean;
    used_by: string[];
    latest: AiModelRow;
    history: AiModelRow[];
}

interface FeatureSetting {
    provider: string;
    model: string;
    max_tokens: number;
    temperature: number | null;
}

interface FeatureRow {
    feature: string;
    label: string;
    setting: FeatureSetting | null;
    /** How many topics a suggestion is asked for, for the feature that counts. */
    topic_count: number | null;
}

interface SelectableModel {
    provider: string;
    model: string;
    label: string;
}

interface ProviderModel {
    id: string;
    name: string;
    input_rate: string | null;
    output_rate: string | null;
    cached_input_rate: string | null;
    max_tokens: number | null;
}

interface ProviderModelsResponse {
    models: ProviderModel[];
}

interface ModelTestResponse {
    ok: boolean;
    message: string;
}

/** An avatar style the installation can default new learners to. */
interface AvatarOption {
    value: string;
    label: string;
}

interface AvatarSettings {
    default: string;
    options: AvatarOption[];
}

const props = defineProps<{
    features: FeatureRow[];
    models: AiModelPair[];
    selectable: SelectableModel[];
    providers: string[];
    avatar: AvatarSettings;
    status?: string | null;
}>();

const page = usePage();
const statusFlash = ref<string | null>(props.status ?? null);

watch(
    () => page.props.flash,
    () => {
        statusFlash.value = props.status ?? null;
    },
);

/** One form per feature, seeded from its saved setting. */
const featureForms = props.features.map((feature) => ({
    feature: feature.feature,
    label: feature.label,
    showTopicCount: feature.topic_count !== null,
    form: useForm({
        provider:
            feature.setting?.provider ?? props.selectable[0]?.provider ?? '',
        model: feature.setting?.model ?? props.selectable[0]?.model ?? '',
        max_tokens: feature.setting?.max_tokens ?? 1024,
        temperature:
            feature.setting?.temperature !== null &&
            feature.setting?.temperature !== undefined
                ? String(feature.setting.temperature)
                : '',
        topic_count:
            feature.topic_count !== null ? String(feature.topic_count) : '',
    }),
}));

interface FeatureFormSnapshot {
    provider: string;
    model: string;
    max_tokens: string;
    temperature: string;
    topic_count: string;
}

function snapshotFeature(
    entry: (typeof featureForms)[number],
): FeatureFormSnapshot {
    return {
        provider: entry.form.provider,
        model: entry.form.model,
        max_tokens: String(entry.form.max_tokens),
        temperature: String(entry.form.temperature),
        topic_count: String(entry.form.topic_count),
    };
}

const savedFeatures = ref<Record<string, FeatureFormSnapshot>>(
    Object.fromEntries(
        featureForms.map((entry) => [entry.feature, snapshotFeature(entry)]),
    ),
);
const configuredFeatures = ref(
    new Set(
        props.features
            .filter((feature) => feature.setting !== null)
            .map((feature) => feature.feature),
    ),
);

watch(
    () => props.features,
    (features) => {
        configuredFeatures.value = new Set(
            features
                .filter((feature) => feature.setting !== null)
                .map((feature) => feature.feature),
        );
    },
    { deep: true },
);

watch(
    () => props.selectable,
    () => {
        const first = props.selectable[0];

        if (!first) {
            return;
        }

        const available = new Set(
            props.selectable.map(
                (option) => `${option.provider}:${option.model}`,
            ),
        );

        for (const entry of featureForms) {
            if (
                available.has(`${entry.form.provider}:${entry.form.model}`)
            ) {
                continue;
            }

            entry.form.provider = first.provider;
            entry.form.model = first.model;

            const saved = savedFeatures.value[entry.feature];
            if (saved) {
                saved.provider = first.provider;
                saved.model = first.model;
            }
        }
    },
    { deep: true, immediate: true },
);

function saveFeature(entry: (typeof featureForms)[number]): void {
    entry.form.transform((data) => ({
        ...data,
        temperature: data.temperature === '' ? null : data.temperature,
        topic_count: data.topic_count === '' ? null : data.topic_count,
    }));
    entry.form.put(updateFeatureSetting.url({ feature: entry.feature }), {
        preserveScroll: true,
        onSuccess: () => {
            entry.form.clearErrors();
            savedFeatures.value[entry.feature] = snapshotFeature(entry);
            toast.success(`The ${entry.label} model is saved.`);
        },
    });
}

function setFeatureModel(
    entry: (typeof featureForms)[number],
    selectedModel: AcceptableValue,
): void {
    if (typeof selectedModel !== 'string') {
        return;
    }

    const option = props.selectable.find(
        (candidate) =>
            `${candidate.provider}:${candidate.model}` === selectedModel,
    );

    if (option) {
        entry.form.provider = option.provider;
        entry.form.model = option.model;
    }
}

const applyDefaultsForm = useForm({
    provider: '',
    model: '',
    max_tokens: 1024,
});
const applyDefaultsConfirmOpen = ref(false);

function applyFeatureDefaultsToAll(): void {
    const entry =
        featureForms.find((feature) =>
            configuredFeatures.value.has(feature.feature),
        ) ?? featureForms[0];

    if (!entry) {
        return;
    }

    applyDefaultsForm.provider = entry.form.provider;
    applyDefaultsForm.model = entry.form.model;
    applyDefaultsForm.max_tokens = entry.form.max_tokens;

    applyDefaultsForm.put(applyFeatureDefaults.url(), {
        preserveScroll: true,
        onSuccess: () => {
            for (const feature of featureForms) {
                feature.form.provider = entry.form.provider;
                feature.form.model = entry.form.model;
                feature.form.max_tokens = entry.form.max_tokens;

                const saved = savedFeatures.value[feature.feature];
                if (saved) {
                    saved.provider = entry.form.provider;
                    saved.model = entry.form.model;
                    saved.max_tokens = String(entry.form.max_tokens);
                }
            }

            configuredFeatures.value = new Set(
                featureForms.map((feature) => feature.feature),
            );
            applyDefaultsConfirmOpen.value = false;
            toast.success(
                'The selected model and token limit are applied to every AI feature.',
            );
        },
    });
}

const addModelOpen = ref(false);
const addModelForm = useForm({
    provider: props.providers[0] ?? 'openai',
    model: '',
});
const providerModelList = ref<ProviderModel[]>([]);
const selectedProviderModel = ref<ProviderModel | null>(null);
const modelPickerOpen = ref(false);
const providerCatalogError = ref<string | null>(null);
const providerModelsRequest = useHttp<
    { provider: string },
    ProviderModelsResponse
>({ provider: '' });
const modelTestRequest = useHttp<
    { provider: string; model: string },
    ModelTestResponse
>({ provider: '', model: '' });
const modelTestStatus = ref<'passed' | 'failed' | null>(null);
const modelTestMessage = ref<string | null>(null);
const testedModelKey = ref<string | null>(null);
const currentModelKey = computed(() =>
    selectedProviderModel.value
        ? `${addModelForm.provider}:${selectedProviderModel.value.id}`
        : null,
);
const canTestSelectedModel = computed(
    () =>
        selectedProviderModel.value !== null &&
        selectedProviderModel.value.input_rate !== null &&
        selectedProviderModel.value.output_rate !== null,
);
const isSelectedModelTested = computed(
    () =>
        currentModelKey.value !== null &&
        testedModelKey.value === currentModelKey.value &&
        modelTestStatus.value === 'passed',
);
const isSelectedModelTestFailed = computed(
    () =>
        currentModelKey.value !== null &&
        testedModelKey.value === currentModelKey.value &&
        modelTestStatus.value === 'failed',
);

function resetModelTest(): void {
    modelTestRequest.cancel();
    modelTestStatus.value = null;
    modelTestMessage.value = null;
    testedModelKey.value = null;
}

function loadProviderModels(): void {
    if (!addModelOpen.value) {
        return;
    }

    providerModelsRequest.cancel();
    resetModelTest();
    providerModelList.value = [];
    selectedProviderModel.value = null;
    addModelForm.model = '';
    addModelForm.clearErrors('model');
    providerCatalogError.value = null;
    providerModelsRequest.provider = addModelForm.provider;

    void providerModelsRequest.get(
        providerModelsIndex.url({ provider: addModelForm.provider }),
        {
            onSuccess: (response) => {
                providerModelList.value = response.models;
            },
            onHttpException: (response) => {
                providerCatalogError.value =
                    response.status === 422
                        ? 'No model catalog is available for this provider.'
                        : 'The provider model catalog could not be reached. Try again.';
            },
            onNetworkError: () => {
                providerCatalogError.value =
                    'The provider model catalog could not be reached. Try again.';
            },
        },
    );
}

function selectProviderModel(model: ProviderModel): void {
    if (selectedProviderModel.value?.id !== model.id) {
        resetModelTest();
    }

    selectedProviderModel.value = model;
    addModelForm.model = model.id;
    addModelForm.clearErrors('model');
    modelPickerOpen.value = false;
}

function testErrorMessage(data: unknown): string {
    let payload: unknown = data;

    if (typeof data === 'string') {
        try {
            payload = JSON.parse(data);
        } catch {
            return 'The model connection test failed. Check the provider API key, model ID, and network connectivity.';
        }
    }

    if (
        typeof payload === 'object' &&
        payload !== null &&
        'message' in payload &&
        typeof payload.message === 'string' &&
        payload.message.trim() !== ''
    ) {
        return payload.message;
    }

    return 'The model connection test failed. Check the provider API key, model ID, and network connectivity.';
}

function runModelTest(onPassed?: () => void): void {
    if (!selectedProviderModel.value || !canTestSelectedModel.value) {
        return;
    }

    const provider = addModelForm.provider;
    const model = selectedProviderModel.value.id;
    const key = `${provider}:${model}`;

    modelTestRequest.cancel();
    modelTestStatus.value = null;
    modelTestMessage.value = null;
    testedModelKey.value = null;
    addModelForm.clearErrors('model');
    modelTestRequest.provider = provider;
    modelTestRequest.model = model;

    void modelTestRequest.post(testModel.url(), {
        onSuccess: (response) => {
            if (currentModelKey.value !== key) {
                return;
            }

            if (response.ok) {
                testedModelKey.value = key;
                modelTestStatus.value = 'passed';
                modelTestMessage.value =
                    response.message ||
                    'Connection successful. The model responded.';
                onPassed?.();

                return;
            }

            testedModelKey.value = key;
            modelTestStatus.value = 'failed';
            modelTestMessage.value =
                response.message ||
                'The model connection test failed. Check the provider API key, model ID, and network connectivity.';
        },
        onError: (errors) => {
            if (currentModelKey.value !== key) {
                return;
            }

            testedModelKey.value = key;
            modelTestStatus.value = 'failed';
            modelTestMessage.value =
                errors.model ||
                errors.provider ||
                'The model connection test failed. Check the provider API key, model ID, and network connectivity.';
        },
        onHttpException: (response) => {
            if (currentModelKey.value !== key) {
                return;
            }

            testedModelKey.value = key;
            modelTestStatus.value = 'failed';
            modelTestMessage.value = testErrorMessage(response.data);
        },
        onNetworkError: () => {
            if (currentModelKey.value !== key) {
                return;
            }

            testedModelKey.value = key;
            modelTestStatus.value = 'failed';
            modelTestMessage.value =
                'The model connection test could not be reached. Try again.';
        },
    });
}

watch(addModelOpen, (open) => {
    if (open) {
        loadProviderModels();

        return;
    }

    providerModelsRequest.cancel();
    resetModelTest();
    providerModelList.value = [];
    selectedProviderModel.value = null;
    providerCatalogError.value = null;
    addModelForm.reset();
    addModelForm.clearErrors();
});

watch(
    () => addModelForm.provider,
    () => {
        loadProviderModels();
    },
);

function submitAddModel(): void {
    if (!canTestSelectedModel.value) {
        return;
    }

    if (!isSelectedModelTested.value) {
        runModelTest(() => {
            postAddModel();
        });

        return;
    }

    postAddModel();
}

function postAddModel(): void {
    addModelForm.post(storeModel.url(), {
        preserveScroll: true,
        onSuccess: () => {
            addModelOpen.value = false;
            toast.success('The model and its first rate are saved.');
        },
        onError: () => {
            if (addModelForm.errors.model) {
                modelTestStatus.value = 'failed';
                modelTestMessage.value = addModelForm.errors.model;
                testedModelKey.value = currentModelKey.value;
            }
        },
    });
}

const ratePair = ref<AiModelPair | null>(null);
const rateDialogOpen = ref(false);
const rateForm = useForm({
    input_rate: '',
    output_rate: '',
    cached_input_rate: '',
});

function openRateDialog(pair: AiModelPair): void {
    ratePair.value = pair;
    rateDialogOpen.value = true;
}

watch(rateDialogOpen, (open) => {
    if (!open) {
        ratePair.value = null;
        rateForm.reset();
        rateForm.clearErrors();
    }
});

function submitRate(): void {
    if (ratePair.value === null) {
        return;
    }

    rateForm.transform((data) => ({
        ...data,
        cached_input_rate:
            data.cached_input_rate === '' ? null : data.cached_input_rate,
    }));
    rateForm.post(storeModelRate.url({ model: ratePair.value.latest.id }), {
        preserveScroll: true,
        onSuccess: () => {
            rateDialogOpen.value = false;
            toast.success(
                'The new rate is saved. Older usage keeps the rate it was charged at.',
            );
        },
    });
}

const statusForm = useForm({ is_active: false });

function toggleStatus(pair: AiModelPair): void {
    statusForm.transform(() => ({ is_active: !pair.active }));
    statusForm.put(updateModelStatus.url({ model: pair.latest.id }), {
        preserveScroll: true,
        onSuccess: () => {
            toast.success(
                pair.active
                    ? 'The model is retired and can no longer be selected.'
                    : 'The model is active again.',
            );
        },
        onError: (errors) => {
            toast.error(
                errors.is_active ?? 'Could not change this model’s status.',
            );
        },
    });
}

/** The style an account without its own pick is shown. */
const avatarForm = useForm({ style: props.avatar.default });
const savedAvatarStyle = ref(props.avatar.default);

function saveAvatarDefault(): void {
    const selectedStyle = props.avatar.options.find(
        (option) => option.value === avatarForm.style,
    );

    avatarForm.put(updateAvatarDefault.url(), {
        preserveScroll: true,
        onSuccess: () => {
            avatarForm.clearErrors();
            savedAvatarStyle.value = avatarForm.style;
            toast.success(
                `New learners now start with the ${selectedStyle?.label ?? avatarForm.style} avatar.`,
            );
        },
    });
}

const hasUnsavedChanges = computed(() => {
    if (avatarForm.style !== savedAvatarStyle.value) {
        return true;
    }

    if (addModelOpen.value && addModelForm.model !== '') {
        return true;
    }

    if (rateDialogOpen.value && rateForm.isDirty) {
        return true;
    }

    return featureForms.some((entry) => {
        const saved = savedFeatures.value[entry.feature];

        if (!saved) {
            return false;
        }

        return (
            entry.form.provider !== saved.provider ||
            entry.form.model !== saved.model ||
            String(entry.form.max_tokens) !== saved.max_tokens ||
            String(entry.form.temperature) !== saved.temperature ||
            String(entry.form.topic_count) !== saved.topic_count
        );
    });
});

function confirmDiscardChanges(): boolean {
    return window.confirm('You have unsaved changes. Leave this page?');
}

/** Warn before an in-app visit or a full page exit discards edits. */
const stopWatchingNavigation = router.on('before', (event) => {
    const visit = event.detail.visit;

    if (
        visit.method !== 'get' ||
        visit.prefetch ||
        visit.only.length > 0 ||
        !hasUnsavedChanges.value
    ) {
        return;
    }

    if (!confirmDiscardChanges()) {
        return false;
    }
});

let currentHistoryEntry: { state: unknown; url: string } | null = null;

function rememberHistoryEntry(): void {
    currentHistoryEntry = {
        state: window.history.state,
        url: window.location.href,
    };
}

/**
 * Inertia restores back/forward visits from cached history, so its `before`
 * event never fires. Warn in the capture phase and put the URL back when the
 * user declines.
 */
function guardPopstate(event: PopStateEvent): void {
    if (!hasUnsavedChanges.value || confirmDiscardChanges()) {
        rememberHistoryEntry();
        return;
    }

    event.stopImmediatePropagation();

    if (currentHistoryEntry !== null) {
        window.history.pushState(
            currentHistoryEntry.state,
            '',
            currentHistoryEntry.url,
        );
    }
}

function warnBeforeUnload(event: BeforeUnloadEvent): void {
    if (!hasUnsavedChanges.value) {
        return;
    }

    event.preventDefault();
    event.returnValue = '';
}

onMounted(() => {
    rememberHistoryEntry();
    window.addEventListener('beforeunload', warnBeforeUnload);
    window.addEventListener('popstate', guardPopstate, true);
});

const stopWatchingHistory = router.on('success', rememberHistoryEntry);

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', warnBeforeUnload);
    window.removeEventListener('popstate', guardPopstate, true);
    stopWatchingNavigation();
    stopWatchingHistory();
});
</script>

<template>
    <div>
        <Head title="Admin · AI settings" />

        <PageHeader
            title="AI settings and pricing"
            description="Choose the model each AI feature calls, bound its tokens, and keep the rate history every call charges from. Rates are never edited in place: a change adds a new row."
        />

        <Alert v-if="statusFlash" variant="success" class="mb-4" role="status">
            <CheckIcon aria-hidden="true" />
            {{ statusFlash }}
        </Alert>

        <section class="mb-8" aria-labelledby="features-heading">
            <div class="mb-1 flex flex-wrap items-center justify-between gap-3">
                <h2 id="features-heading" class="text-base font-semibold">
                    Model per feature
                </h2>
                <Button
                    type="button"
                    :disabled="
                        applyDefaultsForm.processing ||
                        selectable.length === 0 ||
                        featureForms.length === 0
                    "
                    @click="applyDefaultsConfirmOpen = true"
                >
                    Apply default to all features
                </Button>
            </div>
            <p class="mb-4 text-sm text-muted-foreground">
                Only models with an active price are selectable. Every paid call
                is bounded by its feature's max tokens. Applying the default
                copies the first configured feature's model and token limit (or
                the first feature's current selection if none is configured)
                while keeping other feature-specific settings.
            </p>

            <div class="grid gap-4">
                <div
                    v-for="entry in featureForms"
                    :key="entry.feature"
                    class="rounded-lg border p-4"
                    :class="
                        configuredFeatures.has(entry.feature)
                            ? ''
                            : 'border-warning-border bg-warning-muted/60'
                    "
                >
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <div class="font-medium">{{ entry.label }}</div>
                        <Badge
                            v-if="!configuredFeatures.has(entry.feature)"
                            variant="warning"
                        >
                            Not configured
                        </Badge>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="grid gap-1.5 lg:col-span-2">
                            <Label :for="`model-${entry.feature}`">Model</Label>
                            <NativeSelect
                                :model-value="`${entry.form.provider}:${entry.form.model}`"
                                :id="`model-${entry.feature}`"
                                @update:model-value="
                                    setFeatureModel(entry, $event)
                                "
                            >
                                <NativeSelectOption
                                    v-for="option in selectable"
                                    :key="`${option.provider}:${option.model}`"
                                    :value="`${option.provider}:${option.model}`"
                                >
                                    {{ option.label }}
                                </NativeSelectOption>
                            </NativeSelect>
                            <p
                                v-if="entry.form.errors.model"
                                class="text-sm text-destructive"
                            >
                                {{ entry.form.errors.model }}
                            </p>
                        </div>

                        <div class="grid gap-1.5">
                            <Label :for="`max-tokens-${entry.feature}`">
                                Max tokens
                            </Label>
                            <Input
                                v-model.number="entry.form.max_tokens"
                                :id="`max-tokens-${entry.feature}`"
                                type="number"
                                min="1"
                                max="32768"
                            />
                            <p
                                v-if="entry.form.errors.max_tokens"
                                class="text-sm text-destructive"
                            >
                                {{ entry.form.errors.max_tokens }}
                            </p>
                        </div>

                        <div class="grid gap-1.5">
                            <Label :for="`temperature-${entry.feature}`">
                                Temperature
                                <span class="text-muted-foreground">
                                    (optional)
                                </span>
                            </Label>
                            <Input
                                v-model="entry.form.temperature"
                                :id="`temperature-${entry.feature}`"
                                type="number"
                                min="0"
                                max="2"
                                step="0.1"
                                placeholder="Provider default"
                            />
                            <p
                                v-if="entry.form.errors.temperature"
                                class="text-sm text-destructive"
                            >
                                {{ entry.form.errors.temperature }}
                            </p>
                        </div>

                        <div v-if="entry.showTopicCount" class="grid gap-1.5">
                            <Label :for="`topic-count-${entry.feature}`">
                                Topics per call
                            </Label>
                            <Input
                                v-model.number="entry.form.topic_count"
                                :id="`topic-count-${entry.feature}`"
                                type="number"
                                min="1"
                                max="10"
                            />
                            <p
                                v-if="entry.form.errors.topic_count"
                                class="text-sm text-destructive"
                            >
                                {{ entry.form.errors.topic_count }}
                            </p>
                            <p v-else class="text-xs text-muted-foreground">
                                Each topic is one line of the paid call.
                            </p>
                        </div>
                    </div>

                    <div class="mt-3">
                        <Button
                            type="button"
                            :disabled="
                                entry.form.processing || selectable.length === 0
                            "
                            @click="saveFeature(entry)"
                        >
                            Save setting
                        </Button>
                    </div>
                </div>
            </div>

            <p
                v-if="selectable.length === 0"
                class="mt-3 text-sm text-muted-foreground"
            >
                No model has an active price yet. Add one below first.
            </p>
        </section>

        <section aria-labelledby="models-heading">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="models-heading" class="text-base font-semibold">
                        Models and rates
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Dollars per one million tokens. Changing a rate inserts
                        a new row, so past usage keeps the price it was charged
                        at.
                    </p>
                </div>
                <Button type="button" @click="addModelOpen = true">
                    <PlusIcon aria-hidden="true" />
                    Add model
                </Button>
            </div>

            <div class="overflow-x-auto rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Model</TableHead>
                            <TableHead>Input rate</TableHead>
                            <TableHead>Output rate</TableHead>
                            <TableHead>Effective</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Used by</TableHead>
                            <TableHead class="text-right">Actions</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="pair in models" :key="pair.key">
                            <TableCell>
                                <div class="font-medium">
                                    {{ pair.display_name ?? pair.model }}
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ pair.provider }} · {{ pair.model }}
                                </div>
                            </TableCell>
                            <TableCell
                                >${{
                                    formatAiRate(pair.latest.input_rate)
                                }}</TableCell
                            >
                            <TableCell
                                >${{
                                    formatAiRate(pair.latest.output_rate)
                                }}</TableCell
                            >
                            <TableCell>
                                {{ shortDate(pair.latest.effective_from) }}
                            </TableCell>
                            <TableCell>
                                <Badge
                                    :variant="
                                        pair.active ? 'default' : 'secondary'
                                    "
                                >
                                    {{ pair.active ? 'Active' : 'Retired' }}
                                </Badge>
                            </TableCell>
                            <TableCell class="text-sm text-muted-foreground">
                                {{
                                    pair.used_by.length > 0
                                        ? pair.used_by.join(', ')
                                        : '—'
                                }}
                            </TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        :disabled="statusForm.processing"
                                        @click="toggleStatus(pair)"
                                    >
                                        {{
                                            pair.active ? 'Retire' : 'Activate'
                                        }}
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                        <TableRow v-if="models.length === 0">
                            <TableCell
                                colspan="7"
                                class="py-8 text-center text-sm text-muted-foreground"
                            >
                                No priced models yet. Add the first one.
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </section>

        <section class="mt-8" aria-labelledby="avatar-heading">
            <h2 id="avatar-heading" class="mb-1 text-base font-semibold">
                Default avatar
            </h2>
            <p class="mb-4 text-sm text-muted-foreground">
                The character that speaks to a learner who has not chosen one.
                Anyone can still change it for their own account under Settings
                › Preferences.
            </p>

            <div class="rounded-lg border p-4 sm:max-w-sm">
                <div class="grid gap-1.5">
                    <Label for="avatar-default">Avatar</Label>
                    <NativeSelect
                        v-model="avatarForm.style"
                        id="avatar-default"
                    >
                        <NativeSelectOption
                            v-for="option in avatar.options"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </NativeSelectOption>
                    </NativeSelect>
                    <p
                        v-if="avatarForm.errors.style"
                        class="text-sm text-destructive"
                    >
                        {{ avatarForm.errors.style }}
                    </p>
                </div>

                <div class="mt-3">
                    <Button
                        type="button"
                        :disabled="avatarForm.processing"
                        @click="saveAvatarDefault"
                    >
                        Save default
                    </Button>
                </div>
            </div>
        </section>

        <Dialog v-model:open="addModelOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add a priced model</DialogTitle>
                    <DialogDescription>
                        Choose a provider and a text model. Pricing and context
                        details come from the provider catalog; rates are in
                        dollars per one million tokens.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-3">
                    <div class="grid gap-1.5">
                        <Label for="add-provider">Provider</Label>
                        <NativeSelect
                            v-model="addModelForm.provider"
                            id="add-provider"
                        >
                            <NativeSelectOption
                                v-for="provider in providers"
                                :key="provider"
                                :value="provider"
                            >
                                {{ provider }}
                            </NativeSelectOption>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="add-model-picker">Model</Label>
                        <Popover v-model:open="modelPickerOpen">
                            <PopoverTrigger as-child>
                                <Button
                                    id="add-model-picker"
                                    type="button"
                                    variant="outline"
                                    role="combobox"
                                    :aria-expanded="modelPickerOpen"
                                    class="w-full justify-between"
                                    :disabled="
                                        providerModelsRequest.processing ||
                                        providerCatalogError !== null
                                    "
                                >
                                    <span class="truncate">
                                        {{
                                            selectedProviderModel?.name ??
                                            (providerModelsRequest.processing
                                                ? 'Loading models…'
                                                : 'Choose a model')
                                        }}
                                    </span>
                                    <ChevronDownIcon
                                        aria-hidden="true"
                                        class="shrink-0 opacity-50"
                                    />
                                </Button>
                            </PopoverTrigger>
                            <PopoverContent
                                class="w-[var(--reka-popper-anchor-width)] p-0"
                                align="start"
                            >
                                <Command>
                                    <CommandInput
                                        placeholder="Search models…"
                                    />
                                    <CommandList>
                                        <CommandEmpty>
                                            No text models found.
                                        </CommandEmpty>
                                        <CommandGroup>
                                            <CommandItem
                                                v-for="model in providerModelList"
                                                :key="model.id"
                                                :value="`${model.name} ${model.id}`"
                                                class="min-h-11 md:min-h-8"
                                                @select="
                                                    selectProviderModel(model)
                                                "
                                            >
                                                <CheckIcon
                                                    aria-hidden="true"
                                                    :class="
                                                        selectedProviderModel?.id ===
                                                        model.id
                                                            ? 'opacity-100'
                                                            : 'opacity-0'
                                                    "
                                                />
                                                <span class="truncate">
                                                    {{ model.name }}
                                                </span>
                                                <span
                                                    class="ml-auto truncate text-xs text-muted-foreground"
                                                >
                                                    {{ model.id }}
                                                </span>
                                            </CommandItem>
                                        </CommandGroup>
                                    </CommandList>
                                </Command>
                            </PopoverContent>
                        </Popover>
                        <p
                            v-if="providerCatalogError"
                            role="alert"
                            class="text-sm text-destructive"
                        >
                            {{ providerCatalogError }}
                        </p>
                        <p
                            v-if="addModelForm.errors.model"
                            role="alert"
                            class="text-sm text-destructive"
                        >
                            {{ addModelForm.errors.model }}
                        </p>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <Label for="add-input-rate">Input rate</Label>
                            <Input
                                :model-value="
                                    formatAiRate(
                                        selectedProviderModel?.input_rate ??
                                            null,
                                    )
                                "
                                id="add-input-rate"
                                disabled
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="add-output-rate">Output rate</Label>
                            <Input
                                :model-value="
                                    formatAiRate(
                                        selectedProviderModel?.output_rate ??
                                            null,
                                    )
                                "
                                id="add-output-rate"
                                disabled
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="add-cached-rate"> Cached input </Label>
                            <Input
                                :model-value="
                                    formatAiRate(
                                        selectedProviderModel?.cached_input_rate ??
                                            null,
                                    )
                                "
                                id="add-cached-rate"
                                disabled
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="add-context-limit">
                                Context limit (tokens)
                            </Label>
                            <Input
                                :model-value="
                                    selectedProviderModel?.max_tokens?.toLocaleString() ??
                                    ''
                                "
                                id="add-context-limit"
                                disabled
                            />
                        </div>
                    </div>
                    <p
                        v-if="
                            selectedProviderModel &&
                            (selectedProviderModel.input_rate === null ||
                                selectedProviderModel.output_rate === null)
                        "
                        role="alert"
                        class="text-sm text-destructive"
                    >
                        This model does not have published input and output
                        rates, so it cannot be added.
                    </p>
                    <p
                        v-if="modelTestMessage"
                        :role="
                            modelTestStatus === 'failed' ? 'alert' : 'status'
                        "
                        :class="
                            modelTestStatus === 'failed'
                                ? 'text-sm text-destructive'
                                : 'text-sm text-emerald-700 dark:text-emerald-400'
                        "
                    >
                        {{ modelTestMessage }}
                    </p>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="
                            modelTestRequest.processing ||
                            addModelForm.processing ||
                            !canTestSelectedModel
                        "
                        @click="runModelTest()"
                    >
                        {{
                            modelTestRequest.processing
                                ? 'Testing…'
                                : 'Test connection'
                        }}
                    </Button>
                    <Button
                        type="button"
                        :disabled="
                            modelTestRequest.processing ||
                            addModelForm.processing ||
                            !canTestSelectedModel ||
                            isSelectedModelTestFailed
                        "
                        @click="submitAddModel"
                    >
                        {{
                            modelTestRequest.processing
                                ? 'Testing…'
                                : addModelForm.processing
                                  ? 'Adding…'
                                  : 'Add model'
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="rateDialogOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        New rate for
                        {{ ratePair?.display_name ?? ratePair?.model }}
                    </DialogTitle>
                    <DialogDescription>
                        This inserts a new row effective now. Current rates: ${{
                            ratePair
                                ? formatAiRate(ratePair.latest.input_rate)
                                : ''
                        }}
                        in / ${{
                            ratePair
                                ? formatAiRate(ratePair.latest.output_rate)
                                : ''
                        }}
                        out. Older usage keeps the rate it was charged at. This
                        is also how a change the daily sync held back is applied
                        after review.
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="grid gap-1.5">
                        <Label for="rate-input">Input rate</Label>
                        <Input
                            v-model="rateForm.input_rate"
                            id="rate-input"
                            type="number"
                            min="0"
                            step="0.01"
                        />
                        <p
                            v-if="rateForm.errors.input_rate"
                            class="text-sm text-destructive"
                        >
                            {{ rateForm.errors.input_rate }}
                        </p>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="rate-output">Output rate</Label>
                        <Input
                            v-model="rateForm.output_rate"
                            id="rate-output"
                            type="number"
                            min="0"
                            step="0.01"
                        />
                        <p
                            v-if="rateForm.errors.output_rate"
                            class="text-sm text-destructive"
                        >
                            {{ rateForm.errors.output_rate }}
                        </p>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="rate-cached">
                            Cached input
                            <span class="text-muted-foreground"
                                >(optional)</span
                            >
                        </Label>
                        <Input
                            v-model="rateForm.cached_input_rate"
                            id="rate-cached"
                            type="number"
                            min="0"
                            step="0.01"
                        />
                    </div>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        :disabled="rateForm.processing"
                        @click="submitRate"
                    >
                        Insert rate
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="applyDefaultsConfirmOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle
                        >Apply defaults to every AI feature?</DialogTitle
                    >
                    <DialogDescription>
                        This will apply the model and max token limit from the
                        first configured feature (or the first feature if none
                        are configured) to all features. Existing temperatures
                        and feature-specific options will be kept.
                    </DialogDescription>
                </DialogHeader>

                <p
                    v-if="
                        applyDefaultsForm.errors.provider ||
                        applyDefaultsForm.errors.model ||
                        applyDefaultsForm.errors.max_tokens
                    "
                    class="text-sm text-destructive"
                    role="alert"
                >
                    {{
                        applyDefaultsForm.errors.provider ??
                        applyDefaultsForm.errors.model ??
                        applyDefaultsForm.errors.max_tokens
                    }}
                </p>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        :disabled="applyDefaultsForm.processing"
                        @click="applyFeatureDefaultsToAll"
                    >
                        Apply to all features
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
