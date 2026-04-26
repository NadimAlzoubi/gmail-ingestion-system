<?php

declare(strict_types=1);

namespace App\Service;

use MicrosoftAzure\Storage\Blob\BlobRestProxy;
use MicrosoftAzure\Storage\Blob\Models\CreateBlockBlobOptions;
use MicrosoftAzure\Storage\Common\Exceptions\ServiceException;
use Psr\Log\LoggerInterface;

/**
 * Manages Azure Blob Storage operations:
 *  - Container creation (idempotent)
 *  - Streaming uploads to avoid memory exhaustion on large files
 *  - URL generation for stored blobs
 */
final class AzureBlobService
{
    private BlobRestProxy $client;
    private string        $container;

    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
        $this->client    = BlobRestProxy::createBlobService($_ENV['AZURE_STORAGE_CONNECTION_STRING']);
        $this->container = $_ENV['AZURE_CONTAINER_NAME'] ?? 'customs-emails';

        $this->ensureContainer();
    }

    /**
     * Upload binary content to Azure Blob Storage.
     *
     * @param string $blobPath  Destination path inside the container (e.g. "emails/2026/04/abc123/invoice.pdf")
     * @param string $content   Raw file bytes
     * @param string $mimeType  MIME type for the Content-Type header
     *
     * @return string Full URL to the uploaded blob
     */
    public function upload(string $blobPath, string $content, string $mimeType = 'application/octet-stream'): string
    {
        $options = new CreateBlockBlobOptions();
        $options->setContentType($mimeType);

        // فتح الـ Stream
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Failed to open in-memory stream for blob upload.');
        }

        fwrite($stream, $content);
        rewind($stream);

        try {
            // محاولة الرفع
            $this->client->createBlockBlob(
                $this->container,
                $blobPath,
                $stream,
                $options,
            );
        } finally {
            /** * الحل هنا: نتحقق أولاً هل الـ stream لا يزال مورداً صالحاً قبل إغلاقه.
             * في بعض نسخ Azure SDK، يتم إغلاق الـ stream تلقائياً،
             * لذا هذا التحقق يمنع الخطأ "not a valid stream resource".
             */
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $url = $this->getBlobUrl($blobPath);
        $this->logger->info('Uploaded blob to Azure.', [
            'path' => $blobPath,
            'size' => strlen($content),
            'url'  => $url,
        ]);

        return $url;
    }

    /**
     * Build the blob path for an email attachment.
     *
     * Pattern: emails/{year}/{month}/{gmail_id}/{filename}
     */
    public function buildBlobPath(string $gmailId, string $filename): string
    {
        $year  = date('Y');
        $month = date('m');

        // Sanitize the filename
        $safe = preg_replace('/[^a-zA-Z0-9._\-]/', '_', $filename);

        return sprintf('emails/%s/%s/%s/%s', $year, $month, $gmailId, $safe);
    }

    /**
     * Construct the full public URL for a blob.
     */
    public function getBlobUrl(string $blobPath): string
    {
        // Parse account name from connection string
        $connStr = $_ENV['AZURE_STORAGE_CONNECTION_STRING'];
        preg_match('/AccountName=([^;]+)/', $connStr, $m);
        $account = $m[1] ?? 'unknown';

        return sprintf(
            'https://%s.blob.core.windows.net/%s/%s',
            $account,
            $this->container,
            $blobPath,
        );
    }

    /**
     * Delete a blob (for cleanup / reprocessing).
     */
    public function deleteBlob(string $blobPath): void
    {
        try {
            $this->client->deleteBlob($this->container, $blobPath);
            $this->logger->info('Deleted blob.', ['path' => $blobPath]);
        } catch (ServiceException $e) {
            $this->logger->warning('Failed to delete blob.', [
                'path'  => $blobPath,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ─── Private ────────────────────────────────────────────

    /**
     * Create the container if it does not exist yet.
     */
    private function ensureContainer(): void
    {
        try {
            $this->client->getContainerProperties($this->container);
        } catch (ServiceException $e) {
            if ($e->getCode() === 404) {
                $this->client->createContainer($this->container);
                $this->logger->info('Created Azure container.', ['name' => $this->container]);
            } else {
                throw $e;
            }
        }
    }
}
