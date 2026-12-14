<?php

namespace App\Http\Controllers;

use App\Services\PublicAgentInfo as Info;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AgentController extends Controller
{
    private function identity(): array
    {
        return ['name' => Info::NAME, 'title' => Info::TITLE, 'version' => Info::VERSION];
    }

    public function card(): Response
    {
        return response()->json([
            '$schema' => 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json',
            ...$this->identity(),
            'description' => Info::DESCRIPTION,
            'websiteUrl' => Info::SITE,
            'remotes' => [['type' => 'streamable-http', 'url' => Info::SITE.'/mcp']],
        ])->header('Content-Type', 'application/mcp-server-card+json')
          ->header('Access-Control-Allow-Origin', '*')
          ->header('Cache-Control', 'public, max-age=3600');
    }

    // Compatibility for readiness scanners using the earlier proposed discovery path.
    public function legacyCard(): Response
    {
        return response()->json([
            '$schema' => 'https://static.modelcontextprotocol.io/schemas/mcp-server-card/v1.json',
            'version' => '1.0',
            'protocolVersion' => Info::PROTOCOLS[0],
            'serverInfo' => $this->identity(),
            'description' => Info::DESCRIPTION,
            'transport' => ['type' => 'streamable-http', 'endpoint' => '/mcp'],
            'capabilities' => ['tools' => ['listChanged' => false]],
        ])->header('Access-Control-Allow-Origin', '*')
          ->header('Cache-Control', 'public, max-age=3600');
    }

    public function catalog(): Response
    {
        return response()->json([
            'spec_version' => '1.0',
            'entries' => [[
                'identifier' => 'urn:air:skywebinnovations.com:company',
                'display_name' => Info::TITLE,
                'media_type' => 'application/mcp-server-card+json',
                'url' => Info::SITE.'/mcp/server-card',
                'description' => Info::DESCRIPTION,
            ]],
        ])->header('Content-Type', 'application/ai-catalog+json')
          ->header('Access-Control-Allow-Origin', '*')
          ->header('Cache-Control', 'public, max-age=3600');
    }

    public function mcp(Request $request, Info $info): Response
    {
        // Only public, read-only tools. No session or credentials are needed.
        // Never allow arbitrary cross-origin browser POST requests.
        $origin = $request->headers->get('Origin');
        if ($origin !== null && !in_array($origin, [Info::SITE, 'https://www.skywebinnovations.com'], true)) {
            return response('', 403);
        }

        if (!$request->isMethod('POST')) {
            return response('', 405, ['Allow' => 'POST']);
        }

        if (!$request->isJson()) {
            return response('', 415);
        }
        if (strlen($request->getContent()) > 16384) {
            return response('', 413);
        }
        $protocol = $request->headers->get('MCP-Protocol-Version');
        if ($protocol !== null && !in_array($protocol, Info::PROTOCOLS, true)) {
            return response('', 400);
        }

        try {
            $rpc = json_decode($request->getContent(), false, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->error(null, -32700, 'Parse error', 400);
        }
        if (!$rpc instanceof \stdClass || ($rpc->jsonrpc ?? null) !== '2.0' || !is_string($rpc->method ?? null)) {
            return $this->error(null, -32600, 'Invalid request', 400);
        }
        if (!property_exists($rpc, 'id')) {
            return response('', 202);
        }
        $id = $rpc->id;
        if (!is_string($id) && !is_int($id)) {
            return $this->error(null, -32600, 'Invalid request id', 400);
        }
        $params = $rpc->params ?? new \stdClass();
        if (!$params instanceof \stdClass) {
            return $this->error($id, -32602, 'Invalid params');
        }

        switch ($rpc->method) {
            case 'initialize':
                $requested = $params->protocolVersion ?? null;
                if (!is_string($requested)) {
                    return $this->error($id, -32602, 'A protocol version is required');
                }
                $result = [
                    'protocolVersion' => in_array($requested, Info::PROTOCOLS, true) ? $requested : Info::PROTOCOLS[0],
                    'capabilities' => ['tools' => ['listChanged' => false]],
                    'serverInfo' => $this->identity(),
                ];
                break;
            case 'ping':
                $result = new \stdClass();
                break;
            case 'tools/list':
                $result = ['tools' => Info::tools()];
                break;
            case 'tools/call':
                $name = $params->name ?? null;
                $args = $params->arguments ?? new \stdClass();
                if (!is_string($name) || !$args instanceof \stdClass || count(get_object_vars($args)) !== 0 ||
                    !in_array($name, array_column(Info::tools(), 'name'), true)) {
                    return $this->error($id, -32602, 'Unknown tool or invalid arguments');
                }
                try {
                    $data = $info->call($name);
                    $result = ['content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]]];
                } catch (\Throwable $e) {
                    report($e);
                    $result = ['content' => [['type' => 'text', 'text' => 'Public information is temporarily unavailable. Visit '.Info::SITE.'.']], 'isError' => true];
                }
                break;
            default:
                return $this->error($id, -32601, 'Method not found');
        }

        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result])
            ->header('Cache-Control', 'no-store');
    }

    private function error(mixed $id, int $code, string $message, int $status = 200): Response
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $status)
            ->header('Cache-Control', 'no-store');
    }
}
