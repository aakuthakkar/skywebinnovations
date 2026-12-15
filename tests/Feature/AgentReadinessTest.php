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
        $router = app('router');
        $router->setRoutes(new \Illuminate\Routing\RouteCollection());
        $router->get('/__agent-test/page', fn () => response('<html><body><main><h1>Company</h1><p>Public services</p><form><input value="secret-token"><p>Private form field</p></form></main><script>privateScript()</script></body></html>'))
            ->middleware(AgentContent::class)->name('home');

        $this->get('/__agent-test/page', ['Accept' => 'text/html'])->assertOk()
            ->assertHeader('Content-Type', 'text/html; charset=utf-8')
            ->assertHeader('Vary', 'Accept')
            ->assertSee('<h1>Company</h1>', false);

        $this->get('/__agent-test/page', ['Accept' => 'text/markdown'])->assertOk()
            ->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->assertHeader('Vary', 'Accept')
            ->assertSee('# Company', false)
            ->assertSee('Public services', false)
            ->assertDontSee('secret-token')
            ->assertDontSee('Private form field')
            ->assertDontSee('privateScript');

        $this->get('/__agent-test/page', ['Accept' => 'text/html, text/markdown;q=0'])->assertOk()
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

    public function test_real_public_pages_and_database_tools(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        $this->withoutVite();
        foreach ([
            'database/migrations/2026_10_07_000001_create_services_table.php',
            'database/migrations/2026_10_07_000002_create_projects_table.php',
            'database/migrations/2026_10_07_000003_create_why_us_items_table.php',
            'database/migrations/2026_10_07_000004_create_process_steps_table.php',
            'database/migrations/2026_10_07_000005_create_engagement_models_table.php',
            'database/migrations/2026_10_07_000006_create_faq_items_table.php',
            'database/migrations/2026_10_07_000007_create_tech_stack_items_table.php',
            'database/migrations/2026_10_07_000008_create_settings_table.php',
            'database/migrations/2026_10_11_000001_create_pages_table.php',
            'database/migrations/2026_10_11_000002_create_blog_posts_table.php',
            'database/migrations/2026_10_11_000003_create_navigation_items_table.php',
            'database/migrations/2026_10_11_000004_create_footer_links_table.php',
        ] as $migration) {
            (require base_path($migration))->up();
        }

        \App\Models\Page::create(['title' => 'Privacy Policy', 'slug' => 'privacy-policy', 'content' => '<p>Existing policy.</p>', 'is_published' => true]);
        \App\Models\Page::create(['title' => 'Terms of Service', 'slug' => 'terms-of-service', 'content' => '<p>Existing terms.</p>', 'is_published' => true]);
        \App\Models\Service::create(['name' => 'Custom development', 'slug' => 'custom-development', 'description' => 'A public description.']);
        \App\Models\Project::create(['title' => 'Public work', 'category' => 'Website', 'is_published' => true]);
        \App\Models\Project::create(['title' => 'Unpublished work', 'category' => 'Website', 'is_published' => false]);

        $home = $this->get('/')->assertOk()->assertSee('href="/about"', false)->assertSee('href="/contact"', false)
            ->assertSee('href="/privacy-policy"', false)->assertSee('href="/terms-of-service"', false);
        $this->assertStringContainsString('/llms.txt', implode(', ', $home->headers->all('link')));
        $this->get('/', ['Accept' => 'text/markdown'])->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=utf-8')
            ->assertSee('Custom development')->assertDontSee('<form', false);
        $this->get('/about')->assertOk()->assertSee('About Us');
        $this->get('/contact')->assertOk()->assertSee('contact-form', false);
        $this->get('/privacy-policy', ['Accept' => 'text/markdown'])->assertOk()->assertSee('Existing policy.');
        $this->get('/terms-of-service')->assertOk()->assertSee('Existing terms.');
        $this->rpc('tools/call', ['name' => 'list_services'])->assertOk()->assertSee('Custom development');
        $this->rpc('tools/call', ['name' => 'list_portfolio'])->assertOk()->assertSee('Public work')->assertDontSee('Unpublished work');
        $this->rpc('tools/call', ['name' => 'get_company_information'])->assertOk()->assertSee('Sky Web Innovations');
    }

    private function rpc(string $method, array $params = [])
    {
        return $this->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params,
        ], ['Accept' => 'application/json, text/event-stream']);
    }
}
