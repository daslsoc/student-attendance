<?php

namespace Tests\Feature;

use App\Models\ClassModel;
use App\Models\Subject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * OPS-12 / SC-09: jQuery and DataTables come from npm via Vite, never a CDN
 * (Dependabot can't see a library in a Blade file).
 */
class NoCdnAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_table_pages_render_without_cdn_urls(): void
    {
        $this->actingAsTeacher();
        $subject = Subject::factory()->create();
        $class = ClassModel::factory()->create();

        $pages = [
            route('attendance.edit', ['subject_id' => $subject->id, 'class_id' => $class->id, 'date' => now()->toDateString()]),
            route('attendance.report'),
            route('attendance.summary'),
            route('help'),
        ];

        foreach ($pages as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression('/cdn\.datatables|code\.jquery|cdn\.jsdelivr|unpkg\.com|cdnjs/i', $html, $url);
        }
    }

    public function test_the_table_pages_load_the_bundled_entry(): void
    {
        $this->actingAsTeacher();

        $this->assertStringContainsString('resources/js/admin-tables.js', file_get_contents(resource_path('views/dashboard/report.blade.php')));
        $this->assertStringContainsString('resources/js/admin-tables.js', file_get_contents(resource_path('views/dashboard/edit.blade.php')));
        $this->assertStringContainsString('resources/js/admin-tables.js', file_get_contents(base_path('vite.config.js')));
    }
}
