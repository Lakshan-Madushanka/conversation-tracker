import * as THREE from 'three';

export function createWoodTexture(
    baseHex = '#6b4930',
    grainHex = '#4d331f',
    anisotropy = 4,
): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 512;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = baseHex;
    ctx.fillRect(0, 0, 512, 512);

    // Subtle plank seams
    for (let i = 0; i < 4; i++) {
        const y = i * 128;
        ctx.fillStyle = 'rgba(20,12,6,0.12)';
        ctx.fillRect(0, y, 512, 3);
    }

    // Organic wood grain lines
    ctx.strokeStyle = grainHex;
    for (let i = 0; i < 120; i++) {
        ctx.globalAlpha = 0.08 + (i % 5) * 0.03;
        ctx.lineWidth = 1 + (i % 3) * 0.7;
        const y0 = (i / 120) * 512;
        ctx.beginPath();
        for (let x = 0; x <= 512; x += 32) {
            const wave =
                Math.sin((x + i * 27) * 0.015) * 5 +
                Math.cos(x * 0.03 + i * 0.6) * 2.5;
            if (x === 0) ctx.moveTo(x, y0 + wave);
            else ctx.lineTo(x, y0 + wave);
        }
        ctx.stroke();
    }
    ctx.globalAlpha = 1;

    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.anisotropy = anisotropy;
    return tex;
}

export function createCobblestoneTexture(anisotropy = 4): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 512;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = '#8b8378';
    ctx.fillRect(0, 0, 512, 512);

    const palette = ['#cfc5b4', '#c5baa7', '#b8ae9c', '#d5ccb9', '#bfb4a2'];
    const rows = 8;
    const cols = 6;
    const cellH = 512 / rows;
    const cellW = 512 / cols;

    for (let r = 0; r < rows; r++) {
        const offset = r % 2 === 0 ? 0 : cellW * 0.5;
        for (let c = -1; c <= cols; c++) {
            const x = c * cellW + offset + 3;
            const y = r * cellH + 3;
            const w = cellW - 6;
            const h = cellH - 6;
            ctx.fillStyle = palette[(r * 7 + c * 3 + 20) % palette.length];
            ctx.beginPath();
            ctx.roundRect(x, y, w, h, 8);
            ctx.fill();

            // Subtle warm highlight top-left
            ctx.fillStyle = 'rgba(255,248,235,0.22)';
            ctx.fillRect(x + 6, y + 4, w - 16, 4);
            // Soft shadow bottom-right
            ctx.fillStyle = 'rgba(60,50,40,0.14)';
            ctx.fillRect(x + 6, y + h - 6, w - 12, 4);
        }
    }

    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(8, 8);
    tex.anisotropy = anisotropy;
    return tex;
}

export function createGrassTexture(anisotropy = 4): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 256;
    canvas.height = 256;
    const ctx = canvas.getContext('2d')!;
    ctx.fillStyle = '#5f8648';
    ctx.fillRect(0, 0, 256, 256);

    const colors = ['#6b9550', '#54783e', '#769f56', '#4d7038'];
    for (let i = 0; i < 650; i++) {
        const x = (i * 97) % 256;
        const y = (i * 53) % 256;
        ctx.fillStyle = colors[i % colors.length];
        ctx.globalAlpha = 0.35;
        ctx.fillRect(x, y, 4 + (i % 5), 6 + (i % 4));
    }
    ctx.globalAlpha = 1;

    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.wrapS = THREE.RepeatWrapping;
    tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(14, 14);
    tex.anisotropy = anisotropy;
    return tex;
}

export function createBookPageTexture(anisotropy = 4): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 512;
    canvas.height = 384;
    const ctx = canvas.getContext('2d')!;

    // Cream paper base
    ctx.fillStyle = '#f5eedc';
    ctx.fillRect(0, 0, 512, 384);

    // Center crease shadow
    const grad = ctx.createLinearGradient(236, 0, 276, 0);
    grad.addColorStop(0, 'rgba(90,70,45,0)');
    grad.addColorStop(0.5, 'rgba(70,50,30,0.28)');
    grad.addColorStop(1, 'rgba(90,70,45,0)');
    ctx.fillStyle = grad;
    ctx.fillRect(236, 0, 40, 384);

    // Left page: Grammar heading & lines
    ctx.fillStyle = '#2c3e50';
    ctx.font = 'bold 20px Georgia, serif';
    ctx.fillText('Grammar Essentials', 30, 48);
    ctx.fillStyle = '#b45309';
    ctx.font = 'bold 14px sans-serif';
    ctx.fillText('Unit 4 · Past & Present', 30, 74);

    // Highlighted study note
    ctx.fillStyle = 'rgba(251, 191, 36, 0.35)';
    ctx.fillRect(28, 130, 185, 22);

    ctx.fillStyle = '#4a4238';
    for (let i = 0; i < 11; i++) {
        const y = 104 + i * 22;
        const w = 155 + ((i * 29) % 35);
        ctx.fillRect(30, y, w, 4);
    }

    // Right page: Vocabulary notes
    ctx.fillStyle = '#2c3e50';
    ctx.font = 'bold 20px Georgia, serif';
    ctx.fillText('Everyday Fluency', 286, 48);
    ctx.fillStyle = '#0f766e';
    ctx.font = 'bold 14px sans-serif';
    ctx.fillText('Useful Expressions', 286, 74);

    const phrases = [
        '• "How have you been?"',
        '• "Just around the corner"',
        '• "I’d love to help!"',
        '• "Could I grab a coffee?"',
        '• "That sounds wonderful"',
        '• "Long time no see!"',
    ];
    ctx.fillStyle = '#3b352e';
    ctx.font = '14px sans-serif';
    phrases.forEach((p, idx) => {
        ctx.fillText(p, 286, 114 + idx * 34);
    });

    // Hand-drawn underline accent
    ctx.strokeStyle = '#d97706';
    ctx.lineWidth = 2.5;
    ctx.beginPath();
    ctx.moveTo(286, 156);
    ctx.lineTo(445, 156);
    ctx.stroke();

    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.anisotropy = anisotropy;
    return tex;
}

export function createWhiteboardTexture(anisotropy = 4): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 768;
    canvas.height = 384;
    const ctx = canvas.getContext('2d')!;

    ctx.fillStyle = '#f8f9fa';
    ctx.fillRect(0, 0, 768, 384);

    // Subtle tray shadow
    ctx.fillStyle = 'rgba(0,0,0,0.06)';
    ctx.fillRect(0, 358, 768, 26);

    ctx.fillStyle = '#1e293b';
    ctx.font = 'bold 34px sans-serif';
    ctx.fillText('English Speaking Class', 48, 66);

    ctx.strokeStyle = '#0f766e';
    ctx.lineWidth = 4;
    ctx.beginPath();
    ctx.moveTo(48, 82);
    ctx.lineTo(420, 82);
    ctx.stroke();

    ctx.fillStyle = '#334155';
    ctx.font = '24px sans-serif';
    ctx.fillText('1.  Present Simple  →  Daily routines', 56, 140);
    ctx.fillText('2.  Past Simple  →  Finished actions', 56, 192);
    ctx.fillText('3.  Open Questions  →  "Could you tell me...?"', 56, 244);

    ctx.fillStyle = '#b45309';
    ctx.font = 'italic 24px Georgia, serif';
    ctx.fillText('Practice aloud every day!', 56, 312);

    // Right side quick diagram
    ctx.strokeStyle = '#2563eb';
    ctx.lineWidth = 3;
    ctx.strokeRect(540, 120, 175, 160);
    ctx.fillStyle = '#1d4ed8';
    ctx.font = 'bold 18px sans-serif';
    ctx.fillText('SPEAK', 592, 165);
    ctx.fillText('LISTEN', 592, 210);
    ctx.fillText('REPEAT', 588, 255);

    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.anisotropy = anisotropy;
    return tex;
}

export function createPosterTexture(anisotropy = 4): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 256;
    canvas.height = 360;
    const ctx = canvas.getContext('2d')!;

    const grad = ctx.createLinearGradient(0, 0, 0, 360);
    grad.addColorStop(0, '#1f364d');
    grad.addColorStop(1, '#122130');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, 256, 360);

    ctx.strokeStyle = '#f59e0b';
    ctx.lineWidth = 4;
    ctx.strokeRect(18, 18, 220, 324);

    ctx.fillStyle = '#fbbf24';
    ctx.font = 'bold 28px sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText('SPEAK', 128, 132);
    ctx.fillStyle = '#f8fafc';
    ctx.fillText('WITH', 128, 172);
    ctx.fillText('COURAGE', 128, 212);

    ctx.fillStyle = 'rgba(248,250,252,0.7)';
    ctx.font = '14px sans-serif';
    ctx.fillText('ONE WORD AT A TIME', 128, 266);

    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    tex.anisotropy = anisotropy;
    return tex;
}

export function createContactShadowTexture(): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 128;
    canvas.height = 128;
    const ctx = canvas.getContext('2d')!;
    const grad = ctx.createRadialGradient(64, 64, 8, 64, 64, 60);
    grad.addColorStop(0, 'rgba(15, 18, 24, 0.52)');
    grad.addColorStop(0.5, 'rgba(15, 18, 24, 0.2)');
    grad.addColorStop(1, 'rgba(15, 18, 24, 0)');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, 128, 128);
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

export function createSoftGlowSpriteTexture(): THREE.CanvasTexture {
    const canvas = document.createElement('canvas');
    canvas.width = 64;
    canvas.height = 64;
    const ctx = canvas.getContext('2d')!;
    const grad = ctx.createRadialGradient(32, 32, 2, 32, 32, 30);
    grad.addColorStop(0, 'rgba(255, 244, 210, 0.95)');
    grad.addColorStop(0.35, 'rgba(255, 214, 130, 0.45)');
    grad.addColorStop(1, 'rgba(255, 195, 90, 0)');
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, 64, 64);
    const tex = new THREE.CanvasTexture(canvas);
    tex.colorSpace = THREE.SRGBColorSpace;
    return tex;
}

export type PhoneScreenMode =
    | 'discover'
    | 'conversation'
    | 'correction'
    | 'vocabulary'
    | 'progress'
    | 'hero';

export function drawPhoneScreen(
    ctx: CanvasRenderingContext2D,
    width: number,
    height: number,
    time: number,
    mode: PhoneScreenMode,
    progress01 = 0.5,
): void {
    // Background crisp modern warm-white & deep-slate app aesthetic
    const bg = ctx.createLinearGradient(0, 0, 0, height);
    if (mode === 'hero') {
        bg.addColorStop(0, '#0e1726');
        bg.addColorStop(1, '#112a36');
    } else {
        bg.addColorStop(0, '#0f1724');
        bg.addColorStop(0.45, '#132032');
        bg.addColorStop(1, '#0d1522');
    }
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, width, height);

    // Top warm ambient radial glow
    const glow = ctx.createRadialGradient(
        width * 0.5,
        height * 0.14,
        20,
        width * 0.5,
        height * 0.14,
        width * 0.85,
    );
    glow.addColorStop(0, 'rgba(251, 191, 36, 0.22)');
    glow.addColorStop(1, 'rgba(251, 191, 36, 0)');
    ctx.fillStyle = glow;
    ctx.fillRect(0, 0, width, height);

    // Status bar + dynamic island
    ctx.fillStyle = '#05080f';
    ctx.beginPath();
    ctx.roundRect(width * 0.34, 18, width * 0.32, 28, 14);
    ctx.fill();

    ctx.fillStyle = '#e2e8f0';
    ctx.font = '600 18px system-ui, sans-serif';
    ctx.textAlign = 'left';
    ctx.fillText('9:41', 34, 39);

    // Signal bars
    for (let i = 0; i < 4; i++) {
        ctx.fillRect(width - 96 + i * 7, 36 - i * 3, 4, 6 + i * 3);
    }

    // App Header (Spoken English Companion brand mark)
    if (mode !== 'hero') {
        ctx.fillStyle = '#fbbf24';
        ctx.beginPath();
        ctx.roundRect(30, 68, 38, 38, 11);
        ctx.fill();
        // Minimal soundwave icon inside logo
        ctx.fillStyle = '#0f1724';
        ctx.fillRect(39, 82, 4, 11);
        ctx.fillRect(47, 76, 4, 23);
        ctx.fillRect(55, 80, 4, 15);

        ctx.fillStyle = '#f8fafc';
        ctx.font = 'bold 22px system-ui, sans-serif';
        ctx.fillText('Spoken English', 80, 95);

        ctx.fillStyle = '#94a3b8';
        ctx.font = '500 16px system-ui, sans-serif';
        ctx.textAlign = 'right';
        ctx.fillText('Daily Practice', width - 30, 94);
        ctx.textAlign = 'left';
    }

    if (mode === 'discover') {
        ctx.fillStyle = '#f8fafc';
        ctx.font = 'bold 34px system-ui, sans-serif';
        ctx.fillText('Speak naturally,', 30, 168);
        ctx.fillStyle = '#fbbf24';
        ctx.fillText('every single day.', 30, 210);

        ctx.fillStyle = '#cbd5e1';
        ctx.font = '18px system-ui, sans-serif';
        ctx.fillText('Practice real conversations aloud', 30, 248);
        ctx.fillText('with instant, friendly feedback.', 30, 274);

        // Feature cards
        const cards = [
            {
                title: 'AI Speaking Partner',
                sub: 'Café, travel & work chats',
                accent: '#f59e0b',
            },
            {
                title: 'Instant Corrections',
                sub: 'Fix grammar as you speak',
                accent: '#14b8a6',
            },
            {
                title: 'Everyday Vocabulary',
                sub: 'Sound natural & confident',
                accent: '#60a5fa',
            },
        ];
        cards.forEach((c, i) => {
            const y = 316 + i * 108;
            ctx.fillStyle = 'rgba(255,255,255,0.07)';
            ctx.beginPath();
            ctx.roundRect(30, y, width - 60, 88, 18);
            ctx.fill();
            ctx.strokeStyle = 'rgba(255,255,255,0.12)';
            ctx.lineWidth = 1.5;
            ctx.stroke();

            ctx.fillStyle = c.accent;
            ctx.beginPath();
            ctx.roundRect(50, y + 26, 36, 36, 10);
            ctx.fill();

            ctx.fillStyle = '#f8fafc';
            ctx.font = 'bold 21px system-ui, sans-serif';
            ctx.fillText(c.title, 104, y + 40);
            ctx.fillStyle = '#94a3b8';
            ctx.font = '16px system-ui, sans-serif';
            ctx.fillText(c.sub, 104, y + 66);
        });

        // Primary CTA button
        const btnGrad = ctx.createLinearGradient(30, 680, width - 30, 680);
        btnGrad.addColorStop(0, '#f59e0b');
        btnGrad.addColorStop(1, '#fbbf24');
        ctx.fillStyle = btnGrad;
        ctx.beginPath();
        ctx.roundRect(30, 672, width - 60, 68, 20);
        ctx.fill();

        ctx.fillStyle = '#0f1724';
        ctx.font = 'bold 23px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('Start Speaking Now', width / 2, 714);
        ctx.textAlign = 'left';
    } else if (mode === 'conversation') {
        ctx.fillStyle = '#5eead4';
        ctx.font = '600 17px system-ui, sans-serif';
        ctx.fillText('LIVE CONVERSATION · AT A CAFÉ', 30, 150);

        // Partner bubble
        ctx.fillStyle = 'rgba(255,255,255,0.09)';
        ctx.beginPath();
        ctx.roundRect(30, 174, width - 88, 104, 20);
        ctx.fill();
        ctx.fillStyle = '#f1f5f9';
        ctx.font = '20px system-ui, sans-serif';
        ctx.fillText('“Hey! What can I get started', 52, 218);
        ctx.fillText('for you this morning?”', 52, 248);

        // User bubble
        ctx.fillStyle = '#0f766e';
        ctx.beginPath();
        ctx.roundRect(72, 304, width - 102, 104, 20);
        ctx.fill();
        ctx.fillStyle = '#f8fafc';
        ctx.fillText('“Could I grab an iced latte', 94, 348);
        ctx.fillText('and a warm croissant, please?”', 94, 378);

        // Partner praise bubble
        ctx.fillStyle = 'rgba(255,255,255,0.09)';
        ctx.beginPath();
        ctx.roundRect(30, 434, width - 110, 74, 20);
        ctx.fill();
        ctx.fillStyle = '#fde68a';
        ctx.font = '600 20px system-ui, sans-serif';
        ctx.fillText('“Natural tone & great flow!”', 52, 479);

        // Live audio waveform panel
        ctx.fillStyle = 'rgba(15, 23, 36, 0.72)';
        ctx.beginPath();
        ctx.roundRect(30, 560, width - 60, 168, 26);
        ctx.fill();
        ctx.strokeStyle = 'rgba(251, 191, 36, 0.35)';
        ctx.lineWidth = 2;
        ctx.stroke();

        const bars = 21;
        const barGap = 14;
        const startX = width / 2 - ((bars - 1) * barGap) / 2;
        for (let i = 0; i < bars; i++) {
            const dist = Math.abs(i - (bars - 1) / 2) / ((bars - 1) / 2);
            const env = 1 - dist * 0.7;
            const amp =
                (Math.sin(time * 6.5 + i * 0.55) * 0.5 + 0.5) * 58 * env + 10;
            ctx.fillStyle = i % 2 === 0 ? '#fbbf24' : '#2dd4bf';
            ctx.beginPath();
            ctx.roundRect(startX + i * barGap - 3, 632 - amp / 2, 6, amp, 4);
            ctx.fill();
        }
        ctx.fillStyle = '#cbd5e1';
        ctx.font = '600 18px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('Listening to you speak...', width / 2, 704);
        ctx.textAlign = 'left';
    } else if (mode === 'correction') {
        ctx.fillStyle = '#fbbf24';
        ctx.font = '600 17px system-ui, sans-serif';
        ctx.fillText('INSTANT FEEDBACK', 30, 150);

        // Original phrasing card
        ctx.fillStyle = 'rgba(239, 68, 68, 0.14)';
        ctx.beginPath();
        ctx.roundRect(30, 180, width - 60, 128, 20);
        ctx.fill();
        ctx.strokeStyle = 'rgba(248, 113, 113, 0.45)';
        ctx.lineWidth = 1.5;
        ctx.stroke();
        ctx.fillStyle = '#fca5a5';
        ctx.font = '600 17px system-ui, sans-serif';
        ctx.fillText('What you said', 52, 218);
        ctx.fillStyle = '#f8fafc';
        ctx.font = '23px system-ui, sans-serif';
        ctx.fillText('“I go to the park yesterday.”', 52, 266);

        // Better phrasing card
        ctx.fillStyle = 'rgba(20, 184, 166, 0.18)';
        ctx.beginPath();
        ctx.roundRect(30, 340, width - 60, 148, 20);
        ctx.fill();
        ctx.strokeStyle = 'rgba(45, 212, 191, 0.55)';
        ctx.lineWidth = 2;
        ctx.stroke();
        ctx.fillStyle = '#5eead4';
        ctx.font = '600 17px system-ui, sans-serif';
        ctx.fillText('Try saying instead', 52, 378);
        ctx.fillStyle = '#f8fafc';
        ctx.font = 'bold 24px system-ui, sans-serif';
        ctx.fillText('“I went to the park yesterday.”', 52, 424);
        ctx.fillStyle = '#cbd5e1';
        ctx.font = '16px system-ui, sans-serif';
        ctx.fillText('Past simple “went” pairs with “yesterday.”', 52, 460);

        // Confidence bar
        ctx.fillStyle = '#e2e8f0';
        ctx.font = '600 19px system-ui, sans-serif';
        ctx.fillText('Speaking Fluency', 30, 560);
        ctx.fillStyle = '#fbbf24';
        ctx.textAlign = 'right';
        const pct = Math.round(45 + progress01 * 50);
        ctx.fillText(`${pct}%`, width - 30, 560);
        ctx.textAlign = 'left';

        ctx.fillStyle = 'rgba(255,255,255,0.12)';
        ctx.beginPath();
        ctx.roundRect(30, 582, width - 60, 16, 8);
        ctx.fill();
        const fillW = (width - 60) * (pct / 100);
        const barGrad = ctx.createLinearGradient(30, 0, 30 + fillW, 0);
        barGrad.addColorStop(0, '#14b8a6');
        barGrad.addColorStop(1, '#fbbf24');
        ctx.fillStyle = barGrad;
        ctx.beginPath();
        ctx.roundRect(30, 582, fillW, 16, 8);
        ctx.fill();
    } else if (mode === 'vocabulary' || mode === 'progress') {
        const isProg = mode === 'progress';
        ctx.fillStyle = '#fbbf24';
        ctx.font = '600 17px system-ui, sans-serif';
        ctx.fillText(
            isProg ? 'WEEK 6 · CONFIDENT SPEAKER' : 'NATURAL EXPRESSIONS',
            30,
            150,
        );

        const weekNum = Math.max(
            1,
            Math.min(6, Math.round(1 + progress01 * 5)),
        );
        ctx.fillStyle = '#f8fafc';
        ctx.font = 'bold 34px system-ui, sans-serif';
        ctx.fillText(
            isProg ? `Week ${weekNum} Milestone` : 'Sound Like Yourself',
            30,
            200,
        );

        // Circular progress ring
        const cx = width / 2;
        const cy = 344;
        const r = 84;
        ctx.strokeStyle = 'rgba(255,255,255,0.12)';
        ctx.lineWidth = 14;
        ctx.beginPath();
        ctx.arc(cx, cy, r, 0, Math.PI * 2);
        ctx.stroke();

        const pct = Math.min(0.98, 0.25 + progress01 * 0.72);
        ctx.strokeStyle = '#fbbf24';
        ctx.lineCap = 'round';
        ctx.beginPath();
        ctx.arc(cx, cy, r, -Math.PI / 2, -Math.PI / 2 + Math.PI * 2 * pct);
        ctx.stroke();
        ctx.lineCap = 'butt';

        ctx.fillStyle = '#f8fafc';
        ctx.font = 'bold 42px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(`${Math.round(pct * 100)}%`, cx, cy + 12);
        ctx.fillStyle = '#94a3b8';
        ctx.font = '16px system-ui, sans-serif';
        ctx.fillText('Confidence', cx, cy + 40);
        ctx.textAlign = 'left';

        const items = [
            'Just around the corner',
            'I’d love to show you around',
            'That sounds really exciting!',
        ];
        items.forEach((phrase, idx) => {
            const y = 474 + idx * 78;
            ctx.fillStyle = 'rgba(255,255,255,0.08)';
            ctx.beginPath();
            ctx.roundRect(30, y, width - 60, 62, 16);
            ctx.fill();
            ctx.fillStyle = '#5eead4';
            ctx.font = 'bold 20px system-ui, sans-serif';
            ctx.fillText('✓', 52, y + 38);
            ctx.fillStyle = '#f1f5f9';
            ctx.font = '600 19px system-ui, sans-serif';
            ctx.fillText(phrase, 84, y + 38);
        });
    } else {
        // Hero brand end screen
        ctx.fillStyle = '#fbbf24';
        ctx.beginPath();
        ctx.roundRect(width / 2 - 48, 224, 96, 96, 26);
        ctx.fill();
        ctx.fillStyle = '#0f1724';
        ctx.fillRect(width / 2 - 22, 258, 10, 28);
        ctx.fillRect(width / 2 - 5, 244, 10, 56);
        ctx.fillRect(width / 2 + 12, 252, 10, 40);

        ctx.fillStyle = '#f8fafc';
        ctx.font = 'bold 34px system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText('Spoken English', width / 2, 382);
        ctx.fillText('Companion', width / 2, 420);
        ctx.fillStyle = '#cbd5e1';
        ctx.font = '20px system-ui, sans-serif';
        ctx.fillText('Your Personal English', width / 2, 460);
        ctx.fillText('Speaking Partner', width / 2, 488);

        // Subtle animated bars
        for (let i = 0; i < 9; i++) {
            const h = 14 + (Math.sin(time * 4 + i * 0.7) * 0.5 + 0.5) * 28;
            ctx.fillStyle = '#2dd4bf';
            ctx.beginPath();
            ctx.roundRect(width / 2 - 64 + i * 16 - 3, 548 - h / 2, 6, h, 3);
            ctx.fill();
        }

        ctx.fillStyle = '#fbbf24';
        ctx.beginPath();
        ctx.roundRect(44, 622, width - 88, 66, 20);
        ctx.fill();
        ctx.fillStyle = '#0f1724';
        ctx.font = 'bold 22px system-ui, sans-serif';
        ctx.fillText('Start Speaking', width / 2, 663);
        ctx.textAlign = 'left';
    }

    // Home indicator bar
    ctx.fillStyle = 'rgba(255,255,255,0.45)';
    ctx.beginPath();
    ctx.roundRect(width * 0.33, height - 22, width * 0.34, 6, 3);
    ctx.fill();
}
