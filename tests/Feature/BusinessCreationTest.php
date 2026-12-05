<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\TestCase;

class BusinessCreationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_create_page_displays_business_creation_form(): void
    {
        $response = $this->get(route('businesses.create'));

        $response->assertOk();
        $response->assertSee('Create Business');
        $response->assertSee('name="name"', false);
        $response->assertSee('name="city"', false);
        $response->assertSee('name="description"', false);
    }

    public function test_it_creates_a_business_without_sources_and_redirects_to_review_page(): void
    {
        $initialSourceCount = BusinessSource::count();

        $response = $this->post(route('businesses.store'), [
            'name' => 'Acme Coffee Roasters',
            'city' => 'Austin',
            'description' => 'Specialty neighborhood coffee bar.',
            'sources' => [
                ['type' => 'website', 'url' => ''],
            ],
        ]);

        $business = Business::latest('id')->firstOrFail();

        $response->assertRedirect(route('businesses.show', $business));
        $this->assertSame('acme-coffee-roasters-austin', $business->slug);
        $this->assertDatabaseHas('businesses', [
            'id' => $business->id,
            'name' => 'Acme Coffee Roasters',
            'city' => 'Austin',
            'description' => 'Specialty neighborhood coffee bar.',
            'slug' => 'acme-coffee-roasters-austin',
        ]);
        $this->assertSame($initialSourceCount, BusinessSource::count());

        $this->get(route('businesses.show', $business))
            ->assertOk()
            ->assertSee('Acme Coffee Roasters')
            ->assertSee('Austin')
            ->assertSee('Specialty neighborhood coffee bar.')
            ->assertSee('acme-coffee-roasters-austin');
    }

    public function test_it_creates_a_business_with_multiple_website_and_social_sources(): void
    {
        $initialSourceCount = BusinessSource::count();

        $response = $this->post(route('businesses.store'), [
            'name' => 'Northside Dental',
            'city' => 'Seattle',
            'description' => null,
            'sources' => [
                ['type' => 'website', 'url' => 'https://northsidedental.example.com'],
                ['type' => 'social', 'url' => 'https://instagram.com/northsidedental'],
                ['type' => 'website', 'url' => ''],
            ],
        ]);

        $business = Business::latest('id')->firstOrFail();

        $response->assertRedirect(route('businesses.show', $business));
        $this->assertSame($initialSourceCount + 2, BusinessSource::count());
        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'type' => 'website',
            'source_url' => 'https://northsidedental.example.com',
        ]);
        $this->assertDatabaseHas('business_sources', [
            'business_id' => $business->id,
            'type' => 'social',
            'source_url' => 'https://instagram.com/northsidedental',
        ]);

        $this->get(route('businesses.show', $business))
            ->assertOk()
            ->assertSee('https://northsidedental.example.com')
            ->assertSee('https://instagram.com/northsidedental');
    }

    public function test_it_generates_unique_slugs_for_duplicate_business_names_and_cities(): void
    {
        $this->post(route('businesses.store'), [
            'name' => 'Sunrise Bakery',
            'city' => 'Portland',
        ])->assertRedirect();

        $this->post(route('businesses.store'), [
            'name' => 'Sunrise Bakery',
            'city' => 'Portland',
        ])->assertRedirect();

        $this->post(route('businesses.store'), [
            'name' => 'Sunrise Bakery',
            'city' => 'Portland',
        ])->assertRedirect();

        $slugs = Business::where('name', 'Sunrise Bakery')
            ->where('city', 'Portland')
            ->orderBy('id')
            ->pluck('slug')
            ->all();

        $this->assertSame(
            [
                'sunrise-bakery-portland',
                'sunrise-bakery-portland-2',
                'sunrise-bakery-portland-3',
            ],
            $slugs
        );
    }

    public function test_it_validates_required_fields_urls_and_source_types(): void
    {
        $initialBusinessCount = Business::count();
        $initialSourceCount = BusinessSource::count();

        $response = $this->from(route('businesses.create'))->post(route('businesses.store'), [
            'name' => '',
            'city' => '',
            'sources' => [
                ['type' => 'pdf', 'url' => 'not-a-valid-url'],
            ],
        ]);

        $response->assertRedirect(route('businesses.create'));
        $response->assertSessionHasErrors([
            'name',
            'city',
            'sources.0.type',
            'sources.0.url',
        ]);
        $this->assertSame($initialBusinessCount, Business::count());
        $this->assertSame($initialSourceCount, BusinessSource::count());
    }

    public function test_it_rejects_non_http_urls_and_overlong_names(): void
    {
        $initialBusinessCount = Business::count();

        $response = $this->from(route('businesses.create'))->post(route('businesses.store'), [
            'name' => str_repeat('a', 256),
            'city' => str_repeat('b', 256),
            'sources' => [
                ['type' => 'website', 'url' => 'ftp://files.example.com'],
            ],
        ]);

        $response->assertRedirect(route('businesses.create'));
        $response->assertSessionHasErrors([
            'name',
            'city',
            'sources.0.url',
        ]);
        $this->assertSame($initialBusinessCount, Business::count());
    }

    public function test_it_rolls_back_business_creation_when_saving_a_source_fails(): void
    {
        $initialBusinessCount = Business::count();
        $initialSourceCount = BusinessSource::count();

        BusinessSource::creating(function (): void {
            throw new RuntimeException('Simulated database failure');
        });

        try {
            $this->withoutExceptionHandling();
            $this->expectException(RuntimeException::class);

            $this->post(route('businesses.store'), [
                'name' => 'Rollback Cafe',
                'city' => 'Denver',
                'sources' => [
                    ['type' => 'website', 'url' => 'https://rollbackcafe.example.com'],
                ],
            ]);
        } finally {
            BusinessSource::flushEventListeners();

            $this->assertSame($initialBusinessCount, Business::count());
            $this->assertSame($initialSourceCount, BusinessSource::count());
        }
    }
}
