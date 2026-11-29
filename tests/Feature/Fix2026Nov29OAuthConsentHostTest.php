<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Client registration is open and the client names itself, so a page that
 * only said "Connect Claude" could be anyone's. The consent page now names
 * the host the code is sent to, and warns when that is not Claude.
 */
class Fix2026Nov29OAuthConsentHostTest extends TestCase
{
    use RefreshDatabase;

    protected function consentPage(string $redirect)
    {
        $client = $this->postJson('/oauth/register', [
            'client_name' => 'Claude', 'redirect_uris' => [$redirect], 'token_endpoint_auth_method' => 'none',
        ])->assertCreated()->json();

        $owner = User::factory()->create(['role' => 'admin', 'name' => 'Owner']);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', Str::random(64), true)), '+/', '-_'), '=');

        return $this->actingAs($owner)->get('/oauth/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => $client['client_id'], 'redirect_uri' => $redirect,
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 'xyz', 'scope' => 'mcp',
        ]))->assertOk();
    }

    public function test_claude_ai_shows_its_host_and_no_warning(): void
    {
        $this->consentPage('https://claude.ai/api/mcp/auth_callback')
            ->assertSee("you'll be sent to", false)
            ->assertSee('<strong class="font-mono break-all">claude.ai</strong>', false)
            ->assertDontSee('This is not Claude');
    }

    public function test_a_claude_subdomain_is_trusted(): void
    {
        $this->consentPage('https://app.claude.com/oauth/callback')
            ->assertSee('app.claude.com')
            ->assertDontSee('This is not Claude');
    }

    public function test_another_host_is_shown_with_a_warning_but_not_blocked(): void
    {
        $this->consentPage('https://claude.ai.evil.example/cb')
            ->assertSee('<strong class="font-mono break-all">claude.ai.evil.example</strong>', false)
            ->assertSee('This is not Claude')
            ->assertSee('Allow');
    }
}
