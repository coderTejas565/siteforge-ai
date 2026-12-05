<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBusinessRequest;
use App\Models\Business;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BusinessController extends Controller
{
    /**
     * Show the form for creating a new business.
     */
    public function create(): View
    {
        return view('businesses.create');
    }

    /**
     * Store a newly created business and its sources.
     */
    public function store(StoreBusinessRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $business = DB::transaction(function () use ($validated): Business {
            $business = Business::create([
                'name' => $validated['name'],
                'city' => $validated['city'],
                'description' => $validated['description'] ?? null,
                'slug' => $this->generateUniqueSlug($validated['name'], $validated['city']),
            ]);

            foreach ($validated['sources'] ?? [] as $source) {
                $business->sources()->create([
                    'type' => $source['type'],
                    'source_url' => $source['url'],
                ]);
            }

            return $business;
        });

        return redirect()
            ->route('businesses.show', $business)
            ->with('status', 'Business created successfully.');
    }

    /**
     * Display the created business for review.
     */
    public function show(Business $business): View
    {
        $business->load(['sources', 'facts.source']);

        return view('businesses.show', [
            'business' => $business,
        ]);
    }

    /**
     * Generate a unique URL-friendly slug from the business name and city.
     */
    private function generateUniqueSlug(string $name, string $city): string
    {
        $baseSlug = Str::slug("{$name} {$city}") ?: 'business';
        $slug = $baseSlug;
        $suffix = 2;

        while (Business::where('slug', $slug)->exists()) {
            $slug = "{$baseSlug}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }
}
