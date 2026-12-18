import * as THREE from 'three';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { FILM_DURATION, getSceneAtTime } from './story';
import { CinematicAudioEngine } from './audio';
import {
    applyExpression,
    applySeatedPose,
    applyWalkCycle,
    createCharacter,
    resetPose,
    type CharacterRig,
} from './characters';
import {
    createParkPromenadeEnv,
    createPracticeStageEnv,
    createSmartphone,
    createStudyAndClassroomEnv,
    type ParkEnv,
    type PracticeStageEnv,
    type SmartphoneRig,
    type StudyRoomEnv,
} from './environments';
import { createContactShadowTexture } from './textures';

export interface FilmCallbacks {
    onTimeUpdate: (time: number, sceneId: number) => void;
    onEnded: () => void;
    onContextLost?: (lost: boolean) => void;
}

const _camPos = new THREE.Vector3();
const _camLook = new THREE.Vector3();
const _colorBg = new THREE.Color();
const _colorFog = new THREE.Color();
const _colorSkyTop = new THREE.Color();
const _colorSkyHorizon = new THREE.Color();

function smooth01(t: number): number {
    const c = Math.max(0, Math.min(1, t));
    return c * c * (3 - 2 * c);
}

function easeOutCubic(t: number): number {
    const c = Math.max(0, Math.min(1, t));
    return 1 - Math.pow(1 - c, 3);
}

export class FilmEngine {
    private container: HTMLElement;
    private renderer: THREE.WebGLRenderer;
    private scene: THREE.Scene;
    private camera: THREE.PerspectiveCamera;
    private isSoftwareGl: boolean;
    private audio = new CinematicAudioEngine();
    private callbacks: FilmCallbacks;

    private studyEnv: StudyRoomEnv;
    private parkEnv: ParkEnv;
    private practiceEnv: PracticeStageEnv;

    private arjun: CharacterRig;
    private elena: CharacterRig;
    private teacher: CharacterRig;
    private arjunShadow: THREE.Mesh;
    private elenaShadow: THREE.Mesh;

    private handPhone: SmartphoneRig;
    private heroPhone: SmartphoneRig;

    private keyLight: THREE.DirectionalLight;
    private fillLight: THREE.DirectionalLight;
    private rimLight: THREE.DirectionalLight;
    private hemiLight: THREE.HemisphereLight;
    private fog: THREE.FogExp2;

    private filmTime = 0;
    private playing = true;
    private playbackSpeed = 1;
    private lastPerfTime = 0;
    private frameId = 0;
    private disposed = false;
    private lastReportedTime = -1;
    private resizeObserver: ResizeObserver;

    private onContextLostBound = (e: Event) => {
        e.preventDefault();
        this.callbacks.onContextLost?.(true);
    };
    private onContextRestoredBound = () => {
        this.callbacks.onContextLost?.(false);
    };

    constructor(container: HTMLElement, callbacks: FilmCallbacks) {
        this.container = container;
        this.callbacks = callbacks;

        this.isSoftwareGl = (() => {
            try {
                const probe = document
                    .createElement('canvas')
                    .getContext('webgl2');
                if (!probe) return true;
                const ext = probe.getExtension('WEBGL_debug_renderer_info');
                const param = ext
                    ? ext.UNMASKED_RENDERER_WEBGL
                    : probe.RENDERER;
                const gpu = String(probe.getParameter(param));
                probe.getExtension('WEBGL_lose_context')?.loseContext();
                return /SwiftShader|llvmpipe|softpipe|Software|Basic Render/i.test(
                    gpu,
                );
            } catch {
                return true;
            }
        })();

        this.renderer = new THREE.WebGLRenderer({
            antialias: !this.isSoftwareGl,
            powerPreference: 'high-performance',
        });
        this.renderer.outputColorSpace = THREE.SRGBColorSpace;
        this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
        this.renderer.toneMappingExposure = 1.08;
        this.renderer.setPixelRatio(
            this.isSoftwareGl ? 1 : Math.min(window.devicePixelRatio || 1, 2),
        );
        this.renderer.shadowMap.enabled = !this.isSoftwareGl;
        this.renderer.shadowMap.type = THREE.PCFSoftShadowMap;
        this.renderer.domElement.style.display = 'block';
        this.renderer.domElement.style.width = '100%';
        this.renderer.domElement.style.height = '100%';
        this.renderer.domElement.addEventListener(
            'webglcontextlost',
            this.onContextLostBound,
        );
        this.renderer.domElement.addEventListener(
            'webglcontextrestored',
            this.onContextRestoredBound,
        );
        container.appendChild(this.renderer.domElement);

        const anisotropy = Math.min(
            8,
            this.renderer.capabilities.getMaxAnisotropy() || 1,
        );

        this.scene = new THREE.Scene();
        this.scene.background = new THREE.Color(0x131926);
        this.fog = new THREE.FogExp2(0x131926, 0.022);
        this.scene.fog = this.fog;

        // Studio RoomEnvironment reflection map for realistic metallic & glass surfaces
        const pmremGenerator = new THREE.PMREMGenerator(this.renderer);
        this.scene.environment = pmremGenerator.fromScene(
            new RoomEnvironment(),
            0.04,
        ).texture;
        pmremGenerator.dispose();

        const width = Math.max(1, container.clientWidth);
        const height = Math.max(1, container.clientHeight);
        this.camera = new THREE.PerspectiveCamera(40, width / height, 0.1, 140);
        this.renderer.setSize(width, height);

        // Balanced warm/cool 3-point lighting rig
        this.hemiLight = new THREE.HemisphereLight(0xb8d0f0, 0x4b3b2d, 0.85);
        this.scene.add(this.hemiLight);

        this.keyLight = new THREE.DirectionalLight(0xffdfad, 2.1);
        this.keyLight.position.set(5.5, 9.0, 6.2);
        this.keyLight.castShadow = !this.isSoftwareGl;
        this.keyLight.shadow.mapSize.set(1024, 1024);
        const d = 10;
        this.keyLight.shadow.camera.left = -d;
        this.keyLight.shadow.camera.right = d;
        this.keyLight.shadow.camera.top = d;
        this.keyLight.shadow.camera.bottom = -d;
        this.keyLight.shadow.camera.near = 0.5;
        this.keyLight.shadow.camera.far = 28;
        this.keyLight.shadow.bias = -0.0005;
        this.keyLight.shadow.normalBias = 0.02;
        this.scene.add(this.keyLight);

        this.fillLight = new THREE.DirectionalLight(0x9ac1f5, 0.75);
        this.fillLight.position.set(-5.5, 4.0, 3.5);
        this.scene.add(this.fillLight);

        this.rimLight = new THREE.DirectionalLight(0xffcc88, 1.05);
        this.rimLight.position.set(-2.5, 5.2, -6.5);
        this.scene.add(this.rimLight);

        // Build all three rich environments
        this.studyEnv = createStudyAndClassroomEnv(anisotropy);
        this.parkEnv = createParkPromenadeEnv(anisotropy);
        this.practiceEnv = createPracticeStageEnv();

        this.scene.add(this.studyEnv.group);
        this.scene.add(this.parkEnv.group);
        this.scene.add(this.practiceEnv.group);

        // Build consistent hero characters
        this.arjun = createCharacter({
            skinColor: 0xc68d65,
            hairColor: 0x1c1714,
            shirtColor: 0xf4f0e8,
            jacketColor: 0xd49635, // Iconic warm saffron-mustard cardigan
            pantsColor: 0x263242,
            shoeColor: 0xf2f0eb,
            eyeColor: 0x2e1f14,
            isFemale: false,
            hasSatchel: true,
        });
        this.scene.add(this.arjun.root);

        this.elena = createCharacter({
            skinColor: 0xe8c4a6,
            hairColor: 0x6b3a28,
            shirtColor: 0xf7f2e8,
            jacketColor: 0x3b7a75, // Teal-sage trench jacket
            pantsColor: 0x5c5348,
            shoeColor: 0x8f5b3a,
            eyeColor: 0x3c7d82,
            isFemale: true,
        });
        this.scene.add(this.elena.root);

        this.teacher = createCharacter({
            skinColor: 0xd8a888,
            hairColor: 0x3b3532,
            shirtColor: 0xeef2f6,
            jacketColor: 0x384b61,
            pantsColor: 0x2c333d,
            shoeColor: 0x2a2623,
            eyeColor: 0x2f251e,
            isFemale: false,
        });
        this.teacher.root.position.copy(this.studyEnv.teacherPos);
        this.teacher.root.rotation.y = -0.75;
        this.studyEnv.group.add(this.teacher.root);

        // Grounded soft contact shadows directly beneath hero actors
        const shadowTex = createContactShadowTexture();
        const shadowMat = new THREE.MeshBasicMaterial({
            map: shadowTex,
            transparent: true,
            depthWrite: false,
            opacity: 0.45,
        });
        this.arjunShadow = new THREE.Mesh(
            new THREE.PlaneGeometry(0.95, 0.95),
            shadowMat,
        );
        this.arjunShadow.rotation.x = -Math.PI / 2;
        this.arjunShadow.position.y = 0.048;
        this.scene.add(this.arjunShadow);

        this.elenaShadow = new THREE.Mesh(
            new THREE.PlaneGeometry(0.92, 0.92),
            shadowMat,
        );
        this.elenaShadow.rotation.x = -Math.PI / 2;
        this.elenaShadow.position.y = 0.048;
        this.scene.add(this.elenaShadow);

        // Handheld smartphone attached to Arjun's right hand
        this.handPhone = createSmartphone(0.62, anisotropy);
        this.handPhone.group.position.set(0, -0.02, 0.06);
        this.handPhone.group.rotation.set(-0.6, Math.PI, 0);
        this.arjun.rightHandAnchor.add(this.handPhone.group);

        // Hero dramatic floating smartphone showcase for Scenes 3 & 4
        this.heroPhone = createSmartphone(2.35, anisotropy);
        this.scene.add(this.heroPhone.group);

        // Handle responsive sizing
        this.resizeObserver = new ResizeObserver(() => this.handleResize());
        this.resizeObserver.observe(container);

        // Initialize frame 0 cleanly
        this.applyFilmState(0);
        if (!this.isSoftwareGl) {
            this.renderer.compile(this.scene, this.camera);
        }

        this.lastPerfTime = performance.now();
        this.scheduleNext();
    }

    public setPlaying(play: boolean): void {
        this.playing = play;
        if (play && this.filmTime >= FILM_DURATION - 0.05) {
            this.filmTime = 0;
            this.audio.reset();
        }
        this.lastPerfTime = performance.now();
    }

    public seek(time: number): void {
        this.filmTime = Math.max(0, Math.min(FILM_DURATION, time));
        this.audio.reset();
        this.applyFilmState(this.filmTime);
        const scene = getSceneAtTime(this.filmTime);
        this.callbacks.onTimeUpdate(this.filmTime, scene.id);
        this.renderer.render(this.scene, this.camera);
    }

    public setSpeed(speed: number): void {
        this.playbackSpeed = speed;
    }

    public setMusicEnabled(on: boolean): void {
        this.audio.unlockAndSetEnabled(on);
    }

    private handleResize(): void {
        if (this.disposed) return;
        const width = Math.max(1, this.container.clientWidth);
        const height = Math.max(1, this.container.clientHeight);
        this.camera.aspect = width / height;
        this.camera.updateProjectionMatrix();
        this.renderer.setSize(width, height);
        this.renderer.render(this.scene, this.camera);
    }

    private scheduleNext(): void {
        if (this.disposed) return;
        if (this.isSoftwareGl) {
            this.afterDraw(() => this.tick());
        } else {
            this.frameId = requestAnimationFrame(() => this.tick());
        }
    }

    private afterDraw(cb: () => void): void {
        const gl = this.renderer.getContext() as WebGL2RenderingContext;
        const sync = gl.fenceSync
            ? gl.fenceSync(gl.SYNC_GPU_COMMANDS_COMPLETE, 0)
            : null;
        if (sync) gl.flush();
        const poll = () => {
            if (this.disposed) {
                if (sync) gl.deleteSync(sync);
                return;
            }
            const state =
                sync && gl.getSyncParameter
                    ? gl.getSyncParameter(sync, gl.SYNC_STATUS)
                    : gl.SIGNALED;
            if (state === gl.UNSIGNALED) {
                this.frameId = window.setTimeout(poll, 5);
            } else {
                if (sync) gl.deleteSync(sync);
                this.frameId = window.setTimeout(cb, 80);
            }
        };
        this.frameId = window.setTimeout(poll, 5);
    }

    private tick(): void {
        if (this.disposed) return;
        const now = performance.now();
        const rawDt = (now - this.lastPerfTime) / 1000;
        this.lastPerfTime = now;
        const dt = Math.min(0.08, Math.max(0, rawDt));

        if (this.playing) {
            this.filmTime += dt * this.playbackSpeed;
            if (this.filmTime >= FILM_DURATION) {
                this.filmTime = FILM_DURATION;
                this.playing = false;
                this.callbacks.onEnded();
            }
        }

        this.applyFilmState(this.filmTime);

        const activeScene = getSceneAtTime(this.filmTime);
        this.audio.update(this.filmTime, activeScene.id, this.playing);

        if (
            Math.abs(this.filmTime - this.lastReportedTime) >= 0.08 ||
            !this.playing
        ) {
            this.lastReportedTime = this.filmTime;
            this.callbacks.onTimeUpdate(this.filmTime, activeScene.id);
        }

        this.renderer.render(this.scene, this.camera);
        this.scheduleNext();
    }

    private applyFilmState(t: number): void {
        resetPose(this.arjun);
        resetPose(this.elena);
        resetPose(this.teacher);

        this.studyEnv.group.visible = false;
        this.parkEnv.group.visible = false;
        this.practiceEnv.group.visible = false;
        this.elena.root.visible = false;
        this.elenaShadow.visible = false;
        this.arjun.root.visible = true;
        this.arjunShadow.visible = true;
        this.handPhone.group.visible = false;
        this.heroPhone.group.visible = false;
        if (this.arjun.satchelGroup) this.arjun.satchelGroup.visible = false;

        // Subtle organic particle float
        this.studyEnv.particles.rotation.y = t * 0.06;
        this.parkEnv.pollenParticles.position.y = Math.sin(t * 0.45) * 0.12;
        this.parkEnv.pollenParticles.rotation.y = t * 0.02;
        this.practiceEnv.particles.rotation.y = t * 0.09;

        // =========================================================================
        // SCENE 1: The Dream of Speaking English (0s – 14s)
        // =========================================================================
        if (t < 14) {
            this.studyEnv.group.visible = true;
            _colorBg.setHex(0x162033);
            _colorFog.setHex(0x162033);
            this.fog.density = 0.024;
            this.studyEnv.lampLight.intensity = 5.4 + Math.sin(t * 2.2) * 0.15;
            this.studyEnv.windowGlowMat.color.setHex(0x284578);
            this.hemiLight.color.setHex(0x9ab8e8);
            this.hemiLight.groundColor.setHex(0x523722);
            this.hemiLight.intensity = 0.72;
            this.keyLight.color.setHex(0xffcb82);
            this.keyLight.intensity = 1.65;
            this.keyLight.position.set(2.4, 5.2, 4.2);
            this.fillLight.color.setHex(0x7ca2dc);
            this.fillLight.intensity = 0.65;
            this.rimLight.color.setHex(0xffb56b);
            this.rimLight.intensity = 0.85;

            // Beat 1A (0 – 6.2s): Evening study desk with grammar books
            if (t < 6.2) {
                const p = t / 6.2;
                this.arjun.root.position.set(0, 0, -0.02);
                this.arjun.root.rotation.y = Math.PI;
                applySeatedPose(this.arjun);
                this.arjun.spine.rotation.x = 0.24;
                this.arjun.head.rotation.x = 0.22 + Math.sin(t * 1.4) * 0.04;
                this.arjun.head.rotation.y = Math.sin(t * 0.9) * 0.12;
                // Arms leaning over open grammar book
                this.arjun.leftShoulder.rotation.set(-0.78, 0.18, 0.16);
                this.arjun.leftElbow.rotation.x = -0.82;
                this.arjun.rightShoulder.rotation.set(-0.82, -0.18, -0.16);
                this.arjun.rightElbow.rotation.x =
                    -0.78 + Math.sin(t * 3.5) * 0.08;
                applyExpression(
                    this.arjun,
                    p > 0.7 ? 'speaking' : 'focused',
                    t,
                    0,
                );

                this.arjunShadow.position.set(0, 0.02, -0.02);

                // Smooth warm dolly from wide desk into intimate expressive side-front shot
                _camPos.set(
                    THREE.MathUtils.lerp(-2.35, -1.25, smooth01(p)),
                    THREE.MathUtils.lerp(1.92, 1.55, smooth01(p)),
                    THREE.MathUtils.lerp(2.35, 1.35, smooth01(p)),
                );
                _camLook.set(0.05, 1.18, -0.52);
            } else {
                // Beat 1B (6.2 – 14s): Classroom nook with teacher & whiteboard
                const p = (t - 6.2) / 7.8;
                this.arjun.root.position.set(4.2, 0, 0.25);
                this.arjun.root.rotation.y = Math.PI;
                applySeatedPose(this.arjun);
                this.arjun.spine.rotation.x = 0.14;
                this.arjun.head.rotation.y = -0.22;
                this.arjun.head.rotation.x =
                    p < 0.65 ? -0.05 + Math.sin(t * 2.2) * 0.05 : 0.18;
                this.arjun.rightShoulder.rotation.set(-0.72, -0.1, -0.15);
                this.arjun.rightElbow.rotation.x =
                    -0.8 + Math.sin(t * 6.0) * 0.06;
                this.arjun.leftShoulder.rotation.set(-0.55, 0.2, 0.15);
                this.arjun.leftElbow.rotation.x = -0.7;

                // Teacher gesturing beside whiteboard
                this.teacher.root.visible = true;
                this.teacher.rightShoulder.rotation.set(
                    -0.65 + Math.sin(t * 2.6) * 0.22,
                    0.1,
                    -0.25,
                );
                this.teacher.rightElbow.rotation.x = -0.65;
                this.teacher.head.rotation.y = Math.sin(t * 1.1) * 0.18;
                applyExpression(this.teacher, 'speaking', t, 2.2);

                // Shift Arjun's expression from focused note-taking to hesitant self-doubt
                applyExpression(this.arjun, p > 0.58 ? 'sad' : 'focused', t, 0);
                this.arjunShadow.position.set(4.2, 0.02, 0.25);

                _camPos.set(
                    THREE.MathUtils.lerp(2.35, 3.25, smooth01(p)),
                    THREE.MathUtils.lerp(1.98, 1.56, smooth01(p)),
                    THREE.MathUtils.lerp(2.65, 1.85, smooth01(p)),
                );
                _camLook.set(4.55, 1.32, -0.85);
            }

            // =========================================================================
            // SCENE 2: The Awkward Encounter (14s – 28s)
            // =========================================================================
        } else if (t < 28) {
            const local = t - 14;
            this.parkEnv.group.visible = true;
            this.elena.root.visible = true;
            this.elenaShadow.visible = true;
            if (this.arjun.satchelGroup) this.arjun.satchelGroup.visible = true;

            // Slightly cooler, muted golden-afternoon grading during the awkward pause
            const dimAmt =
                smooth01((local - 3.5) / 2.2) *
                (1 - smooth01((local - 12.5) / 1.5));
            _colorSkyTop
                .setHex(0x648fb8)
                .lerp(new THREE.Color(0x526b82), dimAmt * 0.55);
            _colorSkyHorizon
                .setHex(0xe8c59e)
                .lerp(new THREE.Color(0xcabcae), dimAmt * 0.55);
            const skyUniforms = (
                this.parkEnv.skyMesh.material as THREE.ShaderMaterial
            ).uniforms;
            skyUniforms.topColor.value.copy(_colorSkyTop);
            skyUniforms.horizonColor.value.copy(_colorSkyHorizon);

            _colorBg.copy(_colorSkyHorizon);
            _colorFog.copy(_colorSkyHorizon);
            this.fog.density = 0.015;
            this.hemiLight.color.setHex(0xc9dff5);
            this.hemiLight.groundColor.setHex(0x6a614e);
            this.hemiLight.intensity = 0.92;
            this.keyLight.color.setHex(0xffe0b2);
            this.keyLight.intensity = THREE.MathUtils.lerp(2.1, 1.65, dimAmt);
            this.keyLight.position.set(7.5, 9.0, 5.5);
            this.fillLight.color.setHex(0x9fbce0);
            this.fillLight.intensity = 0.78;
            this.rimLight.color.setHex(0xffe5b8);
            this.rimLight.intensity = 0.9;

            if (local < 2.2) {
                // Approach from opposite sides of park promenade
                const p = smooth01(local / 2.2);
                const ax = THREE.MathUtils.lerp(-3.2, -0.78, p);
                const ex = THREE.MathUtils.lerp(3.2, 0.78, p);
                this.arjun.root.position.set(ax, 0.04, 0.2);
                this.arjun.root.rotation.y = Math.PI / 2;
                applyWalkCycle(this.arjun, local * 6.0, 0.36, 0.5);
                applyExpression(this.arjun, 'neutral', t, 0);

                this.elena.root.position.set(ex, 0.04, 0.15);
                this.elena.root.rotation.y = -Math.PI / 2;
                applyWalkCycle(this.elena, local * 6.0 + 1.4, 0.38, 0.85);
                applyExpression(this.elena, 'smile', t, 1.2);
            } else if (local < 10.2) {
                // Friendly greeting -> Arjun struggles -> Elena kindly nods & moves on
                this.arjun.root.position.set(-0.78, 0.04, 0.2);
                this.arjun.root.rotation.y = 1.25;
                this.elena.root.position.set(0.78, 0.04, 0.15);
                this.elena.root.rotation.y = -1.25;

                if (local < 4.0) {
                    // Elena greets with friendly wave
                    this.elena.rightShoulder.rotation.set(-0.3, 0, -2.35);
                    this.elena.rightElbow.rotation.set(
                        0,
                        0,
                        -0.35 + Math.sin(t * 9) * 0.25,
                    );
                    applyExpression(this.elena, 'speaking', t, 1.2);
                    applyExpression(this.arjun, 'surprised', t, 0);
                    this.arjun.spine.rotation.x = 0.06;
                } else if (local < 8.0) {
                    // Arjun hesitates, stammers, looks away awkwardly
                    this.arjun.spine.rotation.x = 0.16;
                    this.arjun.head.rotation.y =
                        -0.3 + Math.sin(t * 1.9) * 0.14;
                    this.arjun.head.rotation.x = 0.18;
                    this.arjun.leftPupil.position.x = -0.008;
                    this.arjun.rightPupil.position.x = -0.008;
                    this.arjun.rightShoulder.rotation.set(-0.65, 0.1, -0.2);
                    this.arjun.rightElbow.rotation.x = -1.25;
                    applyExpression(this.arjun, 'awkward', t, 0);
                    applyExpression(this.elena, 'smile', t, 1.2);
                    this.elena.head.rotation.z = 0.08;
                } else {
                    // Elena nods warmly and walks away to the right
                    const wp = (local - 8.0) / 2.2;
                    this.elena.root.position.set(0.78 + wp * 3.8, 0.04, 0.15);
                    this.elena.root.rotation.y = Math.PI / 2;
                    applyWalkCycle(this.elena, wp * 12, 0.36, 0.8);
                    applyExpression(this.elena, 'smile', t, 1.2);

                    this.arjun.spine.rotation.x = 0.22;
                    this.arjun.head.rotation.x = 0.26;
                    applyExpression(this.arjun, 'sad', t, 0);
                }
            } else {
                // Arjun walks away slowly looking down, thinking: "Why can't I speak confidently?"
                const wp = (local - 10.2) / 3.8;
                this.arjun.root.position.set(
                    -0.78 - wp * 1.65,
                    0.04,
                    0.2 + wp * 0.4,
                );
                this.arjun.root.rotation.y = -Math.PI * 0.45;
                applyWalkCycle(this.arjun, wp * 9.0, 0.24, 0.12);
                this.arjun.spine.rotation.x = 0.22;
                this.arjun.head.rotation.x = 0.32;
                applyExpression(this.arjun, 'sad', t, 0);
                this.elena.root.visible = false;
                this.elenaShadow.visible = false;
            }

            this.arjunShadow.position.set(
                this.arjun.root.position.x,
                0.048,
                this.arjun.root.position.z,
            );
            this.elenaShadow.position.set(
                this.elena.root.position.x,
                0.048,
                this.elena.root.position.z,
            );

            // Cinematic camera arc from wide two-shot to close emotional portrait on Arjun
            if (local < 4.2) {
                _camPos.set(0.1, 1.72, 4.95 - local * 0.25);
                _camLook.set(0, 1.26, 0.15);
            } else if (local < 9.5) {
                _camPos.set(
                    THREE.MathUtils.lerp(
                        0.65,
                        -0.35,
                        smooth01((local - 4.2) / 5.3),
                    ),
                    1.48,
                    3.2,
                );
                _camLook.set(-0.22, 1.32, 0.15);
            } else {
                const cp = smooth01((local - 9.5) / 4.5);
                _camPos.set(
                    this.arjun.root.position.x - 1.35 + cp * 0.3,
                    1.42,
                    this.arjun.root.position.z + 2.4,
                );
                _camLook.set(
                    this.arjun.root.position.x,
                    1.28,
                    this.arjun.root.position.z,
                );
            }

            // =========================================================================
            // SCENE 3: Discovering the Solution (28s – 41s)
            // =========================================================================
        } else if (t < 41) {
            const local = t - 28;
            const p = local / 13;
            this.studyEnv.group.visible = true;
            this.handPhone.group.visible = true;
            this.heroPhone.group.visible = true;

            _colorBg.setHex(0x131d2e);
            _colorFog.setHex(0x131d2e);
            this.fog.density = 0.02;
            this.studyEnv.lampLight.intensity = 4.5 + p * 1.4;
            this.hemiLight.color.setHex(0xa8c8f5);
            this.hemiLight.groundColor.setHex(0x3b2c1d);
            this.hemiLight.intensity = 0.85;
            this.keyLight.color.setHex(0xffe1ad);
            this.keyLight.intensity = 1.95;
            this.keyLight.position.set(3.2, 5.5, 4.8);
            this.rimLight.color.setHex(0x5eead4);
            this.rimLight.intensity = 1.15;

            // Arjun standing happily in front of desk, holding phone, eyes widening with hope
            this.arjun.root.position.set(-0.62, 0, 0.45);
            this.arjun.root.rotation.y = 0.48;
            this.arjun.spine.rotation.x = THREE.MathUtils.lerp(
                0.12,
                -0.02,
                smooth01(p),
            );
            this.arjun.head.rotation.x = 0.14 - smooth01(p) * 0.12;
            this.arjun.head.rotation.y = 0.28;
            this.arjun.rightShoulder.rotation.set(-0.88, -0.18, -0.2);
            this.arjun.rightElbow.rotation.x = -0.82;
            this.arjun.leftShoulder.rotation.set(-0.72, 0.28, 0.18);
            this.arjun.leftElbow.rotation.x = -0.85;

            applyExpression(
                this.arjun,
                p < 0.28 ? 'surprised' : p < 0.65 ? 'smile' : 'excited',
                t,
                0,
            );
            this.arjunShadow.position.set(-0.62, 0.02, 0.45);

            // Update SpeakFlow App showcase screen smoothly across app features
            const mode =
                local < 4.5
                    ? 'discover'
                    : local < 8.8
                      ? 'conversation'
                      : 'correction';
            this.handPhone.updateScreen(t, mode, p);
            this.heroPhone.updateScreen(t, mode, p);

            // Float dramatic large smartphone beside Arjun angled cleanly toward camera
            const enter = easeOutCubic(local / 1.4);
            this.heroPhone.group.position.set(
                THREE.MathUtils.lerp(1.4, 0.62, enter),
                1.32 + Math.sin(t * 2.1) * 0.04,
                0.55,
            );
            this.heroPhone.group.rotation.set(
                -0.04,
                -0.22 + Math.sin(t * 1.1) * 0.05,
                0.02,
            );

            _camPos.set(
                THREE.MathUtils.lerp(0.15, -0.02, smooth01(p)),
                1.44,
                THREE.MathUtils.lerp(3.25, 2.75, smooth01(p)),
            );
            _camLook.set(0.05, 1.32, 0.45);

            // =========================================================================
            // SCENE 4: The Transformation Through Practice (41s – 57s)
            // =========================================================================
        } else if (t < 57) {
            const local = t - 41;
            const p = local / 16; // 0 = Week 1, 1 = Week 6
            this.practiceEnv.group.visible = true;
            this.handPhone.group.visible = true;
            this.heroPhone.group.visible = true;

            // Gradually brighten sky/background from cool indigo morning to radiant golden sunrise!
            _colorBg
                .setHex(0x162238)
                .lerp(new THREE.Color(0x3a2e2e), smooth01(p) * 0.65);
            _colorFog.copy(_colorBg);
            this.fog.density = 0.025;
            this.hemiLight.color
                .setHex(0xa8c8f5)
                .lerp(new THREE.Color(0xffe2b8), p);
            this.hemiLight.groundColor.setHex(0x283044);
            this.hemiLight.intensity = 0.95 + p * 0.2;
            this.keyLight.color.setHex(0xffdfad);
            this.keyLight.intensity = 1.9 + p * 0.55;
            this.keyLight.position.set(4.5, 6.5, 5.2);
            this.rimLight.color
                .setHex(0x5eead4)
                .lerp(new THREE.Color(0xfbbf24), p);
            this.rimLight.intensity = 1.4;

            // Rotate glowing golden stage ring & orbiting scenario props
            this.practiceEnv.ringMesh.rotation.z = t * 0.35;
            this.practiceEnv.ringMesh.scale.setScalar(
                0.95 + Math.sin(t * 2) * 0.03,
            );
            (
                this.practiceEnv.haloMesh.material as THREE.MeshBasicMaterial
            ).opacity = 0.18 + p * 0.26;

            this.practiceEnv.floatingProps.forEach((prop, idx) => {
                const ang = t * 0.55 + (idx * Math.PI * 2) / 3;
                prop.position.set(
                    Math.cos(ang) * 2.25,
                    1.45 + Math.sin(t * 1.8 + idx) * 0.22,
                    Math.sin(ang) * 1.6 - 0.5,
                );
                prop.rotation.y = t * 0.8 + idx;
            });

            // Arjun evolves from hesitant posture -> expressive confident speaker!
            this.arjun.root.position.set(-0.68, 0, 0.2);
            this.arjun.root.rotation.y = 0.32 + Math.sin(t * 0.7) * 0.14;
            this.arjun.spine.rotation.x = THREE.MathUtils.lerp(0.14, -0.04, p);
            this.arjun.head.rotation.x = THREE.MathUtils.lerp(0.14, -0.02, p);
            this.arjun.head.rotation.y = Math.sin(t * 1.4) * 0.18;

            const gestureAmt = THREE.MathUtils.lerp(0.18, 0.78, p);
            this.arjun.rightShoulder.rotation.set(
                -0.72 + Math.sin(t * 3.8) * gestureAmt * 0.2,
                -0.12,
                -0.22,
            );
            this.arjun.rightElbow.rotation.x = -0.82;
            this.arjun.leftShoulder.rotation.set(
                -0.35 - Math.abs(Math.sin(t * 3.1)) * gestureAmt * 0.6,
                0.2,
                0.18 + Math.sin(t * 2.5) * gestureAmt * 0.25,
            );
            this.arjun.leftElbow.rotation.x =
                -0.75 - Math.cos(t * 3.1) * gestureAmt * 0.35;

            applyExpression(
                this.arjun,
                p < 0.28 ? 'awkward' : p < 0.65 ? 'speaking' : 'smile',
                t,
                0,
            );
            this.arjunShadow.position.set(-0.68, 0.02, 0.2);

            // Cycle SpeakFlow app screen through conversation -> correction -> progress
            const mode =
                local < 4.5
                    ? 'conversation'
                    : local < 9.5
                      ? 'correction'
                      : 'progress';
            this.handPhone.updateScreen(t, mode, p);
            this.heroPhone.updateScreen(t, mode, p);

            this.heroPhone.group.position.set(
                0.74,
                1.32 + Math.sin(t * 2.0) * 0.05,
                0.35,
            );
            this.heroPhone.group.rotation.set(
                -0.02,
                -0.28 + Math.sin(t * 0.9) * 0.06,
                0.01,
            );

            // Dynamic montage camera sweep
            const sweep = Math.sin(p * Math.PI * 1.4 - 0.7) * 0.85;
            _camPos.set(
                sweep,
                THREE.MathUtils.lerp(1.48, 1.38, p),
                THREE.MathUtils.lerp(3.65, 3.05, p),
            );
            _camLook.set(0.05, 1.28, 0.2);

            // =========================================================================
            // SCENE 5: The Second Encounter (57s – 69s)
            // =========================================================================
        } else if (t < 69) {
            const local = t - 57;
            const p = local / 12;
            this.parkEnv.group.visible = true;
            this.elena.root.visible = true;
            this.elenaShadow.visible = true;
            if (this.arjun.satchelGroup) this.arjun.satchelGroup.visible = true;

            // Vibrant warm golden-afternoon sunlight!
            _colorSkyTop.setHex(0x4c90cc);
            _colorSkyHorizon.setHex(0xf9c98c);
            const skyUniforms = (
                this.parkEnv.skyMesh.material as THREE.ShaderMaterial
            ).uniforms;
            skyUniforms.topColor.value.copy(_colorSkyTop);
            skyUniforms.horizonColor.value.copy(_colorSkyHorizon);

            _colorBg.copy(_colorSkyHorizon);
            _colorFog.copy(_colorSkyHorizon);
            this.fog.density = 0.013;
            this.hemiLight.color.setHex(0xd4e8ff);
            this.hemiLight.groundColor.setHex(0x7c6844);
            this.hemiLight.intensity = 1.05;
            this.keyLight.color.setHex(0xffe1a8);
            this.keyLight.intensity = 2.45;
            this.keyLight.position.set(8.5, 9.5, 6.2);
            this.fillLight.color.setHex(0xa8cff5);
            this.fillLight.intensity = 0.9;
            this.rimLight.color.setHex(0xffd27a);
            this.rimLight.intensity = 1.35;

            if (local < 1.8) {
                const wp = smooth01(local / 1.8);
                this.arjun.root.position.set(
                    THREE.MathUtils.lerp(-2.4, -0.72, wp),
                    0.04,
                    0.15,
                );
                this.arjun.root.rotation.y = Math.PI / 2;
                applyWalkCycle(this.arjun, local * 6.8, 0.42, 0.95);
                applyExpression(this.arjun, 'smile', t, 0);

                this.elena.root.position.set(
                    THREE.MathUtils.lerp(2.4, 0.72, wp),
                    0.04,
                    0.15,
                );
                this.elena.root.rotation.y = -Math.PI / 2;
                applyWalkCycle(this.elena, local * 6.8 + 1.1, 0.38, 0.95);
                applyExpression(this.elena, 'smile', t, 1.2);
            } else {
                // Confident, natural conversation, expressive gestures, shared laughter!
                this.arjun.root.position.set(-0.72, 0.04, 0.15);
                this.arjun.root.rotation.y = 1.32;
                this.elena.root.position.set(0.72, 0.04, 0.15);
                this.elena.root.rotation.y = -1.32;

                const isLaughing = local > 8.0;
                const arjunSpeaking = local > 3.2 && local <= 8.0;
                const elenaSpeaking = local <= 3.2 || local > 8.0;

                this.arjun.spine.rotation.x = isLaughing ? -0.06 : -0.02;
                this.arjun.head.rotation.y = Math.sin(t * 2.1) * 0.08;
                this.arjun.head.rotation.x = isLaughing
                    ? -0.1 + Math.sin(t * 14) * 0.06
                    : 0;
                this.arjun.leftShoulder.rotation.set(
                    -0.42 + Math.sin(t * 3.8) * 0.25,
                    0.18,
                    0.22,
                );
                this.arjun.leftElbow.rotation.x = -0.82;
                this.arjun.rightShoulder.rotation.set(
                    -0.48 + Math.cos(t * 4.2) * 0.25,
                    -0.18,
                    -0.24,
                );
                this.arjun.rightElbow.rotation.x = -0.78;
                applyExpression(
                    this.arjun,
                    isLaughing ? 'laugh' : arjunSpeaking ? 'speaking' : 'smile',
                    t,
                    0,
                );

                this.elena.head.rotation.x = isLaughing
                    ? -0.08 + Math.sin(t * 13 + 0.7) * 0.06
                    : 0;
                this.elena.rightShoulder.rotation.set(
                    -0.38 + Math.sin(t * 3.2) * 0.22,
                    -0.1,
                    -0.22,
                );
                this.elena.rightElbow.rotation.x = -0.72;
                applyExpression(
                    this.elena,
                    isLaughing
                        ? 'laugh'
                        : elenaSpeaking
                          ? 'speaking'
                          : 'surprised',
                    t,
                    1.2,
                );
            }

            this.arjunShadow.position.set(
                this.arjun.root.position.x,
                0.048,
                this.arjun.root.position.z,
            );
            this.elenaShadow.position.set(
                this.elena.root.position.x,
                0.048,
                this.elena.root.position.z,
            );

            // Sweeping heroic orbital arc around both happy friends
            const arcAngle = THREE.MathUtils.lerp(-0.55, 0.55, smooth01(p));
            const radius = THREE.MathUtils.lerp(
                4.4,
                3.6,
                Math.sin(p * Math.PI),
            );
            _camPos.set(
                Math.sin(arcAngle) * radius,
                1.56,
                Math.cos(arcAngle) * radius + 0.1,
            );
            _camLook.set(0, 1.32, 0.15);

            // =========================================================================
            // SCENE 6: The Final Message (69s – 78s)
            // =========================================================================
        } else {
            const local = t - 69;
            const p = local / 9;
            this.parkEnv.group.visible = true;
            this.handPhone.group.visible = true;
            if (this.arjun.satchelGroup) this.arjun.satchelGroup.visible = true;

            // Glowing cinematic sunset promenade finale
            _colorSkyTop.setHex(0x2f5a8c);
            _colorSkyHorizon.setHex(0xffb470);
            const skyUniforms = (
                this.parkEnv.skyMesh.material as THREE.ShaderMaterial
            ).uniforms;
            skyUniforms.topColor.value.copy(_colorSkyTop);
            skyUniforms.horizonColor.value.copy(_colorSkyHorizon);

            _colorBg.copy(_colorSkyHorizon);
            _colorFog.copy(_colorSkyHorizon);
            this.fog.density = 0.015;
            this.hemiLight.color.setHex(0xffdfc2);
            this.hemiLight.groundColor.setHex(0x5c4632);
            this.hemiLight.intensity = 0.95;
            this.keyLight.color.setHex(0xffcf88);
            this.keyLight.intensity = 2.4;
            this.keyLight.position.set(-4.5, 5.5, 6.5);
            this.rimLight.color.setHex(0xffd27a);
            this.rimLight.intensity = 1.6;

            // Arjun walking confidently forward holding SpeakFlow smartphone
            this.arjun.root.position.set(0, 0.04, -0.6 + p * 2.2);
            this.arjun.root.rotation.y = 0.08;
            applyWalkCycle(this.arjun, local * 5.2, 0.34, 1.0);
            // Right arm holds smartphone slightly lifted showing SpeakFlow screen
            this.arjun.rightShoulder.rotation.set(-0.85, -0.1, -0.15);
            this.arjun.rightElbow.rotation.x = -0.82;
            applyExpression(this.arjun, 'smile', t, 0);
            this.handPhone.updateScreen(t, 'hero', 1);

            this.arjunShadow.position.set(0, 0.048, this.arjun.root.position.z);

            _camPos.set(
                THREE.MathUtils.lerp(0.85, 0.2, smooth01(p)),
                THREE.MathUtils.lerp(1.52, 1.85, smooth01(p)),
                this.arjun.root.position.z +
                    THREE.MathUtils.lerp(2.75, 4.6, smooth01(p)),
            );
            _camLook.set(0, 1.38, this.arjun.root.position.z - 0.5);
        }

        this.scene.background = _colorBg;
        this.fog.color.copy(_colorFog);

        // Subtle organic handheld cinema breathing
        const breathX = Math.sin(t * 0.85) * 0.025;
        const breathY = Math.cos(t * 1.15) * 0.015;
        this.camera.position.set(
            _camPos.x + breathX,
            _camPos.y + breathY,
            _camPos.z,
        );
        this.camera.lookAt(_camLook);
    }

    public dispose(): void {
        this.disposed = true;
        cancelAnimationFrame(this.frameId);
        window.clearTimeout(this.frameId);
        this.resizeObserver.disconnect();
        this.audio.dispose();
        this.renderer.domElement.removeEventListener(
            'webglcontextlost',
            this.onContextLostBound,
        );
        this.renderer.domElement.removeEventListener(
            'webglcontextrestored',
            this.onContextRestoredBound,
        );

        this.scene.traverse((obj: THREE.Object3D) => {
            if ((obj as THREE.Mesh).isMesh) {
                const mesh = obj as THREE.Mesh;
                mesh.geometry?.dispose();
                const mats = Array.isArray(mesh.material)
                    ? mesh.material
                    : [mesh.material];
                mats.forEach((m: THREE.Material | undefined) => m?.dispose?.());
            }
        });
        this.renderer.dispose();
        if (this.renderer.domElement.parentElement === this.container) {
            this.container.removeChild(this.renderer.domElement);
        }
    }
}
