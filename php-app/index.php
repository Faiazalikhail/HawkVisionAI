<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HawkVision - Cricket Tracking</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 text-white font-sans min-h-screen flex flex-col items-center justify-center">

    <div class="text-center mb-10">
        <h1 class="text-5xl font-extrabold text-transparent bg-clip-text bg-gradient-to-r from-green-400 to-blue-500 mb-4">
            HawkVision
        </h1>
        <p class="text-gray-400 text-lg">Next-Gen Cricket Ball Tracking & Pitch Analysis</p>
    </div>

    <div class="bg-gray-800 p-8 rounded-2xl shadow-2xl max-w-md w-full border border-gray-700">
        <form action="upload.php" method="POST" enctype="multipart/form-data" class="space-y-6">
            <div class="border-2 border-dashed border-gray-600 rounded-xl p-10 text-center hover:border-green-400 transition cursor-pointer" onclick="document.getElementById('video').click()">
                <svg class="mx-auto h-12 w-12 text-gray-400 mb-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                </svg>
                <p class="text-sm text-gray-400">Click to select video (MP4)</p>
                <input type="file" name="video" id="video" accept="video/mp4" class="hidden" required onchange="document.getElementById('filename').textContent = this.files[0].name">
            </div>
            <p id="filename" class="text-green-400 text-center font-medium text-sm"></p>
            <button type="submit" class="w-full bg-gradient-to-r from-green-500 to-blue-600 text-white font-bold py-3 px-4 rounded-xl hover:opacity-90 transition transform hover:-translate-y-0.5 shadow-lg">
                Analyze Delivery
            </button>
        </form>
    </div>

</body>
</html>
