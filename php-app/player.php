<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HawkVision Player</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        /* Canvas sits above the video image but below native controls */
        #overlay { z-index: 10; }
        .toggle-btn { transition: all 0.2s; }
        .toggle-btn.active  { background: rgba(34,197,94,0.25); border-color: #22c55e; color: #86efac; }
        .toggle-btn.inactive{ background: rgba(255,255,255,0.05); border-color: #4b5563; color: #9ca3af; }
        .finding-good { border-color: #22c55e; background: rgba(34,197,94,0.08); }
        .finding-warn { border-color: #eab308; background: rgba(234,179,8,0.08); }
        .finding-bad  { border-color: #ef4444; background: rgba(239,68,68,0.08); }
        .badge-good { background:#15803d; color:#bbf7d0; }
        .badge-warn { background:#854d0e; color:#fef08a; }
        .badge-bad  { background:#991b1b; color:#fecaca; }
    </style>
</head>
<body class="bg-gray-900 text-white min-h-screen p-6">

<div class="max-w-7xl mx-auto space-y-6">

    <!-- Header -->
    <div class="flex justify-between items-center">
        <h1 class="text-3xl font-bold text-transparent bg-clip-text bg-gradient-to-r from-green-400 to-blue-500">
            HawkVision Analysis
        </h1>
        <div class="flex items-center gap-3">
            <span id="status-badge" class="px-3 py-1 rounded-full text-xs font-semibold bg-gray-700 text-gray-400">Loading…</span>
            <a href="/" class="px-4 py-2 rounded-lg text-sm font-semibold bg-green-800 text-green-200 hover:bg-green-700 transition">New Upload</a>
        </div>
    </div>

    <!-- Main grid -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- ── Video + controls (2/3) ──────────────────────────────────── -->
        <div class="lg:col-span-2 space-y-4">

            <!-- Video wrapper — canvas is a sibling inside the same relative container -->
            <div class="relative bg-black rounded-xl overflow-hidden shadow-2xl border border-gray-700" style="aspect-ratio:16/9;">
                <video id="player" class="absolute inset-0 w-full h-full object-contain" controls>
                    <source id="video-src" src="" type="video/mp4">
                </video>
                <canvas id="overlay" class="absolute inset-0 w-full h-full pointer-events-none"></canvas>
            </div>

            <!-- Overlay toggle buttons -->
            <div class="flex flex-wrap gap-2">
                <button id="btn-skeleton"   class="toggle-btn active  border rounded-lg px-3 py-1.5 text-xs font-semibold">⬡ Skeleton</button>
                <button id="btn-projection" class="toggle-btn active  border rounded-lg px-3 py-1.5 text-xs font-semibold">⤳ Projection</button>
                <button id="btn-stumps"     class="toggle-btn active  border rounded-lg px-3 py-1.5 text-xs font-semibold">| Stumps</button>
                <button id="btn-trajectory" class="toggle-btn active  border rounded-lg px-3 py-1.5 text-xs font-semibold">~ Full path</button>
            </div>

            <!-- Stats bar -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="bg-gray-800 rounded-xl p-4 border border-gray-700">
                    <p class="text-gray-400 text-xs mb-1">Estimated Speed</p>
                    <p id="speed-display" class="text-3xl font-black text-white">--</p>
                    <p class="text-gray-500 text-xs">km/h</p>
                </div>
                <div class="bg-gray-800 rounded-xl p-4 border border-gray-700">
                    <p class="text-gray-400 text-xs mb-1">Trajectory Confidence</p>
                    <p id="confidence-display" class="text-xl font-bold text-gray-400">--</p>
                </div>
                <div class="bg-gray-800 rounded-xl p-4 border border-gray-700">
                    <p class="text-gray-400 text-xs mb-1">Bounces Detected</p>
                    <p id="bounces-display" class="text-xl font-bold text-blue-400">--</p>
                </div>
                <div class="bg-gray-800 rounded-xl p-4 border border-gray-700">
                    <p class="text-gray-400 text-xs mb-1">Action Type</p>
                    <p id="action-display" class="text-xl font-bold text-yellow-300">--</p>
                </div>
            </div>
        </div>

        <!-- ── Pitch Map (1/3) ─────────────────────────────────────────── -->
        <div class="bg-gray-800 rounded-xl p-5 border border-gray-700 flex flex-col items-center">
            <h3 class="text-lg font-bold mb-4">Pitch Map</h3>
            <div id="pitch-wrap" class="relative w-full max-w-[180px] aspect-[1/2] bg-[#a8cc8b] rounded border-4 border-[#e2e8f0] overflow-hidden shadow-inner">
                <!-- Crease markings -->
                <div class="absolute top-[10%] left-[20%] right-[20%] h-[2px] bg-white opacity-50"></div>
                <div class="absolute bottom-[10%] left-[20%] right-[20%] h-[2px] bg-white opacity-50"></div>
                <div class="absolute top-[10%] bottom-[10%] left-[20%] w-[2px] bg-white opacity-50"></div>
                <div class="absolute top-[10%] bottom-[10%] right-[20%] w-[2px] bg-white opacity-50"></div>
                <canvas id="pitch-map" class="absolute inset-0 w-full h-full pointer-events-none"></canvas>
            </div>
            <p id="pitch-label" class="text-xs text-gray-400 mt-3 text-center">Awaiting analysis…</p>

            <!-- Ball line legend -->
            <div class="mt-4 space-y-2 w-full text-xs text-gray-400">
                <div class="flex items-center gap-2"><span class="w-6 h-1 bg-yellow-400 rounded inline-block"></span>Ball path</div>
                <div class="flex items-center gap-2"><span class="w-6 h-1 bg-red-500 rounded inline-block"></span>Bounce point</div>
                <div class="flex items-center gap-2"><span class="w-6 h-0.5 bg-blue-400 rounded inline-block" style="border-top:2px dashed #60a5fa;background:transparent;"></span>Projection</div>
            </div>
        </div>
    </div>

    <!-- ── Technical Analysis panel ──────────────────────────────────────── -->
    <div id="analysis-panel" class="hidden bg-gray-800 rounded-xl p-6 border border-gray-700">
        <h3 class="text-xl font-bold mb-5 text-transparent bg-clip-text bg-gradient-to-r from-green-400 to-blue-500">
            Technical Bowling Analysis
        </h3>
        <div id="analysis-findings" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4"></div>
    </div>

</div><!-- /max-w -->

<script>
// ════════════════════════════════════════════════════════════════════════════
//  State
// ════════════════════════════════════════════════════════════════════════════
const sessionId = new URLSearchParams(window.location.search).get('id');
const video     = document.getElementById('player');
const canvas    = document.getElementById('overlay');
const ctx       = canvas.getContext('2d');
const pitchCanvas = document.getElementById('pitch-map');
const pitchCtx  = pitchCanvas.getContext('2d');

let trackData       = null;
let frameMap        = new Map();
let projMap         = new Map();
let poseMap         = new Map();   // nearest pose per frame
let fps             = 30;
let drawLoopStarted = false;

// Overlay toggles
let showSkeleton   = true;
let showProjection = true;
let showStumps     = true;
let showFullPath   = true;

// COCO 17-keypoint skeleton connections
const SKELETON = [
    [5,6],[5,7],[7,9],[6,8],[8,10],
    [5,11],[6,12],[11,12],
    [11,13],[13,15],[12,14],[14,16],
    [0,5],[0,6]
];

// ════════════════════════════════════════════════════════════════════════════
//  Toggle buttons
// ════════════════════════════════════════════════════════════════════════════
function makeToggle(btnId, getter, setter) {
    const btn = document.getElementById(btnId);
    btn.addEventListener('click', () => {
        setter(!getter());
        btn.className = `toggle-btn ${getter() ? 'active' : 'inactive'} border rounded-lg px-3 py-1.5 text-xs font-semibold`;
    });
}
makeToggle('btn-skeleton',   () => showSkeleton,   v => showSkeleton   = v);
makeToggle('btn-projection', () => showProjection, v => showProjection = v);
makeToggle('btn-stumps',     () => showStumps,     v => showStumps     = v);
makeToggle('btn-trajectory', () => showFullPath,   v => showFullPath   = v);

// ════════════════════════════════════════════════════════════════════════════
//  Coordinate helpers
// ════════════════════════════════════════════════════════════════════════════
// Returns the actual image rect inside the canvas, accounting for object-contain letterboxing
function getVideoRect() {
    const cw = canvas.width, ch = canvas.height;
    const vw = (trackData && trackData.video_width)  || video.videoWidth  || cw;
    const vh = (trackData && trackData.video_height) || video.videoHeight || ch;
    const canvasAspect = cw / ch, videoAspect = vw / vh;
    let dw, dh, dx, dy;
    if (videoAspect > canvasAspect) {
        dw = cw; dh = cw / videoAspect; dx = 0; dy = (ch - dh) / 2;
    } else {
        dh = ch; dw = ch * videoAspect; dy = 0; dx = (cw - dw) / 2;
    }
    return { x: dx, y: dy, w: dw, h: dh, scaleX: dw / vw, scaleY: dh / vh };
}

function toCanvas(px, py, rect) {
    return { x: rect.x + px * rect.scaleX, y: rect.y + py * rect.scaleY };
}

// ════════════════════════════════════════════════════════════════════════════
//  Canvas sizing
// ════════════════════════════════════════════════════════════════════════════
function resizeCanvas() {
    canvas.width  = video.clientWidth  || canvas.parentElement.clientWidth;
    canvas.height = video.clientHeight || canvas.parentElement.clientHeight;
}
window.addEventListener('resize', () => { resizeCanvas(); drawPitchMap(); });
video.addEventListener('loadedmetadata', () => { resizeCanvas(); drawPitchMap(); });

// ════════════════════════════════════════════════════════════════════════════
//  Main draw loop — always running once data is ready
// ════════════════════════════════════════════════════════════════════════════
function drawFrame() {
    requestAnimationFrame(drawFrame);
    if (!trackData) return;

    const frameIndex = Math.floor(video.currentTime * fps);
    const rect = getVideoRect();
    ctx.clearRect(0, 0, canvas.width, canvas.height);

    // ── 1. Full trajectory path (faded, always visible) ──────────────────
    if (showFullPath) {
        const allDet = trackData.frames.filter(f => f.x !== null);
        if (allDet.length > 1) {
            ctx.save();
            ctx.strokeStyle = 'rgba(255, 220, 50, 0.25)';
            ctx.lineWidth = 2;
            ctx.lineJoin = 'round';
            ctx.beginPath();
            allDet.forEach((pt, i) => {
                const {x, y} = toCanvas(pt.x, pt.y, rect);
                i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y);
            });
            ctx.stroke();
            ctx.restore();
        }
    }

    // ── 2. Ball projection (dashed blue, extends beyond last detection) ───
    if (showProjection && trackData.projection && trackData.projection.length > 1) {
        const lastDetF = Math.max(...trackData.frames.filter(f => f.x !== null).map(f => f.f), 0);
        const projPts  = trackData.projection.filter(p => p.f > lastDetF);
        if (projPts.length > 1) {
            ctx.save();
            ctx.setLineDash([6, 5]);
            ctx.strokeStyle = 'rgba(100, 160, 255, 0.75)';
            ctx.lineWidth = 2;
            ctx.beginPath();
            // Start from the last actual detection
            const anchor = trackData.frames.filter(f => f.x !== null).at(-1);
            if (anchor) {
                const {x, y} = toCanvas(anchor.x, anchor.y, rect);
                ctx.moveTo(x, y);
            }
            projPts.forEach(pt => {
                const {x, y} = toCanvas(pt.x, pt.y, rect);
                ctx.lineTo(x, y);
            });
            ctx.stroke();
            ctx.setLineDash([]);
            ctx.restore();
        }
    }

    // ── 3. Stump lines ────────────────────────────────────────────────────
    if (showStumps && trackData.stumps) {
        const vw = trackData.video_width, vh = trackData.video_height;
        ['left', 'right'].forEach(side => {
            const s = trackData.stumps[side];
            if (!s) return;
            const top = toCanvas(s.x, s.top, rect);
            const bot = toCanvas(s.x, s.bottom, rect);
            ctx.save();
            ctx.strokeStyle = 'rgba(255, 200, 50, 0.85)';
            ctx.lineWidth   = 3;
            ctx.lineCap     = 'round';
            ctx.beginPath();
            ctx.moveTo(top.x, top.y);
            ctx.lineTo(bot.x, bot.y);
            ctx.stroke();
            ctx.restore();
        });
        // Line of stumps (connecting both ends)
        const ls = trackData.stumps.left, rs = trackData.stumps.right;
        if (ls && rs) {
            const lp = toCanvas(ls.x, (ls.top + ls.bottom) / 2, rect);
            const rp = toCanvas(rs.x, (rs.top + rs.bottom) / 2, rect);
            ctx.save();
            ctx.setLineDash([10, 5]);
            ctx.strokeStyle = 'rgba(255, 200, 50, 0.3)';
            ctx.lineWidth   = 1;
            ctx.beginPath();
            ctx.moveTo(lp.x, lp.y);
            ctx.lineTo(rp.x, rp.y);
            ctx.stroke();
            ctx.setLineDash([]);
            ctx.restore();
        }
    }

    // ── 4. Pose skeleton (nearest pose frame within ±4 frames) ───────────
    if (showSkeleton && trackData.pose_frames && trackData.pose_frames.length > 0) {
        let nearest = null, minD = Infinity;
        for (const pf of trackData.pose_frames) {
            const d = Math.abs(pf.f - frameIndex);
            if (d < minD && d <= 4) { minD = d; nearest = pf; }
        }
        if (nearest) {
            const kpMap = {};
            for (const k of nearest.kp) {
                kpMap[k.id] = toCanvas(k.x * trackData.video_width, k.y * trackData.video_height, rect);
            }
            // Skeleton connections
            ctx.save();
            ctx.lineWidth = 2;
            for (const [a, b] of SKELETON) {
                if (kpMap[a] && kpMap[b]) {
                    ctx.strokeStyle = 'rgba(0, 210, 255, 0.8)';
                    ctx.beginPath();
                    ctx.moveTo(kpMap[a].x, kpMap[a].y);
                    ctx.lineTo(kpMap[b].x, kpMap[b].y);
                    ctx.stroke();
                }
            }
            // Joints
            for (const [id, pt] of Object.entries(kpMap)) {
                ctx.fillStyle = id == 0 ? 'rgba(255,100,0,0.95)' : 'rgba(255, 240, 0, 0.9)';
                ctx.beginPath();
                ctx.arc(pt.x, pt.y, id == 0 ? 5 : 3.5, 0, 2 * Math.PI);
                ctx.fill();
            }
            // Head indicator ring around nose
            if (kpMap[0]) {
                ctx.strokeStyle = 'rgba(255, 100, 0, 0.8)';
                ctx.lineWidth   = 2;
                ctx.beginPath();
                ctx.arc(kpMap[0].x, kpMap[0].y, 14, 0, 2 * Math.PI);
                ctx.stroke();
                // "HEAD" label
                ctx.fillStyle = 'rgba(255,100,0,0.9)';
                ctx.font = 'bold 9px sans-serif';
                ctx.fillText('HEAD', kpMap[0].x + 16, kpMap[0].y + 4);
            }
            ctx.restore();
        }
    }

    // ── 5. Animated trail (last 20 detected frames up to current) ─────────
    const trail = [];
    for (let i = Math.max(0, frameIndex - 20); i <= frameIndex; i++) {
        const pt = frameMap.get(i);
        if (pt && pt.x !== null) trail.push(pt);
    }
    if (trail.length > 1) {
        ctx.save();
        ctx.strokeStyle = 'rgba(255, 200, 0, 0.95)';
        ctx.lineWidth   = 3;
        ctx.lineJoin    = 'round';
        ctx.lineCap     = 'round';
        ctx.beginPath();
        trail.forEach((pt, i) => {
            const {x, y} = toCanvas(pt.x, pt.y, rect);
            i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y);
        });
        ctx.stroke();
        ctx.restore();
    }

    // ── 6. Current ball position indicator ────────────────────────────────
    const current = frameMap.get(frameIndex);
    if (current && current.x !== null) {
        const {x, y} = toCanvas(current.x, current.y, rect);
        ctx.save();
        ctx.strokeStyle = '#00FF88';
        ctx.lineWidth   = 2;
        ctx.beginPath();
        ctx.arc(x, y, 10, 0, 2 * Math.PI);
        ctx.stroke();
        ctx.strokeStyle = 'rgba(0, 255, 136, 0.35)';
        ctx.beginPath();
        ctx.arc(x, y, 18, 0, 2 * Math.PI);
        ctx.stroke();
        ctx.restore();
    }
}

// ════════════════════════════════════════════════════════════════════════════
//  Pitch map
// ════════════════════════════════════════════════════════════════════════════
function drawPitchMap() {
    if (!trackData) return;
    const wrap = document.getElementById('pitch-wrap');
    pitchCanvas.width  = wrap.clientWidth;
    pitchCanvas.height = wrap.clientHeight;
    pitchCtx.clearRect(0, 0, pitchCanvas.width, pitchCanvas.height);

    const srcW = trackData.video_width  || video.videoWidth  || 1;
    const srcH = trackData.video_height || video.videoHeight || 1;
    const pw   = pitchCanvas.width, ph = pitchCanvas.height;

    // Draw complete ball path on pitch map (thin yellow line)
    const detected = trackData.frames.filter(f => f.x !== null);
    if (detected.length > 1) {
        pitchCtx.save();
        pitchCtx.strokeStyle = 'rgba(255, 200, 50, 0.5)';
        pitchCtx.lineWidth   = 1.5;
        pitchCtx.beginPath();
        detected.forEach((f, i) => {
            const px = (f.x / srcW) * pw;
            const py = (f.y / srcH) * ph;
            i === 0 ? pitchCtx.moveTo(px, py) : pitchCtx.lineTo(px, py);
        });
        pitchCtx.stroke();
        pitchCtx.restore();
    }

    // Draw projection on pitch map (dashed blue)
    if (trackData.projection && trackData.projection.length > 1) {
        const lastDetF = detected.length ? detected.at(-1).f : 0;
        const projPts  = trackData.projection.filter(p => p.f > lastDetF);
        if (projPts.length > 1) {
            pitchCtx.save();
            pitchCtx.setLineDash([4, 4]);
            pitchCtx.strokeStyle = 'rgba(100, 160, 255, 0.6)';
            pitchCtx.lineWidth   = 1.5;
            pitchCtx.beginPath();
            projPts.forEach((p, i) => {
                const px = (p.x / srcW) * pw;
                const py = (p.y / srcH) * ph;
                i === 0 ? pitchCtx.moveTo(px, py) : pitchCtx.lineTo(px, py);
            });
            pitchCtx.stroke();
            pitchCtx.setLineDash([]);
            pitchCtx.restore();
        }
    }

    // Draw bounce points
    (trackData.bounces || []).forEach(b => {
        const px = (b.x / srcW) * pw;
        const py = (b.y / srcH) * ph;
        pitchCtx.beginPath();
        pitchCtx.arc(px, py, 7, 0, 2 * Math.PI);
        pitchCtx.fillStyle = '#ff3366';
        pitchCtx.fill();
        pitchCtx.strokeStyle = 'white';
        pitchCtx.lineWidth = 2;
        pitchCtx.stroke();
    });

    // Label
    const n = (trackData.bounces || []).length;
    document.getElementById('pitch-label').textContent =
        n === 0 ? 'No bounce detected in this delivery.'
                : `${n} bounce${n > 1 ? 's' : ''} detected.`;
}

// ════════════════════════════════════════════════════════════════════════════
//  Stats & analysis
// ════════════════════════════════════════════════════════════════════════════
function updateStats() {
    if (!trackData) return;

    document.getElementById('speed-display').textContent =
        (trackData.speed_kmh || 0).toFixed(1);

    document.getElementById('bounces-display').textContent =
        (trackData.bounces || []).length;

    // Average confidence
    const det = trackData.frames.filter(f => f.x !== null);
    let confLabel = 'N/A', confCls = 'text-gray-400';
    if (det.length > 0) {
        const avg = det.reduce((s, f) => s + f.conf, 0) / det.length;
        if      (avg >= 0.65) { confLabel = 'High';   confCls = 'text-green-400'; }
        else if (avg >= 0.40) { confLabel = 'Medium'; confCls = 'text-yellow-400'; }
        else                  { confLabel = 'Low';    confCls = 'text-red-400'; }
    }
    const confEl = document.getElementById('confidence-display');
    confEl.textContent = confLabel;
    confEl.className   = `text-xl font-bold ${confCls}`;

    // Action type from analysis
    const actionFinding = (trackData.analysis || []).find(f => f.label === 'Action Type');
    document.getElementById('action-display').textContent =
        actionFinding ? actionFinding.value : 'N/A';
}

function renderAnalysis() {
    const findings = trackData.analysis || [];
    if (!findings.length) return;
    document.getElementById('analysis-panel').classList.remove('hidden');
    const container = document.getElementById('analysis-findings');
    container.innerHTML = '';
    for (const f of findings) {
        const cls   = `finding-${f.status}`;
        const badge = `badge-${f.status}`;
        const div = document.createElement('div');
        div.className = `rounded-xl p-4 border ${cls}`;
        div.innerHTML = `
            <div class="flex justify-between items-start mb-2">
                <span class="text-xs text-gray-400 font-medium uppercase tracking-wide">${f.label}</span>
                <span class="text-xs px-2 py-0.5 rounded-full font-bold ${badge}">${f.status.toUpperCase()}</span>
            </div>
            <p class="text-white font-bold text-sm">${f.value}</p>
            <p class="text-gray-400 text-xs mt-1 leading-relaxed">${f.detail}</p>`;
        container.appendChild(div);
    }
}

// ════════════════════════════════════════════════════════════════════════════
//  API polling
// ════════════════════════════════════════════════════════════════════════════
async function fetchSession() {
    try {
        const res  = await fetch(`/api.php?id=${sessionId}`);
        const data = await res.json();
        const badge = document.getElementById('status-badge');

        if (data.error) {
            badge.textContent = 'Error: ' + data.error;
            badge.className   = 'px-3 py-1 rounded-full text-xs font-semibold bg-red-900 text-red-300';
            return;
        }

        badge.textContent = data.status.toUpperCase();
        if (data.status === 'queued' || data.status === 'processing') {
            badge.className = 'px-3 py-1 rounded-full text-xs font-semibold bg-yellow-900 text-yellow-300 animate-pulse';
            setTimeout(fetchSession, 2000);
            return;
        }
        badge.className = data.status === 'done'
            ? 'px-3 py-1 rounded-full text-xs font-semibold bg-green-900 text-green-300'
            : 'px-3 py-1 rounded-full text-xs font-semibold bg-red-900 text-red-300';

        // Load video
        if (data.video_url) {
            const webPath = data.video_url.replace('/var/www/html/', '');
            const src = document.getElementById('video-src');
            if (!src.src || !src.src.includes(webPath)) {
                src.src = webPath;
                video.load();
            }
        }
        if (data.fps) fps = data.fps;

        if (data.track_data) {
            trackData = data.track_data;
            frameMap  = new Map(trackData.frames.map(f => [f.f, f]));

            // Pre-build projection map
            if (trackData.projection) {
                projMap = new Map(trackData.projection.map(p => [p.f, p]));
            }

            updateStats();
            renderAnalysis();
            drawPitchMap();

            // Kick off the draw loop exactly once
            if (!drawLoopStarted) {
                drawLoopStarted = true;
                resizeCanvas();
                requestAnimationFrame(drawFrame);
            }
        }
    } catch (e) {
        console.error('fetchSession error:', e);
    }
}

if (sessionId) fetchSession();
</script>
</body>
</html>
