<?php
/**
 * Base Model - Active Record pattern
 */

declare(strict_types=1);

class Model
{
    protected string $table = '';
    protected string $primaryKey = 'id';
    protected bool $softDelete = true;

    /** Find record by ID */
    public function find(int $id): ?array
    {
        $sql = "SELECT * FROM `{$this->table}` WHERE `{$this->primaryKey}` = ?";
        if ($this->softDelete) {
            $sql .= ' AND deleted_at IS NULL';
        }
        return Database::fetchOne($sql, [$id]);
    }

    /** Get all records */
    public function all(string $orderBy = 'id DESC'): array
    {
        $sql = "SELECT * FROM `{$this->table}`";
        if ($this->softDelete) {
            $sql .= ' WHERE deleted_at IS NULL';
        }
        $sql .= " ORDER BY $orderBy";
        return Database::fetchAll($sql);
    }

    /** Create new record */
    public function create(array $data): int
    {
        $data['created_at'] = date('Y-m-d H:i:s');
        return Database::insert($this->table, $data);
    }

    /** Update record by ID */
    public function update(int $id, array $data): int
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        return Database::update($this->table, $data, "`{$this->primaryKey}` = ?", [$id]);
    }

    /** Soft delete record */
    public function delete(int $id): int
    {
        if ($this->softDelete) {
            return Database::softDelete($this->table, $id);
        }
        return Database::query("DELETE FROM `{$this->table}` WHERE `{$this->primaryKey}` = ?", [$id])->rowCount();
    }

    /** Count records */
    public function count(string $where = '1=1', array $params = []): int
    {
        $sql = "SELECT COUNT(*) FROM `{$this->table}` WHERE $where";
        if ($this->softDelete && strpos($where, 'deleted_at') === false) {
            $sql = "SELECT COUNT(*) FROM `{$this->table}` WHERE deleted_at IS NULL AND ($where)";
        }
        return (int) Database::fetchColumn($sql, $params);
    }

    /** Paginate results */
    public function paginate(int $page = 1, int $perPage = ITEMS_PER_PAGE, string $where = '1=1', array $params = [], string $orderBy = 'id DESC'): array
    {
        $offset = ($page - 1) * $perPage;
        $sql = "SELECT * FROM `{$this->table}`";
        if ($this->softDelete) {
            $sql .= ' WHERE deleted_at IS NULL';
            if ($where !== '1=1') {
                $sql .= " AND ($where)";
            }
        } else {
            $sql .= " WHERE $where";
        }
        $sql .= " ORDER BY $orderBy LIMIT $perPage OFFSET $offset";
        $items = Database::fetchAll($sql, $params);
        $total = $this->count($where, $params);

        return [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }

    /** Search with LIKE */
    public function search(string $column, string $term, int $limit = 20): array
    {
        $sql = "SELECT * FROM `{$this->table}` WHERE `$column` LIKE ?";
        if ($this->softDelete) {
            $sql .= ' AND deleted_at IS NULL';
        }
        $sql .= " ORDER BY `$column` LIMIT $limit";
        return Database::fetchAll($sql, ['%' . $term . '%']);
    }
}
