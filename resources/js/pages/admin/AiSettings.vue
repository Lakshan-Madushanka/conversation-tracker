<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { CpuIcon, PlusIcon } from '@lucide/vue';
import PageHeader from '@/components/PageHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { shortDate } from '@/lib/format';
import { index as aiSettingsIndex } from '@/routes/admin/aiSettings';
import { update as updateFeatureSetting } from '@/routes/admin/aiSettings/features';
import { store as storeModel } from '@/routes/admin/aiSettings/models';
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

function saveFeature(entry: (typeof featureForms)[number]): void {
    entry.form.transform((data) => ({
        ...data,
        temperature: data.temperature === '' ? null : data.temperature,
        topic_count: data.topic_count === '' ? null : data.topic_count,
    }));
    entry.form.put(updateFeatureSetting.url({ feature: entry.feature }), {
        preserveScroll: true,
        onSuccess: () => entry.form.clearErrors(),
    });
}

const addModelOpen = ref(false);
const addModelForm = useForm({
    provider: props.providers[0] ?? 'openai',
    model: '',
    display_name: '',
    input_rate: '',
    output_rate: '',
    cached_input_rate: '',
});

watch(addModelOpen, (open) => {
    if (!open) {
        addModelForm.reset();
        addModelForm.clearErrors();
    }
});

function submitAddModel(): void {
    addModelForm.transform((data) => ({
        ...data,
        display_name: data.display_name === '' ? null : data.display_name,
        cached_input_rate:
            data.cached_input_rate === '' ? null : data.cached_input_rate,
    }));
    addModelForm.post(storeModel.url(), {
        preserveScroll: true,
        onSuccess: () => {
            addModelOpen.value = false;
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
        },
    });
}

const statusForm = useForm({ is_active: false });

function toggleStatus(pair: AiModelPair): void {
    statusForm.transform(() => ({ is_active: !pair.active }));
    statusForm.put(updateModelStatus.url({ model: pair.latest.id }), {
        preserveScroll: true,
    });
}

/** The style an account without its own pick is shown. */
const avatarForm = useForm({ style: props.avatar.default });

function saveAvatarDefault(): void {
    avatarForm.put(updateAvatarDefault.url(), {
        preserveScroll: true,
        onSuccess: () => avatarForm.clearErrors(),
    });
}
</script>

<template>
    <div>
        <Head title="Admin · AI settings" />

        <PageHeader
            title="AI settings and pricing"
            description="Choose the model each AI feature calls, bound its tokens, and keep the rate history every call charges from. Rates are never edited in place: a change adds a new row."
        />

        <p
            v-if="statusFlash"
            class="mb-4 rounded-md bg-muted px-3 py-2 text-sm text-muted-foreground"
            role="status"
        >
            {{ statusFlash }}
        </p>

        <section class="mb-8" aria-labelledby="features-heading">
            <h2 id="features-heading" class="mb-1 text-base font-semibold">
                Model per feature
            </h2>
            <p class="mb-4 text-sm text-muted-foreground">
                Only models with an active price are selectable. Every paid call
                is bounded by its feature's max tokens.
            </p>

            <div class="grid gap-4">
                <div
                    v-for="entry in featureForms"
                    :key="entry.feature"
                    class="rounded-lg border p-4"
                >
                    <div class="mb-3 font-medium">{{ entry.label }}</div>

                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="grid gap-1.5 lg:col-span-2">
                            <Label :for="`model-${entry.feature}`">Model</Label>
                            <NativeSelect
                                v-model="entry.form.model"
                                :id="`model-${entry.feature}`"
                            >
                                <NativeSelectOption
                                    v-for="option in selectable"
                                    :key="`${option.provider}:${option.model}`"
                                    :value="option.model"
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
                            <TableCell>${{ pair.latest.input_rate }}</TableCell>
                            <TableCell
                                >${{ pair.latest.output_rate }}</TableCell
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
                                        @click="openRateDialog(pair)"
                                    >
                                        New rate
                                    </Button>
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
                                <p
                                    v-if="statusForm.errors.is_active"
                                    class="mt-1 text-xs text-destructive"
                                >
                                    {{ statusForm.errors.is_active }}
                                </p>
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
                        Rates are dollars per one million tokens. The model
                        becomes selectable for features straight away.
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
                        <Label for="add-model">Model name</Label>
                        <Input
                            v-model="addModelForm.model"
                            id="add-model"
                            autocomplete="off"
                        />
                        <p
                            v-if="addModelForm.errors.model"
                            class="text-sm text-destructive"
                        >
                            {{ addModelForm.errors.model }}
                        </p>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="add-display-name">
                            Display name
                            <span class="text-muted-foreground"
                                >(optional)</span
                            >
                        </Label>
                        <Input
                            v-model="addModelForm.display_name"
                            id="add-display-name"
                            autocomplete="off"
                        />
                    </div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="grid gap-1.5">
                            <Label for="add-input-rate">Input rate</Label>
                            <Input
                                v-model="addModelForm.input_rate"
                                id="add-input-rate"
                                type="number"
                                min="0"
                                step="0.01"
                            />
                            <p
                                v-if="addModelForm.errors.input_rate"
                                class="text-sm text-destructive"
                            >
                                {{ addModelForm.errors.input_rate }}
                            </p>
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="add-output-rate">Output rate</Label>
                            <Input
                                v-model="addModelForm.output_rate"
                                id="add-output-rate"
                                type="number"
                                min="0"
                                step="0.01"
                            />
                            <p
                                v-if="addModelForm.errors.output_rate"
                                class="text-sm text-destructive"
                            >
                                {{ addModelForm.errors.output_rate }}
                            </p>
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="add-cached-rate">
                                Cached input
                                <span class="text-muted-foreground"
                                    >(optional)</span
                                >
                            </Label>
                            <Input
                                v-model="addModelForm.cached_input_rate"
                                id="add-cached-rate"
                                type="number"
                                min="0"
                                step="0.01"
                            />
                        </div>
                    </div>
                </div>

                <DialogFooter>
                    <DialogClose as-child>
                        <Button type="button" variant="outline">Cancel</Button>
                    </DialogClose>
                    <Button
                        type="button"
                        :disabled="addModelForm.processing"
                        @click="submitAddModel"
                    >
                        Add model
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
                            ratePair?.latest.input_rate
                        }}
                        in / ${{ ratePair?.latest.output_rate }} out. Older
                        usage keeps the rate it was charged at. This is also how
                        a change the daily sync held back is applied after
                        review.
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
    </div>
</template>
