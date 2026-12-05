<?php

namespace Tests\Unit;

use App\Support\SiteLook;
use PHPUnit\Framework\TestCase;

/**
 * A section's words must be readable on its plain background: a new hero's
 * stock white text on a white page used to render as a blank section.
 */
class SiteLookReadableTest extends TestCase
{
    public function test_white_on_white_falls_back_to_dark_text(): void
    {
        $this->assertSame('#111111', SiteLook::readable('#ffffff', '#ffffff'));
    }

    public function test_inherit_and_faint_washes_are_judged_against_the_page(): void
    {
        $this->assertSame('#111111', SiteLook::readable('#ffffff', 'inherit'));
        $this->assertSame('#111111', SiteLook::readable('#ffffff', 'rgba(0,0,0,.03)'));
    }

    public function test_readable_pairs_are_left_alone(): void
    {
        $this->assertSame('#ffffff', SiteLook::readable('#ffffff', '#1a1a1a'));
        $this->assertSame('#111111', SiteLook::readable('#111111', '#ffffff'));
    }

    public function test_dark_on_dark_gets_light_text(): void
    {
        $this->assertSame('#ffffff', SiteLook::readable('#0a0a0a', '#111111'));
    }

    public function test_template_roles_and_other_non_hex_colours_pass_through(): void
    {
        $this->assertSame('var(--p-text)', SiteLook::readable('var(--p-text)', '#ffffff'));
    }

    public function test_soft_variant_is_a_muted_mix_of_the_text_colour(): void
    {
        $this->assertStringContainsString('#111111', SiteLook::readable('rgba(255,255,255,0.7)', '#ffffff', true));
    }
}
