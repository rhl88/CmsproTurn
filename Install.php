<?php

namespace App\Apps\CmsproTurn;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Install
{
    public function install(): void
    {
        $this->runMigrations();
    }

    public function uninstall(): void
    {
        $this->rollbackMigrations();
    }

    public function upgrade(string $fromVersion, string $toVersion): void
    {
        $this->runMigrations();
    }

    /**
     * 迁移兜底：Windows 等环境下系统迁移可能因路径解析失败，直接 require 执行并写入 migrations 记录。
     */
    protected function runMigrations(): void
    {
        $migrationsPath = __DIR__ . '/Migrations';
        if (!is_dir($migrationsPath)) {
            return;
        }

        $migrationFiles = glob($migrationsPath . '/*.php') ?: [];
        sort($migrationFiles);

        foreach ($migrationFiles as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            try {
                $migration = require $file;
                if (method_exists($migration, 'up')) {
                    $migration->up();
                    DB::table('migrations')->insert([
                        'migration' => $migrationName,
                        'batch' => (int) DB::table('migrations')->max('batch') + 1,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error('TURN 服务应用迁移执行失败', [
                    'app' => 'cmspro.turn',
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * 卸载迁移回滚兜底：逆序执行 down() 并删除 migrations 记录。
     */
    protected function rollbackMigrations(): void
    {
        $migrationsPath = __DIR__ . '/Migrations';
        if (!is_dir($migrationsPath)) {
            return;
        }

        $migrationFiles = glob($migrationsPath . '/*.php') ?: [];

        foreach (array_reverse($migrationFiles) as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (!DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            try {
                $migration = require $file;
                if (method_exists($migration, 'down')) {
                    $migration->down();
                    DB::table('migrations')->where('migration', $migrationName)->delete();
                }
            } catch (\Throwable $e) {
                Log::error('TURN 服务应用迁移回滚失败', [
                    'app' => 'cmspro.turn',
                    'file' => basename($file),
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}