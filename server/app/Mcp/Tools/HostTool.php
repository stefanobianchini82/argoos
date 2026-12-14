<?php

namespace App\Mcp\Tools;

use App\Models\Host;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Str;
use Laravel\Mcp\Server\Tool;

/**
 * Base class for tools that target a single host, identified by id or label.
 */
abstract class HostTool extends Tool
{
    protected function hostSchema(JsonSchema $schema): Type
    {
        return $schema->string()
            ->description('Host numeric id or exact label (as returned by list-hosts).')
            ->required();
    }

    /**
     * @return Host|string Host on success, error message otherwise.
     */
    protected function resolveHost(mixed $identifier): Host|string
    {
        $identifier = trim((string) $identifier);

        if ($identifier === '') {
            return 'The "host" argument is required.';
        }

        if (ctype_digit($identifier) && ($host = Host::find((int) $identifier)) !== null) {
            return $host;
        }

        $matches = Host::where('label', $identifier)->limit(2)->get();

        return match ($matches->count()) {
            1       => $matches->first(),
            0       => "Host \"{$identifier}\" not found. Use list-hosts to see available hosts.",
            default => "Label \"{$identifier}\" matches multiple hosts; use the numeric id instead.",
        };
    }

    protected function hostSummary(Host $host): array
    {
        return [
            'id'           => $host->id,
            'label'        => self::text($host->label),
            'online'       => $host->isOnline(),
            'last_seen_at' => $host->last_seen_at?->toIso8601String(),
        ];
    }

    /**
     * Free-text values come from agents or users and are passed to an LLM:
     * cap their length to limit prompt-injection payloads.
     */
    protected static function text(?string $value, int $max = 200): ?string
    {
        return $value === null ? null : Str::limit($value, $max);
    }

    /**
     * Strip credentials (user:pass@), query string and fragment from a URL,
     * so secrets embedded in monitored URLs never reach the MCP client.
     */
    protected static function redactUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false || ! isset($parts['host'])) {
            return '[redacted]';
        }

        return (isset($parts['scheme']) ? $parts['scheme'].'://' : '')
            .$parts['host']
            .(isset($parts['port']) ? ':'.$parts['port'] : '')
            .($parts['path'] ?? '');
    }

    protected static function percent(int|float|null $part, int|float|null $total): ?float
    {
        return $total > 0 ? round($part / $total * 100, 1) : null;
    }
}
