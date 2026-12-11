<?php

namespace App\Support;

/**
 * 全量备份包清单：构建 / 写入 / 读取 / 逐条目 SHA256 校验。
 *
 * manifest.json 在包内，不能校验自身（自引用矛盾）：其 sha256 留空，
 * verify() 跳过；整包完整性由伴随的 .sha256 文件负责。
 */
final class BackupManifest
{
    public const SCHEMA_VERSION = '1.0';

    /** 清单文件名（包内固定路径）。 */
    private const MANIFEST_NAME = 'manifest.json';

    /**
     * 根据 stage 目录内容构建 manifest 数组。
     *
     * @param  array<string, mixed>  $meta  source/created_at 等来源信息
     * @return array<string, mixed>
     */
    public static function build(string $stageDir, array $meta = []): array
    {
        $entries = self::collectEntries($stageDir);
        $entries[] = [
            'path' => self::MANIFEST_NAME,
            'bytes' => 0,
            'sha256' => '',
            'kind' => 'meta',
        ];

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'package_type' => 'full',
            'created_at' => $meta['created_at'] ?? now()->toIso8601String(),
            'generator' => 'uplating-backup/1.0',
            'source' => [
                'app_env' => (string) ($meta['app_env'] ?? config('app.env', 'production')),
                'app_url' => (string) ($meta['app_url'] ?? config('app.url', '')),
                'db_table_count' => (int) ($meta['db_table_count'] ?? 0),
                'db_size_bytes' => (int) ($meta['db_size_bytes'] ?? 0),
            ],
            'app_key_source' => 'storage/app/.appkey',
            'entries' => $entries,
        ];
    }

    /**
     * 写入 manifest.json 到 stage 目录。
     */
    public static function write(string $stageDir, array $manifest): string
    {
        if (! is_dir($stageDir)) {
            throw new \RuntimeException('清单目录不存在：' . $stageDir);
        }

        $path = $stageDir . '/' . self::MANIFEST_NAME;
        $json = json_encode(
            $manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if ($json === false) {
            throw new \RuntimeException('清单 JSON 编码失败');
        }
        if (file_put_contents($path, $json . "\n") === false) {
            throw new \RuntimeException('写入清单失败：' . $path);
        }

        return $path;
    }

    /**
     * 读取并做基础结构校验。
     *
     * @return array<string, mixed>
     */
    public static function read(string $stageDir): array
    {
        $path = $stageDir . '/' . self::MANIFEST_NAME;
        if (! is_file($path)) {
            throw new \RuntimeException('备份包缺少 manifest.json');
        }

        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new \RuntimeException('读取 manifest.json 失败');
        }
        $manifest = json_decode($raw, true);
        if (! is_array($manifest)) {
            throw new \RuntimeException('manifest.json 不是合法 JSON');
        }
        if (($manifest['schema_version'] ?? null) !== self::SCHEMA_VERSION) {
            throw new \RuntimeException('manifest.json 版本不兼容：' . (string) ($manifest['schema_version'] ?? 'unknown'));
        }
        if (! isset($manifest['entries']) || ! is_array($manifest['entries'])) {
            throw new \RuntimeException('manifest.json 缺少 entries');
        }

        return $manifest;
    }

    /**
     * 逐条目复算 SHA256；任一不符即抛异常（调用方必须中止还原）。
     */
    public static function verify(string $stageDir, array $manifest): bool
    {
        foreach ($manifest['entries'] ?? [] as $entry) {
            if (! is_array($entry)) {
                throw new \RuntimeException('manifest.json 条目格式非法');
            }
            $rel = (string) ($entry['path'] ?? '');
            $expected = (string) ($entry['sha256'] ?? '');
            if ($rel === '' || $expected === '') {
                continue; // manifest.json 自身：自引用条目，由 .sha256 承担校验
            }

            $path = $stageDir . '/' . $rel;
            if (! is_file($path)) {
                throw new \RuntimeException('备份包缺少清单登记的文件：' . $rel);
            }
            $actual = self::sha256File($path);
            if (! hash_equals($expected, $actual)) {
                throw new \RuntimeException('备份文件内容与清单 SHA256 不符：' . $rel);
            }
        }

        return true;
    }

    /**
     * 单个文件的 SHA256（小写十六进制）。
     */
    public static function sha256File(string $path): string
    {
        if (! is_file($path)) {
            throw new \RuntimeException('文件不存在，无法计算 SHA256：' . $path);
        }
        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            throw new \RuntimeException('计算 SHA256 失败：' . $path);
        }

        return $hash;
    }

    /**
     * 扫描 stage 目录，生成除 manifest.json 自身外的条目。
     *
     * @return list<array{path: string, bytes: int, sha256: string, kind: string}>
     */
    public static function collectEntries(string $stageDir): array
    {
        if (! is_dir($stageDir)) {
            throw new \RuntimeException('清单目录不存在：' . $stageDir);
        }

        $base = realpath($stageDir);
        if ($base === false) {
            throw new \RuntimeException('无法解析清单目录：' . $stageDir);
        }

        $paths = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if (! $item->isFile() || $item->isLink()) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($item->getPathname(), strlen($base) + 1));
            if ($rel === self::MANIFEST_NAME) {
                continue;
            }
            $paths[] = $rel;
        }
        sort($paths, SORT_STRING);

        // 关键条目排前面，便于人工查看清单。
        $priority = static fn (string $path): int => match ($path) {
            'database/database.sqlite' => 0,
            'app/.appkey' => 1,
            'config-snapshot.json' => 2,
            default => 3,
        };
        usort($paths, static function (string $a, string $b) use ($priority): int {
            $cmp = $priority($a) <=> $priority($b);

            return $cmp !== 0 ? $cmp : strcmp($a, $b);
        });

        $entries = [];
        foreach ($paths as $rel) {
            $path = $base . '/' . $rel;
            $bytes = filesize($path);
            if ($bytes === false) {
                throw new \RuntimeException('读取清单文件大小失败：' . $rel);
            }
            $entries[] = [
                'path' => $rel,
                'bytes' => $bytes,
                'sha256' => self::sha256File($path),
                'kind' => self::kindOf($rel),
            ];
        }

        return $entries;
    }

    private static function kindOf(string $rel): string
    {
        if ($rel === 'database/database.sqlite') {
            return 'database';
        }
        if ($rel === 'app/.appkey') {
            return 'secret';
        }
        if ($rel === 'config-snapshot.json') {
            return 'config';
        }
        if (str_starts_with($rel, 'public/')) {
            return 'file';
        }

        return 'meta';
    }
}
