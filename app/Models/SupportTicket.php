<?php
namespace App\Models;

use PDO;
use RuntimeException;

/**
 * Support tickets — two-way support between pharmacy users and the
 * platform super admin.
 *
 * Access model:
 *  - Pharmacy users: only their OWN pharmacy's tickets (pass $pharmacyId).
 *  - Super admin: ALL tickets (pass $pharmacyId = null).
 *
 * Replying updates status automatically:
 *  - a pharmacy reply  -> 'open'     (needs admin attention)
 *  - an admin reply     -> 'answered' (waiting on pharmacy)
 */
class SupportTicket
{
    public function __construct(private PDO $db) {}

    /**
     * List tickets. $pharmacyId null = super admin sees everything.
     */
    public function all(?int $pharmacyId, string $statusFilter = ''): array
    {
        $sql = 'SELECT t.*, p.name AS pharmacy_name, p.pharmacy_code,
                  (SELECT COUNT(*) FROM ticket_messages m WHERE m.ticket_id = t.id) AS message_count
                FROM support_tickets t
                JOIN pharmacies p ON p.id = t.pharmacy_id';
        $where = []; $params = [];
        if ($pharmacyId !== null) {
            $where[] = 't.pharmacy_id = :pid';
            $params['pid'] = $pharmacyId;
        }
        if ($statusFilter !== '' && in_array($statusFilter, ['open','answered','closed'], true)) {
            $where[] = 't.status = :st';
            $params['st'] = $statusFilter;
        }
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY (t.status = "closed") ASC, t.updated_at DESC, t.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Fetch a ticket with its messages. $pharmacyId null = super admin.
     * Returns null if not found OR not owned by the given pharmacy.
     */
    public function find(?int $pharmacyId, int $id): ?array
    {
        $sql = 'SELECT t.*, p.name AS pharmacy_name, p.pharmacy_code
                  FROM support_tickets t
                  JOIN pharmacies p ON p.id = t.pharmacy_id
                 WHERE t.id = :id';
        $params = ['id' => $id];
        if ($pharmacyId !== null) {
            $sql .= ' AND t.pharmacy_id = :pid';
            $params['pid'] = $pharmacyId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $ticket = $stmt->fetch();
        if (!$ticket) return null;

        $msgs = $this->db->prepare(
            'SELECT m.*, u.name AS sender_name
               FROM ticket_messages m
               LEFT JOIN users u ON u.id = m.user_id
              WHERE m.ticket_id = :tid ORDER BY m.id ASC'
        );
        $msgs->execute(['tid' => $id]);
        $ticket['messages'] = $msgs->fetchAll();
        return $ticket;
    }

    /** Open a new ticket (pharmacy side). Creates the first message. */
    public function open(int $pharmacyId, int $userId, string $subject, string $body, string $priority = 'normal'): int
    {
        $subject = trim($subject); $body = trim($body);
        if ($subject === '' || $body === '') {
            throw new RuntimeException('Subject and message are both required.');
        }
        if (!in_array($priority, ['low','normal','high'], true)) $priority = 'normal';

        $this->db->beginTransaction();
        try {
            $now = date('Y-m-d H:i:s');
            $stmt = $this->db->prepare(
                'INSERT INTO support_tickets (pharmacy_id, opened_by, subject, status, priority, last_reply_at)
                 VALUES (:pid, :uid, :subj, "open", :prio, :now)'
            );
            $stmt->execute(['pid' => $pharmacyId, 'uid' => $userId, 'subj' => $subject, 'prio' => $priority, 'now' => $now]);
            $ticketId = (int)$this->db->lastInsertId();

            $this->insertMessage($ticketId, $userId, 'pharmacy', $body, $now);
            $this->db->commit();
            return $ticketId;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Add a reply. $isAdmin true => super admin reply (status 'answered'),
     * false => pharmacy reply (status 'open'). Tenant check enforced.
     */
    public function reply(?int $pharmacyId, int $ticketId, int $userId, string $body, bool $isAdmin): bool
    {
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Reply cannot be empty.');
        }
        // verify the ticket is visible to this caller
        $ticket = $this->find($pharmacyId, $ticketId);
        if (!$ticket) {
            throw new RuntimeException('Ticket not found.');
        }
        if ($ticket['status'] === 'closed') {
            throw new RuntimeException('This ticket is closed. Reopen it to continue.');
        }

        $this->db->beginTransaction();
        try {
            $now = date('Y-m-d H:i:s');
            $this->insertMessage($ticketId, $userId, $isAdmin ? 'super_admin' : 'pharmacy', $body, $now);
            $newStatus = $isAdmin ? 'answered' : 'open';
            $this->db->prepare(
                'UPDATE support_tickets SET status = :st, last_reply_at = :now1, updated_at = :now2 WHERE id = :id'
            )->execute(['st' => $newStatus, 'now1' => $now, 'now2' => $now, 'id' => $ticketId]);
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Close or reopen. Pharmacy users limited to their own ticket. */
    public function setStatus(?int $pharmacyId, int $ticketId, string $status): bool
    {
        if (!in_array($status, ['open','answered','closed'], true)) {
            throw new RuntimeException('Invalid status.');
        }
        if (!$this->find($pharmacyId, $ticketId)) {
            throw new RuntimeException('Ticket not found.');
        }
        $stmt = $this->db->prepare(
            'UPDATE support_tickets SET status = :st, updated_at = :now WHERE id = :id'
        );
        return $stmt->execute(['st' => $status, 'now' => date('Y-m-d H:i:s'), 'id' => $ticketId]);
    }

    /** Count of tickets needing admin attention (open). */
    public function openCount(): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM support_tickets WHERE status='open'")->fetchColumn();
    }

    /**
     * Permanently delete a ticket and its messages.
     * Tenant-scoped: a pharmacy can only delete its own ticket; super admin
     * (pharmacyId = null) can delete any. Messages go via ON DELETE CASCADE.
     */
    public function delete(?int $pharmacyId, int $ticketId): bool
    {
        if (!$this->find($pharmacyId, $ticketId)) {
            throw new RuntimeException('Ticket not found.');
        }
        // delete messages first (in case cascade isn't set), then the ticket
        $this->db->prepare('DELETE FROM ticket_messages WHERE ticket_id = :id')
                 ->execute(['id' => $ticketId]);
        if ($pharmacyId === null) {
            $stmt = $this->db->prepare('DELETE FROM support_tickets WHERE id = :id');
            return $stmt->execute(['id' => $ticketId]);
        }
        $stmt = $this->db->prepare('DELETE FROM support_tickets WHERE id = :id AND pharmacy_id = :pid');
        return $stmt->execute(['id' => $ticketId, 'pid' => $pharmacyId]);
    }

    private function insertMessage(int $ticketId, int $userId, string $role, string $body, string $now): void
    {
        $this->db->prepare(
            'INSERT INTO ticket_messages (ticket_id, user_id, sender_role, body, created_at)
             VALUES (:tid, :uid, :role, :body, :now)'
        )->execute(['tid' => $ticketId, 'uid' => $userId, 'role' => $role, 'body' => $body, 'now' => $now]);
    }
}
