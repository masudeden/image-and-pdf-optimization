<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>File Upload & Optimize</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-100 min-h-screen flex items-center justify-center">

    <div class="w-full max-w-lg p-8 bg-white rounded-lg shadow-xl">
        <h2 class="text-2xl font-bold mb-6 text-gray-800">Single File Upload (Optimized)</h2>

        @if ($errors->any())
            <div class="mb-4 p-4 text-sm text-red-700 bg-red-100 rounded-lg" role="alert">
                <ul class="list-disc ml-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (session('success'))
            <div class="mb-6 p-5 text-sm text-green-700 bg-green-100 rounded-lg border-l-4 border-green-500" role="alert">
                <h3 class="font-bold text-lg mb-2">✅ Upload Successful & Optimized!</h3>
                @php $data = session('success'); @endphp
                <p><strong>Filename:</strong> {{ $data['filename'] }}</p>
                <p><strong>Original Size:</strong> {{ $data['original_size'] }}</p>
                <p><strong>Optimized Size:</strong> {{ $data['optimized_size'] }}</p>
                <p class="text-green-600 font-semibold"><strong>Reduction:</strong> {{ $data['reduction'] }}</p>
                <p class="mt-2 text-xs">Public URL: <a href="{{ $data['url'] }}" target="_blank" class="text-blue-500 hover:text-blue-700 break-all">{{ $data['url'] }}</a></p>
            </div>
        @endif

        <form action="{{ route('pdf.store') }}" method="POST" enctype="multipart/form-data" id="uploadForm">
            @csrf

            <div class="mb-4">
                <label for="file" class="block text-gray-700 text-sm font-bold mb-2">Select File (JPG, PNG, WebP, PDF):</label>
                <input type="file" name="file" id="file" required
                       class="w-full px-3 py-2 border rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 @error('file') border-red-500 @enderror">
            </div>

            <div id="progressContainer" class="hidden mb-4">
                <p class="text-sm text-gray-600 mb-1">Uploading...</p>
                <div class="w-full bg-gray-200 rounded-full h-2.5">
                    <div id="progressBar" class="bg-blue-600 h-2.5 rounded-full" style="width: 0%"></div>
                </div>
                <p id="progressText" class="text-xs mt-1 text-gray-500">0% Complete</p>
            </div>

            <button type="submit" id="submitBtn"
                    class="w-full bg-blue-500 text-white font-bold py-2 px-4 rounded-lg hover:bg-blue-700 focus:outline-none focus:ring-4 focus:ring-blue-300 transition duration-200">
                Upload & Optimize
            </button>
        </form>
    </div>

    <script>
        document.getElementById('uploadForm').addEventListener('submit', function() {
            const submitBtn = document.getElementById('submitBtn');
            const progressContainer = document.getElementById('progressContainer');
            const progressBar = document.getElementById('progressBar');
            const progressText = document.getElementById('progressText');

            submitBtn.disabled = true;
            submitBtn.innerHTML = 'Processing...';
            progressContainer.classList.remove('hidden');

            // Client-side progress simulation (Laravel's file upload is synchronous by default)
            // Real progress requires AJAX/Livewire/Inertia. This is a basic visual cue.
            let progress = 0;
            const interval = setInterval(() => {
                progress += 10;
                if (progress <= 90) { // Stop at 90% until server responds
                    progressBar.style.width = progress + '%';
                    progressText.innerText = progress + '% Complete (Waiting for Server Optimization...)';
                } else {
                    clearInterval(interval);
                }
            }, 500);
        });
    </script>

</body>
</html>