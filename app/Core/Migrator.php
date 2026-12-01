<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Migrator
{
    public function __construct(private readonly Schema $schema)
    {
    }

    /** @return array<int,string> */
    public function up(): array
    {
        $pdo = Database::connection();
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                migration VARCHAR(190) NOT NULL UNIQUE,
                batch INTEGER NOT NULL DEFAULT 1,
                ran_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        if (Database::driver() === 'mysql') {
            $pdo->exec('ALTER TABLE migrations ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        }

        $files = glob(BASE_PATH . '/database/migrations/*.php') ?: [];
        sort($files);

        $ran = array_column(Database::all('SELECT migration FROM migrations'), 'migration');
        $batch = ((int) Database::scalar('SELECT MAX(batch) FROM migrations')) + 1;
        $executed = [];

        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $ran, true)) {
                continue;
            }
            $migration = require $file;
            if (!is_object($migration) || !method_exists($migration, 'up')) {
                throw new RuntimeException('Invalid migration: ' . $name);
            }
            $migration->up($this->schema);
            Database::insert('migrations', [
                'migration' => $name,
                'batch' => $batch,
                'ran_at' => now(),
            ]);
            $executed[] = $name;
        }

        return $executed;
    }

    public function fresh(): void
    {
        $this->schema->dropAll();
        Database::reset();
        $pdo = Database::connection();
        if (Database::driver() === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
    }

    /** @return array<int,array{migration:string,batch:int,ran_at:string}> */
    public function status(): array
    {
        try {
            return Database::all('SELECT migration, batch, ran_at FROM migrations ORDER BY id');
        } catch (\Throwable) {
            return [];
        }
    }
}
