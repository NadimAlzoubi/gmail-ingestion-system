<?php

declare(strict_types=1);

namespace App\Service;

use Google\Client as GoogleClient;
use Google\Service\Gmail;
use Google\Service\Gmail\Message;
use Google\Service\Gmail\MessagePart;
use Psr\Log\LoggerInterface;

/**
 * Handles all Gmail API interactions:
 *  - OAuth2 authentication via refresh token
 *  - Listing messages filtered by sender
 *  - Fetching full message payloads
 *  - Downloading base64-encoded attachments as streams
 */
final class GmailService
{
    private const USER_ID   = 'me';
    // private const SENDER    = 'adcustoms.gov.ae';
    private const SENDER    = 'nadim.pro';
    private const PAGE_SIZE = 50;

    private Gmail $gmail;

    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
        $client = new GoogleClient();
        $client->setClientId($_ENV['GMAIL_CLIENT_ID']);
        $client->setClientSecret($_ENV['GMAIL_CLIENT_SECRET']);
        $client->addScope(Gmail::GMAIL_READONLY);
        $client->setAccessType('offline');

        $client->fetchAccessTokenWithRefreshToken($_ENV['GMAIL_REFRESH_TOKEN']);

        $token = $client->getAccessToken();
        if (isset($token['error'])) {
            throw new \RuntimeException('Gmail OAuth2 failed: ' . ($token['error_description'] ?? $token['error']));
        }

        $this->gmail = new Gmail($client);
        $this->logger->info('Gmail API client authenticated successfully.');
    }

    /**
     * List unread message IDs from the customs sender.
     *
     * @return string[] Gmail message IDs
     */
    public function listNewMessageIds(int $maxResults = self::PAGE_SIZE): array
    {
        $ids       = [];
        $pageToken = null;
        $query     = sprintf('from:%s newer_than:1d', self::SENDER);
        // $query     = sprintf('from:%s', self::SENDER);

        do {
            $params = [
                'q'          => $query,
                'maxResults' => $maxResults,
            ];
            if ($pageToken !== null) {
                $params['pageToken'] = $pageToken;
            }

            $response  = $this->gmail->users_messages->listUsersMessages(self::USER_ID, $params);
            $messages  = $response->getMessages() ?? [];

            foreach ($messages as $msg) {
                $ids[] = $msg->getId();
            }

            $pageToken = $response->getNextPageToken();
        } while ($pageToken !== null);

        $this->logger->info('Fetched message IDs from Gmail.', ['count' => count($ids)]);
        return $ids;
    }

    /**
     * Retrieve the full message payload.
     */
    public function getMessage(string $messageId): Message
    {
        return $this->gmail->users_messages->get(
            self::USER_ID,
            $messageId,
            ['format' => 'full'],
        );
    }

    /**
     * Extract sender, subject, date, and decoded body from a Message.
     *
     * @return array{sender: string, subject: string, date: string, body: string}
     */
    public function extractMetadata(Message $message): array
    {
        $headers = $message->getPayload()?->getHeaders() ?? [];
        $meta    = ['sender' => '', 'subject' => '', 'date' => '', 'body' => ''];

        foreach ($headers as $header) {
            match (strtolower($header->getName())) {
                'from'    => $meta['sender']  = $header->getValue(),
                'subject' => $meta['subject'] = $header->getValue(),
                'date'    => $meta['date']    = $header->getValue(),
                default   => null,
            };
        }

        $meta['body'] = $this->decodeBody($message->getPayload());
        return $meta;
    }

    /**
     * List attachments in a message.
     *
     * @return array<array{partId: string, filename: string, mimeType: string, size: int, attachmentId: string}>
     */
    public function listAttachments(Message $message): array
    {
        $attachments = [];
        $this->walkParts($message->getPayload(), $attachments);
        return $attachments;
    }

    /**
     * Download a single attachment's raw bytes.
     * Returns binary string — caller should stream it to storage.
     */
    public function downloadAttachment(string $messageId, string $attachmentId): string
    {
        $attachment = $this->gmail->users_messages_attachments->get(
            self::USER_ID,
            $messageId,
            $attachmentId,
        );

        $data = $attachment->getData();
        // Gmail uses URL-safe base64
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        if ($decoded === false) {
            throw new \RuntimeException("Failed to decode attachment {$attachmentId}");
        }

        return $decoded;
    }

    // ─── Private helpers ────────────────────────────────────

    /**
     * Recursively decode the message body (prefers text/plain, falls back to text/html).
     */
    private function decodeBody(?MessagePart $payload): string
    {
        if ($payload === null) {
            return '';
        }

        // Single-part message
        $body = $payload->getBody();
        if ($body !== null && $body->getSize() > 0 && $body->getData() !== null) {
            $mime = strtolower($payload->getMimeType() ?? '');
            if (str_contains($mime, 'text/plain') || str_contains($mime, 'text/html')) {
                return $this->safeDecode($body->getData());
            }
        }

        // Multipart — prefer plain text
        $parts     = $payload->getParts() ?? [];
        $plainText = '';
        $htmlText  = '';

        foreach ($parts as $part) {
            $mime     = strtolower($part->getMimeType() ?? '');
            $partBody = $part->getBody();

            if ($partBody !== null && $partBody->getData() !== null) {
                if (str_contains($mime, 'text/plain')) {
                    $plainText = $this->safeDecode($partBody->getData());
                } elseif (str_contains($mime, 'text/html')) {
                    $htmlText = $this->safeDecode($partBody->getData());
                }
            }

            // Nested multipart
            if (!empty($part->getParts())) {
                $nested = $this->decodeBody($part);
                if ($nested !== '' && $plainText === '') {
                    $plainText = $nested;
                }
            }
        }

        return $plainText !== '' ? $plainText : strip_tags($htmlText);
    }

    private function safeDecode(string $data): string
    {
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded !== false ? $decoded : '';
    }

    /**
     * Recursively collect attachment metadata from message parts.
     */
    private function walkParts(?MessagePart $part, array &$attachments): void
    {
        if ($part === null) {
            return;
        }

        $body = $part->getBody();
        if (
            $part->getFilename() !== null
            && $part->getFilename() !== ''
            && $body !== null
            && $body->getAttachmentId() !== null
        ) {
            $attachments[] = [
                'partId'       => $part->getPartId() ?? '',
                'filename'     => $part->getFilename(),
                'mimeType'     => $part->getMimeType() ?? 'application/octet-stream',
                'size'         => $body->getSize() ?? 0,
                'attachmentId' => $body->getAttachmentId(),
            ];
        }

        foreach ($part->getParts() ?? [] as $child) {
            $this->walkParts($child, $attachments);
        }
    }
}
