<?php

namespace App\Agent\Import;

use App\Agent\Net\SafeHttp;
use App\Agent\Tools\ToolResult;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * Minimal MCP client over Streamable HTTP: initialize, list tools, call a
 * tool. Each use opens a fresh session, so nothing long-lived is kept.
 */
class McpClient
{
    private const PROTOCOL = '2025-06-18';

    private ?string $session = null;

    private int $id = 0;

    /** @param  array<string, string>  $headers */
    public function __construct(private SafeHttp $http, private string $url, private array $headers = []) {}

    /** @return list<array<string, mixed>> */
    public function listTools(): array
    {
        $this->initialize();
        $tools = [];
        $cursor = null;
        for ($page = 0; $page < 5; $page++) {
            $result = $this->request('tools/list', $cursor ? ['cursor' => $cursor] : []);
            array_push($tools, ...($result['tools'] ?? []));
            $cursor = $result['nextCursor'] ?? null;
            if (! $cursor) {
                break;
            }
        }

        return array_slice($tools, 0, 100);
    }

    /** @param  array<string, mixed>  $arguments */
    public function call(string $name, array $arguments): ToolResult
    {
        $this->initialize();
        $result = $this->request('tools/call', ['name' => $name, 'arguments' => (object) $arguments]);
        $text = collect($result['content'] ?? [])
            ->map(fn ($c) => ($c['type'] ?? '') === 'text' ? $c['text'] : json_encode($c))
            ->implode("\n");

        return ($result['isError'] ?? false) ? ToolResult::error($text) : ToolResult::text($text);
    }

    private function initialize(): void
    {
        $this->session = null;
        $this->request('initialize', [
            'protocolVersion' => self::PROTOCOL,
            'capabilities' => (object) [],
            'clientInfo' => ['name' => config('agent.name'), 'version' => '1.0'],
        ]);
        $this->post(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function request(string $method, array $params): array
    {
        $id = ++$this->id;
        $response = $this->post(['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => (object) $params]);
        if ($method === 'initialize' && $response->header('Mcp-Session-Id')) {
            $this->session = $response->header('Mcp-Session-Id');
        }
        if ($response->failed()) {
            throw new RuntimeException("The MCP server answered HTTP {$response->status()}.");
        }
        $message = $this->find($response, $id);
        if (isset($message['error'])) {
            throw new RuntimeException('MCP error: '.($message['error']['message'] ?? 'unknown'));
        }

        return $message['result'] ?? [];
    }

    /** @param  array<string, mixed>  $payload */
    private function post(array $payload): Response
    {
        $headers = $this->headers + [
            'Accept' => 'application/json, text/event-stream',
            'Content-Type' => 'application/json',
            'MCP-Protocol-Version' => self::PROTOCOL,
        ];
        if ($this->session) {
            $headers['Mcp-Session-Id'] = $this->session;
        }

        return $this->http->send('POST', $this->url, $headers, $payload);
    }

    /** @return array<string, mixed> */
    private function find(Response $response, int $id): array
    {
        $body = $response->body();
        if (str_contains((string) $response->header('Content-Type'), 'text/event-stream')) {
            foreach (preg_split('/\r?\n/', $body) ?: [] as $line) {
                if (str_starts_with($line, 'data:')) {
                    $msg = json_decode(trim(substr($line, 5)), true);
                    if (is_array($msg) && ($msg['id'] ?? null) === $id) {
                        return $msg;
                    }
                }
            }
            throw new RuntimeException('No answer from the MCP server.');
        }
        $msg = json_decode($body, true);

        return is_array($msg) ? $msg : throw new RuntimeException('The MCP server sent something that is not JSON.');
    }
}
