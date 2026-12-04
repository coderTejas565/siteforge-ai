<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBusinessPdfRequest;
use App\Models\Business;
use App\Services\Extraction\PdfExtractionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class BusinessPdfSourceController extends Controller
{
    /**
     * Store a PDF source for an existing business and extract its text.
     */
    public function store(
        StoreBusinessPdfRequest $request,
        Business $business,
        PdfExtractionService $pdfExtractionService,
    ): RedirectResponse {
        /** @var UploadedFile $file */
        $file = $request->file('pdf');
        $disk = 'local';
        $filename = $this->buildPrivateFilename($file);

        $storedPath = $file->storeAs("businesses/{$business->id}/pdfs", $filename, $disk);

        if ($storedPath === false) {
            return redirect()
                ->route('businesses.show', $business)
                ->withErrors(['pdf' => 'Unable to store the uploaded PDF file.']);
        }

        try {
            $extractedText = $pdfExtractionService->extractFromDisk($disk, $storedPath);
        } catch (RuntimeException $e) {
            Storage::disk($disk)->delete($storedPath);

            return redirect()
                ->route('businesses.show', $business)
                ->withErrors(['pdf' => $e->getMessage()]);
        }

        try {
            DB::transaction(function () use ($business, $storedPath, $extractedText): void {
                $business->sources()->create([
                    'type' => 'pdf',
                    'source_url' => null,
                    'file_path' => $storedPath,
                    'extracted_text' => $extractedText,
                ]);
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($storedPath);
            report($e);

            return redirect()
                ->route('businesses.show', $business)
                ->withErrors(['pdf' => 'Failed to save the uploaded PDF. Please try again.']);
        }

        return redirect()
            ->route('businesses.show', $business)
            ->with('status', 'PDF uploaded and text extracted successfully.');
    }

    /**
     * Build a collision-free, sanitized filename for private storage.
     */
    private function buildPrivateFilename(UploadedFile $file): string
    {
        $baseName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeBase = Str::limit(Str::slug($baseName) ?: 'document', 80, '');

        return sprintf('%s-%s.pdf', Str::random(12), $safeBase);
    }
}
