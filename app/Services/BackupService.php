<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use App\Support\BackupManifest;
use App\Support\TarPacker;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * 数据库备份服务（B-01 / B-02 / B-03）+ 自包含全量包链路（双轨制）。
 *
 * 全流程：VACUUM INTO 一致性快照（WAL 安全，绝不用 copy()）→ gzip 压缩
 * → 本地保留策略（keep_local）→ 推 GitHub 私有仓库（Contents API，keep_remote）→ 埋点。
 * 在旧链路之上并联新增：stage 目录汇总数据库/图片/密钥/配置快照 → manifest + SHA256
 * → 纯 PHP ustar 打 full_Ymd_His.tar.gz → 推 backups/{prefix}/full/ → 独立保留策略。
 *
 * 硬约束（S8）：任何一步失败都不让业务 500 —— 内部 report() + 写 backup_failed 日志，
 * 然后重新抛出给调用方（命令层转退出码 1，页面层转错误提示）。
 * 旧链路的 snapshot()/compress()/pruneLocal()/pushToGitHub()/pruneRemote() 签名与行为不变。
 */
class BackupService
{
    /** 在线令牌加密文件名（位于 storage/app，即容器挂载卷内，重建不丢）。 */
    public const TOKEN_FILE = 'backup-github-token.enc';

    /**
     * 历史备份目录前缀：仅用于读取/定位旧包，绝不作为新包推送默认路径。
     *
     * v5.0.0 白牌化把默认前缀改为 docflow，但现场历史包仍在旧前缀目录下，
     * 现场 .env 显式配置 BACKUP_PATH_PREFIX 为旧值时行为完全不变。
     */
    public const LEGACY_PATH_PREFIX = 'uplating';

    /** 最近一次 run() 的部分结果：失败时供命令层区分「本地已成功、云端失败」。 */
    private array $lastResult = [];

    /** 远端保留策略（清理旧备份）的降级警告：不影响整体备份成败，但需日志/命令提示。 */
    private array $pruneWarnings = [];

    /**
     * 令牌密文文件路径。
     *
     * 默认 storage/app/backup-github-token.enc（在 ./data/storage 挂载卷内）。
     * 测试可通过 config('backup.token_file') 指到临时目录，绝不写真实 storage。
     */
    public static function tokenPath(): string
    {
        $configured = config('backup.token_file');

        return is_string($configured) && $configured !== ''
            ? $configured
            : storage_path('app/' . self::TOKEN_FILE);
    }

    /**
     * 远端读取候选前缀（v5.0.0 旧包兼容）。
     *
     * 返回顺序：当前配置前缀优先，若与历史前缀不同则附带历史前缀。
     * 这是一个候选路径工具方法，供运维/未来只读入口定位旧包使用；
     * **当前还原链路是「人工下载远端包 → 从本地上传还原」，不调用本方法**。
     * 现场旧包可用性由 .env 的 BACKUP_PATH_PREFIX 保持历史值来保证，
     * 本方法不构成还原链路覆盖。新包推送与云端清理永远只使用当前前缀，
     * 因此既不会改变现场备份目录，也不会误删历史包。
     *
     * @return list<string>
     */
    public function remoteReadPrefixes(): array
    {
        $current = (string) config('backup.path_prefix', 'docflow');
        $prefixes = [$current];

        if ($current !== self::LEGACY_PATH_PREFIX) {
            $prefixes[] = self::LEGACY_PATH_PREFIX;
        }

        return array_values(array_unique(array_filter(
            $prefixes,
            static fn (string $prefix): bool => $prefix !== ''
        )));
    }

    /**
     * 统一令牌来源：在线加密令牌优先，缺失/损坏时回退 config（环境变量）。
     *
     * 未设置在线令牌时行为与旧部署完全一致。解密失败只记录不带令牌的通用信息，
     * 绝不把密文或异常内容写进日志。
     */
    public function resolveToken(): ?string
    {
        $path = self::tokenPath();
        if (is_file($path)) {
            try {
                $ciphertext = file_get_contents($path);
                if (is_string($ciphertext) && $ciphertext !== '') {
                    $token = Crypt::decryptString($ciphertext);
                    if (is_string($token) && $token !== '') {
                        return $token;
                    }
                }
            } catch (\Throwable $e) {
                // APP_KEY 变更或文件损坏：静默回退，不泄露任何令牌片段
                report(new \RuntimeException('GitHub 在线备份令牌无法解密，已回退环境变量配置'));
            }
        }

        $fallback = config('services.backup_github.token');

        return is_string($fallback) && $fallback !== '' ? $fallback : null;
    }

    /**
     * 加密写入在线令牌（临时文件 + 原子 rename，避免半截密文）。
     * 明文只存在于请求内存，绝不明文落盘 / 写 .env / 进日志。
     */
    public static function storeToken(string $token): void
    {
        $path = self::tokenPath();
        $dir = dirname($path);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new \RuntimeException('无法创建令牌存储目录：' . $dir);
        }

        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, Crypt::encryptString($token)) === false) {
            @unlink($tmp);
            throw new \RuntimeException('令牌加密写入失败');
        }
        @chmod($tmp, 0600);
        if (! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('令牌文件替换失败');
        }
    }

    /**
     * 清除在线令牌，之后自动回退到环境变量配置。
     */
    public static function clearStoredToken(): bool
    {
        $path = self::tokenPath();
        if (! is_file($path)) {
            return true;
        }

        return @unlink($path);
    }

    /**
     * 返回脱敏后的令牌尾号（如 …abcd），供页面展示；无令牌或解密失败返回空串。
     * 任何情况下都不返回完整令牌。
     */
    public static function maskedStoredToken(): string
    {
        $path = self::tokenPath();
        if (! is_file($path)) {
            return '';
        }
        try {
            $ciphertext = file_get_contents($path);
            $token = is_string($ciphertext) && $ciphertext !== ''
                ? Crypt::decryptString($ciphertext)
                : '';
        } catch (\Throwable $e) {
            return '';
        }
        if (! is_string($token) || strlen($token) <= 4) {
            return '';
        }

        return '…' . substr($token, -4);
    }

    /**
     * 在线令牌最近写入时间（取密文文件 mtime），未配置返回 null。
     */
    public static function storedTokenUpdatedAt(): ?int
    {
        $path = self::tokenPath();

        return is_file($path) ? (int) filemtime($path) : null;
    }

    /**
     * 执行一次备份（v3.4.0：默认仍是数据库 + 全量包双链路）。
     *
     * $withFull=false 为定时轻量模式：只跳过「生成 / 推送全量包」两步，
     * 数据库链路（VACUUM INTO → gzip → 本地清理 → 云端推送 → 云端清理）
     * 与全量模式逐字一致，绝不降级任何一致性 / 保留策略 / 校验语义。
     *
     * @param  bool  $manual  是否手动触发（仅用于结果标记）
     * @param  bool  $withFull  是否生成自包含全量包（默认 true，保持旧调用方行为）
     * @return array{manual: bool, with_full: bool, local: string|null, full: string|null, full_checksum: string|null, remote: string, full_remote: string, pruned_local: int, pruned_full: int, pruned_remote: int, pruned_full_remote: int, warnings: list<string>}
     */
    public function run(bool $manual = false, bool $withFull = true): array
    {
        // 每次 run() 独立收集清理警告，绝不把上一次的告警带入新结果。
        $this->pruneWarnings = [];

        $result = [
            'manual' => $manual,
            'with_full' => $withFull,
            'local' => null,
            'full' => $withFull ? null : 'skipped',
            'full_checksum' => null,
            'remote' => 'skipped',
            'full_remote' => 'skipped',
            'pruned_local' => 0,
            'pruned_full' => 0,
            'pruned_remote' => 0,
            'pruned_full_remote' => 0,
            'warnings' => [],
        ];
        $this->lastResult = $result;

        try {
            // ── 旧链路：一字不改的 VACUUM INTO → gzip → 保留策略 ──
            $dest = $this->snapshot();
            $gz = $this->compress($dest);
            $result['local'] = basename($gz);
            $result['pruned_local'] = $this->pruneLocal((int) config('backup.keep_local', 20));
            $this->lastResult = $result;

            // ── 新链路：用同一份一致性快照组装自包含全量包 ──
            // v3.4.0 轻量模式只跳过本段（不生成全量包）；上方数据库链路逐字不变。
            if ($withFull) {
                $fullSource = $this->restoreSnapshotFromGz($gz);
                try {
                    $full = $this->buildFullPackage($fullSource);
                } finally {
                    @unlink($fullSource);
                }
                $result['full'] = $full['full'];
                $result['full_checksum'] = $full['checksum'];
                $result['pruned_full'] = $this->pruneLocalArtifacts((int) config('backup.keep_full_local', 20));
                $this->lastResult = $result;
            }

            $token = $this->resolveToken();
            if (! $token) {
                $result['remote'] = 'skipped';
                $result['full_remote'] = 'skipped';
            } else {
                // 旧包仍推当前配置前缀目录（保持旧脚本/旧客户端兼容）
                $pushed = $this->pushToGitHub($gz);
                $result['remote'] = $pushed['status'] ?? 'ok';
                $result['pruned_remote'] = $this->pruneRemote((int) config('backup.keep_remote', 30));
                $result['warnings'] = $this->pruneWarnings;
                $this->lastResult = $result;

                // 全量包（含 .sha256）推当前配置前缀下的独立 full/ 子目录
                // 轻量模式跳过整段：数据库云端推送 / 清理已在上方照常执行。
                if ($withFull) {
                    $fullTar = $this->fullDir() . '/' . $full['full'];
                    $this->pushArtifact($fullTar, 'full');
                    $this->pushArtifact($fullTar . '.sha256', 'full');
                    $result['full_remote'] = 'ok';
                    $result['pruned_full_remote'] = $this->pruneArtifacts((int) config('backup.keep_full_remote', 30), 'full');
                    $result['warnings'] = $this->pruneWarnings;
                    $this->lastResult = $result;
                }
            }

            $result['warnings'] = $this->pruneWarnings;
            $this->notifyOutcome($result);

            return $result;
        } catch (\Throwable $e) {
            report($e);
            $this->notifyOutcome($this->lastResult, $e);
            throw $e;
        }
    }

    /**
     * 最近一次 run() 的结果快照（异常时保留已完成步骤，供命令层准确提示）。
     *
     * @return array<string, mixed>
     */
    public function lastResult(): array
    {
        return $this->lastResult;
    }

    /**
     * VACUUM INTO 一致性快照（WAL 下也不漏 -wal 里未 checkpoint 的数据）。
     *
     * @param  string  $prefix  快照文件名前缀（默认 backup_；还原前快照用 restore_before_）
     */
    public function snapshot(string $prefix = 'backup_'): string
    {
        $dir = $this->backupDir();
        if (! is_dir($dir)) {
            if (! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
                throw new \RuntimeException('无法创建备份目录：' . $dir);
            }
        }

        $dest = $dir . '/' . $prefix . now()->format('Ymd_His') . '.sqlite';

        // VACUUM INTO 不能覆盖已存在文件：时间戳已保证唯一，此处防御性清理
        if (file_exists($dest)) {
            @unlink($dest);
        }

        // 路径转义单引号，防止路径含引号时 SQL 注入/语法错误
        $escaped = str_replace("'", "''", $dest);
        DB::statement("VACUUM INTO '{$escaped}'");

        return $dest;
    }

    /**
     * gzip 压缩快照，删除未压缩文件，返回 .sqlite.gz 路径。
     */
    public function compress(string $path): string
    {
        $data = file_get_contents($path);
        if ($data === false) {
            throw new \RuntimeException('读取快照失败：' . $path);
        }

        $compressed = gzencode($data, 9);
        if ($compressed === false) {
            throw new \RuntimeException('gzip 压缩失败：' . $path);
        }

        $gz = $path . '.gz';
        file_put_contents($gz, $compressed);
        @unlink($path);

        return $gz;
    }

    /**
     * 本地保留策略：按文件名时间戳（=时间序）保留最近 $keep 份 .sqlite.gz，删最旧。
     */
    public function pruneLocal(int $keep): int
    {
        $files = $this->localGzFiles();
        $removed = 0;

        while (count($files) > max(0, $keep)) {
            $oldest = array_shift($files);
            if (is_file($oldest) && @unlink($oldest)) {
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * 推 GitHub 私有仓库（Contents API，绝不用 git push）。
     * Token 为空直接返回 skipped（调用方已在 run() 里短路，这里再兜底一次）。
     *
     * @return array{status: string, repo: string, path: string}
     */
    public function pushToGitHub(string $gzPath): array
    {
        // 旧包固定推 backups/{prefix}/；签名与返回结构保持不变。
        return $this->pushArtifact($gzPath, '');
    }

    /**
     * 远端保留策略（B-03）：列出目录下 .sqlite.gz，按文件名时间序保留最近 $keep 份，删最旧。
     * Token 为空 / 目录不存在（404）时静默返回 0。
     */
    public function pruneRemote(int $keep): int
    {
        return $this->pruneRemoteArtifacts($keep, '', '.sqlite.gz');
    }

    /**
     * 组装全量包：stage 目录复制数据 → 配置快照 → manifest → tar.gz → sha256 伴随文件。
     *
     * @return array{full: string, manifest: string, checksum: string, stage: string}
     */
    public function buildFullPackage(string $snapshotSqlite): array
    {
        if (! is_file($snapshotSqlite)) {
            throw new \RuntimeException('全量包数据库快照不存在：' . $snapshotSqlite);
        }

        $fullDir = $this->fullDir();
        if (! is_dir($fullDir) && ! @mkdir($fullDir, 0755, true) && ! is_dir($fullDir)) {
            throw new \RuntimeException('无法创建全量包目录：' . $fullDir);
        }

        $stage = $fullDir . '/stage_' . now()->format('Ymd_His') . '_' . bin2hex(random_bytes(4));
        if (! @mkdir($stage, 0755, true) || ! is_dir($stage)) {
            throw new \RuntimeException('无法创建全量包暂存目录：' . $stage);
        }

        try {
            // 数据库一致性快照
            $this->copyPath($snapshotSqlite, $stage . '/database/database.sqlite', []);

            // 图片 / 客户资料 / 密钥：config('backup.include_paths') 是唯一真源
            $this->copyIncludedPaths($stage);

            // 配置快照（运行时 config/env，敏感项 REDACTED）
            $this->writeConfigSnapshot($stage);

            $manifest = BackupManifest::build($stage, [
                'created_at' => now()->toIso8601String(),
                'app_env' => (string) config('app.env', 'production'),
                'app_url' => (string) config('app.url', ''),
                'db_table_count' => $this->tableCount(),
                'db_size_bytes' => (int) filesize($snapshotSqlite),
            ]);
            BackupManifest::write($stage, $manifest);

            $fullPath = $fullDir . '/full_' . now()->format('Ymd_His') . '.tar.gz';
            if (file_exists($fullPath)) {
                @unlink($fullPath);
            }
            (new TarPacker())->pack($stage, $fullPath);

            $checksum = $fullPath . '.sha256';
            $line = BackupManifest::sha256File($fullPath) . '  ' . basename($fullPath) . "\n";
            if (file_put_contents($checksum, $line) === false) {
                throw new \RuntimeException('写入全量包 SHA256 失败：' . $checksum);
            }

            return [
                'full' => basename($fullPath),
                'manifest' => 'manifest.json',
                'checksum' => basename($checksum),
                'stage' => $stage,
            ];
        } finally {
            $this->deleteDirectory($stage);
        }
    }

    /**
     * 收集待打包文件相对路径（按 include_paths / exclude_paths 过滤）。
     *
     * @return list<array{path: string, bytes: int, sha256: string, kind: string}>
     */
    public function collectManifestEntries(string $stageDir): array
    {
        return BackupManifest::collectEntries($stageDir);
    }

    /**
     * 从运行时 config()/env() 生成配置快照（绝不读 .env 文件）。
     */
    public function writeConfigSnapshot(string $stageDir): string
    {
        if (! is_dir($stageDir)) {
            throw new \RuntimeException('配置快照目录不存在：' . $stageDir);
        }

        $redacted = '***REDACTED***';
        $values = [];

        // 先写敏感键（值为 REDACTED），保证敏感项一定出现在对照表里。
        foreach ((array) config('deploy.secret_keys', []) as $key) {
            $values[(string) $key] = $redacted;
        }

        $configMap = [
            'APP_ENV' => 'app.env',
            'APP_DEBUG' => 'app.debug',
            'APP_URL' => 'app.url',
            'APP_TIMEZONE' => 'app.timezone',
            'APP_LOCALE' => 'app.locale',
            'DB_CONNECTION' => 'database.default',
            'FILESYSTEM_DISK' => 'filesystems.default',
            'SESSION_DRIVER' => 'session.driver',
            'BACKUP_KEEP_LOCAL' => 'backup.keep_local',
            'BACKUP_KEEP_REMOTE' => 'backup.keep_remote',
            'BACKUP_PATH_PREFIX' => 'backup.path_prefix',
            'BACKUP_DAILY_AT' => 'backup.daily_at',
        ];

        foreach ((array) config('deploy.snapshot_keys', []) as $key) {
            $key = (string) $key;
            if (array_key_exists($key, $values)) {
                continue;
            }
            if ($this->isSensitiveKey($key)) {
                $values[$key] = $redacted;

                continue;
            }

            $value = env($key);
            if ($value === null && isset($configMap[$key])) {
                $value = config($configMap[$key]);
            }
            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }
            if ($value === null) {
                $value = '';
            }
            $value = (string) $value;
            if ($this->looksLikeSecret($value)) {
                $value = $redacted;
            }
            $values[$key] = $value;
        }

        ksort($values);

        $snapshot = [
            'schema_version' => BackupManifest::SCHEMA_VERSION,
            'captured_at' => now()->toIso8601String(),
            'values' => $values,
            'deploy_constants' => (array) config('deploy.deploy_constants', []),
            'app_key_source' => 'storage/app/.appkey',
            'note' => '敏感项已脱敏；还原时请按本表人工核对新环境 .env，本工具不自动改写 .env。',
        ];

        $json = json_encode(
            $snapshot,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if ($json === false) {
            throw new \RuntimeException('配置快照 JSON 编码失败');
        }

        $path = rtrim($stageDir, '/') . '/config-snapshot.json';
        if (file_put_contents($path, $json . "\n") === false) {
            throw new \RuntimeException('写入配置快照失败：' . $path);
        }

        return $path;
    }

    /**
     * 通用推送：旧包/全量包共用。subdir 为空 → backups/{prefix}/，'full' → /full/。
     *
     * @return array{status: string, repo: string, path: string}
     */
    public function pushArtifact(string $path, string $subdir = ''): array
    {
        $cfg = config('services.backup_github', []);
        $token = $this->resolveToken();

        if (! $token) {
            return ['status' => 'skipped', 'repo' => '', 'path' => ''];
        }

        $owner = $cfg['owner'] ?? 'qaz12332';
        $repo = $cfg['repo'] ?? 'docflow-backup';
        $branch = $cfg['branch'] ?? 'main';
        $prefix = (string) config('backup.path_prefix', 'docflow');

        $fileName = basename($path);
        $dirPath = 'backups/' . $prefix . ($subdir !== '' ? '/' . trim($subdir, '/') : '');
        $remotePath = $dirPath . '/' . $fileName;
        $baseUrl = "https://api.github.com/repos/{$owner}/{$repo}/contents/{$remotePath}";

        // GET 404 = 新建（正常情况），不加 retry —— retry() 默认 $throw=true 会重试 404。
        $get = $this->githubRequest('GET', $baseUrl);
        $sha = null;
        if ($get->status() === 200) {
            $sha = data_get($get->json(), 'sha');
        } elseif ($get->status() !== 404) {
            throw new \RuntimeException('GitHub 查询文件失败：HTTP ' . $get->status() . ' ' . $get->body());
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new \RuntimeException('读取备份文件失败：' . $path);
        }

        $body = [
            'message' => 'Backup ' . $fileName . ' (' . now()->toDateTimeString() . ')',
            'content' => base64_encode($content),
            'branch' => $branch,
        ];
        if ($sha) {
            $body['sha'] = $sha;
        }

        try {
            $put = $this->githubRequest('PUT', $baseUrl, $body, 2);
        } catch (RequestException $e) {
            throw new \RuntimeException('GitHub 推送失败：' . $e->getMessage(), 0, $e);
        }
        if ($put->failed()) {
            throw new \RuntimeException('GitHub 推送失败：HTTP ' . $put->status() . ' ' . $put->body());
        }

        return ['status' => 'ok', 'repo' => "{$owner}/{$repo}", 'path' => $remotePath];
    }

    /**
     * 全量包远端保留策略：按文件名时间戳配对保留 .tar.gz + .sha256，删最旧整组。
     */
    public function pruneArtifacts(int $keep, string $subdir = 'full'): int
    {
        return $this->pruneRemoteArtifacts($keep, $subdir, '.tar.gz');
    }

    /**
     * 统一结果播报：ActivityLog + 可读上下文（含 401/403 明确原因）。
     */
    public function notifyOutcome(array $result, ?\Throwable $e = null): void
    {
        if ($e !== null) {
            $label = ! empty($result['local']) ? (string) $result['local'] : null;
            $prefix = ! empty($result['local'])
                ? '本地备份已成功，仅云端/后续步骤失败：'
                : '备份失败：';
            ActivityLogger::log(
                ActivityLog::ACTION_BACKUP_FAILED,
                'backup',
                null,
                $label,
                $prefix . $e->getMessage()
            );

            return;
        }

        // v3.4.0：轻量模式只改日志文案，默认（完整备份）文案与旧版逐字一致。
        $lightweight = ($result['with_full'] ?? true) === false;
        $description = '本地已存；GitHub：'
            . ($result['remote'] === 'skipped' ? 'skipped（未配置 Token）' : (string) $result['remote']);
        if ($lightweight) {
            $description .= '；全量包：skipped（轻量模式）';
        } elseif (! empty($result['full'])) {
            $description .= '；全量包：' . $result['full'];
        }
        $description .= '；全量包云端：'
            . ($lightweight
                ? 'skipped（轻量模式）'
                : ($result['full_remote'] === 'skipped' ? 'skipped（未配置 Token）' : (string) $result['full_remote']));

        // 清理旧云端备份失败属于警告：备份本身成功，但必须留下可追溯记录。
        $warnings = array_values(array_filter(
            array_map('strval', (array) ($result['warnings'] ?? [])),
            static fn (string $w): bool => $w !== ''
        ));
        if ($warnings !== []) {
            $description .= '；警告：' . implode('；', $warnings);
        }

        ActivityLogger::log(
            ActivityLog::ACTION_BACKUP_SUCCEEDED,
            'backup',
            null,
            ! empty($result['local']) ? basename((string) $result['local']) : null,
            $description
        );
    }

    /**
     * 本地备份文件列表（.sqlite.gz + 全量包，按时间倒序）。
     *
     * @return array<int, array{file: string, size: int, time: int, type: string}>
     */
    public function listLocal(): array
    {
        $items = [];
        foreach ($this->localGzFiles() as $p) {
            $items[] = [
                'file' => basename($p),
                'size' => (int) filesize($p),
                'time' => (int) filemtime($p),
                'type' => 'database',
            ];
        }
        foreach ($this->localFullFiles() as $p) {
            $items[] = [
                'file' => basename($p),
                'size' => (int) filesize($p),
                'time' => (int) filemtime($p),
                'type' => 'full',
            ];
        }

        // 按文件名时间戳倒序（最新在前）
        usort($items, fn ($a, $b) => strcmp((string) $b['file'], (string) $a['file']));

        return $items;
    }

    /**
     * 最近一次备份成功 / 失败状态（B-02 数据来源，不查新表）。
     *
     * @return array{last_success: \App\Models\ActivityLog|null, last_failure: \App\Models\ActivityLog|null}
     */
    public function lastStatus(): array
    {
        return [
            'last_success' => ActivityLog::query()
                ->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)
                ->latest('created_at')
                ->first(),
            'last_failure' => ActivityLog::query()
                ->where('action', ActivityLog::ACTION_BACKUP_FAILED)
                ->latest('created_at')
                ->first(),
        ];
    }

    /**
     * 统一 GitHub 请求：Token 认证 + Accept 头 + 超时；401/403 抛带语义的异常。
     *
     * @param  int  $retries  重试次数（默认 0）。PUT/DELETE 传 2（幂等可安全重试）；
     *                        GET 必须 0 —— Laravel retry() 默认 $throw=true 会把 404 当失败重试并抛异常，
     *                        与「404 = 新建」语义冲突。
     */
    private function githubRequest(string $method, string $url, ?array $body = null, int $retries = 0): Response
    {
        $token = $this->resolveToken();
        if (! $token) {
            throw new \RuntimeException('GitHub Token 未配置');
        }

        $request = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/vnd.github+json'])
            ->timeout(120);

        if ($retries > 0) {
            $request = $request->retry($retries, 3000);
        }

        try {
            $response = match (strtoupper($method)) {
                'GET' => $request->get($url),
                'PUT' => $request->put($url, $body ?? []),
                'DELETE' => $request->delete($url, $body ?? []),
                default => throw new \InvalidArgumentException('不支持的 GitHub 请求方法：' . $method),
            };
        } catch (RequestException $e) {
            $status = (int) ($e->response?->status() ?? 0);
            if (in_array($status, [401, 403], true)) {
                throw new \RuntimeException($this->githubAuthMessage($status), 0, $e);
            }
            throw $e;
        }

        if (in_array($response->status(), [401, 403], true)) {
            throw new \RuntimeException($this->githubAuthMessage($response->status()));
        }

        return $response;
    }

    private function githubAuthMessage(int $status): string
    {
        if ($status === 401) {
            return 'GitHub 云端令牌失效（HTTP 401 Bad credentials）：请在系统设置页更新「云端备份令牌」，或更新环境变量 BACKUP_GITHUB_TOKEN 后重试';
        }

        return 'GitHub 令牌权限不足或触发限流（HTTP 403）：请确认令牌具备仓库写权限';
    }

    /**
     * 远端通用保留策略：.sqlite.gz 按文件名时间序；全量包按时间戳双文件成对保留。
     *
     * GitHub Contents API 删除文件必须携带该文件 blob 的 sha，否则返回 422
     * `"sha" wasn't supplied`。列目录条目自带 sha；缺失时删除前单独 GET 该文件兜底。
     *
     * 清理旧备份失败一律降级为警告：本地产物与新包推送均已成功，不能因删旧文件失败
     * 把整次备份判为失败。警告写入 report() + result.warnings（命令层输出提示）。
     */
    private function pruneRemoteArtifacts(int $keep, string $subdir, string $suffix): int
    {
        $scope = $subdir !== '' ? '全量包' : '数据库';
        $removed = 0;

        try {
            $cfg = config('services.backup_github', []);
            $token = $this->resolveToken();
            if (! $token) {
                return 0;
            }

            $owner = $cfg['owner'] ?? 'qaz12332';
            $repo = $cfg['repo'] ?? 'docflow-backup';
            $prefix = (string) config('backup.path_prefix', 'docflow');
            $dirPath = 'backups/' . $prefix . ($subdir !== '' ? '/' . trim($subdir, '/') : '');

            $list = $this->githubRequest('GET', "https://api.github.com/repos/{$owner}/{$repo}/contents/{$dirPath}");
            if ($list->status() === 404) {
                return 0;
            }
            if ($list->failed()) {
                throw new \RuntimeException('GitHub 列目录失败：HTTP ' . $list->status() . ' ' . $list->body());
            }

            // 文件名含 Ymd_His 时间戳，字典序 = 时间序（最旧在前）。sha 一并保留供删除使用。
            $entries = collect($list->json())
                ->filter(function ($f) use ($suffix, $subdir) {
                    if (($f['type'] ?? '') !== 'file') {
                        return false;
                    }
                    $name = (string) ($f['name'] ?? '');
                    // 全量包：.tar.gz 与其伴随 .sha256 必须成对保留/删除。
                    return str_ends_with($name, $suffix)
                        || ($subdir !== '' && str_ends_with($name, $suffix . '.sha256'));
                })
                ->map(static fn ($f): array => [
                    'name' => (string) ($f['name'] ?? ''),
                    'sha' => is_string($f['sha'] ?? null) ? (string) $f['sha'] : '',
                ])
                ->sortBy('name')
                ->values()
                ->all();

            $stamps = [];
            foreach ($entries as $entry) {
                if (preg_match('/(\d{8}_\d{6})/', $entry['name'], $m) === 1) {
                    $stamps[$m[1]][] = $entry;
                }
            }
            ksort($stamps);

            while (count($stamps) > max(0, $keep)) {
                $oldest = array_key_first($stamps);
                foreach ($stamps[$oldest] as $entry) {
                    $name = $entry['name'];
                    $url = "https://api.github.com/repos/{$owner}/{$repo}/contents/{$dirPath}/" . rawurlencode($name);
                    try {
                        $sha = $entry['sha'];
                        if ($sha === '') {
                            // 兜底：列目录未返回 sha 时，删除前单独 GET 该文件取 sha。
                            $fileResponse = $this->githubRequest('GET', $url);
                            if ($fileResponse->status() === 404) {
                                throw new \RuntimeException('远端文件已不存在，无需删除：' . $name);
                            }
                            if ($fileResponse->failed()) {
                                throw new \RuntimeException('GitHub 获取待删文件 sha 失败：HTTP '
                                    . $fileResponse->status() . ' ' . $fileResponse->body());
                            }
                            $sha = (string) data_get($fileResponse->json(), 'sha', '');
                        }
                        if ($sha === '') {
                            throw new \RuntimeException('GitHub 删除旧备份失败：无法获取文件 sha：' . $name);
                        }

                        $del = $this->githubRequest('DELETE', $url, [
                            'message' => 'Prune old backup ' . $name,
                            'sha' => $sha,
                        ], 2);
                        if ($del->failed()) {
                            throw new \RuntimeException('GitHub 删除旧备份失败：HTTP ' . $del->status() . ' ' . $del->body());
                        }
                        $removed++;
                    } catch (RequestException $e) {
                        $this->recordPruneWarning(
                            $scope,
                            new \RuntimeException('GitHub 删除旧备份失败：' . $e->getMessage(), 0, $e)
                        );
                    } catch (\Throwable $e) {
                        $this->recordPruneWarning($scope, $e);
                    }
                }
                unset($stamps[$oldest]);
            }
        } catch (\Throwable $e) {
            // 列目录 / 其他不可恢复错误：同样只降级为警告，绝不拖垮已成功的备份。
            $this->recordPruneWarning($scope, $e);
        }

        return $removed;
    }

    /**
     * 记录一条清理警告：Laravel 日志 + result.warnings，供 notifyOutcome 与命令层提示。
     */
    private function recordPruneWarning(string $scope, \Throwable $e): void
    {
        report($e);
        $message = $e->getMessage();
        $this->pruneWarnings[] = $scope . '云端旧备份清理失败：' . ($message !== '' ? $message : '未知错误');
    }

    /**
     * 本地全量包保留策略：按时间戳配对保留 .tar.gz + .sha256，最旧的整组删除。
     */
    private function pruneLocalArtifacts(int $keep): int
    {
        $stamps = [];
        foreach ($this->localFullFiles() as $path) {
            $name = basename($path);
            if (preg_match('/(\d{8}_\d{6})/', $name, $m) === 1) {
                $stamps[$m[1]][] = $path;
            }
        }
        ksort($stamps);

        $removed = 0;
        while (count($stamps) > max(0, $keep)) {
            $oldest = array_key_first($stamps);
            foreach ($stamps[$oldest] as $path) {
                if (is_file($path) && @unlink($path)) {
                    $removed++;
                }
            }
            unset($stamps[$oldest]);
        }

        return $removed;
    }

    /**
     * 从压缩后的旧快照还原一份临时 sqlite，供全量包复用同一份一致性数据。
     */
    private function restoreSnapshotFromGz(string $gzPath): string
    {
        $raw = file_get_contents($gzPath);
        if ($raw === false) {
            throw new \RuntimeException('读取快照失败：' . $gzPath);
        }
        $sqlite = gzdecode($raw);
        if ($sqlite === false) {
            throw new \RuntimeException('快照 gzip 解压失败：' . $gzPath);
        }

        $target = $this->backupDir() . '/fullsrc_' . now()->format('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.sqlite';
        if (file_put_contents($target, $sqlite) === false) {
            throw new \RuntimeException('写入全量包源快照失败：' . $target);
        }

        return $target;
    }

    /**
     * 按配置把纳入路径复制到 stage（package 内相对路径 => 仓库内相对路径）。
     */
    private function copyIncludedPaths(string $stage): void
    {
        $excludes = array_values(array_filter(
            array_map('strval', (array) config('backup.exclude_paths', [])),
            static fn (string $v): bool => $v !== ''
        ));

        foreach ((array) config('backup.include_paths', []) as $rel => $sourceRel) {
            $rel = ltrim((string) $rel, '/');
            $sourceRel = (string) $sourceRel;
            // 生产用 base_path() 相对路径；测试可用绝对路径指向临时夹具。
            $source = str_starts_with($sourceRel, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $sourceRel) === 1
                ? $sourceRel
                : base_path($sourceRel);
            if (! is_file($source) && ! is_dir($source)) {
                continue; // 新环境可能尚无客户文件目录：跳过而非报错
            }
            $this->copyPath($source, $stage . '/' . $rel, $excludes);
        }
    }

    /**
     * 复制单个文件或整个目录（合并覆盖，不删除目标额外文件）。
     *
     * @param  list<string>  $excludedNames
     */
    private function copyPath(string $source, string $dest, array $excludedNames): void
    {
        $parent = dirname($dest);
        if (! is_dir($parent) && ! @mkdir($parent, 0755, true) && ! is_dir($parent)) {
            throw new \RuntimeException('无法创建打包目录：' . $parent);
        }

        if (is_file($source)) {
            if (in_array(basename($source), $excludedNames, true)) {
                return;
            }
            if (! copy($source, $dest)) {
                throw new \RuntimeException('打包复制文件失败：' . $source);
            }

            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if (! $item->isFile() || $item->isLink()) {
                continue;
            }
            if (in_array($item->getFilename(), $excludedNames, true)) {
                continue;
            }
            $rel = str_replace('\\', '/', substr($item->getPathname(), strlen(rtrim($source, '/')) + 1));
            $target = $dest . '/' . $rel;
            $this->copyPath($item->getPathname(), $target, $excludedNames);
        }
    }

    /**
     * 递归删除目录（只用于本次 stage，不碰业务数据）。
     */
    private function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if ($item->isDir() && ! $item->isLink()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }
        @rmdir($dir);
    }

    private function tableCount(): int
    {
        $tables = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");

        return count($tables);
    }

    private function isSensitiveKey(string $key): bool
    {
        return preg_match('/(PASSWORD|TOKEN|SECRET|KEY|CREDENTIAL)/i', $key) === 1;
    }

    private function looksLikeSecret(string $value): bool
    {
        return $value !== ''
            && preg_match('/^(sk-|ghp_|github_pat_|gho_|ghu_|base64:)/i', $value) === 1;
    }

    private function fullDir(): string
    {
        $configured = config('backup.full_dir');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return $this->backupDir() . '/full';
    }

    private function backupDir(): string
    {
        return (string) config('backup.dir', storage_path('backups'));
    }

    /**
     * 本地 .sqlite.gz 文件路径，按文件名时间序升序（最旧在前）。
     *
     * @return list<string>
     */
    private function localGzFiles(): array
    {
        $dir = $this->backupDir();
        if (! is_dir($dir)) {
            return [];
        }

        $files = glob($dir . '/*.sqlite.gz') ?: [];
        sort($files, SORT_STRING);

        return array_values($files);
    }

    /**
     * 本地全量包（.tar.gz + .sha256），按文件名时间序升序。
     *
     * @return list<string>
     */
    private function localFullFiles(): array
    {
        $dir = $this->fullDir();
        if (! is_dir($dir)) {
            return [];
        }

        $files = array_merge(
            glob($dir . '/full_*.tar.gz') ?: [],
            glob($dir . '/full_*.tar.gz.sha256') ?: []
        );
        sort($files, SORT_STRING);

        return array_values($files);
    }
}
