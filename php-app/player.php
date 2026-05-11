<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HawkVision Player</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 text-white min-h-screen p-8">

    <div class="max-w-6xl mx-auto">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-3xl font-bold text-transparent bg-clip-text bg-gradient-to-r from-green-400 to-blue-500">HawkVision Analysis</h1>
            <a href="/" class="px-4 py-1 rounded-full text-sm font-semibold bg-green-800 text-green-200 hover:bg-green-700 transition">New Upload</a>
        </div>

        <!-- Status bar -->
        <div id="status-bar" class="mb-4 text-center hidden">
            <span id="status-badge" class="px-4 py-1 rounded-full text-sm font-semibold bg-gray-700 text-gray-300">Loading...</span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Video + stats column -->
            <div class="col-span-2 space-y-4">
                <div id="video-wrap" class="relative bg-black rounded-xl overflow-hidden shadow-2xl border border-gray-700" style="aspect-ratio: 16/9;">
                    <video id="player" class="absolute top-0 left-0 w-full h-full object-contain" controls>
                        <source id="video-src" src="" type="video/mp4">
                    </video>
                    <canvas id="overlay" class="absolute top-0 left-0 w-full h-full pointer-events-none"></canvas>
                </div>

                <div class="bg-gray-800 rounded-xl p-6 border border-gray-700 flex justify-between items-center">
                    <div>
                        <p class="text-gray-400 text-sm">Estimated Speed</p>
                        <p id="speed-display" class="text-4xl font-black text-white">-- <span class="text-xl text-gray-500">km/h</span></p>
                    </div>
                    <div class="text-right">
                        <p class="text-gray-400 text-sm">Trajectory Confidence</p>
                        <p id="confidence-display" class="text-2xl font-bold text-gray-400">--</p>
                    </div>
                    <div class="text-right">
                        <p class="text-gray-400 text-sm">Bounces Detected</p>
                        <p id="bounces-display" class="text-2xl font-bold text-blue-400">--</p>
                    </div>
                </div>
            </div>

            <!-- Pitch Map column -->
            <div class="bg-gray-800 rounded-xl p-6 border border-gray-700 flex flex-col items-center">
                <h3 class="text-xl font-bold mb-4">Pitch Map</h3>
                <div id="pitch-wrap" class="relative w-full max-w-[200px] aspect-[1/2] bg-[#a8cc8b] rounded border-4 border-[#e2e8f0] overflow-hidden shadow-inner">
                    <!-- Pitch crease lines -->
                    <div class="absolute top-[10%] left-[20%] right-[20%] h-[2px] bg-white opacity-50"></div>
                    <div class="absolute bottom-[10%] left-[20%] right-[20%] h-[2px] bg-white opacity-50"></div>
                    <div class="absolute top-[10%] bottom-[10%] left-[20%] w-[2px] bg-white opacity-50"></div>
                    <div class="absolute top-[10%] bottom-[10%] right-[20%] w-[2px] bg-white opacity-50"></div>
                    <canvas id="pitch-map" class="absolute top-0 left-0 w-full h-full pointer-events-none"></canvas>
                </div>
                <p id="pitch-label" class="text-xs text-gray-400 mt-4 text-center">Awaiting analysis data...</p>
            </div>
        </div>
    </div>

    <script>
        const sessionId = new URLSearchParams(window.location.search).get('id');
        const video     = document.getElementById('player');
        const canvas    = document.getElementById('overlay');
        const ctx       = canvas.getContext('2d');
        const pitchCanvas = document.getElementById('pitch-map');
        const pitchCtx  = pitchCanvas.getContext('2d');

        let trackData    = null;
        let frameMap     = new Map();
        let fps          = 30;
        let drawLoopRunning = false;

        // ─── Coordinate helpers ─────────────────────────────────────────────────

        // Returns the actual rectangle the video image occupies inside the canvas,
        // accounting for object-contain letterboxing / pillarboxing.
        function getVideoRect() {
            const cw = canvas.width;
            const ch = canvas.height;
            const vw = video.videoWidth  || (trackData && trackData.video_width)  || cw;
            const vh = video.videoHeight || (trackData && trackData.video_height) || ch;

            const canvasAspect = cw / ch;
            const videoAspect  = vw / vh;

            let drawW, drawH, drawX, drawY;
            if (videoAspect > canvasAspect) {
                // Letterboxed top/bottom
                drawW = cw;
                drawH = cw / videoAspect;
                drawX = 0;
                drawY = (ch - drawH) / 2;
            } else {
                // Pillarboxed left/right
                drawH = ch;
                drawW = ch * videoAspect;
                drawX = (cw - drawW) / 2;
                drawY = 0;
            }

            return { x: drawX, y: drawY, w: drawW, h: drawH,
                     scaleX: drawW / vw, scaleY: drawH / vh };
        }

        // Map raw video pixel (x, y) → canvas pixel
        function toCanvas(px, py, rect) {
            return { x: rect.x + px * rect.scaleX, y: rect.y + py * rect.scaleY };
        }

        // ─── Canvas sizing ───────────────────────────────────────────────────────

        function resizeCanvas() {
            canvas.width  = video.clientWidth;
            canvas.height = video.clientHeight;
        }

        window.addEventListener('resize', () => { resizeCanvas(); drawPitchMap(); });
        video.addEventListener('loadedmetadata', () => { resizeCanvas(); drawPitchMap(); });

        // ─── Draw loop (always running once data is ready) ───────────────────────

        function drawFrame() {
            requestAnimationFrame(drawFrame);

            if (!trackData) return;

            const frameIndex = Math.floor(video.currentTime * fps);
            const rect = getVideoRect();

            ctx.clearRect(0, 0, canvas.width, canvas.height);

            // Trail: last 15 detected frames
            const trail = [];
            for (let i = Math.max(0, frameIndex - 15); i <= frameIndex; i++) {
                const pt = frameMap.get(i);
                if (pt && pt.x !== null) trail.push(pt);
            }

            if (trail.length > 1) {
                ctx.beginPath();
                ctx.strokeStyle = 'rgba(255, 200, 0, 0.85)';
                ctx.lineWidth = 3;
                ctx.lineJoin = 'round';
                ctx.lineCap  = 'round';
                trail.forEach((pt, i) => {
                    const { x, y } = toCanvas(pt.x, pt.y, rect);
                    if (i === 0) ctx.moveTo(x, y);
                    else         ctx.lineTo(x, y);
                });
                ctx.stroke();
            }

            // Current ball marker
            const current = frameMap.get(frameIndex);
            if (current && current.x !== null) {
                const { x, y } = toCanvas(current.x, current.y, rect);
                ctx.strokeStyle = '#00FF88';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.arc(x, y, 10, 0, 2 * Math.PI);
                ctx.stroke();

                ctx.strokeStyle = 'rgba(0, 255, 136, 0.35)';
                ctx.beginPath();
                ctx.arc(x, y, 18, 0, 2 * Math.PI);
                ctx.stroke();
            }
        }

        // ─── Pitch map ───────────────────────────────────────────────────────────

        function drawPitchMap() {
            if (!trackData) return;

            const wrap = document.getElementById('pitch-wrap');
            pitchCanvas.width  = wrap.clientWidth;
            pitchCanvas.height = wrap.clientHeight;
            pitchCtx.clearRect(0, 0, pitchCanvas.width, pitchCanvas.height);

            const srcW = trackData.video_width  || video.videoWidth  || 1;
            const srcH = trackData.video_height || video.videoHeight || 1;

            const bounces = trackData.bounces || [];
            bounces.forEach(b => {
                const px = (b.x / srcW) * pitchCanvas.width;
                const py = (b.y / srcH) * pitchCanvas.height;

                pitchCtx.beginPath();
                pitchCtx.arc(px, py, 7, 0, 2 * Math.PI);
                pitchCtx.fillStyle = '#ff3366';
                pitchCtx.fill();
                pitchCtx.strokeStyle = 'white';
                pitchCtx.lineWidth = 2;
                pitchCtx.stroke();
            });

            const label = document.getElementById('pitch-label');
            if (bounces.length === 0) {
                label.textContent = 'No bounce detected in this delivery.';
            } else {
                label.textContent = `${bounces.length} bounce${bounces.length > 1 ? 's' : ''} mapped from tracked coordinates.`;
            }
        }

        // ─── Stats display ───────────────────────────────────────────────────────

        function updateStats() {
            if (!trackData) return;

            // Speed
            const speed = trackData.speed_kmh || 0;
            document.getElementById('speed-display').innerHTML =
                `${speed.toFixed(1)} <span class="text-xl text-gray-500">km/h</span>`;

            // Bounces count
            document.getElementById('bounces-display').textContent =
                (trackData.bounces || []).length;

            // Confidence: average over detected frames
            const detected = (trackData.frames || []).filter(f => f.x !== null);
            let confLabel = 'N/A', confClass = 'text-gray-400';
            if (detected.length > 0) {
                const avg = detected.reduce((s, f) => s + f.conf, 0) / detected.length;
                if (avg >= 0.65)      { confLabel = 'High';   confClass = 'text-green-400'; }
                else if (avg >= 0.40) { confLabel = 'Medium'; confClass = 'text-yellow-400'; }
                else                  { confLabel = 'Low';    confClass = 'text-red-400'; }
            }
            const confEl = document.getElementById('confidence-display');
            confEl.textContent  = confLabel;
            confEl.className    = `text-2xl font-bold ${confClass}`;
        }

        // ─── API polling ─────────────────────────────────────────────────────────

        async function fetchSession() {
            try {
                const res  = await fetch(`/api.php?id=${sessionId}`);
                const data = await res.json();

                const badge     = document.getElementById('status-badge');
                const statusBar = document.getElementById('status-bar');
                statusBar.classList.remove('hidden');

                if (data.error) {
                    badge.textContent = 'Error: ' + data.error;
                    badge.className   = 'px-4 py-1 rounded-full text-sm font-semibold bg-red-900 text-red-300';
                    return;
                }

                badge.textContent = data.status.toUpperCase();

                if (data.status === 'queued' || data.status === 'processing') {
                    badge.className = 'px-4 py-1 rounded-full text-sm font-semibold bg-yellow-900 text-yellow-300 animate-pulse';
                    setTimeout(fetchSession, 2000);
                    return;
                }

                if (data.status === 'done') {
                    badge.className = 'px-4 py-1 rounded-full text-sm font-semibold bg-green-900 text-green-300';
                } else if (data.status === 'failed') {
                    badge.className = 'px-4 py-1 rounded-full text-sm font-semibold bg-red-900 text-red-300';
                }

                // Load video
                if (data.video_url) {
                    const webPath = data.video_url.replace('/var/www/html/', '');
                    if (!video.currentSrc || !video.currentSrc.includes(webPath)) {
                        document.getElementById('video-src').src = webPath;
                        video.load();
                    }
                }

                if (data.fps) fps = data.fps;

                if (data.track_data) {
                    trackData = data.track_data;
                    frameMap  = new Map(trackData.frames.map(f => [f.f, f]));
                    updateStats();
                    drawPitchMap();

                    // Kick off the draw loop exactly once
                    if (!drawLoopRunning) {
                        drawLoopRunning = true;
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
