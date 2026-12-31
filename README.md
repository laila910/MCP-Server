# General MCP Server

A read-only [Model Context Protocol](https://modelcontextprotocol.io) (MCP) server, written in PHP, that gives AI assistants such as Claude access to the APIs of several projects through one connection.

Each API endpoint is described in a single configuration file and becomes an MCP tool automatically. Adding an endpoint requires no new server code.

## Features

- **Multiple projects, one server:** tools are grouped by project and named `<project>_<endpoint>`.
- **Read-only:** the server only sends `GET` requests.
- **Configuration-driven:** projects and endpoints are defined in `config/apis.php`.
- **Tools and resources:** selected endpoints are also offered as resources that users can attach to a chat.
- **Clear errors:** connection failures, non-JSON responses and API errors are returned as readable messages.
- **Clean, bounded output:** HTML can be stripped per project, and responses over 60,000 characters are shortened to a preview.
- **Test client included:** `client.php` lists and calls tools from the command line.

## How it works

```text
MCP client (e.g. Claude Desktop)
        │  STDIO
        ▼
server.php  ◄── config/apis.php (projects and endpoints)
        │  HTTP GET
        ▼
Project APIs (Nawafth, Tomoh)
```

The MCP client starts `server.php` inside the Docker container and communicates with it over standard input and output. The server does not expose a network port.

## Requirements

- Docker with Docker Compose
- Git
- The project APIs you want to query, running and reachable from the container

PHP 8.3 and Composer are included in the Docker image.

## Getting started

### 1. Clone the repository

```bash
git clone https://github.com/laila910/MCP-Server.git
cd MCP-Server
```

### 2. Check the API addresses

The base URLs are set in `docker-compose.yml`:

| Variable | Default | Project |
| --- | --- | --- |
| `NAWAFTH_BASE_URL` | `http://host.docker.internal:8080/api` | Nawafth (Laravel) |
| `TOMOH_BASE_URL` | `http://host.docker.internal:8888/api` | Tomoh website (Drupal 11) |

`host.docker.internal` refers to your own computer from inside the container.

### 3. Start the container and install dependencies

```bash
docker compose up -d --build
docker compose exec mcp composer install
```

Dependencies only need to be installed once, and again whenever `composer.lock` changes.

### 4. Verify the server

```bash
docker exec general-mcp php client.php
```

The output should begin with `Connected to: General Server` and list 13 tools and 2 resources. This step works even when the project APIs are not running.

## Connect to Claude Desktop

Add the server to `claude_desktop_config.json`, which you can open from **Settings > Developer > Edit Config**:

```json
{
  "mcpServers": {
    "general": {
      "command": "docker",
      "args": ["exec", "-i", "general-mcp", "php", "server.php"]
    }
  }
}
```

Restart Claude Desktop. The `general-mcp` container must be running.

## Command-line client

```bash
# List all tools and resources
docker exec general-mcp php client.php

# Call a tool
docker exec general-mcp php client.php tomoh_list_faq

# Read a resource
docker exec general-mcp php client.php --read tomoh://faq
```

## Available tools

### Nawafth

| Tool | Description |
| --- | --- |
| `nawafth_list_centers` | Monshaat centers, including online session availability |
| `nawafth_list_cancel_reasons` | Reasons a booking or session can be cancelled |
| `nawafth_get_session_alert_config` | Session alert settings |
| `nawafth_list_common_questions` | Common questions shown in the dashboard |
| `nawafth_get_dashboard_settings` | General dashboard settings |

### Tomoh

| Tool | Description |
| --- | --- |
| `tomoh_list_public_content` | Latest content of all public types |
| `tomoh_list_news` | Latest news |
| `tomoh_list_general_news` | Latest general news |
| `tomoh_list_faq` | Frequently asked questions |
| `tomoh_list_knowledge_base_articles` | Knowledge base articles |
| `tomoh_list_events_and_activities` | Events and activities |
| `tomoh_list_success_stories` | Success stories |
| `tomoh_list_success_partners` | Success partners |

### Resources

| URI | Content |
| --- | --- |
| `tomoh://faq` | Tomoh FAQ |
| `tomoh://knowledge-base` | Tomoh knowledge base |

## Adding a project

1. Add its base URL to `environment` in `docker-compose.yml`:

   ```yaml
   MYPROJECT_BASE_URL: "http://host.docker.internal:9000/api"
   ```

2. Add a block to the array in `config/apis.php`:

   ```php
   'myproject' => [
       'label'        => 'My project',
       'base_url_env' => 'MYPROJECT_BASE_URL',
       'token_env'    => null,
       'endpoints'    => [
           'list_items' => [
               'path'        => '/items',
               'description' => 'List all items.',
           ],
       ],
   ],
   ```

3. Run `docker compose up -d` to apply the new variable, then restart Claude Desktop.

Optional settings:

| Setting | Level | Purpose |
| --- | --- | --- |
| `token_env` | Project | Name of the environment variable that holds a Bearer token |
| `strip_html` | Project | Set to `true` to remove HTML from responses |
| `note` | Project | Extra guidance added to every tool description |
| `resource` | Endpoint | URI that also offers the endpoint as a resource |
| `resource_title` | Endpoint | Display title of the resource |

Do not commit real tokens to the repository.

## Project structure

```text
├── config/
│   └── apis.php          # Projects and endpoints
├── client.php            # Command-line test client
├── server.php            # MCP server
├── composer.json         # PHP dependencies
├── composer.lock
├── docker-compose.yml    # Container and base URLs
└── Dockerfile            # PHP 8.3 CLI with Composer
```

## Troubleshooting

| Problem | Solution |
| --- | --- |
| `container ... is not running` | Run `docker compose up -d`. |
| `vendor/autoload.php` not found | Run `docker compose exec mcp composer install`. |
| `Could not reach ... API` | Start the project's API and check its base URL and port. |
| `..._BASE_URL is not set` | Add the variable to `docker-compose.yml`, then run `docker compose up -d`. |
| Tools missing in Claude Desktop | Check that the container is running, then restart Claude Desktop. |

## Built with

- [PHP 8.3](https://www.php.net)
- [MCP PHP SDK](https://github.com/modelcontextprotocol/php-sdk)
- [Docker](https://www.docker.com)
