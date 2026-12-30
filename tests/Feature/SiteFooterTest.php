<?php

namespace Tests\Feature;

use Tests\TestCase;

/** The shared footer: a link to CodiPhi Solutions with its logo. */
class SiteFooterTest extends TestCase
{
    public function test_the_footer_links_to_codiphi_with_the_logo(): void
    {
        $this->withoutVite();

        $html = view('partials.site-footer')->render();

        $this->assertStringContainsString('href="https://codiphisolutions.com.au/"', $html);
        $this->assertStringContainsString('images/codiphi-logo.png', $html);
        $this->assertStringContainsString('alt="CodiPhi Solutions"', $html);
        $this->assertFileExists(public_path('images/codiphi-logo.png'));
    }
}
