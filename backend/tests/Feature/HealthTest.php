<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class HealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_is_200_when_database_and_cache_answer(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJson(['status' => 'healthy', 'failing' => [], 'checks' => [
                'database' => ['status' => 'up'],
                'cache' => ['status' => 'up'],
            ]]);
    }

    public function test_health_is_503_and_names_the_database_when_it_is_unreachable(): void
    {
        Log::spy();
        // A second, broken connection as default: the shared in-memory test DB stays intact.
        config([
            'database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/ideavault.sqlite', 'prefix' => ''],
            'database.default' => 'broken',
        ]);

        $response = $this->getJson('/health');
        config(['database.default' => 'sqlite']); // RefreshDatabase rolls back the default connection on teardown

        $response->assertStatus(503)
            ->assertJson(['status' => 'unhealthy', 'failing' => ['database'], 'checks' => [
                'database' => ['status' => 'down', 'error' => 'unreachable'],
                'cache' => ['status' => 'up'],
            ]]);

        Log::shouldHaveReceived('error')->withArgs(
            fn ($message, $context) => $message === 'health.check_failed' && $context['failing'] === ['database']
        );
    }

    public function test_failed_login_is_logged_without_email_or_password(): void
    {
        Log::spy();

        $this->postJson('/api/login', ['email' => 'nobody@example.com', 'password' => 'Rahasia123'])->assertStatus(422);

        Log::shouldHaveReceived('warning')->withArgs(function ($message, $context) {
            $dump = json_encode($context);

            return $message === 'auth.login_failed' && $context['reason'] === 'unknown_email'
                && ! str_contains($dump, 'nobody@example.com') && ! str_contains($dump, 'Rahasia123');
        });
    }
}
