<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApplicationBrandingTest extends TestCase
{
    public function test_application_defaults_to_spanish_and_raices_branding(): void
    {
        $this->assertSame('es', config('app.locale'));
        $this->assertSame('Centro de Convenciones Raíces', config('app.name'));
    }
}
