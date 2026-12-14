<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { MoonIcon, SunIcon } from '@lucide/vue';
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
import { SPEECH_RATES, speechRateLabel } from '@/lib/speech/rates';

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

const reminderEnabled = ref(false);
const reminderTime = ref('08:00');
const level = ref('b1');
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

        <!-- Daily reminder (placeholder) -->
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
                    <Switch
                        v-model:model-value="reminderEnabled"
                        aria-label="Remind me to review"
                    />
                </div>

                <div
                    class="flex items-center justify-between gap-4"
                    :class="
                        !reminderEnabled && 'pointer-events-none opacity-60'
                    "
                >
                    <label for="reminder-time" class="text-sm">Time</label>
                    <input
                        id="reminder-time"
                        v-model="reminderTime"
                        type="time"
                        :disabled="!reminderEnabled"
                        class="h-8 rounded-lg border border-input bg-transparent px-2.5 text-base md:text-sm"
                    />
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
