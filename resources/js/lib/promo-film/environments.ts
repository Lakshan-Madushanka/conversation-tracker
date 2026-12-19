import * as THREE from 'three';
import {
    createBookPageTexture,
    createCobblestoneTexture,
    createGrassTexture,
    createPosterTexture,
    createSoftGlowSpriteTexture,
    createWhiteboardTexture,
    createWoodTexture,
    drawPhoneScreen,
    type PhoneScreenMode,
} from './textures';

export interface SmartphoneRig {
    group: THREE.Group;
    screenCanvas: HTMLCanvasElement;
    screenCtx: CanvasRenderingContext2D;
    screenTex: THREE.CanvasTexture;
    updateScreen: (
        time: number,
        mode: PhoneScreenMode,
        progress01?: number,
    ) => void;
}

export function createSmartphone(scale = 1, anisotropy = 4): SmartphoneRig {
    const group = new THREE.Group();

    const w = 0.24 * scale;
    const h = 0.49 * scale;
    const d = 0.022 * scale;

    // Anodized titanium chassis
    const frameMat = new THREE.MeshStandardMaterial({
        color: 0x262b36,
        metalness: 0.88,
        roughness: 0.22,
    });
    const backGlassMat = new THREE.MeshStandardMaterial({
        color: 0x1a2230,
        metalness: 0.3,
        roughness: 0.16,
    });
    const lensMat = new THREE.MeshStandardMaterial({
        color: 0x0b1018,
        metalness: 0.92,
        roughness: 0.08,
    });

    // Rounded chassis profile extruded gently
    const shape = new THREE.Shape();
    const r = 0.032 * scale;
    shape.moveTo(-w / 2 + r, -h / 2);
    shape.lineTo(w / 2 - r, -h / 2);
    shape.quadraticCurveTo(w / 2, -h / 2, w / 2, -h / 2 + r);
    shape.lineTo(w / 2, h / 2 - r);
    shape.quadraticCurveTo(w / 2, h / 2, w / 2 - r, h / 2);
    shape.lineTo(-w / 2 + r, h / 2);
    shape.quadraticCurveTo(-w / 2, h / 2, -w / 2, h / 2 - r);
    shape.lineTo(-w / 2, -h / 2 + r);
    shape.quadraticCurveTo(-w / 2, -h / 2, -w / 2 + r, -h / 2);

    const bodyGeo = new THREE.ExtrudeGeometry(shape, {
        depth: d,
        bevelEnabled: true,
        bevelThickness: 0.004 * scale,
        bevelSize: 0.004 * scale,
        bevelSegments: 3,
    });
    bodyGeo.center();
    const body = new THREE.Mesh(bodyGeo, frameMat);
    body.castShadow = true;
    group.add(body);

    // Back plate accent
    const backPlate = new THREE.Mesh(
        new THREE.PlaneGeometry(w * 0.94, h * 0.94),
        backGlassMat,
    );
    backPlate.position.z = -d / 2 - 0.0045 * scale;
    backPlate.rotation.y = Math.PI;
    group.add(backPlate);

    // Triple camera island on back
    const island = new THREE.Mesh(
        new THREE.BoxGeometry(w * 0.38, w * 0.38, 0.01 * scale),
        frameMat,
    );
    island.position.set(w * 0.22, h * 0.29, -d / 2 - 0.008 * scale);
    group.add(island);

    for (const [ox, oy] of [
        [-0.08, 0.08],
        [-0.08, -0.08],
        [0.08, 0.0],
    ]) {
        const lens = new THREE.Mesh(
            new THREE.CylinderGeometry(
                0.018 * scale,
                0.018 * scale,
                0.012 * scale,
                16,
            ),
            lensMat,
        );
        lens.rotation.x = Math.PI / 2;
        lens.position.set(
            w * 0.22 + ox * w * 0.9,
            h * 0.29 + oy * w * 0.9,
            -d / 2 - 0.012 * scale,
        );
        group.add(lens);
    }

    // Side volume/power buttons
    const btn = new THREE.Mesh(
        new THREE.BoxGeometry(0.006 * scale, 0.068 * scale, 0.008 * scale),
        frameMat,
    );
    btn.position.set(w / 2 + 0.005 * scale, h * 0.12, 0);
    group.add(btn);

    // High-resolution dynamic CanvasTexture screen
    const screenCanvas = document.createElement('canvas');
    screenCanvas.width = 480;
    screenCanvas.height = 880;
    const screenCtx = screenCanvas.getContext('2d')!;
    drawPhoneScreen(screenCtx, 480, 880, 0, 'discover', 0.5);

    const screenTex = new THREE.CanvasTexture(screenCanvas);
    screenTex.colorSpace = THREE.SRGBColorSpace;
    screenTex.anisotropy = anisotropy;

    const screenMat = new THREE.MeshStandardMaterial({
        map: screenTex,
        emissive: 0xffffff,
        emissiveMap: screenTex,
        emissiveIntensity: 0.52,
        roughness: 0.1,
        metalness: 0.08,
    });

    const screenMesh = new THREE.Mesh(
        new THREE.PlaneGeometry(w * 0.91, h * 0.93),
        screenMat,
    );
    screenMesh.position.z = d / 2 + 0.0055 * scale;
    group.add(screenMesh);

    let lastDraw = -1;
    let lastMode: PhoneScreenMode = 'discover';

    return {
        group,
        screenCanvas,
        screenCtx,
        screenTex,
        updateScreen(time: number, mode: PhoneScreenMode, progress01 = 0.5) {
            if (mode !== lastMode || Math.abs(time - lastDraw) >= 0.045) {
                drawPhoneScreen(screenCtx, 480, 880, time, mode, progress01);
                screenTex.needsUpdate = true;
                lastDraw = time;
                lastMode = mode;
            }
        },
    };
}

export interface StudyRoomEnv {
    group: THREE.Group;
    lampLight: THREE.PointLight;
    windowGlowMat: THREE.MeshBasicMaterial;
    particles: THREE.Points;
    chairPosition: THREE.Vector3;
    deskCenter: THREE.Vector3;
    classroomChairPos: THREE.Vector3;
    teacherPos: THREE.Vector3;
}

export function createStudyAndClassroomEnv(anisotropy = 4): StudyRoomEnv {
    const group = new THREE.Group();

    const floorTex = createWoodTexture('#5c3f28', '#3c2616', anisotropy);
    floorTex.repeat.set(5, 4);
    const floorMat = new THREE.MeshStandardMaterial({
        map: floorTex,
        roughness: 0.62,
        metalness: 0.04,
    });
    const wallMat = new THREE.MeshStandardMaterial({
        color: 0xe6dccb,
        roughness: 0.92,
        metalness: 0.0,
    });
    const wallSideMat = new THREE.MeshStandardMaterial({
        color: 0xd9cebc,
        roughness: 0.92,
        metalness: 0.0,
    });
    const trimMat = new THREE.MeshStandardMaterial({
        color: 0x3f2d20,
        roughness: 0.55,
    });
    const deskWoodMat = new THREE.MeshStandardMaterial({
        map: createWoodTexture('#7a5333', '#52341c', anisotropy),
        roughness: 0.48,
        metalness: 0.05,
    });
    const brassMat = new THREE.MeshStandardMaterial({
        color: 0xd8a84b,
        metalness: 0.88,
        roughness: 0.24,
    });

    // Floor
    const floor = new THREE.Mesh(new THREE.PlaneGeometry(18, 12), floorMat);
    floor.rotation.x = -Math.PI / 2;
    floor.receiveShadow = true;
    group.add(floor);

    // Subtle woven rug under study desk
    const rug = new THREE.Mesh(
        new THREE.BoxGeometry(3.8, 0.015, 2.8),
        new THREE.MeshStandardMaterial({ color: 0x3d4f5f, roughness: 0.96 }),
    );
    rug.position.set(0, 0.008, 0.2);
    rug.receiveShadow = true;
    group.add(rug);

    // Back & side walls
    const backWall = new THREE.Mesh(new THREE.PlaneGeometry(18, 6), wallMat);
    backWall.position.set(0, 3, -2.6);
    backWall.receiveShadow = true;
    group.add(backWall);

    const leftWall = new THREE.Mesh(
        new THREE.PlaneGeometry(12, 6),
        wallSideMat,
    );
    leftWall.position.set(-7.5, 3, 2.4);
    leftWall.rotation.y = Math.PI / 2;
    leftWall.receiveShadow = true;
    group.add(leftWall);

    // Baseboard molding
    const baseboard = new THREE.Mesh(
        new THREE.BoxGeometry(18, 0.16, 0.06),
        trimMat,
    );
    baseboard.position.set(0, 0.08, -2.57);
    group.add(baseboard);

    // Twilight window on back wall behind study desk
    const windowFrameGroup = new THREE.Group();
    windowFrameGroup.position.set(-0.2, 2.15, -2.52);
    group.add(windowFrameGroup);

    const windowGlowMat = new THREE.MeshBasicMaterial({ color: 0x2a4575 });
    const glass = new THREE.Mesh(
        new THREE.PlaneGeometry(2.6, 1.85),
        windowGlowMat,
    );
    windowFrameGroup.add(glass);

    // Distant twilight warm city lights visible through window
    const bokehColors = [0xffc46b, 0xffa857, 0xffe29c, 0x8fb8ff];
    for (let i = 0; i < 14; i++) {
        const dot = new THREE.Mesh(
            new THREE.CircleGeometry(0.035 + (i % 3) * 0.022, 12),
            new THREE.MeshBasicMaterial({
                color: bokehColors[i % bokehColors.length],
                transparent: true,
                opacity: 0.65,
            }),
        );
        dot.position.set(
            -1.05 + ((i * 0.17) % 2.1),
            -0.68 + ((i * 0.29) % 0.6),
            0.01,
        );
        windowFrameGroup.add(dot);
    }

    // Mullions & window sill
    for (const [x, y, bw, bh] of [
        [0, 0.94, 2.8, 0.12],
        [0, -0.94, 2.8, 0.12],
        [-1.34, 0, 0.12, 1.98],
        [1.34, 0, 0.12, 1.98],
        [0, 0, 0.06, 1.85],
        [0, 0.1, 2.6, 0.05],
    ]) {
        const bar = new THREE.Mesh(
            new THREE.BoxGeometry(bw, bh, 0.12),
            trimMat,
        );
        bar.position.set(x, y, 0.04);
        windowFrameGroup.add(bar);
    }

    // Framed motivational poster next to window
    const posterTex = createPosterTexture(anisotropy);
    const posterFrame = new THREE.Mesh(
        new THREE.BoxGeometry(0.76, 1.04, 0.04),
        trimMat,
    );
    posterFrame.position.set(-2.35, 2.05, -2.55);
    group.add(posterFrame);
    const poster = new THREE.Mesh(
        new THREE.PlaneGeometry(0.66, 0.92),
        new THREE.MeshStandardMaterial({ map: posterTex, roughness: 0.55 }),
    );
    poster.position.set(-2.35, 2.05, -2.52);
    group.add(poster);

    // Study Desk (multi-part composite)
    const deskGroup = new THREE.Group();
    deskGroup.position.set(0, 0, -0.82);
    group.add(deskGroup);

    const tabletop = new THREE.Mesh(
        new THREE.BoxGeometry(2.2, 0.075, 1.05),
        deskWoodMat,
    );
    tabletop.position.y = 0.76;
    tabletop.castShadow = true;
    tabletop.receiveShadow = true;
    deskGroup.add(tabletop);

    for (const [lx, lz] of [
        [-0.98, -0.44],
        [0.98, -0.44],
        [-0.98, 0.44],
        [0.98, 0.44],
    ]) {
        const leg = new THREE.Mesh(
            new THREE.CylinderGeometry(0.036, 0.026, 0.74, 12),
            trimMat,
        );
        leg.position.set(lx, 0.37, lz);
        leg.castShadow = true;
        deskGroup.add(leg);
    }

    // Brass architect lamp on desk
    const lampGroup = new THREE.Group();
    lampGroup.position.set(-0.76, 0.8, -0.18);
    deskGroup.add(lampGroup);

    const lampBase = new THREE.Mesh(
        new THREE.CylinderGeometry(0.11, 0.13, 0.035, 20),
        brassMat,
    );
    lampBase.castShadow = true;
    lampGroup.add(lampBase);

    const lampArm1 = new THREE.Mesh(
        new THREE.CylinderGeometry(0.015, 0.015, 0.42, 10),
        brassMat,
    );
    lampArm1.position.set(-0.04, 0.2, 0);
    lampArm1.rotation.z = 0.24;
    lampGroup.add(lampArm1);

    const lampArm2 = new THREE.Mesh(
        new THREE.CylinderGeometry(0.013, 0.013, 0.34, 10),
        brassMat,
    );
    lampArm2.position.set(0.08, 0.46, 0.05);
    lampArm2.rotation.z = -0.85;
    lampGroup.add(lampArm2);

    const lampShade = new THREE.Mesh(
        new THREE.ConeGeometry(0.14, 0.16, 20, 1, true),
        new THREE.MeshStandardMaterial({
            color: 0x1d4d42,
            roughness: 0.35,
            metalness: 0.4,
            side: THREE.DoubleSide,
        }),
    );
    lampShade.position.set(0.24, 0.5, 0.08);
    lampShade.rotation.z = -0.35;
    lampGroup.add(lampShade);

    const bulb = new THREE.Mesh(
        new THREE.SphereGeometry(0.048, 12, 10),
        new THREE.MeshBasicMaterial({ color: 0xffe4a1 }),
    );
    bulb.position.set(0.24, 0.45, 0.08);
    lampGroup.add(bulb);

    const lampLight = new THREE.PointLight(0xffb85c, 5.2, 7.5, 1.5);
    lampLight.position.set(-0.48, 1.32, -0.72);
    group.add(lampLight);

    // Open English Grammar & Vocabulary Book on desk
    const bookTex = createBookPageTexture(anisotropy);
    const openBook = new THREE.Group();
    openBook.position.set(0.02, 0.808, 0.16);
    openBook.rotation.y = -0.06;
    deskGroup.add(openBook);

    const cover = new THREE.Mesh(
        new THREE.BoxGeometry(0.56, 0.022, 0.38),
        new THREE.MeshStandardMaterial({ color: 0x26445f, roughness: 0.72 }),
    );
    openBook.add(cover);
    const pages = new THREE.Mesh(
        new THREE.BoxGeometry(0.52, 0.026, 0.35),
        new THREE.MeshStandardMaterial({ map: bookTex, roughness: 0.88 }),
    );
    pages.position.y = 0.008;
    openBook.add(pages);

    // Stacked grammar & vocabulary textbooks on right side of desk
    const bookColors = [0x8c3b32, 0x29594d, 0xd4943a, 0x324b6e];
    bookColors.forEach((col, i) => {
        const b = new THREE.Mesh(
            new THREE.BoxGeometry(0.32 - i * 0.015, 0.055, 0.24),
            new THREE.MeshStandardMaterial({ color: col, roughness: 0.75 }),
        );
        b.position.set(0.76, 0.825 + i * 0.055, -0.15);
        b.rotation.y = (i % 2 === 0 ? 1 : -1) * 0.09;
        b.castShadow = true;
        b.receiveShadow = true;
        deskGroup.add(b);
    });

    // Ceramic mug
    const mug = new THREE.Mesh(
        new THREE.CylinderGeometry(0.048, 0.044, 0.11, 16),
        new THREE.MeshStandardMaterial({ color: 0xf4efe6, roughness: 0.25 }),
    );
    mug.position.set(-0.42, 0.85, 0.24);
    mug.castShadow = true;
    deskGroup.add(mug);

    // Study Chair
    const buildChair = (x: number, z: number, rotY: number) => {
        const ch = new THREE.Group();
        ch.position.set(x, 0, z);
        ch.rotation.y = rotY;
        const seat = new THREE.Mesh(
            new THREE.BoxGeometry(0.46, 0.05, 0.44),
            trimMat,
        );
        seat.position.y = 0.46;
        seat.castShadow = true;
        ch.add(seat);
        const back = new THREE.Mesh(
            new THREE.BoxGeometry(0.46, 0.48, 0.045),
            trimMat,
        );
        back.position.set(0, 0.72, -0.2);
        back.castShadow = true;
        ch.add(back);
        for (const [lx, lz] of [
            [-0.19, -0.18],
            [0.19, -0.18],
            [-0.19, 0.18],
            [0.19, 0.18],
        ]) {
            const leg = new THREE.Mesh(
                new THREE.CylinderGeometry(0.022, 0.018, 0.46, 10),
                trimMat,
            );
            leg.position.set(lx, 0.23, lz);
            ch.add(leg);
        }
        group.add(ch);
    };
    buildChair(0, -0.02, Math.PI);

    // Adjacent Classroom Nook (to the right at x = 4.6) for Scene 1's second beat
    const boardTex = createWhiteboardTexture(anisotropy);
    const boardFrame = new THREE.Mesh(
        new THREE.BoxGeometry(2.65, 1.38, 0.05),
        new THREE.MeshStandardMaterial({
            color: 0x64748b,
            metalness: 0.7,
            roughness: 0.35,
        }),
    );
    boardFrame.position.set(4.8, 2.0, -2.54);
    group.add(boardFrame);
    const board = new THREE.Mesh(
        new THREE.PlaneGeometry(2.5, 1.25),
        new THREE.MeshStandardMaterial({ map: boardTex, roughness: 0.38 }),
    );
    board.position.set(4.8, 2.0, -2.51);
    group.add(board);

    // Student desk in classroom nook
    const cDesk = new THREE.Mesh(
        new THREE.BoxGeometry(1.1, 0.05, 0.65),
        deskWoodMat,
    );
    cDesk.position.set(4.2, 0.74, -0.35);
    cDesk.castShadow = true;
    group.add(cDesk);
    for (const [lx, lz] of [
        [-0.48, -0.26],
        [0.48, -0.26],
        [-0.48, 0.26],
        [0.48, 0.26],
    ]) {
        const leg = new THREE.Mesh(
            new THREE.CylinderGeometry(0.022, 0.02, 0.74, 10),
            trimMat,
        );
        leg.position.set(4.2 + lx, 0.37, -0.35 + lz);
        group.add(leg);
    }
    const cBook = new THREE.Mesh(
        new THREE.BoxGeometry(0.38, 0.02, 0.28),
        new THREE.MeshStandardMaterial({ map: bookTex, roughness: 0.85 }),
    );
    cBook.position.set(4.2, 0.78, -0.35);
    group.add(cBook);
    buildChair(4.2, 0.25, Math.PI);

    // Floating warm dust particles in the lamp beam
    const pCount = 85;
    const pPos = new Float32Array(pCount * 3);
    for (let i = 0; i < pCount; i++) {
        pPos[i * 3] = (Math.random() - 0.5) * 6;
        pPos[i * 3 + 1] = 0.6 + Math.random() * 2.8;
        pPos[i * 3 + 2] = -2.0 + Math.random() * 3.5;
    }
    const pGeo = new THREE.BufferGeometry();
    pGeo.setAttribute('position', new THREE.BufferAttribute(pPos, 3));
    const particles = new THREE.Points(
        pGeo,
        new THREE.PointsMaterial({
            map: createSoftGlowSpriteTexture(),
            size: 0.075,
            transparent: true,
            opacity: 0.55,
            depthWrite: false,
            blending: THREE.AdditiveBlending,
        }),
    );
    group.add(particles);

    return {
        group,
        lampLight,
        windowGlowMat,
        particles,
        chairPosition: new THREE.Vector3(0, 0, -0.02),
        deskCenter: new THREE.Vector3(0, 0.82, -0.82),
        classroomChairPos: new THREE.Vector3(4.2, 0, 0.25),
        teacherPos: new THREE.Vector3(5.35, 0, -1.55),
    };
}

export interface ParkEnv {
    group: THREE.Group;
    fountainWater: THREE.Mesh;
    lampBulbs: THREE.MeshStandardMaterial[];
    pollenParticles: THREE.Points;
    skyMesh: THREE.Mesh;
}

export function createParkPromenadeEnv(anisotropy = 4): ParkEnv {
    const group = new THREE.Group();

    const grassMat = new THREE.MeshStandardMaterial({
        map: createGrassTexture(anisotropy),
        roughness: 0.94,
        metalness: 0.0,
    });
    const cobbleMat = new THREE.MeshStandardMaterial({
        map: createCobblestoneTexture(anisotropy),
        roughness: 0.82,
        metalness: 0.03,
    });
    const stoneMat = new THREE.MeshStandardMaterial({
        color: 0xd9d2c5,
        roughness: 0.78,
        metalness: 0.04,
    });
    const ironMat = new THREE.MeshStandardMaterial({
        color: 0x262c30,
        roughness: 0.42,
        metalness: 0.78,
    });
    const woodBenchMat = new THREE.MeshStandardMaterial({
        color: 0x855834,
        roughness: 0.65,
    });
    const barkMat = new THREE.MeshStandardMaterial({
        color: 0x5c4230,
        roughness: 0.95,
    });

    // Vast ground extending far to horizon fog (no boxed void!)
    const lawn = new THREE.Mesh(new THREE.CircleGeometry(72, 48), grassMat);
    lawn.rotation.x = -Math.PI / 2;
    lawn.receiveShadow = true;
    group.add(lawn);

    // Main cobblestone promenade walkway (raised slightly to prevent Z-fighting)
    const path = new THREE.Mesh(
        new THREE.BoxGeometry(28, 0.05, 5.2),
        cobbleMat,
    );
    path.position.y = 0.015;
    path.receiveShadow = true;
    group.add(path);

    // Central circular fountain plaza
    const plaza = new THREE.Mesh(
        new THREE.CylinderGeometry(5.6, 5.7, 0.055, 36),
        cobbleMat,
    );
    plaza.position.set(0, 0.016, -3.2);
    plaza.receiveShadow = true;
    group.add(plaza);

    // Multi-part stone fountain centerpiece
    const fountain = new THREE.Group();
    fountain.position.set(0, 0.04, -4.6);
    group.add(fountain);

    const rim = new THREE.Mesh(
        new THREE.CylinderGeometry(2.15, 2.25, 0.56, 32),
        stoneMat,
    );
    rim.position.y = 0.28;
    rim.castShadow = true;
    rim.receiveShadow = true;
    fountain.add(rim);

    const fountainWater = new THREE.Mesh(
        new THREE.CylinderGeometry(1.92, 1.92, 0.44, 32),
        new THREE.MeshPhysicalMaterial({
            color: 0x4da8b8,
            roughness: 0.08,
            metalness: 0.1,
            clearcoat: 1.0,
        }),
    );
    fountainWater.position.y = 0.3;
    fountain.add(fountainWater);

    const pedestal = new THREE.Mesh(
        new THREE.CylinderGeometry(0.28, 0.42, 1.55, 20),
        stoneMat,
    );
    pedestal.position.y = 0.85;
    pedestal.castShadow = true;
    fountain.add(pedestal);

    const upperBowl = new THREE.Mesh(
        new THREE.CylinderGeometry(0.85, 0.32, 0.28, 24),
        stoneMat,
    );
    upperBowl.position.y = 1.62;
    upperBowl.castShadow = true;
    fountain.add(upperBowl);

    // Ornate park benches flanking the promenade
    const addBench = (x: number, z: number, rotY: number) => {
        const b = new THREE.Group();
        b.position.set(x, 0.04, z);
        b.rotation.y = rotY;
        for (let i = 0; i < 3; i++) {
            const slat = new THREE.Mesh(
                new THREE.BoxGeometry(1.6, 0.045, 0.14),
                woodBenchMat,
            );
            slat.position.set(0, 0.44, -0.14 + i * 0.15);
            slat.castShadow = true;
            b.add(slat);
        }
        const back = new THREE.Mesh(
            new THREE.BoxGeometry(1.6, 0.36, 0.045),
            woodBenchMat,
        );
        back.position.set(0, 0.72, -0.22);
        back.rotation.x = -0.15;
        back.castShadow = true;
        b.add(back);
        for (const sx of [-0.68, 0.68]) {
            const leg = new THREE.Mesh(
                new THREE.BoxGeometry(0.06, 0.44, 0.44),
                ironMat,
            );
            leg.position.set(sx, 0.22, -0.02);
            leg.castShadow = true;
            b.add(leg);
        }
        group.add(b);
    };
    addBench(-4.6, -2.1, 0.12);
    addBench(4.6, -2.1, -0.12);

    // Vintage globe streetlamps
    const lampBulbs: THREE.MeshStandardMaterial[] = [];
    for (const [lx, lz] of [
        [-7.2, -2.4],
        [-2.8, -2.4],
        [2.8, -2.4],
        [7.2, -2.4],
        [-6.0, 2.7],
        [6.0, 2.7],
    ]) {
        const pole = new THREE.Group();
        pole.position.set(lx, 0.03, lz);
        const base = new THREE.Mesh(
            new THREE.CylinderGeometry(0.11, 0.17, 0.55, 12),
            ironMat,
        );
        base.position.y = 0.275;
        pole.add(base);
        const shaft = new THREE.Mesh(
            new THREE.CylinderGeometry(0.05, 0.075, 2.9, 12),
            ironMat,
        );
        shaft.position.y = 1.9;
        shaft.castShadow = true;
        pole.add(shaft);
        const globeMat = new THREE.MeshStandardMaterial({
            color: 0xfff3d4,
            emissive: 0xffc670,
            emissiveIntensity: 0.75,
            roughness: 0.2,
        });
        lampBulbs.push(globeMat);
        const globe = new THREE.Mesh(
            new THREE.SphereGeometry(0.22, 16, 14),
            globeMat,
        );
        globe.position.y = 3.5;
        pole.add(globe);
        group.add(pole);
    }

    // Stylized Multi-Part Trees with InstancedMesh Canopy Clusters (color-varied!)
    const treePositions: [number, number, number][] = [
        [-8.8, -4.8, 1.15],
        [-6.2, -7.8, 1.3],
        [-2.5, -9.2, 1.05],
        [2.6, -9.4, 1.2],
        [6.8, -7.5, 1.28],
        [9.2, -4.5, 1.12],
        [-12.5, -2.0, 1.35],
        [12.5, -2.2, 1.25],
        [-10.5, 4.8, 1.05],
        [10.2, 4.6, 1.1],
        [-14.2, -9.5, 1.5],
        [14.5, -10.5, 1.45],
    ];

    // Trunks & branches
    treePositions.forEach(([tx, tz, sc]) => {
        const trunk = new THREE.Mesh(
            new THREE.CylinderGeometry(0.18 * sc, 0.34 * sc, 3.0 * sc, 10),
            barkMat,
        );
        trunk.position.set(tx, 1.5 * sc, tz);
        trunk.castShadow = true;
        trunk.receiveShadow = true;
        group.add(trunk);
    });

    // Instanced foliage spheres (5 clusters per tree = 60+ instances!)
    const clusterGeo = new THREE.IcosahedronGeometry(1.15, 2);
    const clusterMat = new THREE.MeshStandardMaterial({
        color: 0xffffff,
        roughness: 0.88,
        metalness: 0.0,
    });
    const totalClusters = treePositions.length * 5;
    const foliageMesh = new THREE.InstancedMesh(
        clusterGeo,
        clusterMat,
        totalClusters,
    );
    foliageMesh.castShadow = true;
    foliageMesh.receiveShadow = true;

    const dummy = new THREE.Object3D();
    const color = new THREE.Color();
    const leafPalette = [0x4f7c3c, 0x619146, 0x73a049, 0x87ab4b, 0x3f6934];
    let idx = 0;
    const offsets: [number, number, number, number][] = [
        [0, 3.8, 0, 1.18],
        [-0.9, 3.15, 0.4, 0.85],
        [0.95, 3.25, -0.35, 0.92],
        [0.2, 3.1, 0.92, 0.82],
        [-0.35, 4.45, -0.25, 0.86],
    ];
    treePositions.forEach(([tx, tz, sc], tIdx) => {
        offsets.forEach(([ox, oy, oz, os], oIdx) => {
            dummy.position.set(tx + ox * sc, oy * sc, tz + oz * sc);
            const jitter = 0.9 + ((tIdx * 7 + oIdx * 3) % 5) * 0.06;
            dummy.scale.setScalar(os * sc * jitter);
            dummy.rotation.set(oIdx * 0.7, tIdx * 1.1, 0);
            dummy.updateMatrix();
            foliageMesh.setMatrixAt(idx, dummy.matrix);
            color.setHex(leafPalette[(tIdx + oIdx) % leafPalette.length]);
            foliageMesh.setColorAt(idx, color);
            idx++;
        });
    });
    foliageMesh.instanceMatrix.needsUpdate = true;
    if (foliageMesh.instanceColor) foliageMesh.instanceColor.needsUpdate = true;
    foliageMesh.computeBoundingSphere();
    group.add(foliageMesh);

    // Subtle flowering hedges along fountain plaza edges
    for (let i = -3; i <= 3; i++) {
        if (Math.abs(i) < 1) continue;
        const bush = new THREE.Mesh(
            new THREE.SphereGeometry(0.45 + (Math.abs(i) % 2) * 0.12, 12, 10),
            new THREE.MeshStandardMaterial({ color: 0x45753c, roughness: 0.9 }),
        );
        bush.scale.set(1.4, 0.78, 1.0);
        bush.position.set(i * 2.4, 0.25, -6.2);
        bush.castShadow = true;
        group.add(bush);
    }

    // Distant soft city skyline silhouettes fading into warm fog
    const skylineMat = new THREE.MeshStandardMaterial({
        color: 0xaab4c2,
        roughness: 0.95,
    });
    for (let i = -9; i <= 9; i++) {
        const h = 4 + ((i * i * 7 + 13) % 11);
        const w = 2.6 + (Math.abs(i) % 3) * 0.9;
        const bldg = new THREE.Mesh(
            new THREE.BoxGeometry(w, h, 2.8),
            skylineMat,
        );
        bldg.position.set(i * 3.8, h / 2 - 0.1, -30 - (Math.abs(i) % 4) * 3.5);
        group.add(bldg);
    }

    // Sky dome gradient shader (updates mood from muted golden to vibrant sunset!)
    const skyGeo = new THREE.SphereGeometry(68, 24, 16);
    const skyMat = new THREE.ShaderMaterial({
        side: THREE.BackSide,
        depthWrite: false,
        uniforms: {
            topColor: { value: new THREE.Color(0x5d8fc4) },
            horizonColor: { value: new THREE.Color(0xf7cfa0) },
        },
        vertexShader: `
      varying vec3 vWorldPos;
      void main() {
        vec4 wp = modelMatrix * vec4(position, 1.0);
        vWorldPos = wp.xyz;
        gl_Position = projectionMatrix * viewMatrix * wp;
      }
    `,
        fragmentShader: `
      uniform vec3 topColor;
      uniform vec3 horizonColor;
      varying vec3 vWorldPos;
      void main() {
        float h = normalize(vWorldPos).y;
        float t = clamp(pow(max(h, 0.0), 0.55), 0.0, 1.0);
        gl_FragColor = vec4(mix(horizonColor, topColor, t), 1.0);
      }
    `,
    });
    const skyMesh = new THREE.Mesh(skyGeo, skyMat);
    group.add(skyMesh);

    // Floating sunlit pollen / golden dust motes
    const mCount = 120;
    const mPos = new Float32Array(mCount * 3);
    for (let i = 0; i < mCount; i++) {
        mPos[i * 3] = (Math.random() - 0.5) * 18;
        mPos[i * 3 + 1] = 0.4 + Math.random() * 4.5;
        mPos[i * 3 + 2] = -6 + Math.random() * 10;
    }
    const mGeo = new THREE.BufferGeometry();
    mGeo.setAttribute('position', new THREE.BufferAttribute(mPos, 3));
    const pollenParticles = new THREE.Points(
        mGeo,
        new THREE.PointsMaterial({
            map: createSoftGlowSpriteTexture(),
            size: 0.11,
            transparent: true,
            opacity: 0.58,
            depthWrite: false,
            blending: THREE.AdditiveBlending,
        }),
    );
    group.add(pollenParticles);

    return { group, fountainWater, lampBulbs, pollenParticles, skyMesh };
}

export interface PracticeStageEnv {
    group: THREE.Group;
    ringMesh: THREE.Mesh;
    floatingProps: THREE.Group[];
    particles: THREE.Points;
    haloMesh: THREE.Mesh;
}

export function createPracticeStageEnv(): PracticeStageEnv {
    const group = new THREE.Group();

    // Warm uplifting cyclorama floor & backdrop
    const floor = new THREE.Mesh(
        new THREE.CircleGeometry(32, 48),
        new THREE.MeshStandardMaterial({
            color: 0x1a2333,
            roughness: 0.36,
            metalness: 0.15,
        }),
    );
    floor.rotation.x = -Math.PI / 2;
    floor.receiveShadow = true;
    group.add(floor);

    // Glowing golden progress ring on stage floor
    const ringMesh = new THREE.Mesh(
        new THREE.TorusGeometry(1.55, 0.025, 12, 64),
        new THREE.MeshStandardMaterial({
            color: 0xfbbf24,
            emissive: 0xf59e0b,
            emissiveIntensity: 0.9,
            roughness: 0.2,
        }),
    );
    ringMesh.rotation.x = Math.PI / 2;
    ringMesh.position.y = 0.02;
    group.add(ringMesh);

    // Soft warm sunrise halo behind Arjun
    const haloMesh = new THREE.Mesh(
        new THREE.CircleGeometry(4.2, 40),
        new THREE.MeshBasicMaterial({
            map: createSoftGlowSpriteTexture(),
            color: 0xffd080,
            transparent: true,
            opacity: 0.26,
            depthWrite: false,
        }),
    );
    haloMesh.position.set(0, 1.8, -3.2);
    group.add(haloMesh);

    // Orbiting 3D Scenario Props (Café Cup, Travel Suitcase, Briefcase)
    const floatingProps: THREE.Group[] = [];

    // 1. Café Espresso Cup & Saucer
    const cafe = new THREE.Group();
    const saucer = new THREE.Mesh(
        new THREE.CylinderGeometry(0.24, 0.18, 0.035, 20),
        new THREE.MeshStandardMaterial({ color: 0xf6efe4, roughness: 0.25 }),
    );
    cafe.add(saucer);
    const cup = new THREE.Mesh(
        new THREE.CylinderGeometry(0.14, 0.1, 0.22, 18),
        new THREE.MeshStandardMaterial({ color: 0xfbbf24, roughness: 0.35 }),
    );
    cup.position.y = 0.13;
    cafe.add(cup);
    floatingProps.push(cafe);
    group.add(cafe);

    // 2. Travel Suitcase
    const suitcase = new THREE.Group();
    const caseBody = new THREE.Mesh(
        new THREE.BoxGeometry(0.42, 0.3, 0.16),
        new THREE.MeshStandardMaterial({ color: 0x14b8a6, roughness: 0.45 }),
    );
    suitcase.add(caseBody);
    const handle = new THREE.Mesh(
        new THREE.TorusGeometry(0.08, 0.018, 8, 16, Math.PI),
        new THREE.MeshStandardMaterial({ color: 0x3b281c, roughness: 0.5 }),
    );
    handle.position.y = 0.15;
    suitcase.add(handle);
    floatingProps.push(suitcase);
    group.add(suitcase);

    // 3. Notebook & Pencil
    const note = new THREE.Group();
    const pad = new THREE.Mesh(
        new THREE.BoxGeometry(0.32, 0.4, 0.045),
        new THREE.MeshStandardMaterial({ color: 0xe2e8f0, roughness: 0.72 }),
    );
    note.add(pad);
    const spine = new THREE.Mesh(
        new THREE.BoxGeometry(0.04, 0.41, 0.055),
        new THREE.MeshStandardMaterial({ color: 0xd97706, roughness: 0.5 }),
    );
    spine.position.x = -0.15;
    note.add(spine);
    floatingProps.push(note);
    group.add(note);

    // Rising golden inspiration particles
    const pCount = 95;
    const pPos = new Float32Array(pCount * 3);
    for (let i = 0; i < pCount; i++) {
        const ang = Math.random() * Math.PI * 2;
        const rad = 1.4 + Math.random() * 4.5;
        pPos[i * 3] = Math.cos(ang) * rad;
        pPos[i * 3 + 1] = 0.2 + Math.random() * 3.8;
        pPos[i * 3 + 2] = Math.sin(ang) * rad - 0.5;
    }
    const pGeo = new THREE.BufferGeometry();
    pGeo.setAttribute('position', new THREE.BufferAttribute(pPos, 3));
    const particles = new THREE.Points(
        pGeo,
        new THREE.PointsMaterial({
            map: createSoftGlowSpriteTexture(),
            size: 0.12,
            transparent: true,
            opacity: 0.65,
            depthWrite: false,
            blending: THREE.AdditiveBlending,
        }),
    );
    group.add(particles);

    return { group, ringMesh, floatingProps, particles, haloMesh };
}
