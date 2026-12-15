<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AssetBulkImportTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->manager = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $this->manager->roles()->attach(Role::where('slug', 'administrator')->firstOrFail());
        AssetCategory::firstOrCreate(['name' => 'Test ICT Gear']);
    }

    private function csv(array $rows): UploadedFile
    {
        $lines = array_map(fn ($r) => implode(',', array_map(fn ($v) => '"'.str_replace('"', '""', $v).'"', $r)), $rows);

        return UploadedFile::fake()->createWithContent('assets.csv', implode("\n", $lines));
    }

    public function test_template_downloads_with_every_column(): void
    {
        $response = $this->actingAs($this->manager)->get(route('admin.assets.import-template'));
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('description,category,asset_tag', $response->streamedContent());
        $this->actingAs($this->manager)->get(route('admin.assets.index'))->assertOk()->assertSee(route('admin.assets.import-template'), false);
    }

    public function test_valid_file_imports_every_row_with_asset_codes(): void
    {
        $this->actingAs($this->manager)->post(route('admin.assets.import'), ['file' => $this->csv([
            ['description', 'category', 'asset_tag', 'purchase_date', 'purchase_price', 'condition'],
            ['Laptop A', 'Test ICT Gear', 'TAG-1', '2026-01-15', '4,500,000', 'good'],
            ['Projector', '', '', '15/02/2026', '', ''],
            ['', '', '', '', '', ''],
        ])])->assertSessionHas('success');

        $this->assertSame(2, Asset::count());
        $laptop = Asset::where('asset_tag', 'TAG-1')->sole();
        $this->assertNotEmpty($laptop->asset_code);
        $this->assertEquals(4500000, $laptop->purchase_price);
        $this->assertSame('2026-02-15', Asset::where('description', 'Projector')->sole()->purchase_date->toDateString());
    }

    public function test_invalid_rows_import_nothing_and_are_reported(): void
    {
        $this->actingAs($this->manager)->post(route('admin.assets.import'), ['file' => $this->csv([
            ['description', 'category', 'asset_tag', 'purchase_date', 'condition'],
            ['Laptop A', 'Unknown category', 'TAG-1', '2026-01-15', 'good'],
            ['Laptop B', '', 'TAG-1', 'not a date', 'broken'],
            ['', 'Test ICT Gear', '', '', ''],
        ])])->assertSessionHas('import_errors', function (array $errors) {
            return str_contains($errors[0], 'Row 2') && str_contains($errors[0], 'unknown category')
                && str_contains($errors[1], 'already used') && str_contains($errors[1], 'not a date')
                && str_contains($errors[2], 'description is required');
        });

        $this->assertSame(0, Asset::count());
    }

    public function test_plain_staff_cannot_import(): void
    {
        $staff = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $this->actingAs($staff)->get(route('admin.assets.import-template'))->assertForbidden();
    }
}
