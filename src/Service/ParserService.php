<?php

declare(strict_types=1);

namespace App\Service;

use Psr\Log\LoggerInterface;

/**
 * Extracts structured customs data from email bodies and subjects
 * using configurable Regex patterns.
 *
 * Fields extracted:
 *  - Request ID   (REQ_\d+)
 *  - Job Number
 *  - Agent Name
 *  - Importer Name
 *  - Consignee
 *  - Shipper
 */
final class ParserService
{
    /**
     * Each pattern maps a field name to an ordered list of regex alternatives.
     * The first match wins. Patterns are case-insensitive by default.
     */
    private const PATTERNS = [
        'request_id' => [
            '/\bREQ[_\-]?\s*(\d{3,})\b/i',                          // REQ_12345 / REQ-12345 / REQ 12345
            '/Request\s*(?:ID|No\.?|Number|#)\s*[:\-]?\s*(REQ[_\-]?\d+)/i',
            '/Request\s*(?:ID|No\.?|Number|#)\s*[:\-]?\s*(\d{4,})/i',
        ],
        'job_number' => [
            '/Job\s*(?:No\.?|Number|#)\s*[:\-]?\s*([A-Z0-9\-\/]{3,})/i',
            '/\bJOB[_\-]?\s*([A-Z0-9\-\/]{3,})/i',
            '/Reference\s*(?:No\.?|Number|#)\s*[:\-]?\s*([A-Z0-9\-\/]{3,})/i',
        ],
        'agent_name' => [
            '/Agent\s*(?:Name)?\s*[:\-]?\s*(.+)/i',
            '/Clearing\s*Agent\s*[:\-]?\s*(.+)/i',
            '/Broker\s*(?:Name)?\s*[:\-]?\s*(.+)/i',
        ],
        'importer_name' => [
            '/Importer\s*(?:Name)?\s*[:\-]?\s*(.+)/i',
            '/Import(?:ing)?\s*(?:Company|Party)\s*[:\-]?\s*(.+)/i',
        ],
        'consignee' => [
            '/Consignee\s*(?:Name)?\s*[:\-]?\s*(.+)/i',
            '/Notify\s*Party\s*[:\-]?\s*(.+)/i',
        ],
        'shipper' => [
            '/Shipper\s*(?:Name)?\s*[:\-]?\s*(.+)/i',
            '/Exporter\s*(?:Name)?\s*[:\-]?\s*(.+)/i',
            '/Sender\s*(?:Name)?\s*[:\-]?\s*(.+)/i',
        ],
    ];

    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Parse the email body (and optionally subject) into a structured array.
     *
     * @return array{
     *     request_id: ?string,
     *     job_number: ?string,
     *     agent_name: ?string,
     *     importer_name: ?string,
     *     consignee: ?string,
     *     shipper: ?string,
     * }
     */
    public function parse(string $body, string $subject = ''): array
    {
        // Combine subject + body so patterns can match either
        $text = $subject . "\n" . $body;

        // Normalise whitespace but keep newlines (some patterns rely on line boundaries)
        $text = preg_replace('/\r\n?/', "\n", $text) ?? $text;

        $result = [];

        foreach (self::PATTERNS as $field => $alternatives) {
            $result[$field] = $this->firstMatch($field, $alternatives, $text);
        }

        // Special normalisation for request_id — ensure it has the REQ_ prefix
        if ($result['request_id'] !== null && !str_starts_with(strtoupper($result['request_id']), 'REQ')) {
            $result['request_id'] = 'REQ_' . $result['request_id'];
        }

        $matched = count(array_filter($result));
        $this->logger->debug('Parsed email body.', [
            'fields_matched' => $matched,
            'fields'         => $result,
        ]);

        return $result;
    }

    /**
     * Try each regex alternative in order. Return the first captured group that matches.
     */
    private function firstMatch(string $field, array $patterns, string $text): ?string
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m) === 1 && isset($m[1])) {
                $value = $this->sanitize($m[1]);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * Clean up an extracted value:
     *  - trim whitespace and trailing punctuation
     *  - strip HTML tags
     *  - collapse multiple spaces
     */
    private function sanitize(string $value): string
    {
        $value = strip_tags($value);
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;
        $value = trim($value, " \t\n\r\0\x0B.,;:");

        return $value;
    }
}
