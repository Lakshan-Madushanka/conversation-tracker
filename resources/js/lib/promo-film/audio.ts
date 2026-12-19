// Procedural Web Audio API soundtrack: emotional piano/pad -> discovery chimes -> uplifting inspiring progression

const SCENE_CHORDS: Record<number, number[][]> = {
    // Scene 1: Tender reflective A minor / F major / C major / G major
    1: [
        [220, 261.63, 329.63], // Am
        [174.61, 220, 261.63], // F
        [261.63, 329.63, 392.0], // C
        [196.0, 246.94, 293.66], // G
    ],
    // Scene 2: Poignant slightly melancholic D minor / A minor / Bb / A
    2: [
        [146.83, 220, 261.63, 349.23], // Dm7
        [164.81, 220, 261.63, 329.63], // Am/E
        [174.61, 220, 261.63, 349.23], // F
        [196.0, 246.94, 293.66, 329.63], // G6
    ],
    // Scene 3: Hopeful curiosity & discovery (Cadd9 / G / Am7 / Fmaj7)
    3: [
        [261.63, 293.66, 329.63, 392.0],
        [196.0, 246.94, 293.66, 392.0],
        [220.0, 261.63, 329.63, 392.0],
        [174.61, 220.0, 261.63, 329.63],
    ],
    // Scene 4: Momentum & transformation (uplifting D / A / Bm / G)
    4: [
        [293.66, 369.99, 440.0],
        [220.0, 277.18, 329.63],
        [246.94, 293.66, 369.99],
        [196.0, 246.94, 293.66, 392.0],
    ],
    // Scene 5: Joyful confidence (bright G / D / Em / C)
    5: [
        [196.0, 246.94, 293.66, 392.0],
        [293.66, 369.99, 440.0, 587.33],
        [246.94, 329.63, 392.0, 493.88],
        [261.63, 329.63, 392.0, 523.25],
    ],
    // Scene 6: Inspiring finale resolving on radiant G major
    6: [
        [261.63, 329.63, 392.0, 523.25],
        [293.66, 369.99, 440.0, 587.33],
        [196.0, 246.94, 293.66, 392.0, 587.33],
    ],
};

export class CinematicAudioEngine {
    private ctx: AudioContext | null = null;
    private masterGain: GainNode | null = null;
    private enabled = false;
    private lastBeatIndex = -1;
    private currentScene = 1;

    public isEnabled(): boolean {
        return this.enabled;
    }

    public unlockAndSetEnabled(on: boolean): void {
        this.enabled = on;
        if (on) {
            if (!this.ctx) {
                const AudioCtx =
                    window.AudioContext ||
                    (
                        window as unknown as {
                            webkitAudioContext: typeof AudioContext;
                        }
                    ).webkitAudioContext;
                if (!AudioCtx) return;
                this.ctx = new AudioCtx();
                this.masterGain = this.ctx.createGain();
                this.masterGain.gain.value = 0.28;
                this.masterGain.connect(this.ctx.destination);
            }
            if (this.ctx.state === 'suspended') {
                void this.ctx.resume();
            }
        } else if (this.masterGain && this.ctx) {
            this.masterGain.gain.setTargetAtTime(0, this.ctx.currentTime, 0.08);
        }
        if (on && this.masterGain && this.ctx) {
            this.masterGain.gain.setTargetAtTime(
                0.28,
                this.ctx.currentTime,
                0.12,
            );
        }
    }

    public update(filmTime: number, sceneId: number, isPlaying: boolean): void {
        if (!this.enabled || !isPlaying || !this.ctx || !this.masterGain)
            return;
        if (this.ctx.state !== 'running') return;

        const tempo =
            sceneId <= 2
                ? 1.0
                : sceneId === 3
                  ? 1.25
                  : sceneId === 4
                    ? 1.65
                    : 1.5;
        const beatIndex = Math.floor(filmTime * tempo);

        if (sceneId !== this.currentScene) {
            this.currentScene = sceneId;
            this.lastBeatIndex = -1;
        }
        if (beatIndex === this.lastBeatIndex) return;
        this.lastBeatIndex = beatIndex;

        const chords = SCENE_CHORDS[sceneId] ?? SCENE_CHORDS[1];
        const barIndex = Math.floor(beatIndex / 4) % chords.length;
        const stepInBar = beatIndex % 4;
        const chord = chords[barIndex];
        const now = this.ctx.currentTime;

        // Warm sustained string pad on beat 0 of each bar
        if (stepInBar === 0) {
            const padDuration = (4 / tempo) * 1.05;
            chord.slice(0, 3).forEach((freq) => {
                this.playPadTone(
                    freq * 0.5,
                    now,
                    padDuration,
                    sceneId >= 5 ? 0.07 : 0.05,
                );
            });
        }

        // Gentle piano / chime arpeggio note
        const noteIdx = stepInBar % chord.length;
        const baseFreq = chord[noteIdx];
        const octave = sceneId >= 4 ? (stepInBar === 3 ? 2 : 1) : 1;
        this.playPianoTone(
            baseFreq * octave,
            now,
            sceneId <= 2 ? 1.8 : 1.15,
            sceneId <= 2 ? 0.11 : sceneId === 3 ? 0.12 : 0.14,
        );

        // Subtle uplifting melodic high sparkle in Scenes 4–6
        if (sceneId >= 4 && stepInBar % 2 === 0) {
            const topFreq = chord[chord.length - 1] * 2;
            this.playChimeTone(topFreq, now + 0.08, 0.85, 0.05);
        }

        // Final sustained chord warmth on Scene 6 closing moment
        if (sceneId === 6 && filmTime > 73 && stepInBar === 0) {
            [196.0, 293.66, 392.0, 493.88, 587.33].forEach((f) => {
                this.playPadTone(f, now, 4.2, 0.06);
            });
        }
    }

    public reset(): void {
        this.lastBeatIndex = -1;
    }

    private playPianoTone(
        freq: number,
        startTime: number,
        duration: number,
        volume: number,
    ): void {
        if (!this.ctx || !this.masterGain) return;
        const osc = this.ctx.createOscillator();
        const oscHarm = this.ctx.createOscillator();
        const gain = this.ctx.createGain();
        const filter = this.ctx.createBiquadFilter();

        osc.type = 'triangle';
        osc.frequency.setValueAtTime(freq, startTime);
        oscHarm.type = 'sine';
        oscHarm.frequency.setValueAtTime(freq * 2, startTime);

        filter.type = 'lowpass';
        filter.frequency.setValueAtTime(2200, startTime);
        filter.frequency.exponentialRampToValueAtTime(
            520,
            startTime + duration,
        );

        gain.gain.setValueAtTime(0.0001, startTime);
        gain.gain.linearRampToValueAtTime(volume, startTime + 0.018);
        gain.gain.exponentialRampToValueAtTime(0.0001, startTime + duration);

        const harmGain = this.ctx.createGain();
        harmGain.gain.value = 0.25;

        osc.connect(filter);
        oscHarm.connect(harmGain);
        harmGain.connect(filter);
        filter.connect(gain);
        gain.connect(this.masterGain);

        osc.start(startTime);
        oscHarm.start(startTime);
        osc.stop(startTime + duration + 0.05);
        oscHarm.stop(startTime + duration + 0.05);
    }

    private playPadTone(
        freq: number,
        startTime: number,
        duration: number,
        volume: number,
    ): void {
        if (!this.ctx || !this.masterGain) return;
        const osc = this.ctx.createOscillator();
        const filter = this.ctx.createBiquadFilter();
        const gain = this.ctx.createGain();

        osc.type = 'sawtooth';
        osc.frequency.setValueAtTime(freq, startTime);

        filter.type = 'lowpass';
        filter.frequency.setValueAtTime(640, startTime);

        gain.gain.setValueAtTime(0.0001, startTime);
        gain.gain.linearRampToValueAtTime(volume, startTime + 0.45);
        gain.gain.setValueAtTime(
            volume * 0.85,
            startTime + Math.max(0.5, duration - 0.8),
        );
        gain.gain.exponentialRampToValueAtTime(0.0001, startTime + duration);

        osc.connect(filter);
        filter.connect(gain);
        gain.connect(this.masterGain);

        osc.start(startTime);
        osc.stop(startTime + duration + 0.05);
    }

    private playChimeTone(
        freq: number,
        startTime: number,
        duration: number,
        volume: number,
    ): void {
        if (!this.ctx || !this.masterGain) return;
        const osc = this.ctx.createOscillator();
        const gain = this.ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(freq, startTime);
        gain.gain.setValueAtTime(0.0001, startTime);
        gain.gain.linearRampToValueAtTime(volume, startTime + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, startTime + duration);
        osc.connect(gain);
        gain.connect(this.masterGain);
        osc.start(startTime);
        osc.stop(startTime + duration + 0.05);
    }

    public dispose(): void {
        if (this.ctx) {
            void this.ctx.close();
            this.ctx = null;
            this.masterGain = null;
        }
    }
}
