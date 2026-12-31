<?php

/**
 * Projects and endpoints for the general MCP server.
 *
 * Each project becomes a group of tools named "<project>_<endpoint>".
 * Only GET requests are made - these tools can never change data.
 *
 * To add a project later:
 *   1. add its base URL to docker-compose.yml (environment)
 *   2. add a block here
 *   3. restart Claude Desktop
 *
 * Optional per endpoint: 'resource' => 'project://name' also offers it as an
 * MCP resource (attached by the user), next to the tool (called by Claude).
 */

return [
    'nawafth' => [
        'label'        => 'Nawafth - capabilities building (Laravel)',
        'base_url_env' => 'NAWAFTH_BASE_URL',   // set in docker-compose.yml
        'token_env'    => null,                 // these endpoints need no token; put an env var name here if one ever does
        'endpoints'    => [
            'list_centers' => [
                'path'        => '/monshaat/centers',
                'description' => 'List the Monshaat centers, including whether online sessions are available.',
            ],
            'list_cancel_reasons' => [
                'path'        => '/monshaat/cancel/reasons',
                'description' => 'List the reasons a booking/session can be cancelled, with who each reason applies to.',
            ],
            'get_session_alert_config' => [
                'path'        => '/dashboard/session-alerts/config',
                'description' => 'Get the session alert settings: reminders, intervals, minimum advance booking time and message.',
            ],
            'list_common_questions' => [
                'path'        => '/dashboard/common-questions',
                'description' => 'List the common questions (FAQ) shown in the dashboard.',
            ],
            'get_dashboard_settings' => [
                'path'        => '/dashboard/settings',
                'description' => 'Get the general dashboard settings.',
            ],
        ],
    ],

    'tomoh' => [
        'label'        => 'Tomoh website (Drupal 11) - public content only',
        'base_url_env' => 'TOMOH_BASE_URL',     // set in docker-compose.yml
        'token_env'    => null,                 // public content: no login, no token
        'strip_html'   => true,                 // Drupal wraps values in HTML; return clean text
        'note'         => 'Returns up to 20 published items, newest first, each with title, id, type, date and summary (summary may be empty). '
                        . 'FAQ items also have field_faq, which holds each question with its full answer. '
                        . 'Item pages are at http://localhost:8888/node/{id}: these are on the user\'s own computer, '
                        . 'so give them to the user as links to open, and do not try to open them yourself.',
        'endpoints'    => [
            'list_public_content' => [
                'path'        => '/public-content?_format=json',
                'description' => 'Latest public content of all 7 public types: news, general news, FAQ, knowledge base articles, events and activities, success stories and success partners.',
            ],
            'list_news' => [
                'path'        => '/public-content/news?_format=json',
                'description' => 'Latest news items.',
            ],
            'list_general_news' => [
                'path'        => '/public-content/general_news?_format=json',
                'description' => 'Latest general news items.',
            ],
            'list_faq' => [
                'path'        => '/public-content/faq?_format=json',
                'description' => 'Frequently asked questions (FAQ) published on the website.',
                'resource'       => 'tomoh://faq',          // also attachable as a resource
                'resource_title' => 'Tomoh FAQ',
            ],
            'list_knowledge_base_articles' => [
                'path'        => '/public-content/knowledge_base_article?_format=json',
                'description' => 'Knowledge base articles.',
                'resource'       => 'tomoh://knowledge-base',
                'resource_title' => 'Tomoh knowledge base',
            ],
            'list_events_and_activities' => [
                'path'        => '/public-content/event_and_activities?_format=json',
                'description' => 'Events and activities.',
            ],
            'list_success_stories' => [
                'path'        => '/public-content/success_story?_format=json',
                'description' => 'Success stories.',
            ],
            'list_success_partners' => [
                'path'        => '/public-content/success_partners?_format=json',
                'description' => 'Success partners.',
            ],
        ],
    ],
];
