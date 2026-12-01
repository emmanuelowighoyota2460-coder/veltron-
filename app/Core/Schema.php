<?php
declare(strict_types=1);

namespace App\Core;

use PDOException;
use RuntimeException;

/**
 * Driver-aware DDL builder so the same migration runs on SQLite and MySQL.
 */
final class Schema
{
    public function __construct(private readonly \PDO $pdo)
    {
    }

    public function driver(): string
    {
        return (string) $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
    }

    /**
     * @param array<string,string> $columns column => "type:length modifiers"
     * @param array<int,array{0:string,1:string,2?:string}> $foreignKeys [column, referenceTable, onDelete]
     */
    public function create(string $table, array $columns, array $foreignKeys = []): void
    {
        $definitions = [];
        foreach ($columns as $name => $spec) {
            $definitions[] = $this->column($name, $spec);
        }
        foreach ($foreignKeys as $foreign) {
            [$column, $reference, $onDelete] = [$foreign[0], $foreign[1], $foreign[2] ?? 'cascade'];
            $definitions[] = sprintf(
                'CONSTRAINT %s FOREIGN KEY (%s) REFERENCES %s (id) ON DELETE %s',
                $this->quote('fk_' . $table . '_' . $column),
                $this->quote($column),
                $this->quote($reference),
                strtoupper($onDelete)
            );
        }

        $suffix = $this->driver() === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $sql = 'CREATE TABLE IF NOT EXISTS ' . $this->quote($table) . ' (' . implode(', ', $definitions) . ')' . $suffix;
        $this->pdo->exec($sql);
    }

    public function index(string $table, array $columns, bool $unique = false): void
    {
        $name = 'idx_' . $table . '_' . implode('_', $columns) . ($unique ? '_uniq' : '');
        $sql = sprintf(
            'CREATE %sINDEX IF NOT EXISTS %s ON %s (%s)',
            $unique ? 'UNIQUE ' : '',
            $this->quote($name),
            $this->quote($table),
            implode(', ', array_map([$this, 'quote'], $columns))
        );
        try {
            $this->pdo->exec($sql);
        } catch (PDOException $e) {
            // MySQL has no CREATE INDEX IF NOT EXISTS before 8.0.29 — tolerate duplicates.
            if (!str_contains(strtolower($e->getMessage()), 'duplicate')) {
                throw $e;
            }
        }
    }

    public function dropAll(): void
    {
        $pdo = $this->pdo;
        if ($this->driver() === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = OFF');
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $pdo->exec('DROP TABLE IF EXISTS ' . $this->quote((string) $table));
            }
            $pdo->exec('PRAGMA foreign_keys = ON');
            return;
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($tables as $table) {
            $pdo->exec('DROP TABLE IF EXISTS ' . $this->quote((string) $table));
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private function column(string $name, string $spec): string
    {
        $parts = preg_split('/\s+/', trim($spec)) ?: [];
        $typeSpec = array_shift($parts) ?? 'string:190';
        [$type, $length] = array_pad(explode(':', $typeSpec, 2), 2, null);

        $mysql = $this->driver() === 'mysql';
        $isPrimary = $type === 'pk';
        $nullable = in_array('null', $parts, true) && !$isPrimary;
        $unique = in_array('unique', $parts, true);
        $default = null;
        foreach ($parts as $part) {
            if (str_starts_with($part, 'default:')) {
                $default = substr($part, 8);
            }
        }

        $sql = match ($type) {
            'pk' => $mysql ? 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT',
            'string' => $mysql ? 'VARCHAR(' . (int) ($length ?: 190) . ')' : 'TEXT',
            'text' => 'TEXT',
            'bigint' => $mysql ? 'BIGINT UNSIGNED' : 'INTEGER',
            'int' => $mysql ? 'INT' : 'INTEGER',
            'bool' => $mysql ? 'TINYINT(1)' : 'INTEGER',
            'decimal' => $mysql ? 'DECIMAL(' . ($length ?: '28,10') . ')' : 'NUMERIC',
            'ts' => $mysql ? 'DATETIME' : 'DATETIME',
            'date' => 'DATE',
            'json' => $mysql ? 'JSON' : 'TEXT',
            default => throw new RuntimeException('Unknown column type: ' . $type),
        };

        if ($isPrimary) {
            return $this->quote($name) . ' ' . $sql;
        }

        $sql .= $nullable ? ' NULL' : ' NOT NULL';

        if ($unique) {
            $sql .= ' UNIQUE';
        }

        if ($default !== null) {
            $sql .= ' DEFAULT ' . $this->literal($default);
        } elseif ($mysql && in_array($type, ['ts'], true) && $nullable === false) {
            // MySQL DATETIME has no implicit default; callers always provide values.
            $sql .= ' DEFAULT CURRENT_TIMESTAMP';
        }

        return $this->quote($name) . ' ' . $sql;
    }

    private function literal(string $value): string
    {
        return match ($value) {
            'now' => 'CURRENT_TIMESTAMP',
            'null' => 'NULL',
            default => is_numeric($value) ? $value : "'" . str_replace("'", "''", $value) . "'",
        };
    }

    private function quote(string $identifier): string
    {
        return $this->driver() === 'mysql'
            ? '`' . str_replace('`', '', $identifier) . '`'
            : '"' . str_replace('"', '', $identifier) . '"';
    }
}
