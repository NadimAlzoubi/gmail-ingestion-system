#!/usr/bin/env php
<?php

/**
 * ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
 * Ingestion Worker (CLI Optimized)
 * Run via cron:  * /5 * * * * /usr/bin/php /path/to/bin/worker.php
 * ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

use App\Service\GmailService;
use App\Service\AzureBlobService;
use App\Service\ParserService;
use App\Service\LoggerFactory;
use App\Repository\EmailRepository;

// مخرجات تجميلية للتيرمنال
const CLR_RESET = "\033[0m";
const CLR_GREEN = "\033[32m";
const CLR_RED   = "\033[31m";
const CLR_YELLOW = "\033[33m";
const CLR_CYAN  = "\033[36m";

echo CLR_CYAN . "═══ Ingestion Worker Starting ═══" . CLR_RESET . "\n";

// ─── Initialise services ────────────────────────────────────
$logger = LoggerFactory::create('worker');
$logger->info('═══ Ingestion worker started ═══');

/** @var \PDO $pdo */
$pdo = (require __DIR__ . '/../config/database.php')->getConnection();

$gmail  = new GmailService($logger);
$azure  = new AzureBlobService($logger);
$parser = new ParserService($logger);
$repo   = new EmailRepository($pdo, $logger);

// ─── Fetch & process ────────────────────────────────────────
$processedCount = 0;
$skippedCount   = 0;
$errorCount     = 0;

try {
    $messageIds = $gmail->listNewMessageIds();
    $totalMessages = count($messageIds);
    
    echo "[INFO] Found " . CLR_YELLOW . "$totalMessages" . CLR_RESET . " messages to evaluate.\n\n";
    $logger->info('Messages to evaluate.', ['count' => $totalMessages]);

    foreach ($messageIds as $index => $gmailId) {
        $currentPos = $index + 1;
        
        // التحقق من وجود الإيميل مسبقاً (Deduplication)
        if ($repo->exists($gmailId)) {
            $skippedCount++;
            echo CLR_YELLOW . "  [SKIP] " . CLR_RESET . "($currentPos/$totalMessages) ID: $gmailId (Already exists)\n";
            continue;
        }

        echo CLR_CYAN . "  [PROC] " . CLR_RESET . "($currentPos/$totalMessages) ID: $gmailId ... ";

        try {
            processMessage($gmailId, $gmail, $azure, $parser, $repo, $pdo, $logger);
            $processedCount++;
            echo CLR_GREEN . "DONE ✅" . CLR_RESET . "\n";
        } catch (\Throwable $e) {
            $errorCount++;
            echo CLR_RED . "FAILED ❌" . CLR_RESET . "\n";
            echo CLR_RED . "         Error: " . $e->getMessage() . CLR_RESET . "\n";
            
            $logger->error('Failed to process message.', [
                'gmail_id' => $gmailId,
                'error'    => $e->getMessage(),
            ]);

            // تسجيل الفشل في قاعدة البيانات للوحة التحكم
            try {
                $repo->insertEmail([
                    'gmail_message_id' => $gmailId,
                    'sender'           => 'unknown',
                    'status'           => 'failed',
                    'error_message'    => mb_substr($e->getMessage(), 0, 1000),
                ]);
            } catch (\Throwable) {
                // تجاهل خطأ قاعدة البيانات هنا
            }
        }
    }
} catch (\Throwable $e) {
    echo CLR_RED . "\n[CRITICAL] Fatal error: " . $e->getMessage() . CLR_RESET . "\n";
    $logger->critical('Worker encountered a fatal error.', [
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString(),
    ]);
    exit(1);
}

// ملخص نهائي
echo "\n" . CLR_CYAN . str_repeat("═", 40) . CLR_RESET . "\n";
echo "Worker Finished:\n";
echo " - Processed: " . CLR_GREEN . $processedCount . CLR_RESET . "\n";
echo " - Skipped:   " . CLR_YELLOW . $skippedCount . CLR_RESET . "\n";
echo " - Errors:    " . CLR_RED . $errorCount . CLR_RESET . "\n";
echo CLR_CYAN . str_repeat("═", 40) . CLR_RESET . "\n\n";

$logger->info('═══ Ingestion worker finished ═══', [
    'processed' => $processedCount,
    'skipped'   => $skippedCount,
    'errors'    => $errorCount,
]);

exit(0);

// ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━

/**
 * Process a single Gmail message end-to-end.
 */
function processMessage(
    string          $gmailId,
    GmailService    $gmail,
    AzureBlobService $azure,
    ParserService   $parser,
    EmailRepository $repo,
    \PDO            $pdo,
    \Psr\Log\LoggerInterface $logger,
): void {
    $message = $gmail->getMessage($gmailId);
    $meta    = $gmail->extractMetadata($message);

    $parsed = $parser->parse($meta['body'], $meta['subject']);

    $fieldsFound = count(array_filter($parsed));
    $status      = match (true) {
        $fieldsFound >= 3  => 'success',
        default            => 'partial',
    };

    $receivedAt = null;
    if ($meta['date'] !== '') {
        try {
            $receivedAt = (new \DateTimeImmutable($meta['date']))->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            $receivedAt = null;
        }
    }

    $pdo->beginTransaction();

    try {
        $emailId = $repo->insertEmail([
            'gmail_message_id' => $gmailId,
            'sender'           => $meta['sender'],
            'subject'          => $meta['subject'],
            'body'             => $meta['body'],
            'request_id'       => $parsed['request_id'],
            'job_number'       => $parsed['job_number'],
            'agent_name'       => $parsed['agent_name'],
            'importer_name'    => $parsed['importer_name'],
            'consignee'        => $parsed['consignee'],
            'shipper'          => $parsed['shipper'],
            'status'           => $status,
            'received_at'      => $receivedAt,
        ]);

        $attachments = $gmail->listAttachments($message);

        foreach ($attachments as $att) {
            $rawBytes = $gmail->downloadAttachment($gmailId, $att['attachmentId']);
            $blobPath = $azure->buildBlobPath($gmailId, $att['filename']);
            $azureUrl = $azure->upload($blobPath, $rawBytes, $att['mimeType']);

            $repo->insertAttachment($emailId, [
                'file_name' => $att['filename'],
                'mime_type' => $att['mimeType'],
                'file_size' => strlen($rawBytes),
                'blob_path' => $blobPath,
                'azure_url' => $azureUrl,
            ]);

            unset($rawBytes);
        }

        $pdo->commit();
    } catch (\Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}