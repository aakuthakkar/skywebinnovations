<?php

namespace App\Http\Middleware;

use App\Services\PublicAgentInfo;
use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\AcceptHeader;

class AgentContent
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (!$request->isMethodSafe() || $response->getStatusCode() !== 200 ||
            !str_contains(strtolower($response->headers->get('Content-Type', '')), 'text/html')) {
            return $response;
        }

        $base = PublicAgentInfo::SITE;
        if ($request->routeIs('home')) {
            $response->headers->set('Link', [
                '<'.$base.'/llms.txt>; rel="alternate"; type="text/markdown"',
                '<'.$base.'/sitemap.xml>; rel="sitemap"; type="application/xml"',
                '<'.$base.'/.well-known/ai-catalog.json>; rel="describedby"; type="application/ai-catalog+json"',
                '<'.$base.'/mcp/server-card>; rel="describedby"; type="application/mcp-server-card+json"',
            ], false);
        }

        // Both HTML and Markdown variants must participate in cache negotiation.
        $response->setVary('Accept', false);
        $response->headers->set('Content-Signal', 'search=yes, ai-input=yes, ai-train=no');
        $accept = $request->headers->get('Accept', '');
        // Explicit Markdown requests only; regular browsers and */* receive HTML.
        if (!str_contains(strtolower($accept), 'text/markdown') || (AcceptHeader::fromString($accept)->get('text/markdown')?->getQuality() ?? 0) <= 0 || $request->prefers(['text/html', 'text/markdown']) !== 'text/markdown') {
            return $response;
        }

        $markdown = $this->convert((string) $response->getContent());
        if ($markdown === null) {
            return $response;
        }

        $response->setContent($markdown);
        $response->headers->set('Content-Type', 'text/markdown; charset=utf-8');
        $response->headers->set('Cache-Control', 'private, no-store');
        foreach (['Content-Length', 'ETag', 'Last-Modified', 'Content-Encoding'] as $header) {
            $response->headers->remove($header);
        }
        return $response;
    }

    public function convert(string $html): ?string
    {
        if (!class_exists(DOMDocument::class)) {
            return null;
        }
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
                return null;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $main = (new DOMXPath($document))->query('//main')->item(0);
        if (!$main) {
            return null;
        }
        $content = trim(preg_replace("/\n{3,}/", "\n\n", $this->render($main)) ?? '');
        return $content === '' ? null : $content."\n";
    }

    private function render(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE) {
            return preg_replace('/\s+/u', ' ', $node->nodeValue ?? '') ?? '';
        }
        if (!$node instanceof DOMElement) {
            return '';
        }
        $tag = strtolower($node->tagName);
        if (in_array($tag, ['script','style','form','input','button','textarea','select','svg','iframe','noscript','template','nav','footer'], true) ||
            $node->hasAttribute('hidden') || $node->getAttribute('aria-hidden') === 'true') {
            return '';
        }

        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= $this->render($child);
        }
        $trimmed = trim($text);

        if (preg_match('/^h[1-6]$/', $tag)) {
            return "\n\n".str_repeat('#', (int) $tag[1]).' '.$trimmed."\n\n";
        }
        if ($tag === 'a' && $trimmed !== '') {
            $href = trim($node->getAttribute('href'));
            // Only ordinary public links; omit dangerous schemes and malformed destinations.
            if ($href !== '' && !preg_match('/[\s()<>]/', $href) &&
                (str_starts_with($href, '#') || str_starts_with($href, '/') || preg_match('/^(https?:|mailto:|tel:)/i', $href))) {
                return '['.$trimmed.']('.$href.')';
            }
        }

        return match ($tag) {
            'p','section','article','main','div','header','blockquote','ul','ol','table','tr','pre' => $trimmed === '' ? '' : "\n\n".$trimmed."\n\n",
            'li' => $trimmed === '' ? '' : "\n- ".$trimmed."\n",
            'br' => "\n",
            'strong','b' => $trimmed === '' ? '' : '**'.$trimmed.'**',
            'em','i' => $trimmed === '' ? '' : '*'.$trimmed.'*',
            default => $text,
        };
    }
}
