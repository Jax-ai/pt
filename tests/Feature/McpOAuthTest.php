<?php

namespace Tests\Feature;

use Illuminate\Support\Str;
use Laravel\Passport\Passport;

class McpOAuthTest extends PtTestCase
{
    private array $init = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]];

    protected function setUp(): void
    {
        parent::setUp();
        $keys = sys_get_temp_dir().'/pt-test-oauth-keys';
        @mkdir($keys);
        Passport::loadKeysFrom($keys);
        if (! file_exists($keys.'/oauth-private.key')) {
            $this->artisan('passport:keys', ['--force' => true]);
        }
    }

    public function test_unauthenticated_request_points_to_oauth_metadata(): void
    {
        $this->postJson('/mcp', $this->init)
            ->assertStatus(401)
            ->assertHeader('WWW-Authenticate', 'Bearer realm="mcp", resource_metadata="'.url('/.well-known/oauth-protected-resource/mcp').'"');

        $this->getJson('/.well-known/oauth-protected-resource/mcp')->assertOk()
            ->assertJson(['resource' => url('/mcp'), 'authorization_servers' => [url('/')]]);

        $this->getJson('/.well-known/oauth-authorization-server')->assertOk()
            ->assertJson(['registration_endpoint' => url('/oauth/register'), 'code_challenge_methods_supported' => ['S256']]);
    }

    public function test_claude_connector_can_register_sign_in_and_call_mcp(): void
    {
        $redirect = 'https://claude.ai/api/mcp/auth_callback';

        $clientId = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$redirect]])
            ->assertCreated()->json('client_id');

        $verifier = Str::random(64);
        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'response_type' => 'code',
            'scope' => 'mcp:use',
            'state' => 'xyz',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);

        // Not signed in → PT login page.
        $this->signOut()->get('/oauth/authorize?'.$query)->assertRedirect('/login');

        // Signed in → consent screen.
        $page = $this->actingAs($this->user)->get('/oauth/authorize?'.$query)
            ->assertOk()->assertSee('Connect Claude')->getContent();
        preg_match('/name="auth_token" value="([^"]+)"/', $page, $m);

        $location = $this->post('/oauth/authorize', ['state' => 'xyz', 'client_id' => $clientId, 'auth_token' => $m[1]])
            ->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame('xyz', $params['state']);

        $token = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'code_verifier' => $verifier,
            'code' => $params['code'],
        ])->assertOk()->json('access_token');

        $this->app['auth']->forgetGuards();

        $this->postJson('/mcp', $this->init, ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json, text/event-stream'])
            ->assertOk()->assertSee('PT Coach');

        $this->app['auth']->forgetGuards();
        $this->postJson('/mcp', $this->init, ['Authorization' => 'Bearer '.$token.'x'])->assertStatus(401);
    }
}
