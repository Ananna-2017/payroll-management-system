<?php

declare(strict_types=1);

namespace App\Services\Audit;

use CodeIgniter\Database\BaseBuilder;

/**
 * Read-only audit trail browser.
 *
 * The audit table is append-only: this service exposes no update or delete
 * operations, and the controller only registers a GET route.
 */
final class AuditLogQueryService
{
    public const MAX_PER_PAGE = 100;
    public const PER_PAGE     = 50;

    /**
     * @param array<string, mixed> $input
     *
     * @return array{q: string, event_code: string, target_type: string, user_id: int|null, date_from: string, date_to: string}
     */
    public function normalizeFilters(array $input): array
    {
        $from = $this->validDate($input['date_from'] ?? null);
        $to   = $this->validDate($input['date_to'] ?? null);

        if ($from !== null && $to !== null && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'q'           => mb_substr(trim((string) ($input['q'] ?? '')), 0, 100),
            'event_code'  => mb_substr(trim((string) ($input['event_code'] ?? '')), 0, 100),
            'target_type' => mb_substr(trim((string) ($input['target_type'] ?? '')), 0, 80),
            'user_id'     => $this->positiveInt($input['user_id'] ?? null),
            'date_from'   => $from ?? '',
            'date_to'     => $to ?? '',
        ];
    }

    /**
     * @param array<string, mixed> $filters
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int, pageCount: int}
     */
    public function search(array $filters, int $page = 1, int $perPage = self::PER_PAGE): array
    {
        $page    = max(1, $page);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));

        $total = $this->filteredBuilder($filters)->countAllResults();

        $items = $this->filteredBuilder($filters)
            ->select('al.*, u.username, u.full_name')
            ->orderBy('al.created_at', 'DESC')
            ->orderBy('al.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()
            ->getResultArray();

        foreach ($items as &$item) {
            $item['before_pretty'] = $this->pretty($item['before_data'] ?? null);
            $item['after_pretty']  = $this->pretty($item['after_data'] ?? null);
        }
        unset($item);

        return [
            'items'     => $items,
            'total'     => $total,
            'page'      => $page,
            'perPage'   => $perPage,
            'pageCount' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * @return list<string>
     */
    public function eventCodes(): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['event_code'],
            db_connect()->table('audit_logs')
                ->select('event_code')
                ->distinct()
                ->orderBy('event_code', 'ASC')
                ->get()
                ->getResultArray(),
        );
    }

    /**
     * @return list<string>
     */
    public function targetTypes(): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['target_type'],
            db_connect()->table('audit_logs')
                ->select('target_type')
                ->distinct()
                ->orderBy('target_type', 'ASC')
                ->get()
                ->getResultArray(),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function users(): array
    {
        return db_connect()->table('users u')
            ->select('u.id, u.username, u.full_name')
            ->where('EXISTS (SELECT 1 FROM audit_logs al WHERE al.user_id = u.id)', null, false)
            ->orderBy('u.username', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function filteredBuilder(array $filters): BaseBuilder
    {
        $builder = db_connect()->table('audit_logs al')
            ->join('users u', 'u.id = al.user_id', 'left');

        if (($filters['q'] ?? '') !== '') {
            $term = (string) $filters['q'];

            $builder->groupStart()
                ->like('al.description', $term)
                ->orLike('al.event_code', $term)
                ->orLike('al.target_type', $term)
                ->orLike('u.username', $term)
                ->orLike('u.full_name', $term)
                ->groupEnd();
        }

        if (($filters['event_code'] ?? '') !== '') {
            $builder->where('al.event_code', (string) $filters['event_code']);
        }

        if (($filters['target_type'] ?? '') !== '') {
            $builder->where('al.target_type', (string) $filters['target_type']);
        }

        if (($filters['user_id'] ?? null) !== null) {
            $builder->where('al.user_id', (int) $filters['user_id']);
        }

        if (($filters['date_from'] ?? '') !== '') {
            $builder->where('al.created_at >=', $filters['date_from'] . ' 00:00:00');
        }

        if (($filters['date_to'] ?? '') !== '') {
            $builder->where('al.created_at <=', $filters['date_to'] . ' 23:59:59');
        }

        return $builder;
    }

    private function pretty(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            return $value;
        }

        return (string) json_encode(
            $decoded,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    private function validDate(mixed $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? $value : null;
    }

    private function positiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = filter_var($value, FILTER_VALIDATE_INT);

        return $value === false || $value <= 0 ? null : (int) $value;
    }
}
