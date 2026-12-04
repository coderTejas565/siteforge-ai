<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Services\Extraction\UrlExtractionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class BusinessUrlSourceController extends Controller
{
    /**
     * Fetch and extract readable text for an existing website business source.
     */
    public function store(
        Business $business,
        BusinessSource $source,
        UrlExtractionService $urlExtractionService,
    ): RedirectResponse {
        if ($source->business_id !== $business->id) {
            abort(404);
        }

        if ($source->type !== 'website') {
            return redirect()
                ->route('businesses.show', $business)
                ->withErrors(['url_extraction' => 'Only website URLs can be extracted.']);
        }

        try {
            $extractedText = $urlExtractionService->extract((string) $source->source_url);
        } catch (RuntimeException $e) {
            return redirect()
                ->route('businesses.show', $business)
                ->withErrors(['url_extraction' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('businesses.show', $business)
                ->withErrors(['url_extraction' => 'Unable to extract text from this website right now.']);
        }

        try {
            DB::transaction(function () use ($source, $extractedText): void {
                $source->update([
                    'extracted_text' => $extractedText,
                ]);
            });
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('businesses.show', $business)
                ->withErrors(['url_extraction' => 'Failed to save the extracted website text. Please try again.']);
        }

        return redirect()
            ->route('businesses.show', $business)
            ->with('status', 'Website text extracted successfully.');
    }
}
