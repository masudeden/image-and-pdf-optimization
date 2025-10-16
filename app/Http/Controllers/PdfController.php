<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Intervention\Image\Laravel\Facades\Image;
use Symfony\Component\Process\Process;
use Illuminate\Support\Str;

class PdfController extends Controller
{
    // ---- Tuning knobs ----
    // Image
    private const IMAGE_QUALITY    = 60;
    private const IMAGE_MAX_WIDTH  = 1200;
    private const IMAGE_MAX_HEIGHT = 1200;
    private const CONVERT_TO_WEBP  = true;

    // PDF (Ghostscript)
    private const PDF_DPI    = 144;       // 72, 100, 144, 150, 200...
    private const PDF_PRESET = '/ebook';  // /screen (smallest), /ebook (balanced), /printer (better quality)

    public function create()
    {
        return view('pdf.upload');
    }

    public function store(Request $request)
    {
        // 1) Validate user-provided metadata (size + allowed extensions)
        $validator = Validator::make($request->all(), [
            'file' => ['required','file','max:102400','mimes:jpg,jpeg,png,webp,pdf'], // up to 100 MB
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $uploaded = $request->file('file');

        // 2) Strong server-side MIME check (not client-provided)
        $realMime = mime_content_type($uploaded->getPathname());
        $allowed  = ['image/jpeg','image/png','image/webp','application/pdf'];
        if (!in_array($realMime, $allowed, true)) {
            return back()->withErrors(['file' => "Unsupported or suspicious file type: $realMime"]);
        }

        // Prepare a temp base path (no extension)
        $tmpBase = tempnam(sys_get_temp_dir(), 'opt_');
        if ($tmpBase === false) {
            return back()->withErrors(['file' => 'Cannot create temporary file.']);
        }

        $optimizedPath = null;

        try {
            // 3) Branch by type and optimize
            if (str_starts_with($realMime, 'image/')) {
                $optimizedPath = $this->optimizeImage($uploaded->getPathname(), $tmpBase);
                $finalExt = self::CONVERT_TO_WEBP ? 'webp' : pathinfo($uploaded->getClientOriginalName(), PATHINFO_EXTENSION);
            } else { // application/pdf
                $optimizedPath = $this->optimizePdf($uploaded->getPathname(), $tmpBase . '.pdf');
                $finalExt = 'pdf';
            }

            // 4) Save to your "pdfs" disk (public)
            $disk = Storage::disk('pdfs');
            $finalName = time().'_'.Str::uuid().'.'.$finalExt;

            // stream-safe write
            $disk->put($finalName, file_get_contents($optimizedPath));

            // Stats for UI
            $originalSize  = filesize($uploaded->getPathname()) ?: 0;
            $optimizedSize = $disk->size($finalName) ?: 0;
            $reduction     = $originalSize > 0 ? round(100 - ($optimizedSize / $originalSize * 100), 2) : 0;

            // 5) Cleanup temp files
            @unlink($tmpBase);
            if ($optimizedPath && is_file($optimizedPath)) {
                @unlink($optimizedPath);
            }

            return back()->with('success', [
                'filename'       => $finalName,
                'original_size'  => number_format($originalSize / 1024 / 1024, 2).' MB',
                'optimized_size' => number_format($optimizedSize / 1024 / 1024, 2).' MB',
                'reduction'      => $reduction.'%',
                'url'            => $disk->url($finalName),
            ]);
        } catch (\Throwable $e) {
            // Cleanup on failure
            @unlink($tmpBase);
            if ($optimizedPath && is_file($optimizedPath)) {
                @unlink($optimizedPath);
            }
            return back()->withErrors(['error' => 'File processing failed: '.$e->getMessage()]);
        }
    }

    // ---------- Helpers ----------

    /**
     * Optimize an image (resize, orient, encode).
     * @param string $inputPath
     * @param string $tmpBasePath (without extension)
     * @return string output file path
     */
    private function optimizeImage(string $inputPath, string $tmpBasePath): string
    {
        $img = Image::read($inputPath);
        $img->orient();

        $img->resize(self::IMAGE_MAX_WIDTH, self::IMAGE_MAX_HEIGHT, function ($c) {
            $c->aspectRatio();
            $c->upsize();
        });

        if (self::CONVERT_TO_WEBP) {
            $out = $tmpBasePath.'.webp';
            $img->toWebp(self::IMAGE_QUALITY)->save($out);
        } else {
            // keep original format; quality applies where supported
            $out = $tmpBasePath.'.'.(pathinfo($inputPath, PATHINFO_EXTENSION) ?: 'jpg');
            $img->save($out, self::IMAGE_QUALITY);
        }

        if (!is_file($out) || filesize($out) === 0) {
            throw new \RuntimeException('Image optimization failed: no output.');
        }

        return $out;
    }

    /**
     * Optimize a PDF with Ghostscript (vector-preserving).
     * @param string $inputPath
     * @param string $outputPath (final .pdf path)
     * @return string output file path
     */
    private function optimizePdf(string $inputPath, string $outputPath): string
    {
        $cmd = sprintf(
            // device + preset + downsampling
            'gs -sDEVICE=pdfwrite -dCompatibilityLevel=1.6 -dPDFSETTINGS=%s '.
            '-dDetectDuplicateImages=true -dCompressFonts=true '.
            '-dDownsampleColorImages=true -dColorImageDownsampleType=/Bicubic -dColorImageResolution=%d '.
            '-dDownsampleGrayImages=true  -dGrayImageDownsampleType=/Bicubic  -dGrayImageResolution=%d '.
            '-dDownsampleMonoImages=true  -dMonoImageDownsampleType=/Subsample -dMonoImageResolution=%d '.
            '-dNOPAUSE -dQUIET -dBATCH -sOutputFile=%s %s',
            escapeshellarg(self::PDF_PRESET),
            self::PDF_DPI,
            self::PDF_DPI,
            max(300, self::PDF_DPI), // keep mono text fairly sharp
            escapeshellarg($outputPath),
            escapeshellarg($inputPath)
        );

        $p = Process::fromShellCommandline($cmd);
        $p->setTimeout(300);
        $p->mustRun(); // throws if non-zero

        if (!is_file($outputPath) || filesize($outputPath) === 0) {
            throw new \RuntimeException('Ghostscript produced no output.');
        }

        return $outputPath;
    }
}
