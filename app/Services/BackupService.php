<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Support\ActivityLogger;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * 数据库备份服务（B-01 / B-02 / B-03）。
 *
 * 全流程：VACUUM INTO 一致性快照（WAL 安全，绝不用 copy()）→ gzip 压缩
 * → 本地保留策略（keep_local）→ 推 GitHub 私有仓库（Contents API，keep_remote）→ 埋点。
 *
 * 硬约束（S8）：任何一步失败都不让业务 500 —— 内部 report() + 写 backup_failed 日志，
 * 然后重新抛出给调用方（命令层转退出码 1，页面层转错误提示）。
 */
class BackupService
{
    /**
     * 执行一次完整备份。
     *
     * @param  bool  $manual  是否手动触发（仅用于结果标记）
     * @return array{manual: bool, local: string|null, remote: string, pruned_local: int, pruned_remote: int}
     */
    public function run(bool $manual = false): array
    {
        $result = [
            'manual' => $manual,
            'local' => null,
            'remote' => 'skipped',
            'pruned_local' => 0,
            'pruned_remote' => 0,
        ];

        try {
            $dest = $this->snapshot();
            $gz = $this->compress($dest);
            $result['local'] = basename($gz);

            $result['pruned_local'] = $this->pruneLocal((int) config('backup.keep_local', 20));

            $token = config('services.backup_github.token');
            if (! $token) {
                $result['remote'] = 'skipped';
            } else {
                $pushed = $this->pushToGitHub($gz);
                $result['remote'] = $pushed['status'] ?? 'ok';
                $result['pruned_remote'] = $this->pruneRemote((int) config('backup.keep_remote', 30));
            }

            ActivityLogger::log(
                ActivityLog::ACTION_BACKUP_SUCCEEDED,
                'backup',
                null,
                basename($gz),
                $result['remote'] === 'skipped'
                    ? '本地已存；GitHub：skipped（未配置 Token）'
                    : '本地已存；GitHub：' . ($pushed['repo'] ?? '') . '/' . ($pushed['path'] ?? '')
            );

            return $result;
        } catch (\Throwable $e) {
            report($e);
            ActivityLogger::log(ActivityLog::ACTION_BACKUP_FAILED, 'backup', null, null, $e->getMessage());
            throw $e;
        }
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
        $cfg = config('services.backup_github', []);
        $token = $cfg['token'] ?? null;

        if (! $token) {
            return ['status' => 'skipped', 'repo' => '', 'path' => ''];
        }

        $owner = $cfg['owner'] ?? 'qaz12332';
        $repo = $cfg['repo'] ?? 'uplating-backup';
        $branch = $cfg['branch'] ?? 'main';
        $prefix = (string) config('backup.path_prefix', 'uplating');

        $fileName = basename($gzPath);
        $path = 'backups/' . $prefix . '/' . $fileName;
        $baseUrl = "https://api.github.com/repos/{$owner}/{$repo}/contents/{$path}";

        // 1. 取已有文件 sha：200 取 sha（覆盖用）；404 视为新建（正常情况，不报错）。
        //    GET 不加 retry —— Laravel Http::retry() 默认 $throw=true，会把 404 也当失败重试并抛异常，
        //    与「404 = 新建」语义冲突。
        $get = $this->githubRequest('GET', $baseUrl);
        $sha = null;
        if ($get->status() === 200) {
            $sha = data_get($get->json(), 'sha');
        } elseif ($get->status() !== 404) {
            throw new \RuntimeException('GitHub 查询文件失败：HTTP ' . $get->status() . ' ' . $get->body());
        }

        // 2. PUT 覆盖/新建（重试 2 次；最终失败由 retry 抛 RequestException，转成带上下文的异常）
        $content = file_get_contents($gzPath);
        if ($content === false) {
            throw new \RuntimeException('读取备份文件失败：' . $gzPath);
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
        } catch (\Illuminate\Http\Client\RequestException $e) {
            throw new \RuntimeException('GitHub 推送失败：' . $e->getMessage(), 0, $e);
        }
        if ($put->failed()) {
            throw new \RuntimeException('GitHub 推送失败：HTTP ' . $put->status() . ' ' . $put->body());
        }

        return ['status' => 'ok', 'repo' => "{$owner}/{$repo}", 'path' => $path];
    }

    /**
     * 远端保留策略（B-03）：列出目录下 .sqlite.gz，按文件名时间序保留最近 $keep 份，删最旧。
     * Token 为空 / 目录不存在（404）时静默返回 0。
     */
    public function pruneRemote(int $keep): int
    {
        $cfg = config('services.backup_github', []);
        $token = $cfg['token'] ?? null;
        if (! $token) {
            return 0;
        }

        $owner = $cfg['owner'] ?? 'qaz12332';
        $repo = $cfg['repo'] ?? 'uplating-backup';
        $prefix = (string) config('backup.path_prefix', 'uplating');
        $dirPath = 'backups/' . $prefix;

        $list = $this->githubRequest('GET', "https://api.github.com/repos/{$owner}/{$repo}/contents/{$dirPath}");
        if ($list->status() === 404) {
            return 0; // 目录不存在，无远端可清
        }
        if ($list->failed()) {
            throw new \RuntimeException('GitHub 列目录失败：HTTP ' . $list->status() . ' ' . $list->body());
        }

        // 文件名含 Ymd_His 时间戳，字典序 = 时间序（最旧在前）
        $files = collect($list->json())
            ->filter(fn ($f) => ($f['type'] ?? '') === 'file' && str_ends_with((string) ($f['name'] ?? ''), '.sqlite.gz'))
            ->sortBy(fn ($f) => (string) $f['name'])
            ->values();

        $removed = 0;
        while ($files->count() > max(0, $keep)) {
            $oldest = $files->shift();
            try {
                $del = $this->githubRequest(
                    'DELETE',
                    "https://api.github.com/repos/{$owner}/{$repo}/contents/{$dirPath}/" . ($oldest['name'] ?? ''),
                    ['message' => 'Prune old backup ' . ($oldest['name'] ?? '')],
                    2
                );
            } catch (\Illuminate\Http\Client\RequestException $e) {
                throw new \RuntimeException('GitHub 删除旧备份失败：' . $e->getMessage(), 0, $e);
            }
            if ($del->failed()) {
                throw new \RuntimeException('GitHub 删除旧备份失败：HTTP ' . $del->status() . ' ' . $del->body());
            }
            $removed++;
        }

        return $removed;
    }

    /**
     * 本地备份文件列表（.sqlite.gz，按时间倒序）。
     *
     * @return array<int, array{file: string, size: int, time: int}>
     */
    public function listLocal(): array
    {
        $items = [];
        foreach ($this->localGzFiles() as $p) {
            $items[] = [
                'file' => basename($p),
                'size' => (int) filesize($p),
                'time' => (int) filemtime($p),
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
     * 统一 GitHub 请求：Token 认证 + Accept 头 + 超时。
     *
     * @param  int  $retries  重试次数（默认 0）。PUT/DELETE 传 2（幂等可安全重试）；
     *                        GET 必须 0 —— Laravel retry() 默认 $throw=true 会把 404 当失败重试并抛异常，
     *                        与「404 = 新建」语义冲突。
     */
    private function githubRequest(string $method, string $url, ?array $body = null, int $retries = 0): Response
    {
        $token = config('services.backup_github.token');
        if (! $token) {
            throw new \RuntimeException('GitHub Token 未配置');
        }

        $request = Http::withToken($token)
            ->withHeaders(['Accept' => 'application/vnd.github+json'])
            ->timeout(120);

        if ($retries > 0) {
            $request = $request->retry($retries, 3000);
        }

        return match (strtoupper($method)) {
            'GET' => $request->get($url),
            'PUT' => $request->put($url, $body ?? []),
            'DELETE' => $request->delete($url, $body ?? []),
            default => throw new \InvalidArgumentException('不支持的 GitHub 请求方法：' . $method),
        };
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
}
