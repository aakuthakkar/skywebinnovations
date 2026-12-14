<?php

namespace Tests\Feature;

use App\Http\Middleware\AgentContent;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AgentReadinessTest extends TestCase
{
    public function test_discovery_documents_describe_real_endpoint(): void
    {
        $this->get('/.well-known/ai-catalog.json')->assertOk()
            ->assertHeader('Content-Type', 'application/ai-catalog+json')
            ->assertJsonPath('entries.0.url', 'https://skywebinnovations.com/mcp/server-card');
        $this->get('/mcp/server-card')->assertOk()
            ->assertHeader('Content-Type', 'application/mcp-server-card+json')
            ->assertJsonPath('remotes.0.url', 'https://skywebinnovations.com/mcp');
        $this->get('/.well-known/mcp/server-card.json')->assertOk()
            ->assertJsonPath('transport.endpoint', '/mcp');
    }

    public function test_mcp_initialize_list_and_call_read_only_tools(): void
    {
        $this->rpc('initialize', ['protocolVersion' => '2025-11-25', 'clientInfo' => ['name' => 'test', 'version' => '1'], 'capabilities' => new \stdClass()])
            ->assertOk()->assertJsonPath('result.protocolVersion', '2025-11-25');
        $this->rpc('tools/list')->assertOk()->assertJsonCount(4, 'result.tools')
            ->assertJsonPath('result.tools.0.annotations.readOnlyHint', true);
        $this->rpc('tools/call', ['name' => 'get_quote_options', 'arguments' => new \stdClass()])
            ->assertOk()->assertJsonPath('result.content.0.type', 'text')
            ->assertSee('website-cost-calculator');
        $this->rpc('tools/call', ['name' => 'submit_enquiry'])->assertJsonPath('error.code', -32602);
        $this->rpc('tools/call', ['name' => 'get_quote_options', 'arguments' => ['submit' => true]])->assertJsonPath('error.code', -32602);
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])->assertStatus(202);
        $this->get('/mcp')->assertStatus(405);
        $this->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], ['Origin' => 'https://untrusted.example'])->assertForbidden();
    }

    public function test_public_content_negotiation_does_not_expose_form_fields(): void
    {
        Route::get('/__agent-test', fn () => response('<html><body><main><h1>Company</h1><p>Public services</p><form><input value="secret-token"><p>Private form field</p></form></main><script>privateScript()</script></body></html>'))
            ->middleware(AgentContent::class)->name('home');

        $this->get('/__agent-test', ['Accept' => 'text/html'])->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertHeader('Vary', 'Accept')
            ->assertSee('<h1>Company</h1>', false);

        $this->get('/__agent-test', ['Accept' => 'text/markdown'])->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->assertHeader('Vary', 'Accept')
            ->assertSee('# Company', false)
            ->assertSee('Public services', false)
            ->assertDontSee('secret-token')
            ->assertDontSee('Private form field')
            ->assertDontSee('privateScript');

        $this->get('/__agent-test', ['Accept' => 'text/html, text/markdown;q=0'])->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public function test_static_discovery_files_are_present(): void
    {
        $this->assertStringStartsWith('# Sky Web Innovations', file_get_contents(public_path('llms.txt')));
        $robots = file_get_contents(public_path('robots.txt'));
        $this->assertStringContainsString('Content-Signal: search=yes, ai-input=yes, ai-train=no', $robots);
        $this->assertStringContainsString('Sitemap: https://skywebinnovations.com/sitemap.xml', $robots);
        $this->get('/robots.txt')->assertOk()->assertSee('Content-Signal: search=yes, ai-input=yes, ai-train=no', false);
    }

    private function rpc(string $method, array $params = [])
    {
        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params,
        ], ['Accept' => 'application/json, text/event-stream']);
    }
}
