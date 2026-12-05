<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\BusinessFact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class BusinessFactController extends Controller
{
    /**
     * Confirm a pending business fact.
     */
    public function confirm(Business $business, BusinessFact $fact): RedirectResponse
    {
        return $this->updateStatus($business, $fact, 'confirmed');
    }

    /**
     * Reject a pending business fact.
     */
    public function reject(Business $business, BusinessFact $fact): RedirectResponse
    {
        return $this->updateStatus($business, $fact, 'rejected');
    }

    /**
     * Transition a pending fact to its final review status.
     */
    private function updateStatus(
        Business $business,
        BusinessFact $fact,
        string $status
    ): RedirectResponse {
        $updated = DB::transaction(function () use ($business, $fact, $status): bool {
            $pendingFact = $business->facts()
                ->whereKey($fact->getKey())
                ->where('status', 'pending')
                ->lockForUpdate()
                ->first();

            if (! $pendingFact) {
                return false;
            }

            $pendingFact->update(['status' => $status]);

            return true;
        });

        if (! $updated) {
            return back()->withErrors([
                'fact_review' => 'This fact has already been reviewed or is unavailable.',
            ]);
        }

        return back()->with(
            'status',
            $status === 'confirmed'
                ? 'Fact confirmed successfully.'
                : 'Fact rejected successfully.'
        );
    }
}
