<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\BusinessSource;
use App\Models\User;
use App\Services\Extraction\PdfExtractionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class BusinessPdfUploadTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_it_uploads_a_pdf_extracts_text_and_saves_private_business_source(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $business = Business::create([
            'name' => 'Harbor Bistro',
            'city' => 'Boston',
            'description' => 'Coastal dining.',
            'slug' => 'harbor-bistro-boston',
        ]);

        $otherBusiness = Business::create([
            'name' => 'Other Shop',
            'city' => 'Chicago',
            'description' => null,
            'slug' => 'other-shop-chicago',
        ]);

        $pdfFile = UploadedFile::fake()->createWithContent(
            'Harbor Menu 2026.pdf',
            $this->buildPdfFixture('Harbor Bistro Fresh Seafood Menu')
        );

        $response = $this->post(route('businesses.pdf.store', $business), [
            'pdf' => $pdfFile,
        ]);

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHas('status', 'PDF uploaded and text extracted successfully.');
        $response->assertSessionHasNoErrors();

        $source = BusinessSource::where('business_id', $business->id)
            ->where('type', 'pdf')
            ->firstOrFail();

        $this->assertNull($source->source_url);
        $this->assertNotNull($source->file_path);
        $this->assertStringStartsWith("businesses/{$business->id}/pdfs/", $source->file_path);
        $this->assertStringEndsWith('-harbor-menu-2026.pdf', $source->file_path);
        $this->assertSame('Harbor Bistro Fresh Seafood Menu', $source->extracted_text);
        $this->assertSame(0, $otherBusiness->sources()->count());

        Storage::disk('local')->assertExists($source->file_path);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->get(route('businesses.show', $business))
            ->assertOk()
            ->assertSee(basename($source->file_path))
            ->assertSee('Extracted');
    }

    public function test_it_rejects_missing_and_non_pdf_files(): void
    {
        Storage::fake('local');

        $business = Business::create([
            'name' => 'Oakwood Studio',
            'city' => 'Austin',
            'slug' => 'oakwood-studio-austin',
        ]);

        $initialSourceCount = BusinessSource::count();

        $this->from(route('businesses.show', $business))
            ->post(route('businesses.pdf.store', $business), [])
            ->assertRedirect(route('businesses.show', $business))
            ->assertSessionHasErrors('pdf');

        $textFile = UploadedFile::fake()->createWithContent('notes.txt', 'Plain text content');

        $this->from(route('businesses.show', $business))
            ->post(route('businesses.pdf.store', $business), [
                'pdf' => $textFile,
            ])
            ->assertRedirect(route('businesses.show', $business))
            ->assertSessionHasErrors('pdf');

        $this->assertSame($initialSourceCount, BusinessSource::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_it_rejects_pdf_files_over_10_mb(): void
    {
        Storage::fake('local');

        $business = Business::create([
            'name' => 'Peak Fitness',
            'city' => 'Denver',
            'slug' => 'peak-fitness-denver',
        ]);

        $initialSourceCount = BusinessSource::count();

        $oversizedPdf = UploadedFile::fake()->create('large-brochure.pdf', 10241, 'application/pdf');

        $response = $this->from(route('businesses.show', $business))
            ->post(route('businesses.pdf.store', $business), [
                'pdf' => $oversizedPdf,
            ]);

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHasErrors('pdf');
        $this->assertSame($initialSourceCount, BusinessSource::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_it_handles_empty_or_unextractable_pdf_gracefully_without_saving_record_or_file(): void
    {
        Storage::fake('local');

        $business = Business::create([
            'name' => 'Blank Canvas',
            'city' => 'Seattle',
            'slug' => 'blank-canvas-seattle',
        ]);

        $initialSourceCount = BusinessSource::count();

        $emptyPdf = UploadedFile::fake()->createWithContent(
            'scanned-blank.pdf',
            $this->buildPdfFixture(null)
        );

        $response = $this->from(route('businesses.show', $business))
            ->post(route('businesses.pdf.store', $business), [
                'pdf' => $emptyPdf,
            ]);

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHasErrors('pdf');
        $this->assertSame($initialSourceCount, BusinessSource::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_it_handles_corrupt_pdf_gracefully_without_saving_record_or_file(): void
    {
        Storage::fake('local');

        $business = Business::create([
            'name' => 'Corrupt Test Co',
            'city' => 'Miami',
            'slug' => 'corrupt-test-co-miami',
        ]);

        $initialSourceCount = BusinessSource::count();

        $corruptPdf = UploadedFile::fake()->createWithContent(
            'corrupt.pdf',
            "%PDF-1.4\nnot-a-valid-xref-or-catalog"
        );

        $response = $this->from(route('businesses.show', $business))
            ->post(route('businesses.pdf.store', $business), [
                'pdf' => $corruptPdf,
            ]);

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHasErrors('pdf');
        $this->assertSame($initialSourceCount, BusinessSource::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_extraction_service_wraps_storage_read_exception_and_preserves_previous_exception(): void
    {
        $original = new RuntimeException('Filesystem I/O error');

        $diskMock = Mockery::mock();
        $diskMock->shouldReceive('get')
            ->once()
            ->with('businesses/1/pdfs/sample.pdf')
            ->andThrow($original);

        Storage::shouldReceive('disk')
            ->once()
            ->with('local')
            ->andReturn($diskMock);

        $service = new PdfExtractionService;

        try {
            $service->extractFromDisk('local', 'businesses/1/pdfs/sample.pdf');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('The uploaded PDF file could not be read.', $e->getMessage());
            $this->assertSame($original, $e->getPrevious());
        }
    }

    public function test_it_handles_storage_read_failure_gracefully_and_deletes_the_stored_file(): void
    {
        $fakeDisk = Storage::fake('local');

        $business = Business::create([
            'name' => 'Cedar Health',
            'city' => 'Tacoma',
            'slug' => 'cedar-health-tacoma',
        ]);

        $initialSourceCount = BusinessSource::count();

        $pdfFile = UploadedFile::fake()->createWithContent(
            'clinic-guide.pdf',
            $this->buildPdfFixture('Cedar Health Services')
        );

        $diskMock = Mockery::mock($fakeDisk)->makePartial();
        $diskMock->shouldReceive('get')
            ->once()
            ->andThrow(new RuntimeException('Simulated storage read error'));

        Storage::shouldReceive('disk')
            ->with('local')
            ->andReturn($diskMock);

        $response = $this->from(route('businesses.show', $business))
            ->post(route('businesses.pdf.store', $business), [
                'pdf' => $pdfFile,
            ]);

        $response->assertRedirect(route('businesses.show', $business));
        $response->assertSessionHasErrors([
            'pdf' => 'The uploaded PDF file could not be read.',
        ]);
        $this->assertSame($initialSourceCount, BusinessSource::count());
        $this->assertSame([], $fakeDisk->allFiles());
    }

    public function test_it_deletes_the_stored_file_when_database_persistence_fails(): void
    {
        Storage::fake('local');

        $business = Business::create([
            'name' => 'Riverstone Legal',
            'city' => 'Portland',
            'slug' => 'riverstone-legal-portland',
        ]);

        $initialSourceCount = BusinessSource::count();

        $pdfFile = UploadedFile::fake()->createWithContent(
            'firm-overview.pdf',
            $this->buildPdfFixture('Riverstone Legal Practice Areas')
        );

        BusinessSource::creating(function (): void {
            throw new RuntimeException('Simulated persistence failure');
        });

        try {
            $response = $this->from(route('businesses.show', $business))
                ->post(route('businesses.pdf.store', $business), [
                    'pdf' => $pdfFile,
                ]);

            $response->assertRedirect(route('businesses.show', $business));
            $response->assertSessionHasErrors('pdf');
        } finally {
            BusinessSource::flushEventListeners();
        }

        $this->assertSame($initialSourceCount, BusinessSource::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function buildPdfFixture(?string $text): string
    {
        $streamContent = $text !== null
            ? sprintf("BT\n/F1 12 Tf\n72 720 Td\n(%s) Tj\nET", str_replace(['\\', '(', ')'], ['\\\\', '\(', '\)'], $text))
            : '';

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            5 => sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($streamContent), $streamContent),
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";

        foreach ($objects as $number => $_) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }

        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }
}
