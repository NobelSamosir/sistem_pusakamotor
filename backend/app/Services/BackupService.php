<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Cadangan data: seluruh isi tabel (JSON) ditambah logo dan foto motor dalam satu file ZIP.
 * Dipulihkan dengan perintah: php artisan sia:pulihkan-cadangan <file>
 */
class BackupService
{
    /** Tabel sementara yang tidak perlu dicadangkan. */
    private const SKIP = ['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'sessions',
        'personal_access_tokens', 'password_reset_tokens', 'login_codes'];

    /** Daftar tabel urut sesuai ketergantungan (tabel induk lebih dulu). */
    public function tables(): array
    {
        $tables = collect(DB::select('select tablename from pg_tables where schemaname = current_schema()'))
            ->pluck('tablename')->reject(fn ($t) => in_array($t, self::SKIP, true))->values()->all();
        $deps = collect(DB::select("select tc.table_name as child, ccu.table_name as parent
            from information_schema.table_constraints tc
            join information_schema.constraint_column_usage ccu on ccu.constraint_name = tc.constraint_name and ccu.table_schema = tc.table_schema
            where tc.constraint_type = 'FOREIGN KEY' and tc.table_schema = current_schema()"))
            ->filter(fn ($r) => $r->child !== $r->parent)
            ->groupBy('child')->map(fn ($g) => $g->pluck('parent')->unique()->all());

        sort($tables);
        $ordered = [];
        $visit = function (string $t, array $stack = []) use (&$visit, &$ordered, $deps, $tables) {
            if (in_array($t, $ordered, true) || in_array($t, $stack, true)) {
                return;
            }
            foreach ($deps[$t] ?? [] as $p) {
                if (in_array($p, $tables, true)) {
                    $visit($p, [...$stack, $t]);
                }
            }
            $ordered[] = $t;
        };
        foreach ($tables as $t) {
            $visit($t);
        }

        return $ordered;
    }

    /** Buat file cadangan. Mengembalikan [path sementara, nama file unduhan]. */
    public function make(): array
    {
        $data = ['app' => 'pusaka-motor', 'created_at' => now()->toIso8601String(), 'tables' => []];
        foreach ($this->tables() as $t) {
            $q = DB::table($t);
            if (in_array('id', DB::getSchemaBuilder()->getColumnListing($t), true)) {
                $q->orderBy('id');
            }
            $data['tables'][$t] = $q->get()->map(fn ($r) => (array) $r)->all();
        }
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $stamp = now('Asia/Jakarta')->format('Y-m-d-His');
        $dir = storage_path('app/backup-tmp');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (class_exists(\ZipArchive::class)) {
            $path = "{$dir}/cadangan-{$stamp}.zip";
            $zip = new \ZipArchive();
            $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $zip->addFromString('data.json', $json);
            foreach (Storage::disk('local')->allFiles('media') as $file) {
                $zip->addFile(Storage::disk('local')->path($file), $file);
            }
            $zip->close();

            return [$path, "cadangan-pusaka-motor-{$stamp}.zip"];
        }

        $path = "{$dir}/cadangan-{$stamp}.json";
        file_put_contents($path, $json);

        return [$path, "cadangan-pusaka-motor-{$stamp}.json"];
    }

    /** Pulihkan dari file cadangan (.zip atau .json). Seluruh data sekarang diganti. */
    public function restore(string $file): array
    {
        $media = [];
        if (str_ends_with(strtolower($file), '.zip')) {
            $zip = new \ZipArchive();
            if ($zip->open($file) !== true) {
                throw new \RuntimeException('File ZIP tidak bisa dibuka.');
            }
            $json = $zip->getFromName('data.json');
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (str_starts_with($name, 'media/') && ! str_ends_with($name, '/') && ! str_contains($name, '..')) {
                    $media[$name] = $zip->getFromIndex($i);
                }
            }
            $zip->close();
        } else {
            $json = file_get_contents($file);
        }
        $data = json_decode((string) $json, true);
        if (($data['app'] ?? null) !== 'pusaka-motor' || ! is_array($data['tables'] ?? null)) {
            throw new \RuntimeException('File ini bukan cadangan Pusaka Motor.');
        }

        $order = array_values(array_filter($this->tables(), fn ($t) => array_key_exists($t, $data['tables'])));
        $counts = [];
        DB::transaction(function () use ($order, $data, &$counts) {
            DB::table('personal_access_tokens')->delete();
            foreach (array_reverse($order) as $t) {
                DB::table($t)->delete();
            }
            foreach ($order as $t) {
                $cols = DB::getSchemaBuilder()->getColumnListing($t);
                $rows = array_map(fn ($r) => array_intersect_key($r, array_flip($cols)), $data['tables'][$t]);
                foreach (array_chunk($rows, 200) as $chunk) {
                    DB::table($t)->insert($chunk);
                }
                $counts[$t] = count($rows);
                if (in_array('id', $cols, true)) {
                    DB::statement("select setval(pg_get_serial_sequence('{$t}', 'id'), coalesce((select max(id) from {$t}), 0) + 1, false)");
                }
            }
        });
        foreach ($media as $name => $content) {
            Storage::disk('local')->put($name, $content);
        }

        return ['tables' => $counts, 'media' => count($media), 'created_at' => $data['created_at'] ?? null];
    }
}
