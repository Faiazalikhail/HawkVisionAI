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
            <span id="status-badge" class="px-4 py-1 rounded-full text-sm font-semibold bg-gray-700 text-gray-300">Loading...</span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Video Column -->
            <div class="col-span-2 space-y-4">
                <div class="relative bg-black rounded-xl overflow-hidden shadow-2xl border border-gray-700" style="aspect-ratio: 16/9;">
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
                    <div>
                        <p class="text-gray-400 text-sm">Trajectory Confidence</p>
                        <p class="text-2xl font-bold text-green-400">High</p>
                    </div>
                </div>
            </div>

            <!-- Pitch Map Column -->
            <div class="bg-gray-800 rounded-xl p-6 border border-gray-700 flex flex-col items-center">
                <h3 class="text-xl font-bold mb-4">Pitch Map</h3>
                <div class="relative w-full max-w-[200px] aspect-[1/2] bg-[#a8cc8b] rounded border-4 border-[#e2e8f0] overflow-hidden shadow-inner">
                    <!-- Basic pitch markings -->
                    <div class="absolute top-[10%] left-[20%] right-[20%] h-[2px] bg-white opacity-50"></div>
                    <div class="absolute bottom-[10%] left-[20%] right-[20%] h-[2px] bg-white opacity-50"></div>
                    <div class="absolute top-[10%] bottom-[10%] left-[20%] w-[2px] bg-white opacity-50"></div>
                    <div class="absolute top-[10%] bottom-[10%] right-[20%] w-[2px] bg-white opacity-50"></div>

                    <canvas id="pitch-map" class="absolute top-0 left-0 w-full h-full pointer-events-none"></canvas>
                </div>
                <p class="text-xs text-gray-400 mt-4 text-center">Bounces mapped proportionally to tracked bounding boxes.</p>
            </div>
        </div>
    </div>

    <script>
        const sessionId = new URLSearchParams(window.location.search).get('id');
        const video = document.getElementById('player');
        const canvas = document.getElementById('overlay');
        const ctx = canvas.getContext('2d');
        const pitchCanvas = document.getElementById('pitch-map');
        const pitchCtx = pitchCanvas.getContext('2d');

        let trackData = null;
        let frameMap = new Map();
        let fps = 30; // default, will update from db

        async function fetchSession() {
            try {
                const res = await fetch(`/api.php?id=${sessionId}`);
                const data = await res.json();

                if (data.error) {
                    document.getElementById('status-badge').textContent = 'Error: ' + data.error;
                    document.getElementById('status-badge').className = 'px-4 py-1 rounded-full text-sm font-semibold bg-red-900 text-red-300';
                    return;
                }

                // Update UI based on status
                const badge = document.getElementById('status-badge');
                badge.textContent = data.status.toUpperCase();

                if (data.status === 'processing' || data.status === 'queued') {
                    badge.className = 'px-4 py-1 rounded-full text-sm font-semibold bg-yellow-900 text-yellow-300 animate-pulse';
                    setTimeout(fetchSession, 2000); // Poll every 2s
                    return;
                } else if (data.status === 'done') {
                    badge.className = 'px-4 py-1 rounded-full text-sm font-semibold bg-green-900 text-green-300';
                }

                // Setup video
                if (!video.src.includes(data.video_url)) {
                    // Need to remove /var/www/html from path for web access
                    const webPath = data.video_url.replace('/var/www/html/', '');
                    video.src = webPath;
                }

                if (data.fps) fps = data.fps;

                if (data.track_data) {
                    trackData = data.track_data;
                    document.getElementById('speed-display').innerHTML = `${trackData.speed_kmh.toFixed(1)} <span class="text-xl text-gray-500">km/h</span>`;

                    frameMap = new Map(trackData.frames.map(f => [f.f, f]));
                    drawPitchMap();
                }
            } catch (e) {
                console.error(e);
            }
        }

        function resizeCanvas() {
            canvas.width = video.clientWidth;
            canvas.height = video.clientHeight;
        }

        window.addEventListener('resize', resizeCanvas);
        video.addEventListener('loadedmetadata', resizeCanvas);

        function drawFrame() {
            if (!trackData) {
                requestAnimationFrame(drawFrame);
                return;
            }

            // Estimate current frame
            const frameIndex = Math.floor(video.currentTime * fps);

            ctx.clearRect(0, 0, canvas.width, canvas.height);

            // We need to scale the drawing coordinates from raw video size to current video display size
            const scaleX = canvas.width / video.videoWidth;
            const scaleY = canvas.height / video.videoHeight;

            // Draw trailing trajectory (last 15 frames)
            const trail = [];
            for (let i = Math.max(0, frameIndex - 15); i <= frameIndex; i++) {
                if (frameMap.has(i) && frameMap.get(i).x !== null) {
                    trail.push(frameMap.get(i));
                }
            }

            if (trail.length > 1) {
                ctx.beginPath();
                ctx.strokeStyle = 'rgba(255, 200, 0, 0.8)';
                ctx.lineWidth = 3;
                trail.forEach((pt, i) => {
                    const sx = pt.x * scaleX;
                    const sy = pt.y * scaleY;
                    if (i === 0) ctx.moveTo(sx, sy);
                    else ctx.lineTo(sx, sy);
                });
                ctx.stroke();
            }

            // Draw bounding box at current frame
            const current = frameMap.get(frameIndex);
            if (current && current.x !== null) {
                const sx = current.x * scaleX;
                const sy = current.y * scaleY;
                ctx.strokeStyle = '#00FF88';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.arc(sx, sy, 10, 0, 2 * Math.PI);
                ctx.stroke();

                // Outer ring pulse effect
                ctx.strokeStyle = 'rgba(0, 255, 136, 0.4)';
                ctx.beginPath();
                ctx.arc(sx, sy, 18, 0, 2 * Math.PI);
                ctx.stroke();
            }

            requestAnimationFrame(drawFrame);
        }

        function drawPitchMap() {
            if (!trackData || !trackData.bounces) return;

            pitchCanvas.width = pitchCanvas.parentElement.clientWidth;
            pitchCanvas.height = pitchCanvas.parentElement.clientHeight;

            pitchCtx.clearRect(0, 0, pitchCanvas.width, pitchCanvas.height);

            // Map bounces to pitch visually based on x and y coordinates
            trackData.bounces.forEach(b => {
                // Remove Math.random(). Map actual X from video to pitch width proportionally
                const px = (b.x / video.videoWidth) * pitchCanvas.width;
                const py = (b.y / video.videoHeight) * pitchCanvas.height;

                pitchCtx.beginPath();
                pitchCtx.arc(px, py, 6, 0, 2 * Math.PI);
                pitchCtx.fillStyle = '#ff3366';
                pitchCtx.fill();
                pitchCtx.strokeStyle = 'white';
                pitchCtx.lineWidth = 2;
                pitchCtx.stroke();
            });
        }

        video.addEventListener('play', () => {
            requestAnimationFrame(drawFrame);
        });

        // Init
        if (sessionId) fetchSession();

    </script>
</body>
</html>
