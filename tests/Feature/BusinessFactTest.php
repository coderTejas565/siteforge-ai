<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessFact;
use App\Models\BusinessSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class BusinessFactTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_fact_can_be_created_against_a_business_and_source(): void
    {
        $business = Business::create([
            'name' => 'Harbor Bistro',
            'city' => 'Boston',
            'slug' => 'harbor-bistro-boston-facts',
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://harborbistro.example.com',
        ]);

        $fact = BusinessFact::create([
            'business_id' => $business->id,
            'source_id' => $source->id,
            'fact_key' => 'phone',
            'value' => '+1-617-555-0142',
            'evidence' => 'Call us at +1-617-555-0142',
            'confidence' => 0.9650,
            'status' => 'confirmed',
        ]);

        $this->assertDatabaseHas('business_facts', [
            'id' => $fact->id,
            'business_id' => $business->id,
            'source_id' => $source->id,
            'fact_key' => 'phone',
            'value' => '+1-617-555-0142',
            'evidence' => 'Call us at +1-617-555-0142',
            'confidence' => '0.9650',
            'status' => 'confirmed',
        ]);
    }

    public function test_business_source_and_fact_relationships_return_the_correct_records(): void
    {
        $business = Business::create([
            'name' => 'Cedar Bakery',
            'city' => 'Austin',
            'slug' => 'cedar-bakery-austin-facts',
        ]);

        $otherBusiness = Business::create([
            'name' => 'Other Bakery',
            'city' => 'Austin',
            'slug' => 'other-bakery-austin-facts',
        ]);

        $websiteSource = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://cedarbakery.example.com',
        ]);

        $pdfSource = $business->sources()->create([
            'type' => 'pdf',
            'file_path' => 'businesses/1/pdfs/menu.pdf',
        ]);

        $otherSource = $otherBusiness->sources()->create([
            'type' => 'website',
            'source_url' => 'https://otherbakery.example.com',
        ]);

        $websiteFact = $business->facts()->create([
            'source_id' => $websiteSource->id,
            'fact_key' => 'hours',
            'value' => '8am - 6pm',
        ]);

        $pdfFact = $business->facts()->create([
            'source_id' => $pdfSource->id,
            'fact_key' => 'address',
            'value' => '100 Congress Ave, Austin, TX',
        ]);

        $otherFact = $otherBusiness->facts()->create([
            'source_id' => $otherSource->id,
            'fact_key' => 'hours',
            'value' => '9am - 5pm',
        ]);

        $this->assertEqualsCanonicalizing(
            [$websiteFact->id, $pdfFact->id],
            $business->facts()->pluck('id')->all()
        );
        $this->assertSame([$websiteFact->id], $websiteSource->facts()->pluck('id')->all());
        $this->assertSame([$pdfFact->id], $pdfSource->facts()->pluck('id')->all());
        $this->assertSame($business->id, $websiteFact->business->id);
        $this->assertSame($websiteSource->id, $websiteFact->source->id);
        $this->assertNotContains($otherFact->id, $business->facts()->pluck('id')->all());
    }

    public function test_multiple_conflicting_facts_with_the_same_fact_key_can_coexist(): void
    {
        $business = Business::create([
            'name' => 'Sunrise Cafe',
            'city' => 'Portland',
            'slug' => 'sunrise-cafe-portland-facts',
        ]);

        $websiteSource = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://sunrisecafe.example.com',
        ]);

        $pdfSource = $business->sources()->create([
            'type' => 'pdf',
            'file_path' => 'businesses/1/pdfs/flyer.pdf',
        ]);

        $factOne = BusinessFact::create([
            'business_id' => $business->id,
            'source_id' => $websiteSource->id,
            'fact_key' => 'opening_hours',
            'value' => 'Mon-Fri 7am-3pm',
            'confidence' => 0.8500,
        ]);

        $factTwo = BusinessFact::create([
            'business_id' => $business->id,
            'source_id' => $pdfSource->id,
            'fact_key' => 'opening_hours',
            'value' => 'Daily 8am-4pm',
            'confidence' => 0.7200,
        ]);

        $this->assertSame(
            [$factOne->id, $factTwo->id],
            $business->facts()->where('fact_key', 'opening_hours')->orderBy('id')->pluck('id')->all()
        );
    }

    public function test_deleting_a_business_cascades_to_its_facts(): void
    {
        $business = Business::create([
            'name' => 'Cascade Bistro',
            'city' => 'Seattle',
            'slug' => 'cascade-bistro-seattle-facts',
        ]);

        $otherBusiness = Business::create([
            'name' => 'Keep Bistro',
            'city' => 'Seattle',
            'slug' => 'keep-bistro-seattle-facts',
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://cascade.example.com',
        ]);

        $otherSource = $otherBusiness->sources()->create([
            'type' => 'website',
            'source_url' => 'https://keep.example.com',
        ]);

        $fact = $business->facts()->create([
            'source_id' => $source->id,
            'fact_key' => 'email',
            'value' => 'hello@cascade.example.com',
        ]);

        $otherFact = $otherBusiness->facts()->create([
            'source_id' => $otherSource->id,
            'fact_key' => 'email',
            'value' => 'hello@keep.example.com',
        ]);

        $business->delete();

        $this->assertDatabaseMissing('business_facts', ['id' => $fact->id]);
        $this->assertDatabaseHas('business_facts', ['id' => $otherFact->id]);
    }

    public function test_deleting_a_source_cascades_to_its_facts(): void
    {
        $business = Business::create([
            'name' => 'Riverstone Studio',
            'city' => 'Denver',
            'slug' => 'riverstone-studio-denver-facts',
        ]);

        $sourceToDelete = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://riverstone.example.com',
        ]);

        $sourceToKeep = $business->sources()->create([
            'type' => 'pdf',
            'file_path' => 'businesses/1/pdfs/brochure.pdf',
        ]);

        $deletedSourceFact = $business->facts()->create([
            'source_id' => $sourceToDelete->id,
            'fact_key' => 'tagline',
            'value' => 'Design that lasts',
        ]);

        $keptSourceFact = $business->facts()->create([
            'source_id' => $sourceToKeep->id,
            'fact_key' => 'city',
            'value' => 'Denver',
        ]);

        BusinessSource::whereKey($sourceToDelete->id)->firstOrFail()->delete();

        $this->assertDatabaseMissing('business_facts', ['id' => $deletedSourceFact->id]);
        $this->assertDatabaseHas('business_facts', ['id' => $keptSourceFact->id]);
    }

    public function test_default_status_is_pending(): void
    {
        $business = Business::create([
            'name' => 'Default Status Co',
            'city' => 'Miami',
            'slug' => 'default-status-co-miami-facts',
        ]);

        $source = $business->sources()->create([
            'type' => 'website',
            'source_url' => 'https://defaultstatus.example.com',
        ]);

        $fact = BusinessFact::create([
            'business_id' => $business->id,
            'source_id' => $source->id,
            'fact_key' => 'services',
            'value' => 'Consulting',
        ]);

        $this->assertSame('pending', $fact->status);
        $this->assertSame('pending', $fact->fresh()->status);
        $this->assertDatabaseHas('business_facts', [
            'id' => $fact->id,
            'status' => 'pending',
        ]);
    }
}
