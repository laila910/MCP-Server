<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Exception\ToolCallException;
use Mcp\Server\Server;
use Mcp\Server\Session\InMemorySessionStore;
use Mcp\Server\Transport\StdioTransport;

/**
 * Calls a project's API with GET only, and turns every kind of failure
 * into a clear message for Claude.
 */
final class ApiClient
{
    private const TIMEOUT_SECONDS  = 15;
    private const MAX_RESULT_CHARS = 60000; // keep Claude's context from being flooded

    public function get(string $project, array $config, string $path): array
    {
        // 1) Build the URL from the base URL in docker-compose.yml
        $baseUrl = getenv($config['base_url_env']) ?: '';
        if ($baseUrl === '') {
            throw new ToolCallException("{$config['base_url_env']} is not set in docker-compose.yml for project \"{$project}\".");
        }
        $url = rtrim($baseUrl, '/') . '/' . ltrim($path, '/');

        // 2) Headers (+ optional Bearer token from an env var)
        $headers = ['Accept: application/json'];
        if (!empty($config['token_env'])) {
            $token = getenv($config['token_env']) ?: '';
            if ($token === '') {
                throw new ToolCallException("{$config['token_env']} is not set in docker-compose.yml for project \"{$project}\".");
            }
            $headers[] = 'Authorization: Bearer ' . $token;
        }

        // 3) GET request with timeouts (never POST/PUT/DELETE)
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPGET        => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $raw      = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            throw new ToolCallException("Could not reach {$project} API at {$url}: {$curlErr}. Is the project running?");
        }

        // 4) Must be JSON (a 200 with an HTML page is still a failure)
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $start = mb_substr(trim($raw), 0, 150);
            throw new ToolCallException("{$project} API returned HTTP {$httpCode} but not JSON. Start of response: {$start}");
        }

        // 5) Errors: by HTTP status, or Laravel-style "success": false inside the body
        if ($httpCode >= 400 || (isset($data['success']) && $data['success'] === false)) {
            $msg = $data['error']['message'] ?? $data['message'] ?? 'Unknown error';
            throw new ToolCallException("{$project} API error (HTTP {$httpCode}): {$msg}");
        }

        // 6) Optional: strip HTML from every text value (Drupal often wraps values in tags)
        if (!empty($config['strip_html'])) {
            $data = self::cleanHtml($data);
        }

        // 7) Very large responses: return a cut-down preview instead of everything
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (mb_strlen($json) > self::MAX_RESULT_CHARS) {
            return [
                'truncated' => true,
                'note'      => 'Response was too large; showing only the first part.',
                'preview'   => mb_substr($json, 0, self::MAX_RESULT_CHARS),
            ];
        }

        return $data;
    }

    /** Recursively turn "<p>Text &amp; more</p>\n" into "Text & more". */
    private static function cleanHtml(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map([self::class, 'cleanHtml'], $value);
        }
        if (is_string($value)) {
            $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return trim(preg_replace('/\s+/u', ' ', $text));
        }
        return $value;
    }
}

// ---- Build one tool per endpoint from config/apis.php ----

$projects = require __DIR__ . '/config/apis.php';
$client   = new ApiClient();
$readOnly = new ToolAnnotations(readOnlyHint: true, destructiveHint: false, idempotentHint: true);

$builder = Server::builder()
    ->setServerInfo('General Server', '1.2.1')
    // STDIO keeps one connection open for hours: don't let the session expire after the SDK's default 1 hour idle
    ->setSession(new InMemorySessionStore(ttl: 31536000));

foreach ($projects as $project => $config) {
    foreach ($config['endpoints'] as $name => $endpoint) {
        $toolName = "{$project}_{$name}";            // e.g. nawafth_list_centers
        $path     = $endpoint['path'];

        $builder->addTool(
            static fn (): array => $client->get($project, $config, $path),
            $toolName,
            description: "[{$config['label']}] {$endpoint['description']}"
                . (!empty($config['note']) ? ' ' . $config['note'] : '')
                . " (GET {$path}, read-only)",
            annotations: $readOnly,
        );

        // Optional: also offer this endpoint as a RESOURCE the user can attach to a chat
        if (!empty($endpoint['resource'])) {
            $builder->addResource(
                static fn (): string => json_encode(
                    $client->get($project, $config, $path),
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ),
                $endpoint['resource'],                       // e.g. tomoh://faq
                name: $toolName,
                title: $endpoint['resource_title'] ?? $toolName,
                description: "[{$config['label']}] {$endpoint['description']}",
                mimeType: 'application/json',
            );
        }
    }
}

exit($builder->build()->run(new StdioTransport()));
