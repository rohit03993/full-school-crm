<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class CrmLivewireErrorReasonTest extends TestCase
{
    public function test_a_livewire_failure_returns_the_real_reason(): void
    {
        Route::middleware('web')->get('/testing-livewire-error-reason', function (): void {
            throw new RuntimeException('The school list column is missing.');
        });

        $response = $this->withHeader('X-Livewire', 'true')->get('/testing-livewire-error-reason');

        $response->assertStatus(500);
        $response->assertSee('The school list column is missing.');
        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));
    }
}
