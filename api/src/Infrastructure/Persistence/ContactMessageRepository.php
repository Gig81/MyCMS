<?php

declare(strict_types=1);

namespace MyCms\Infrastructure\Persistence;

use MyCms\Infrastructure\Database\Database;

/**
 * Messaggi del form dei contatti (A16).
 *
 * @phpstan-type Message array{id: int, name: string, email: string, subject: string, message: string, ip: string, user_agent: string, status: string, mail_sent: bool, created_at: \DateTimeImmutable}
 */
final readonly class ContactMessageRepository
{
    public const STATUSES = ['new', 'read', 'archived', 'spam'];
    private const COLUMNS = 'id, name, email, subject, message, ip, user_agent, status, mail_sent, created_at';

    public function __construct(private Database $db) {}

    /**
     * @return Message|null
     */
    public function find(int $id): ?array
    {
        $row = $this->db->fetch('SELECT ' . self::COLUMNS . ' FROM contact_messages WHERE id = ?', [$id]);

        return $row === null ? null : self::map($row);
    }

    /**
     * Elenco dal più recente. Senza filtro di stato lo spam è escluso.
     *
     * @return array{0: list<Message>, 1: int}
     */
    public function search(?string $status, string $query, int $page, int $perPage): array
    {
        $where = [];
        $params = [];
        if ($status !== null) {
            $where[] = 'status = :status';
            $params['status'] = $status;
        } else {
            $where[] = "status <> 'spam'";
        }
        if ($query !== '') {
            $where[] = '(name LIKE :q1 OR email LIKE :q2 OR subject LIKE :q3)';
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like];
        }
        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $total = (int) $this->db->fetchValue("SELECT COUNT(*) FROM contact_messages {$whereSql}", $params);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . " FROM contact_messages {$whereSql} ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset",
            $params + ['limit' => $perPage, 'offset' => ($page - 1) * $perPage],
        );

        return [array_map(self::map(...), $rows), $total];
    }

    public function countNew(): int
    {
        return (int) $this->db->fetchValue("SELECT COUNT(*) FROM contact_messages WHERE status = 'new'");
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db->execute('UPDATE contact_messages SET status = ? WHERE id = ?', [$status, $id]);
    }

    public function markSent(int $id): void
    {
        $this->db->execute('UPDATE contact_messages SET mail_sent = 1 WHERE id = ?', [$id]);
    }

    public function delete(int $id): void
    {
        $this->db->execute('DELETE FROM contact_messages WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed> $row
     * @return Message
     */
    private static function map(array $row): array
    {
        return [
            'id' => Row::int($row, 'id'),
            'name' => Row::string($row, 'name'),
            'email' => Row::string($row, 'email'),
            'subject' => Row::string($row, 'subject'),
            'message' => Row::string($row, 'message'),
            'ip' => Row::string($row, 'ip'),
            'user_agent' => Row::string($row, 'user_agent'),
            'status' => Row::string($row, 'status'),
            'mail_sent' => Row::bool($row, 'mail_sent'),
            'created_at' => Row::date($row, 'created_at'),
        ];
    }
}
