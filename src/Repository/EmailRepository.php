<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;
use Psr\Log\LoggerInterface;

/**
 * Data-access layer for the `emails` and `attachments` tables.
 * All queries use prepared statements to prevent SQL injection.
 */
final class EmailRepository
{
    public function __construct(
        private readonly PDO             $pdo,
        private readonly LoggerInterface $logger,
    ) {}

    // ─────────────────────────────────────────────────────────
    // Emails
    // ─────────────────────────────────────────────────────────

    /**
     * Check whether a Gmail message has already been processed.
     */
    public function exists(string $gmailMessageId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM emails WHERE gmail_message_id = :gid LIMIT 1');
        $stmt->execute([':gid' => $gmailMessageId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Insert a new processed email record.
     *
     * @return int  The auto-increment ID of the inserted row.
     */
    public function insertEmail(array $data): int
    {
        $sql = <<<'SQL'
            INSERT INTO emails
                (gmail_message_id, sender, subject, body, request_id, job_number,
                 agent_name, importer_name, consignee, shipper, status, error_message,
                 received_at, processed_at)
            VALUES
                (:gmail_message_id, :sender, :subject, :body, :request_id, :job_number,
                 :agent_name, :importer_name, :consignee, :shipper, :status, :error_message,
                 :received_at, NOW())
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':gmail_message_id' => $data['gmail_message_id'],
            ':sender'           => $data['sender']          ?? '',
            ':subject'          => $data['subject']         ?? null,
            ':body'             => $data['body']            ?? null,
            ':request_id'       => $data['request_id']      ?? null,
            ':job_number'       => $data['job_number']      ?? null,
            ':agent_name'       => $data['agent_name']      ?? null,
            ':importer_name'    => $data['importer_name']   ?? null,
            ':consignee'        => $data['consignee']       ?? null,
            ':shipper'          => $data['shipper']         ?? null,
            ':status'           => $data['status']          ?? 'success',
            ':error_message'    => $data['error_message']   ?? null,
            ':received_at'      => $data['received_at']     ?? null,
        ]);

        $id = (int) $this->pdo->lastInsertId();
        $this->logger->debug('Inserted email record.', ['id' => $id, 'gmail_id' => $data['gmail_message_id']]);
        return $id;
    }

    /**
     * Insert an attachment record linked to an email.
     */
    public function insertAttachment(int $emailId, array $data): int
    {
        $sql = <<<'SQL'
            INSERT INTO attachments (email_id, file_name, mime_type, file_size, blob_path, azure_url)
            VALUES (:email_id, :file_name, :mime_type, :file_size, :blob_path, :azure_url)
        SQL;

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':email_id'  => $emailId,
            ':file_name' => $data['file_name'],
            ':mime_type' => $data['mime_type']  ?? 'application/octet-stream',
            ':file_size' => $data['file_size']  ?? 0,
            ':blob_path' => $data['blob_path'],
            ':azure_url' => $data['azure_url'],
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    // ─────────────────────────────────────────────────────────
    // Dashboard queries
    // ─────────────────────────────────────────────────────────

    /**
     * Paginated list of emails with optional filters.
     *
     * @return array{rows: array, total: int}
     */
    public function search(
        ?string $requestId  = null,
        ?string $jobNumber  = null,
        ?string $dateFrom   = null,
        ?string $dateTo     = null,
        ?string $status     = null,
        int     $page       = 1,
        int     $perPage    = 25,
    ): array {
        $where  = [];
        $params = [];

        if ($requestId !== null && $requestId !== '') {
            $where[]              = 'e.request_id LIKE :req';
            $params[':req']       = '%' . $requestId . '%';
        }
        if ($jobNumber !== null && $jobNumber !== '') {
            $where[]              = 'e.job_number LIKE :job';
            $params[':job']       = '%' . $jobNumber . '%';
        }
        if ($dateFrom !== null && $dateFrom !== '') {
            $where[]              = 'e.processed_at >= :dfrom';
            $params[':dfrom']     = $dateFrom . ' 00:00:00';
        }
        if ($dateTo !== null && $dateTo !== '') {
            $where[]              = 'e.processed_at <= :dto';
            $params[':dto']       = $dateTo . ' 23:59:59';
        }
        if ($status !== null && $status !== '') {
            $where[]              = 'e.status = :st';
            $params[':st']        = $status;
        }

        $clause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $offset = ($page - 1) * $perPage;

        // Total count
        $countSql = "SELECT COUNT(*) FROM emails e {$clause}";
        $stmt     = $this->pdo->prepare($countSql);
        $stmt->execute($params);
        $total    = (int) $stmt->fetchColumn();

        // Data rows
        $dataSql = <<<SQL
            SELECT e.*,
                   (SELECT COUNT(*) FROM attachments a WHERE a.email_id = e.id) AS attachment_count
            FROM emails e
            {$clause}
            ORDER BY e.processed_at DESC
            LIMIT {$perPage} OFFSET {$offset}
        SQL;

        $stmt = $this->pdo->prepare($dataSql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Fetch a single email by ID with its attachments.
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM emails WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $email = $stmt->fetch();

        if ($email === false) {
            return null;
        }

        $stmt = $this->pdo->prepare('SELECT * FROM attachments WHERE email_id = :eid ORDER BY id');
        $stmt->execute([':eid' => $id]);
        $email['attachments'] = $stmt->fetchAll();

        return $email;
    }

    /**
     * Dashboard summary stats.
     *
     * @return array{total: int, success: int, partial: int, failed: int, today: int}
     */
    public function getStats(): array
    {
        $sql = <<<'SQL'
            SELECT
                COUNT(*)                                                         AS total,
                SUM(status = 'success')                                          AS success,
                SUM(status = 'partial')                                          AS partial,
                SUM(status = 'failed')                                           AS failed,
                SUM(DATE(processed_at) = CURDATE())                              AS today,
                (SELECT COUNT(*) FROM attachments)                               AS total_attachments
            FROM emails
        SQL;

        $row = $this->pdo->query($sql)->fetch();

        return [
            'total'             => (int) ($row['total'] ?? 0),
            'success'           => (int) ($row['success'] ?? 0),
            'partial'           => (int) ($row['partial'] ?? 0),
            'failed'            => (int) ($row['failed'] ?? 0),
            'today'             => (int) ($row['today'] ?? 0),
            'total_attachments' => (int) ($row['total_attachments'] ?? 0),
        ];
    }
}
