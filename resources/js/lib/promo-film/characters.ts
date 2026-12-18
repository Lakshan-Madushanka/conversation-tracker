import * as THREE from 'three';

export type ExpressionName =
    | 'neutral'
    | 'focused'
    | 'sad'
    | 'awkward'
    | 'surprised'
    | 'excited'
    | 'smile'
    | 'laugh'
    | 'speaking';

export interface CharacterRig {
    root: THREE.Group;
    hips: THREE.Group;
    spine: THREE.Group;
    head: THREE.Group;
    leftShoulder: THREE.Group;
    leftElbow: THREE.Group;
    rightShoulder: THREE.Group;
    rightElbow: THREE.Group;
    leftHip: THREE.Group;
    leftKnee: THREE.Group;
    rightHip: THREE.Group;
    rightKnee: THREE.Group;
    // Facial features
    leftBrow: THREE.Mesh;
    rightBrow: THREE.Mesh;
    leftEyelid: THREE.Mesh;
    rightEyelid: THREE.Mesh;
    leftPupil: THREE.Group;
    rightPupil: THREE.Group;
    mouthGroup: THREE.Group;
    mouthBase: THREE.Mesh;
    mouthInner: THREE.Mesh;
    mouthSmile: THREE.Mesh;
    // Optional hand anchor for holding smartphone or pen
    rightHandAnchor: THREE.Group;
    leftHandAnchor: THREE.Group;
    satchelGroup?: THREE.Group;
}

interface CharacterConfig {
    skinColor: number;
    hairColor: number;
    shirtColor: number;
    jacketColor: number;
    pantsColor: number;
    shoeColor: number;
    eyeColor: number;
    isFemale?: boolean;
    hasSatchel?: boolean;
}

function makeMat(
    color: number,
    roughness = 0.65,
    metalness = 0.0,
): THREE.MeshStandardMaterial {
    return new THREE.MeshStandardMaterial({ color, roughness, metalness });
}

function buildLimbCapsule(
    radiusTop: number,
    radiusBottom: number,
    length: number,
    mat: THREE.Material,
): THREE.Mesh {
    const geo = new THREE.CylinderGeometry(radiusTop, radiusBottom, length, 16);
    const mesh = new THREE.Mesh(geo, mat);
    mesh.position.y = -length / 2;
    mesh.castShadow = true;
    mesh.receiveShadow = true;
    return mesh;
}

function buildJointBall(radius: number, mat: THREE.Material): THREE.Mesh {
    const mesh = new THREE.Mesh(new THREE.SphereGeometry(radius, 14, 12), mat);
    mesh.castShadow = true;
    return mesh;
}

export function createCharacter(cfg: CharacterConfig): CharacterRig {
    const root = new THREE.Group();

    const skinMat = new THREE.MeshStandardMaterial({
        color: cfg.skinColor,
        roughness: 0.56,
        metalness: 0.0,
    });
    const hairMat = makeMat(cfg.hairColor, 0.72, 0.04);
    const shirtMat = makeMat(cfg.shirtColor, 0.85, 0.0);
    const jacketMat = makeMat(cfg.jacketColor, 0.78, 0.02);
    const pantsMat = makeMat(cfg.pantsColor, 0.82, 0.0);
    const shoeMat = makeMat(cfg.shoeColor, 0.48, 0.05);
    const soleMat = makeMat(cfg.isFemale ? 0x5c3e2a : 0xc49562, 0.78, 0.0);
    const leatherMat = makeMat(0x5c3921, 0.45, 0.08);
    const brassMat = makeMat(0xd4a448, 0.25, 0.85);
    const scleraMat = new THREE.MeshStandardMaterial({
        color: 0xf8f6f2,
        roughness: 0.12,
        metalness: 0.0,
    });
    const irisMat = new THREE.MeshStandardMaterial({
        color: cfg.eyeColor,
        roughness: 0.1,
        metalness: 0.05,
    });
    const pupilMat = new THREE.MeshBasicMaterial({ color: 0x0b0c0e });
    const highlightMat = new THREE.MeshBasicMaterial({ color: 0xffffff });
    const mouthOuterMat = makeMat(cfg.isFemale ? 0xb85e5a : 0x8f4e45, 0.55);
    const mouthInnerMat = makeMat(0x3a1818, 0.9);
    const browMat = makeMat(cfg.hairColor, 0.85);

    // Hips / pelvis (grounded height so feet touch y = 0)
    // Leg lengths: thigh 0.40 + shin 0.38 + ankle-to-sole 0.09 = 0.87
    const hips = new THREE.Group();
    hips.position.y = 0.88;
    root.add(hips);

    const pelvisMesh = new THREE.Mesh(
        new THREE.SphereGeometry(cfg.isFemale ? 0.155 : 0.15, 18, 14),
        pantsMat,
    );
    pelvisMesh.scale.set(1.08, 0.78, 0.82);
    pelvisMesh.castShadow = true;
    pelvisMesh.receiveShadow = true;
    hips.add(pelvisMesh);

    // Belt trim
    const belt = new THREE.Mesh(
        new THREE.CylinderGeometry(0.156, 0.156, 0.036, 18),
        leatherMat,
    );
    belt.scale.set(1.04, 1, 0.82);
    belt.position.y = 0.055;
    hips.add(belt);
    const buckle = new THREE.Mesh(
        new THREE.BoxGeometry(0.05, 0.032, 0.02),
        brassMat,
    );
    buckle.position.set(0, 0.055, 0.125);
    hips.add(buckle);

    // Spine & torso
    const spine = new THREE.Group();
    spine.position.y = 0.06;
    hips.add(spine);

    // Inner crew tee torso
    const torso = new THREE.Mesh(
        new THREE.CylinderGeometry(
            cfg.isFemale ? 0.145 : 0.165,
            cfg.isFemale ? 0.125 : 0.14,
            0.46,
            20,
        ),
        shirtMat,
    );
    torso.scale.set(1.08, 1, 0.76);
    torso.position.y = 0.23;
    torso.castShadow = true;
    torso.receiveShadow = true;
    spine.add(torso);

    // Jacket / cardigan open front panels (left & right silhouette depth)
    const panelGeo = new THREE.CylinderGeometry(
        cfg.isFemale ? 0.158 : 0.178,
        cfg.isFemale ? 0.145 : 0.152,
        cfg.isFemale ? 0.56 : 0.47,
        20,
        1,
        false,
        0.32,
        Math.PI * 2 - 0.64,
    );
    const jacketBody = new THREE.Mesh(panelGeo, jacketMat);
    jacketBody.scale.set(1.09, 1, 0.8);
    jacketBody.position.y = cfg.isFemale ? 0.19 : 0.235;
    jacketBody.rotation.y = Math.PI;
    jacketBody.castShadow = true;
    jacketBody.receiveShadow = true;
    spine.add(jacketBody);

    // Collar ring / lapels
    const collar = new THREE.Mesh(
        new THREE.TorusGeometry(0.09, 0.028, 10, 20, Math.PI * 1.45),
        jacketMat,
    );
    collar.position.set(0, 0.455, -0.01);
    collar.rotation.set(Math.PI / 2 - 0.25, 0, Math.PI * 0.775);
    collar.castShadow = true;
    spine.add(collar);

    // Two subtle buttons on cardigan front edge
    for (let i = 0; i < 2; i++) {
        const btn = new THREE.Mesh(
            new THREE.CylinderGeometry(0.011, 0.011, 0.01, 10),
            brassMat,
        );
        btn.rotation.x = Math.PI / 2;
        btn.position.set(0.056, 0.18 + i * 0.1, 0.132);
        spine.add(btn);
    }

    // Optional leather crossbody satchel for Arjun outdoors
    let satchelGroup: THREE.Group | undefined;
    if (cfg.hasSatchel) {
        satchelGroup = new THREE.Group();
        const strap = new THREE.Mesh(
            new THREE.TorusGeometry(0.245, 0.016, 8, 28),
            leatherMat,
        );
        strap.position.set(0, 0.25, 0.005);
        strap.scale.set(0.76, 1.15, 0.54);
        strap.rotation.set(0, 0.12, -0.62);
        strap.castShadow = true;
        satchelGroup.add(strap);

        const bag = new THREE.Mesh(
            new THREE.BoxGeometry(0.11, 0.22, 0.24),
            leatherMat,
        );
        bag.position.set(-0.18, 0.01, -0.04);
        bag.rotation.z = 0.08;
        bag.castShadow = true;
        satchelGroup.add(bag);

        const clasp = new THREE.Mesh(
            new THREE.BoxGeometry(0.02, 0.04, 0.04),
            brassMat,
        );
        clasp.position.set(-0.235, 0.03, -0.04);
        satchelGroup.add(clasp);

        spine.add(satchelGroup);
    }

    // Neck
    const neck = new THREE.Mesh(
        new THREE.CylinderGeometry(0.055, 0.064, 0.12, 16),
        skinMat,
    );
    neck.position.y = 0.49;
    neck.castShadow = true;
    spine.add(neck);

    // Head group (expressive stylized Pixar-inspired proportions)
    const head = new THREE.Group();
    head.position.y = 0.65;
    spine.add(head);

    const cranium = new THREE.Mesh(
        new THREE.SphereGeometry(0.175, 28, 22),
        skinMat,
    );
    cranium.scale.set(0.94, 1.07, 0.96);
    cranium.castShadow = true;
    cranium.receiveShadow = true;
    head.add(cranium);

    // Subtle jaw/chin taper
    const chin = new THREE.Mesh(
        new THREE.SphereGeometry(0.095, 16, 12),
        skinMat,
    );
    chin.scale.set(0.92, 0.72, 0.86);
    chin.position.set(0, -0.095, 0.045);
    head.add(chin);

    // Sculpted ears
    for (const side of [-1, 1]) {
        const ear = new THREE.Mesh(
            new THREE.SphereGeometry(0.036, 12, 10),
            skinMat,
        );
        ear.scale.set(0.45, 0.95, 0.75);
        ear.position.set(side * 0.16, -0.005, -0.01);
        head.add(ear);
        if (cfg.isFemale) {
            const hoop = new THREE.Mesh(
                new THREE.TorusGeometry(0.018, 0.004, 8, 16),
                brassMat,
            );
            hoop.position.set(side * 0.164, -0.048, -0.005);
            hoop.rotation.y = Math.PI / 2;
            head.add(hoop);
        }
    }

    // Stylized nose
    const nose = new THREE.Mesh(
        new THREE.SphereGeometry(0.026, 12, 10),
        skinMat,
    );
    nose.scale.set(0.85, 1.08, 1.25);
    nose.position.set(0, -0.012, 0.166);
    head.add(nose);

    // Soft warm cheek blush spheres
    const blushMat = new THREE.MeshStandardMaterial({
        color: cfg.isFemale ? 0xe08d85 : 0xc07a60,
        roughness: 0.75,
        transparent: true,
        opacity: 0.35,
    });
    for (const side of [-1, 1]) {
        const cheek = new THREE.Mesh(
            new THREE.SphereGeometry(0.035, 12, 10),
            blushMat,
        );
        cheek.scale.set(1.2, 0.65, 0.35);
        cheek.position.set(side * 0.088, -0.038, 0.132);
        cheek.rotation.y = side * 0.4;
        head.add(cheek);
    }

    // Expressive Eyes
    const createEye = (side: number) => {
        const eyeGroup = new THREE.Group();
        eyeGroup.position.set(side * 0.064, 0.036, 0.138);

        const sclera = new THREE.Mesh(
            new THREE.SphereGeometry(0.036, 16, 14),
            scleraMat,
        );
        sclera.scale.set(1.0, 1.08, 0.62);
        eyeGroup.add(sclera);

        const pupilGroup = new THREE.Group();
        pupilGroup.position.z = 0.019;
        eyeGroup.add(pupilGroup);

        const iris = new THREE.Mesh(
            new THREE.SphereGeometry(0.022, 14, 12),
            irisMat,
        );
        iris.scale.set(1, 1.05, 0.42);
        pupilGroup.add(iris);

        const pupil = new THREE.Mesh(
            new THREE.SphereGeometry(0.012, 10, 10),
            pupilMat,
        );
        pupil.scale.set(1, 1, 0.45);
        pupil.position.z = 0.006;
        pupilGroup.add(pupil);

        // Glossy specular eye catchlight (gives Pixar warmth!)
        const catchlight = new THREE.Mesh(
            new THREE.SphereGeometry(0.0055, 8, 8),
            highlightMat,
        );
        catchlight.position.set(0.007, 0.008, 0.011);
        pupilGroup.add(catchlight);

        // Animated upper eyelid hemisphere
        const lid = new THREE.Mesh(
            new THREE.SphereGeometry(
                0.039,
                16,
                10,
                0,
                Math.PI * 2,
                0,
                Math.PI * 0.52,
            ),
            skinMat,
        );
        lid.scale.set(1.02, 1.1, 0.66);
        lid.rotation.x = -0.95; // open default
        eyeGroup.add(lid);

        head.add(eyeGroup);
        return { pupilGroup, lid };
    };

    const leftEye = createEye(-1);
    const rightEye = createEye(1);

    // Articulated eyebrows
    const browGeo = new THREE.BoxGeometry(0.068, 0.016, 0.018);
    const leftBrow = new THREE.Mesh(browGeo, browMat);
    leftBrow.position.set(-0.064, 0.088, 0.148);
    head.add(leftBrow);

    const rightBrow = new THREE.Mesh(browGeo, browMat);
    rightBrow.position.set(0.064, 0.088, 0.148);
    head.add(rightBrow);

    // Morphable Mouth Assembly
    const mouthGroup = new THREE.Group();
    mouthGroup.position.set(0, -0.072, 0.147);
    head.add(mouthGroup);

    const mouthBase = new THREE.Mesh(
        new THREE.TorusGeometry(0.036, 0.008, 8, 18, Math.PI),
        mouthOuterMat,
    );
    mouthBase.rotation.z = Math.PI; // neutral subtle smile curve
    mouthBase.position.y = 0.012;
    mouthGroup.add(mouthBase);

    const mouthInner = new THREE.Mesh(
        new THREE.SphereGeometry(0.028, 14, 10),
        mouthInnerMat,
    );
    mouthInner.scale.set(1.3, 0.5, 0.35);
    mouthInner.visible = false;
    mouthGroup.add(mouthInner);

    const mouthSmile = new THREE.Mesh(
        new THREE.CircleGeometry(0.032, 16, Math.PI, Math.PI),
        new THREE.MeshBasicMaterial({
            color: 0xfaf7f2,
            side: THREE.DoubleSide,
        }),
    );
    mouthSmile.position.set(0, 0.006, 0.008);
    mouthSmile.visible = false;
    mouthGroup.add(mouthSmile);

    // Layered Multi-Part Sculpted Hair
    const hairGroup = new THREE.Group();
    head.add(hairGroup);

    if (!cfg.isFemale) {
        // Arjun: modern textured swept espresso hair
        const crown = new THREE.Mesh(
            new THREE.SphereGeometry(
                0.184,
                24,
                18,
                0,
                Math.PI * 2,
                0,
                Math.PI * 0.58,
            ),
            hairMat,
        );
        crown.scale.set(0.96, 1.05, 0.99);
        crown.position.y = 0.025;
        crown.castShadow = true;
        hairGroup.add(crown);

        const swoop = new THREE.Mesh(
            new THREE.SphereGeometry(0.11, 16, 12),
            hairMat,
        );
        swoop.scale.set(1.35, 0.65, 0.92);
        swoop.position.set(0.02, 0.145, 0.088);
        swoop.rotation.set(-0.25, 0.2, -0.22);
        swoop.castShadow = true;
        hairGroup.add(swoop);

        const backHair = new THREE.Mesh(
            new THREE.SphereGeometry(0.15, 16, 14),
            hairMat,
        );
        backHair.scale.set(0.98, 1.05, 0.72);
        backHair.position.set(0, -0.005, -0.082);
        hairGroup.add(backHair);

        for (const side of [-1, 1]) {
            const sideburn = new THREE.Mesh(
                new THREE.BoxGeometry(0.028, 0.095, 0.055),
                hairMat,
            );
            sideburn.position.set(side * 0.156, 0.032, 0.022);
            hairGroup.add(sideburn);
        }
    } else {
        // Elena: wavy shoulder-length auburn hair
        const crown = new THREE.Mesh(
            new THREE.SphereGeometry(
                0.186,
                24,
                18,
                0,
                Math.PI * 2,
                0,
                Math.PI * 0.6,
            ),
            hairMat,
        );
        crown.scale.set(0.99, 1.04, 1.02);
        crown.position.y = 0.022;
        crown.castShadow = true;
        hairGroup.add(crown);

        const backLocks = new THREE.Mesh(
            new THREE.CylinderGeometry(0.165, 0.21, 0.34, 18),
            hairMat,
        );
        backLocks.scale.set(1.02, 1, 0.68);
        backLocks.position.set(0, -0.085, -0.072);
        backLocks.castShadow = true;
        hairGroup.add(backLocks);

        for (const side of [-1, 1]) {
            const wave = new THREE.Mesh(
                new THREE.CapsuleGeometry(0.055, 0.19, 8, 12),
                hairMat,
            );
            wave.position.set(side * 0.155, -0.045, 0.015);
            wave.rotation.z = side * -0.14;
            wave.castShadow = true;
            hairGroup.add(wave);
        }
        const bangs = new THREE.Mesh(
            new THREE.SphereGeometry(0.09, 14, 10),
            hairMat,
        );
        bangs.scale.set(1.4, 0.55, 0.72);
        bangs.position.set(-0.04, 0.135, 0.095);
        bangs.rotation.z = 0.28;
        hairGroup.add(bangs);
    }

    // Arms
    const buildArm = (side: number) => {
        const shoulder = new THREE.Group();
        shoulder.position.set(side * (cfg.isFemale ? 0.195 : 0.218), 0.415, 0);
        spine.add(shoulder);

        shoulder.add(buildJointBall(0.058, jacketMat));
        shoulder.add(buildLimbCapsule(0.056, 0.048, 0.26, jacketMat));

        const elbow = new THREE.Group();
        elbow.position.y = -0.26;
        shoulder.add(elbow);

        elbow.add(buildJointBall(0.048, jacketMat));
        elbow.add(buildLimbCapsule(0.046, 0.038, 0.24, jacketMat));

        // Watch on left wrist for Arjun
        if (!cfg.isFemale && side === -1) {
            const watchBand = new THREE.Mesh(
                new THREE.CylinderGeometry(0.041, 0.041, 0.022, 12),
                leatherMat,
            );
            watchBand.position.y = -0.225;
            elbow.add(watchBand);
            const watchFace = new THREE.Mesh(
                new THREE.CylinderGeometry(0.019, 0.019, 0.012, 12),
                brassMat,
            );
            watchFace.rotation.x = Math.PI / 2;
            watchFace.position.set(0, -0.225, 0.038);
            elbow.add(watchFace);
        }

        const handAnchor = new THREE.Group();
        handAnchor.position.y = -0.265;
        elbow.add(handAnchor);

        const hand = new THREE.Mesh(
            new THREE.SphereGeometry(0.043, 12, 10),
            skinMat,
        );
        hand.scale.set(0.78, 1.15, 0.65);
        hand.castShadow = true;
        handAnchor.add(hand);

        return { shoulder, elbow, handAnchor };
    };

    const leftArm = buildArm(-1);
    const rightArm = buildArm(1);

    // Legs
    const buildLeg = (side: number) => {
        const hip = new THREE.Group();
        hip.position.set(side * 0.088, -0.02, 0);
        hips.add(hip);

        hip.add(buildLimbCapsule(0.078, 0.064, 0.4, pantsMat));

        const knee = new THREE.Group();
        knee.position.y = -0.4;
        hip.add(knee);

        knee.add(buildJointBall(0.062, pantsMat));
        knee.add(buildLimbCapsule(0.062, 0.048, 0.37, pantsMat));

        // Shoe (multi-part sculpted sneaker / boot grounded flush at bottom)
        const shoeGroup = new THREE.Group();
        shoeGroup.position.set(0, -0.39, 0.038);
        knee.add(shoeGroup);

        const upper = new THREE.Mesh(
            new THREE.CapsuleGeometry(0.048, 0.11, 8, 12),
            shoeMat,
        );
        upper.rotation.x = Math.PI / 2;
        upper.scale.set(1.0, 1.0, 0.78);
        upper.position.y = -0.015;
        upper.castShadow = true;
        shoeGroup.add(upper);

        const sole = new THREE.Mesh(
            new THREE.BoxGeometry(0.095, 0.028, 0.215),
            soleMat,
        );
        sole.position.set(0, -0.056, 0.004);
        sole.castShadow = true;
        sole.receiveShadow = true;
        shoeGroup.add(sole);

        return { hip, knee };
    };

    const leftLeg = buildLeg(-1);
    const rightLeg = buildLeg(1);

    return {
        root,
        hips,
        spine,
        head,
        leftShoulder: leftArm.shoulder,
        leftElbow: leftArm.elbow,
        rightShoulder: rightArm.shoulder,
        rightElbow: rightArm.elbow,
        leftHip: leftLeg.hip,
        leftKnee: leftLeg.knee,
        rightHip: rightLeg.hip,
        rightKnee: rightLeg.knee,
        leftBrow,
        rightBrow,
        leftEyelid: leftEye.lid,
        rightEyelid: rightEye.lid,
        leftPupil: leftEye.pupilGroup,
        rightPupil: rightEye.pupilGroup,
        mouthGroup,
        mouthBase,
        mouthInner,
        mouthSmile,
        rightHandAnchor: rightArm.handAnchor,
        leftHandAnchor: leftArm.handAnchor,
        satchelGroup,
    };
}

export function applyExpression(
    rig: CharacterRig,
    expr: ExpressionName,
    time: number,
    seed = 0,
): void {
    // Natural periodic blinking
    const blinkCycle = (time + seed * 1.7) % 4.1;
    const blinkAmount =
        blinkCycle > 3.9 && blinkCycle < 4.06
            ? Math.sin(((blinkCycle - 3.9) / 0.16) * Math.PI)
            : 0;

    let browY = 0.088;
    let browTilt = 0; // positive = worried inner lift, negative = determined
    let eyeOpenOffset = -0.95;
    let mouthRotZ = Math.PI;
    let mouthScaleY = 0.7;
    let mouthScaleX = 1.0;
    let showInner = false;
    let showSmile = false;
    let innerScaleY = 0.5;

    switch (expr) {
        case 'focused':
            browY = 0.084;
            browTilt = -0.14;
            eyeOpenOffset = -0.82;
            mouthRotZ = Math.PI;
            mouthScaleY = 0.35;
            mouthScaleX = 0.85;
            break;
        case 'sad':
            browY = 0.086;
            browTilt = 0.28;
            eyeOpenOffset = -0.68;
            mouthRotZ = 0; // downturned
            mouthScaleY = 0.65;
            mouthScaleX = 0.9;
            break;
        case 'awkward':
            browY = 0.092;
            browTilt = 0.25;
            eyeOpenOffset = -0.85;
            mouthRotZ = 0;
            mouthScaleY = 0.25;
            mouthScaleX = 1.05;
            break;
        case 'surprised':
            browY = 0.106;
            browTilt = 0.12;
            eyeOpenOffset = -1.16;
            showInner = true;
            innerScaleY = 0.85;
            mouthScaleX = 0.75;
            break;
        case 'excited':
            browY = 0.102;
            browTilt = 0.06;
            eyeOpenOffset = -1.08;
            mouthRotZ = Math.PI;
            mouthScaleY = 1.15;
            mouthScaleX = 1.18;
            showSmile = true;
            break;
        case 'smile':
            browY = 0.094;
            browTilt = 0.04;
            eyeOpenOffset = -0.92;
            mouthRotZ = Math.PI;
            mouthScaleY = 1.15;
            mouthScaleX = 1.15;
            showSmile = true;
            break;
        case 'laugh':
            browY = 0.098;
            browTilt = 0.08;
            eyeOpenOffset = -0.62;
            showInner = true;
            innerScaleY = 0.72 + Math.sin(time * 16) * 0.14;
            showSmile = true;
            break;
        case 'speaking': {
            browY = 0.093 + Math.sin(time * 4.5 + seed) * 0.005;
            browTilt = 0.04;
            eyeOpenOffset = -0.95;
            const talk = Math.abs(Math.sin(time * 9.5 + seed));
            showInner = talk > 0.22;
            innerScaleY = 0.28 + talk * 0.58;
            showSmile = true;
            mouthRotZ = Math.PI;
            mouthScaleY = 0.9;
            break;
        }
        default:
            break;
    }

    rig.leftBrow.position.y = browY;
    rig.rightBrow.position.y = browY;
    rig.leftBrow.rotation.z = browTilt;
    rig.rightBrow.rotation.z = -browTilt;

    const lidRot = THREE.MathUtils.lerp(eyeOpenOffset, 0.22, blinkAmount);
    rig.leftEyelid.rotation.x = lidRot;
    rig.rightEyelid.rotation.x = lidRot;

    rig.mouthBase.rotation.z = mouthRotZ;
    rig.mouthBase.scale.set(mouthScaleX, mouthScaleY, 1);
    rig.mouthInner.visible = showInner;
    rig.mouthInner.scale.set(1.25, innerScaleY, 0.35);
    rig.mouthSmile.visible = showSmile;
    rig.mouthBase.visible = !showInner;
}

export function resetPose(rig: CharacterRig): void {
    rig.hips.position.set(0, 0.88, 0);
    rig.hips.rotation.set(0, 0, 0);
    rig.spine.rotation.set(0, 0, 0);
    rig.head.rotation.set(0, 0, 0);
    rig.leftShoulder.rotation.set(0, 0, 0.08);
    rig.leftElbow.rotation.set(-0.1, 0, 0);
    rig.rightShoulder.rotation.set(0, 0, -0.08);
    rig.rightElbow.rotation.set(-0.1, 0, 0);
    rig.leftHip.rotation.set(0, 0, 0);
    rig.leftKnee.rotation.set(0, 0, 0);
    rig.rightHip.rotation.set(0, 0, 0);
    rig.rightKnee.rotation.set(0, 0, 0);
    rig.leftPupil.position.set(0, 0, 0.019);
    rig.rightPupil.position.set(0, 0, 0.019);
}

export function applyWalkCycle(
    rig: CharacterRig,
    phase: number,
    stride = 0.42,
    confidence = 0.7,
): void {
    const s = Math.sin(phase);
    const c = Math.cos(phase);

    rig.hips.position.y = 0.88 + Math.abs(c) * 0.032;
    rig.hips.rotation.y = s * 0.08;
    rig.spine.rotation.y = -s * 0.09;
    // Confident = upright chest; unconfident = slight slump
    rig.spine.rotation.x = THREE.MathUtils.lerp(0.14, -0.02, confidence);
    rig.head.rotation.x = THREE.MathUtils.lerp(0.18, -0.02, confidence);

    rig.leftHip.rotation.x = s * stride;
    rig.leftKnee.rotation.x = Math.max(0, -c) * stride * 1.1;
    rig.rightHip.rotation.x = -s * stride;
    rig.rightKnee.rotation.x = Math.max(0, c) * stride * 1.1;

    const armSwing = stride * THREE.MathUtils.lerp(0.45, 0.95, confidence);
    rig.leftShoulder.rotation.x = -s * armSwing;
    rig.leftShoulder.rotation.z = 0.08;
    rig.leftElbow.rotation.x = -0.22 - Math.max(0, s) * 0.25;

    rig.rightShoulder.rotation.x = s * armSwing;
    rig.rightShoulder.rotation.z = -0.08;
    rig.rightElbow.rotation.x = -0.22 - Math.max(0, -s) * 0.25;
}

export function applySeatedPose(rig: CharacterRig): void {
    rig.hips.position.set(0, 0.49, 0.02);
    rig.leftHip.rotation.x = -1.48;
    rig.leftKnee.rotation.x = 1.48;
    rig.rightHip.rotation.x = -1.48;
    rig.rightKnee.rotation.x = 1.48;
}
