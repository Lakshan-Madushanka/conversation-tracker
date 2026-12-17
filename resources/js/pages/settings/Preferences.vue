<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { MoonIcon, SunIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import SpeechUnavailableNote from '@/components/SpeechUnavailableNote.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { useAppearance } from '@/composables/useAppearance';
import { useAvatarStyle } from '@/composables/useAvatarStyle';
import { useReadAloudPreferenceSync } from '@/composables/useReadAloudPreferenceSync';
import { useSpeechAvailability } from '@/composables/useSpeechAvailability';
import { useVoicePreference } from '@/composables/useVoicePreference';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import { avatarAssetFor, avatarStyles } from '@/lib/avatar/asset';
import { browserTimezone } from '@/lib/library-filters';
import { SPEECH_RATES, speechRateLabel } from '@/lib/speech/rates';
import { update as updateReminder } from '@/routes/settings/reminders';

defineOptions({ layout: [AppLayout, SettingsLayout] });

const { appearance, setAppearance } = useAppearance();

const isDark = computed({
    get: () => appearance.value === 'dark',
    set: (value: boolean) => setAppearance(value ? 'dark' : 'light'),
});

const {
    available: readAloudAvailable,
    englishVoices,
    fallbackNotice,
    hasVoiceChoice,
    reason,
    settled,
    voice,
} = useSpeechAvailability();
const { rate, saving, setRate, setVoice } = useVoicePreference();

const {
    saving: avatarSaving,
    setStyle: setAvatarStyle,
    style: avatarStyle,
} = useAvatarStyle();

const avatarOptions = avatarStyles.map((value) => ({
    value,
    label: avatarAssetFor(value).label,
}));

/** The preference the server sent is the starting point for the selects. */
useReadAloudPreferenceSync();

const chosenVoiceId = computed({
    get: () => voice.value?.id ?? '',
    set: (value: string) => setVoice(value === '' ? null : value),
});

const level = ref('b1');

interface ReminderPreferencePayload {
    enabled: boolean;
    time: string;
    days: number[];
}

const ALL_WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];
const TIME_PATTERN = /^([01]\d|2[0-3]):[0-5]\d$/;
const reminderWeekdays = [
    { value: 1, short: 'Mon', name: 'Monday' },
    { value: 2, short: 'Tue', name: 'Tuesday' },
    { value: 3, short: 'Wed', name: 'Wednesday' },
    { value: 4, short: 'Thu', name: 'Thursday' },
    { value: 5, short: 'Fri', name: 'Friday' },
    { value: 6, short: 'Sat', name: 'Saturday' },
    { value: 7, short: 'Sun', name: 'Sunday' },
] as const;

function cloneReminder(
    value: ReminderPreferencePayload,
): ReminderPreferencePayload {
    return {
        enabled: value.enabled,
        time: value.time,
        days: [...value.days],
    };
}

function normaliseReminder(payload: unknown): ReminderPreferencePayload | null {
    if (!payload || typeof payload !== 'object') {
        return null;
    }

    const candidate = payload as Partial<ReminderPreferencePayload>;
    const time =
        typeof candidate.time === 'string' && TIME_PATTERN.test(candidate.time)
            ? candidate.time
            : '08:00';
    const days = Array.isArray(candidate.days)
        ? [
              ...new Set(
                  candidate.days.filter(
                      (day): day is number =>
                          Number.isInteger(day) && day >= 1 && day <= 7,
                  ),
              ),
          ].sort((a, b) => a - b)
        : [...ALL_WEEKDAYS];

    return {
        enabled: candidate.enabled === true,
        time,
        days,
    };
}

const reminder = ref<ReminderPreferencePayload>({
    enabled: false,
    time: '08:00',
    days: [...ALL_WEEKDAYS],
});
const reminderSaving = ref(false);
const reminderFeedback = ref<'saving' | 'saved' | null>(null);
const page = usePage();

watch(
    () => (page.props as { reminder?: unknown } | undefined)?.reminder,
    (payload) => {
        const next = normaliseReminder(payload);

        if (next) {
            reminder.value = next;
            reminderFeedback.value = null;
        }
    },
    { immediate: true, deep: true },
);

function persistReminder(next: ReminderPreferencePayload): void {
    const previous = cloneReminder(reminder.value);

    reminder.value = cloneReminder(next);
    reminderSaving.value = true;
    reminderFeedback.value = 'saving';

    router.patch(
        updateReminder.url(),
        {
            enabled: next.enabled,
            time: next.time,
            days: [...next.days].sort((a, b) => a - b),
            timezone: browserTimezone(),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                reminderFeedback.value = 'saved';
            },
            onError: (errors) => {
                reminder.value = previous;
                reminderFeedback.value = null;
                const detail =
                    errors.days ??
                    errors.time ??
                    errors.timezone ??
                    errors.enabled;

                toast.error('We could not save your reminder settings', {
                    description:
                        typeof detail === 'string'
                            ? detail
                            : 'Try again, and your previous reminder settings still apply.',
                });
            },
            onFinish: () => {
                reminderSaving.value = false;
            },
        },
    );
}

const reminderEnabledModel = computed({
    get: () => reminder.value.enabled,
    set: (enabled: boolean) => {
        if (enabled === reminder.value.enabled) {
            return;
        }

        persistReminder({ ...cloneReminder(reminder.value), enabled });
    },
});

function setReminderTime(event: Event): void {
    const value = (event.target as HTMLInputElement).value;

    if (!TIME_PATTERN.test(value) || value === reminder.value.time) {
        return;
    }

    persistReminder({ ...cloneReminder(reminder.value), time: value });
}

function toggleReminderDay(day: number): void {
    if (!reminder.value.enabled || reminderSaving.value) {
        return;
    }

    const selected = reminder.value.days.includes(day);
    const days = selected
        ? reminder.value.days.filter((value) => value !== day)
        : [...reminder.value.days, day].sort((a, b) => a - b);

    persistReminder({ ...cloneReminder(reminder.value), days });
}
</script>

<template>
    <div class="space-y-4">
        <Head title="Preferences" />

        <!-- Appearance -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Appearance</CardTitle>
                <CardDescription>
                    Choose light or dark mode for the whole app.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <div class="flex items-center justify-between gap-4">
                    <span class="inline-flex items-center gap-2 text-sm">
                        <SunIcon
                            v-if="!isDark"
                            class="size-4 text-amber-500"
                            aria-hidden="true"
                        />
                        <MoonIcon
                            v-else
                            class="size-4 text-indigo-400"
                            aria-hidden="true"
                        />
                        Dark mode
                    </span>
                    <Switch
                        v-model:model-value="isDark"
                        aria-label="Dark mode"
                    />
                </div>
            </CardContent>
        </Card>

        <!-- Reading voice -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Reading voice</CardTitle>
                <CardDescription>
                    The English voice used when saved text is read aloud.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-3">
                <p v-if="!settled" class="text-sm text-muted-foreground">
                    Checking the voices on this device…
                </p>

                <SpeechUnavailableNote
                    v-else-if="!readAloudAvailable"
                    :reason="reason"
                />

                <template v-else>
                    <SpeechUnavailableNote
                        v-if="fallbackNotice"
                        :reason="fallbackNotice"
                    />

                    <div v-if="hasVoiceChoice" class="space-y-1.5">
                        <label for="reading-voice" class="text-sm font-medium">
                            Voice
                        </label>
                        <Select v-model="chosenVoiceId" :disabled="saving">
                            <SelectTrigger
                                id="reading-voice"
                                class="w-full sm:w-72"
                                aria-label="Reading voice"
                            >
                                <SelectValue placeholder="Choose a voice" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="entry in englishVoices"
                                    :key="entry.id"
                                    :value="entry.id"
                                >
                                    {{ entry.name }} ({{ entry.lang }})
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p class="text-xs text-muted-foreground">
                            International English is used when your device
                            offers it. Otherwise the next English voice is used.
                        </p>
                    </div>

                    <p v-else class="text-sm text-muted-foreground">
                        Using
                        <span class="font-medium text-foreground">{{
                            voice?.name
                        }}</span
                        >. This device offers one English voice, so there is
                        nothing to choose.
                    </p>
                </template>
            </CardContent>
        </Card>

        <!-- Reading speed -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Reading speed</CardTitle>
                <CardDescription>
                    How fast spoken text is read. This is one choice for every
                    screen.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-3">
                <div
                    role="group"
                    aria-label="Reading speed"
                    class="flex flex-wrap gap-2"
                >
                    <Button
                        v-for="option in SPEECH_RATES"
                        :key="option"
                        type="button"
                        :variant="rate === option ? 'default' : 'outline'"
                        size="sm"
                        :aria-pressed="rate === option"
                        :disabled="saving || (settled && !readAloudAvailable)"
                        @click="setRate(option)"
                    >
                        {{ speechRateLabel(option) }}
                    </Button>
                </div>

                <p class="text-xs text-muted-foreground">
                    Applies to spoken text, never to your own recording.
                </p>

                <SpeechUnavailableNote
                    v-if="settled && !readAloudAvailable"
                    :reason="reason"
                />
            </CardContent>
        </Card>

        <!-- Avatar -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Avatar</CardTitle>
                <CardDescription>
                    Which character appears when the app speaks to you. This is
                    one choice for every screen.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-3">
                <div
                    role="group"
                    aria-label="Avatar"
                    class="flex flex-wrap gap-2"
                >
                    <Button
                        v-for="option in avatarOptions"
                        :key="option.value"
                        type="button"
                        :variant="
                            avatarStyle === option.value ? 'default' : 'outline'
                        "
                        size="sm"
                        :aria-pressed="avatarStyle === option.value"
                        :disabled="avatarSaving"
                        @click="setAvatarStyle(option.value)"
                    >
                        {{ option.label }}
                    </Button>
                </div>

                <p class="text-xs text-muted-foreground">
                    The avatar mouths the words your own device voice reads.
                    Nothing is sent to a speech service, and the character
                    itself is free to use.
                </p>
            </CardContent>
        </Card>

        <!-- Daily reminder -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Daily reminder</CardTitle>
                <CardDescription>
                    Get a gentle nudge to practice at a time you choose.
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <div class="flex items-center justify-between gap-4">
                    <span class="text-sm">Remind me to review</span>
                    <div class="flex items-center gap-3">
                        <span
                            v-if="reminderFeedback"
                            role="status"
                            aria-live="polite"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                reminderFeedback === 'saving'
                                    ? 'Saving…'
                                    : 'Saved'
                            }}
                        </span>
                        <Switch
                            v-model:model-value="reminderEnabledModel"
                            aria-label="Remind me to review"
                            :disabled="reminderSaving"
                        />
                    </div>
                </div>

                <p class="text-xs text-muted-foreground">
                    Reminders pause while Review is locked and resume when your
                    Premium access is active.
                </p>

                <div
                    class="space-y-4"
                    :class="!reminder.enabled && 'opacity-60'"
                >
                    <div class="flex items-center justify-between gap-4">
                        <label for="reminder-time" class="text-sm">Time</label>
                        <input
                            id="reminder-time"
                            :value="reminder.time"
                            type="time"
                            :disabled="!reminder.enabled || reminderSaving"
                            aria-label="Reminder time"
                            class="h-8 rounded-lg border border-input bg-transparent px-2.5 text-base focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 focus-visible:outline-none disabled:cursor-not-allowed md:text-sm dark:bg-input/30"
                            @change="setReminderTime"
                        />
                    </div>

                    <div class="space-y-2">
                        <p id="reminder-days-label" class="text-sm">Days</p>
                        <div
                            role="group"
                            aria-labelledby="reminder-days-label"
                            class="flex flex-wrap gap-2"
                        >
                            <Button
                                v-for="day in reminderWeekdays"
                                :key="day.value"
                                type="button"
                                size="sm"
                                :variant="
                                    reminder.days.includes(day.value)
                                        ? 'default'
                                        : 'outline'
                                "
                                :aria-label="day.name"
                                :aria-pressed="
                                    reminder.days.includes(day.value)
                                "
                                :disabled="!reminder.enabled || reminderSaving"
                                @click="toggleReminderDay(day.value)"
                            >
                                {{ day.short }}
                            </Button>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- Level (placeholder) -->
        <Card>
            <CardHeader>
                <CardTitle class="text-base">Your level</CardTitle>
                <CardDescription>
                    Helps tailor suggested topics and review items.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <Select v-model="level">
                    <SelectTrigger
                        class="w-full sm:w-56"
                        aria-label="Your level"
                    >
                        <SelectValue placeholder="Pick a level" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="a2">A2 — Elementary</SelectItem>
                        <SelectItem value="b1">B1 — Intermediate</SelectItem>
                        <SelectItem value="b2"
                            >B2 — Upper intermediate</SelectItem
                        >
                        <SelectItem value="c1">C1 — Advanced</SelectItem>
                    </SelectContent>
                </Select>
            </CardContent>
        </Card>
    </div>
</template>
