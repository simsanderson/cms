<?php

namespace App\Http\Controllers;

use App\Services\Mcp\Access;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

/**
 * The Model Context Protocol over plain HTTP: tools only, one request and one answer, no
 * sessions. It speaks the 2026-07-28 revision and the earlier ones that open with initialize.
 */
class McpController extends Controller
{
    private const NOW = '2026-07-28';

    private const BEFORE = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private const VERSION_FIELD = 'io.modelcontextprotocol/protocolVersion';

    public function __invoke(Request $request)
    {
        $message = json_decode($request->getContent(), true);

        if (! is_array($message)) {
            return $this->error(null, -32700, 'Parse error', 400);
        }

        if (! is_string($message['method'] ?? null)) {
            return $this->error($message['id'] ?? null, -32600, 'Invalid request', 400);
        }

        // Notifications ask for no answer.
        if (! array_key_exists('id', $message)) {
            return response()->noContent(202);
        }

        ['id' => $id, 'method' => $method] = $message;
        $params = (array) ($message['params'] ?? []);
        $version = $params['_meta'][self::VERSION_FIELD] ?? null;
        $modern = $version !== null;

        if ($modern) {
            if ($version !== self::NOW) {
                return $this->error($id, -32022, 'Unsupported protocol version', 400, ['supported' => [self::NOW, ...self::BEFORE], 'requested' => $version]);
            }

            if ($request->header('MCP-Protocol-Version') !== $version || $request->header('Mcp-Method') !== $method
                || ($method === 'tools/call' && $request->header('Mcp-Name') !== ($params['name'] ?? null))) {
                return $this->error($id, -32020, 'Header mismatch', 400);
            }
        }

        $access = new Access($request->user() ?? auth()->user());
        $server = ['name' => (string) config('app.name'), 'version' => '1.0.0'];
        $about = 'Tools for working on the content of this website. What you can do depends on whose key this is. Changes are logged and can be undone. Read before you change, and publish only when asked to.';

        switch ($method) {
            case 'initialize':
                $asked = $params['protocolVersion'] ?? null;

                return $this->result($id, ['protocolVersion' => in_array($asked, self::BEFORE, true) ? $asked : self::BEFORE[0],
                    'capabilities' => ['tools' => (object) []], 'serverInfo' => $server, 'instructions' => $about]);

            case 'server/discover':
                return $this->result($id, ['supportedVersions' => [self::NOW], 'capabilities' => ['tools' => (object) []],
                    'instructions' => $about, 'ttlMs' => 300000, 'cacheScope' => 'private'], true, $server);

            case 'ping':
                return $this->result($id, [], $modern);

            case 'tools/list':
                return $this->result($id, ['tools' => $access->tools()] + ($modern ? ['ttlMs' => 300000, 'cacheScope' => 'private'] : []), $modern);

            case 'tools/call':
                $name = (string) ($params['name'] ?? '');

                if (! $access->knows($name)) {
                    return $this->error($id, -32602, "Unknown tool: $name", 200);
                }

                return $this->result($id, $this->call($access, $name, (array) ($params['arguments'] ?? []), $request), $modern);

            default:
                return $this->error($id, -32601, 'Method not found', $modern ? 404 : 200);
        }
    }

    private function call(Access $access, string $name, array $input, Request $request): array
    {
        try {
            $answer = $access->run($name, $input, $request->attributes->get('api_key')->name);
            $failed = false;
        } catch (Throwable $e) {
            // A refusal or a mistake in what was asked is told to the AI. Anything else is ours.
            $ours = ! $e instanceof RuntimeException || $e instanceof QueryException;

            if ($ours) {
                report($e);
            }

            $answer = ['error' => $ours ? 'That could not be done.' : $e->getMessage()];
            $failed = true;
        }

        return ['content' => [['type' => 'text', 'text' => json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]], 'isError' => $failed];
    }

    private function result(mixed $id, array $result, bool $modern = false, ?array $server = null)
    {
        if ($modern) {
            $result = ['resultType' => 'complete'] + $result;
        }

        if ($server) {
            $result['_meta'] = ['io.modelcontextprotocol/serverInfo' => $server];
        }

        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => (object) $result]);
    }

    private function error(mixed $id, int $code, string $message, int $status, ?array $data = null)
    {
        return response()->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => array_filter(['code' => $code, 'message' => $message, 'data' => $data])], $status);
    }
}
