<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Services\AI\BusinessFactExtractionService;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

class BusinessFactExtractionController extends Controller
{
    public function store(
        Business $business,
        BusinessSource $source,
        BusinessFactExtractionService $factExtractionService
    ): RedirectResponse {
        try {
            $count = $factExtractionService->extractAndStore(
                $business,
                $source
            );
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withErrors([
                'fact_extraction' => 'Could not extract facts from this source. Please check the extracted text and try again.',
            ]);
        }

        return back()->with(
            'status',
            $count > 0
                ? "{$count} business facts extracted successfully. Review them below."
                : 'No new facts were found in this source.'
        );
    }
}
