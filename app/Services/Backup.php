<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/** A copy of the site to keep somewhere else: the database, or the pictures and files. */
class Backup
{
    /** Passing things, whose rows are left out. */
    private const EMPTY = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'];

    /** @return string the zip's path; whoever sends it removes it */
    public function database(): string
    {
        $sql = $this->file('sql');
        $out = fopen($sql, 'w');

        try {
            $this->dump($out);
        } finally {
            fclose($out);
        }

        try {
            return $this->zip(function (ZipArchive $zip) use ($sql) {
                $zip->addFile($sql, 'database.sql');
                $zip->addFromString('read-me.txt', __('Load database.sql into an empty database of the same kind. Keep the file site.php from the site folder as well, apart from this: without it the saved passwords and keys cannot be read.'));
            });
        } finally {
            File::delete($sql);
        }
    }

    public function files(): string
    {
        return $this->zip(function (ZipArchive $zip) {
            foreach (['uploads' => 'uploads', 'local' => 'private'] as $disk => $folder) {
                $root = rtrim(str_replace('\\', '/', Storage::disk($disk)->path('')), '/');

                if (! is_dir($root)) {
                    continue;
                }

                foreach (File::allFiles($root) as $file) {
                    $name = str_replace('\\', '/', $file->getRelativePathname());

                    // Half-sent uploads, and backups on their way out.
                    if (preg_match('~^(pieces|backups)/~', $name)) {
                        continue;
                    }

                    $zip->addFile($file->getPathname(), "$folder/$name");
                    // Pictures and films are packed already.
                    $zip->setCompressionName("$folder/$name", ZipArchive::CM_STORE);
                }
            }

            $zip->addFromString('read-me.txt', __('uploads goes back into public/uploads, and private into storage/app/private.'));
        });
    }

    /** @param resource $out */
    private function dump($out): void
    {
        $pdo = DB::getPdo();
        $mysql = DB::getDriverName() !== 'sqlite';
        $name = fn (string $one) => $mysql ? '`'.str_replace('`', '``', $one).'`' : '"'.str_replace('"', '""', $one).'"';
        fwrite($out, $mysql ? "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n" : "PRAGMA foreign_keys=OFF;\n");

        if ($mysql) {
            $tables = array_map(fn ($row) => array_values((array) $row)[0], DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"));
        } else {
            $tables = array_column(array_map(fn ($row) => (array) $row, DB::select("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")), 'name');
        }

        foreach ($tables as $table) {
            $create = $mysql
                ? ((array) DB::selectOne('SHOW CREATE TABLE '.$name($table)))['Create Table']
                : DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?", [$table])->sql;
            fwrite($out, "\n".$create.";\n");

            if (in_array($table, self::EMPTY, true)) {
                continue;
            }

            foreach (DB::cursor('SELECT * FROM '.$name($table)) as $row) {
                $row = (array) $row;
                $values = array_map(fn ($value) => match (true) {
                    $value === null => 'NULL',
                    is_int($value), is_float($value) => (string) $value,
                    default => $pdo->quote((string) $value),
                }, $row);
                fwrite($out, 'INSERT INTO '.$name($table).' ('.implode(', ', array_map($name, array_keys($row))).') VALUES ('.implode(', ', $values).");\n");
            }
        }

        if (! $mysql) {
            foreach (DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL") as $index) {
                fwrite($out, $index->sql.";\n");
            }
        }

        fwrite($out, $mysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : '');
    }

    private function zip(callable $fill): string
    {
        $path = $this->file('zip');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not make the backup file.');
        }

        $fill($zip);

        if (! $zip->close()) {
            throw new RuntimeException('Could not write the backup file.');
        }

        return $path;
    }

    private function file(string $ending): string
    {
        $folder = storage_path('app/private/backups');
        File::ensureDirectoryExists($folder);

        // What an interrupted download left behind.
        foreach (File::files($folder) as $old) {
            if ($old->getMTime() < time() - 3600) {
                File::delete($old->getPathname());
            }
        }

        return $folder.'/'.bin2hex(random_bytes(12)).'.'.$ending;
    }
}
