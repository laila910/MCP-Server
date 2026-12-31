<?php

/**
 * A small, generic MCP client in PHP: works with any of our STDIO servers.
 *
 * It does what Claude Desktop's built-in client does: start the server, handshake,
 * list what it offers, then (optionally) call one tool or read one resource.
 *
 * Copy it next to a server.php and run it in that server's container:
 *
 *   php client.php                                 list tools and resources
 *   php client.php <tool>                          call a tool with no arguments
 *   php client.php <tool> '{"key":"value"}'        call a tool with JSON arguments
 *   php client.php --read <uri>                    read a resource
 *
 * Examples:
 *   docker exec general-mcp   php client.php tomoh_list_faq
 *   docker exec general-mcp   php client.php --read tomoh://faq
 *   docker exec mcp-posts-php php client.php list_posts '{"status":"all","limit":5}'
 */

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Mcp\Client\Client;
use Mcp\Client\Transport\StdioTransport;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Content\TextResourceContents;

/** Print text; if it is JSON, print it indented with readable Arabic. */
function show(string $text): void
{
    $data = json_decode($text, true);
    echo is_array($data)
        ? json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        : $text;
    echo "\n";
}

// ---- Read the command line ----
$args   = array_slice($argv, 1);
$read   = null;   // resource URI to read
$tool   = null;   // tool to call
$params = [];     // tool arguments

if (($args[0] ?? null) === '--read') {
    $read = $args[1] ?? null;
    if ($read === null) {
        fwrite(STDERR, "Usage: php client.php --read <uri>\n");
        exit(2);
    }
} elseif (isset($args[0])) {
    $tool = $args[0];
    if (isset($args[1])) {
        $params = json_decode($args[1], true);
        if (!is_array($params)) {
            fwrite(STDERR, "The arguments must be a JSON object, e.g. '{\"limit\":5}'\n");
            exit(2);
        }
    }
}

// ---- 1) Build the client and 2) the transport (start server.php over STDIO) ----
$client = Client::builder()
    ->setClientInfo('My PHP client', '1.1.0')
    ->setInitTimeout(30)
    ->setRequestTimeout(60)
    ->build();

$transport = new StdioTransport(command: 'php', args: [__DIR__ . '/server.php']);

$status = 0;

try {
    // ---- 3) Connect: start the process + initialize + notifications/initialized ----
    $client->connect($transport);
    $info = $client->getServerInfo();
    echo "Connected to: {$info?->name} {$info?->version}\n\n";

    if ($tool !== null) {
        // ---- tools/call ----
        echo "Calling {$tool}" . ($params ? ' ' . json_encode($params, JSON_UNESCAPED_UNICODE) : '') . "...\n";
        $result = $client->callTool($tool, $params);
        if ($result->isError) {
            echo "Tool returned an error:\n";
            $status = 1;
        }
        foreach ($result->content as $content) {
            if ($content instanceof TextContent) {
                show($content->text);
            }
        }
    } elseif ($read !== null) {
        // ---- resources/read ----
        echo "Reading {$read}...\n";
        foreach ($client->readResource($read)->contents as $content) {
            if ($content instanceof TextResourceContents) {
                show($content->text);
            }
        }
    } else {
        // ---- tools/list and resources/list ----
        $tools = $client->listTools()->tools;
        echo count($tools) . " tools:\n";
        foreach ($tools as $t) {
            echo "  - {$t->name}\n";
        }

        // Only ask for resources if the server says it has them (blog-posts has none)
        if ($client->getServerCapabilities()?->resources) {
            try {
                $resources = $client->listResources()->resources;
                echo "\n" . count($resources) . " resources:\n";
                foreach ($resources as $r) {
                    echo "  - {$r->uri}" . ($r->title ? "  ({$r->title})" : '') . "\n";
                }
            } catch (\Throwable $e) {
                echo "\nResources: none ({$e->getMessage()})\n";
            }
        } else {
            echo "\nResources: none (this server offers tools only)\n";
        }
        echo "\nTry: php client.php <tool> '{\"key\":\"value\"}'   or   php client.php --read <uri>\n";
    }
} catch (\Throwable $e) {
    echo 'Error: ' . $e->getMessage() . "\n";
    $status = 1;
} finally {
    // ---- Close the connection and stop the server process ----
    $client->disconnect();
}

exit($status);
