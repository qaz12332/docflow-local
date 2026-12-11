<?php

namespace App\Support;

/**
 * 纯 PHP ustar 打包/解包器（零扩展、零 Composer 依赖）。
 *
 * 设计约束：
 * - 镜像是离线成品，不能假设有 tar 二进制，也不能假设 phar.readonly=0 / ZipArchive 存在；
 *   这里只依赖 PHP 基础 IO + zlib（gzencode/gzwrite 已在用的能力）。
 * - 输出是标准 .tar.gz，客户用 tar / 7z / WinRAR 均可解开。
 * - unpack() 带路径白名单：拒绝 ..、绝对路径、Windows 盘符、符号链接与白名单外路径，
 *   防止恶意备份包覆盖系统代码或写到 storage 之外。
 */
final class TarPacker
{
    /** tar 块大小（字节）。 */
    private const BLOCK_SIZE = 512;

    /** 普通文件 / 目录的 typeflag；其余（1 硬链接、2 符号链接等）一律拒绝。 */
    private const TYPE_REGULAR = '0';
    private const TYPE_REGULAR_NUL = "\0";
    private const TYPE_DIRECTORY = '5';

    /**
     * 把 sourceDir 下所有普通文件打成标准 .tar.gz。
     *
     * @param  string  $sourceDir  待打包目录（绝对路径）
     * @param  string  $outPath    输出 .tar.gz 绝对路径
     * @return string 实际写出的 .tar.gz 绝对路径
     */
    public function pack(string $sourceDir, string $outPath): string
    {
        if (! is_dir($sourceDir)) {
            throw new \RuntimeException('待打包目录不存在：' . $sourceDir);
        }

        $base = realpath($sourceDir);
        if ($base === false) {
            throw new \RuntimeException('无法解析待打包目录：' . $sourceDir);
        }

        // 可选加速：仅显式打开 backup.use_system_tar 且找到系统 tar 时尝试；
        // 任何失败都静默回退纯 PHP 实现，绝不把系统 tar 变成硬依赖。
        if ((bool) config('backup.use_system_tar', false) && function_exists('proc_open')) {
            $tarBin = $this->findSystemTar();
            if ($tarBin !== null && $this->packWithSystemTar($tarBin, $base, $outPath)) {
                return realpath($outPath) ?: $outPath;
            }
        }

        $outDir = dirname($outPath);
        if (! is_dir($outDir) && ! @mkdir($outDir, 0755, true) && ! is_dir($outDir)) {
            throw new \RuntimeException('无法创建备份包目录：' . $outDir);
        }

        $files = $this->collectFiles($base);
        sort($files, SORT_STRING);

        // 先写裸 tar 到临时文件，再流式 gzip，避免整包常驻内存。
        $tmpTar = $outPath . '.tmp-' . bin2hex(random_bytes(4));
        $tar = @fopen($tmpTar, 'wb');
        if ($tar === false) {
            throw new \RuntimeException('无法创建临时 tar 文件：' . $tmpTar);
        }

        try {
            foreach ($files as $rel) {
                $abs = $base . '/' . $rel;
                $size = filesize($abs);
                $mtime = filemtime($abs);
                if ($size === false || $mtime === false) {
                    throw new \RuntimeException('读取打包文件元数据失败：' . $rel);
                }

                fwrite($tar, $this->tarHeader($rel, $size, $mtime, false));

                $in = @fopen($abs, 'rb');
                if ($in === false) {
                    throw new \RuntimeException('无法读取打包文件：' . $rel);
                }
                while (! feof($in)) {
                    $chunk = fread($in, 65536);
                    if ($chunk === false) {
                        fclose($in);
                        throw new \RuntimeException('读取打包文件失败：' . $rel);
                    }
                    if ($chunk === '') {
                        break;
                    }
                    fwrite($tar, $chunk);
                }
                fclose($in);

                $padding = (self::BLOCK_SIZE - ($size % self::BLOCK_SIZE)) % self::BLOCK_SIZE;
                if ($padding > 0) {
                    fwrite($tar, str_repeat("\0", $padding));
                }
            }

            // tar 文件以两个 512 字节空块结束。
            fwrite($tar, str_repeat("\0", self::BLOCK_SIZE * 2));
        } finally {
            fclose($tar);
        }

        try {
            $gz = @gzopen($outPath, 'wb9');
            if ($gz === false) {
                throw new \RuntimeException('无法创建 gzip 备份包：' . $outPath);
            }
            $reader = @fopen($tmpTar, 'rb');
            if ($reader === false) {
                gzclose($gz);
                throw new \RuntimeException('无法读取临时 tar 文件：' . $tmpTar);
            }
            while (! feof($reader)) {
                $chunk = fread($reader, 65536);
                if ($chunk === false) {
                    fclose($reader);
                    gzclose($gz);
                    throw new \RuntimeException('写入 gzip 备份包失败：' . $outPath);
                }
                if ($chunk === '') {
                    break;
                }
                if (gzwrite($gz, $chunk) === false) {
                    fclose($reader);
                    gzclose($gz);
                    throw new \RuntimeException('写入 gzip 备份包失败：' . $outPath);
                }
            }
            fclose($reader);
            gzclose($gz);
        } finally {
            @unlink($tmpTar);
        }

        return realpath($outPath) ?: $outPath;
    }

    /**
     * 安全解包：只解出 allowedRoots 允许的相对路径，其余一律拒绝。
     *
     * @param  string        $archive       .tar.gz 绝对路径
     * @param  string        $targetDir     解包目标目录
     * @param  list<string>  $allowedRoots  允许的路径或目录前缀（如 public/brand）
     * @return list<string> 解出的相对路径列表
     */
    public function unpack(string $archive, string $targetDir, array $allowedRoots): array
    {
        if (! is_file($archive)) {
            throw new \RuntimeException('备份包不存在：' . $archive);
        }

        $raw = file_get_contents($archive);
        if ($raw === false) {
            throw new \RuntimeException('读取备份包失败：' . $archive);
        }
        $tar = @gzdecode($raw);
        if ($tar === false) {
            throw new \RuntimeException('备份包 gzip 解压失败，文件可能已损坏：' . basename($archive));
        }

        if (! is_dir($targetDir) && ! @mkdir($targetDir, 0755, true) && ! is_dir($targetDir)) {
            throw new \RuntimeException('无法创建解包目录：' . $targetDir);
        }
        $base = realpath($targetDir);
        if ($base === false) {
            throw new \RuntimeException('无法解析解包目录：' . $targetDir);
        }

        $written = [];
        $offset = 0;
        $total = strlen($tar);

        while ($offset + self::BLOCK_SIZE <= $total) {
            $header = substr($tar, $offset, self::BLOCK_SIZE);
            $offset += self::BLOCK_SIZE;

            if (trim($header, "\0") === '') {
                break; // 结束块
            }

            if (! $this->validChecksum($header)) {
                throw new \RuntimeException('备份包 tar 头校验失败，文件可能已损坏');
            }

            $nameField = rtrim(substr($header, 0, 100), "\0");
            $prefixField = rtrim(substr($header, 345, 155), "\0");
            $rawName = $prefixField !== '' ? $prefixField . '/' . $nameField : $nameField;

            $sizeField = trim(substr($header, 124, 12), "\0 ");
            $size = $sizeField === '' ? 0 : intval($sizeField, 8);
            $type = $header[156] ?? self::TYPE_REGULAR;
            if (! in_array($type, [self::TYPE_REGULAR, self::TYPE_REGULAR_NUL, self::TYPE_DIRECTORY], true)) {
                throw new \RuntimeException('备份包包含不支持的归档类型（链接/设备文件），已拒绝：' . $rawName);
            }

            // 路径白名单在读取文件内容之前完成，恶意路径不会落盘。
            $rel = $this->safeRelPath($rawName, $allowedRoots);

            if ($offset + $size > $total) {
                throw new \RuntimeException('备份包数据截断：' . $rel);
            }
            $data = substr($tar, $offset, $size);
            $offset += $size;
            $padding = (self::BLOCK_SIZE - ($size % self::BLOCK_SIZE)) % self::BLOCK_SIZE;
            $offset += $padding;

            if ($type === self::TYPE_DIRECTORY) {
                continue;
            }

            $dest = $base . '/' . $rel;
            $parent = dirname($dest);
            if (! is_dir($parent) && ! @mkdir($parent, 0755, true) && ! is_dir($parent)) {
                throw new \RuntimeException('无法创建解包子目录：' . $rel);
            }
            $canonicalParent = realpath($parent);
            if ($canonicalParent === false || ! str_starts_with($canonicalParent . '/', $base . '/')) {
                throw new \RuntimeException('解包路径越界，已拒绝：' . $rel);
            }
            if (file_put_contents($dest, $data) === false) {
                throw new \RuntimeException('写入解包文件失败：' . $rel);
            }
            $written[] = $rel;
        }

        if ($written === []) {
            throw new \RuntimeException('备份包为空或 tar 格式无法识别');
        }

        return $written;
    }

    /**
     * 探测常见系统 tar 路径（不执行 shell、不依赖 which）。
     */
    private function findSystemTar(): ?string
    {
        foreach (['/usr/bin/tar', '/bin/tar', '/usr/local/bin/tar', '/sbin/tar'] as $candidate) {
            if (is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * 用系统 tar 打包；成功 true，任何失败都返回 false 让调用方回退纯 PHP。
     */
    private function packWithSystemTar(string $tarBin, string $base, string $outPath): bool
    {
        $files = $this->collectFiles($base);
        if ($files === []) {
            return false;
        }
        sort($files, SORT_STRING);

        $outDir = dirname($outPath);
        if (! is_dir($outDir) && ! @mkdir($outDir, 0755, true) && ! is_dir($outDir)) {
            return false;
        }

        // 显式传文件列表，避免 tar -C dir . 产出 ./ 前缀（解包白名单会拒绝 . 段）。
        // 强制 ustar：避免 bsdtar 默认 PAX 格式产生 PaxHeader 元数据条目（解包器不接受）。
        $command = array_merge([$tarBin, '--format=ustar', '-czf', $outPath, '-C', $base], $files);
        // macOS bsdtar 默认附带 ._ AppleDouble 文件，会被还原白名单拒绝；显式关闭。
        $env = function_exists('getenv') ? (getenv() ?: []) : [];
        $env['COPYFILE_DISABLE'] = '1';
        $env['COPYFILE_DISABLE_ALL'] = '1';
        $process = @proc_open($command, [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, null, $env);
        if (! is_resource($process)) {
            return false;
        }

        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0 || ! is_file($outPath)) {
            @unlink($outPath);

            return false;
        }

        return true;
    }

    /**
     * 生成 512 字节 ustar 头。
     */
    private function tarHeader(string $relPath, int $size, int $mtime, bool $dir): string
    {
        $name = str_replace('\\', '/', $relPath);
        $prefix = '';

        if (strlen($name) > 100) {
            $slash = strrpos(substr($name, 0, 100), '/');
            if ($slash === false || strlen(substr($name, 0, $slash)) > 155 || strlen(substr($name, $slash + 1)) > 100) {
                throw new \RuntimeException('文件路径超出 ustar 支持长度：' . $relPath);
            }
            $prefix = substr($name, 0, $slash);
            $name = substr($name, $slash + 1);
        }

        $type = $dir ? self::TYPE_DIRECTORY : self::TYPE_REGULAR;

        $header = str_pad($name, 100, "\0")
            . str_pad(sprintf('%07o', 0644), 8, "\0")
            . str_pad(sprintf('%07o', 0), 8, "\0")
            . str_pad(sprintf('%07o', 0), 8, "\0")
            . str_pad(sprintf('%011o', $size), 12, "\0")
            . str_pad(sprintf('%011o', $mtime), 12, "\0")
            . str_repeat(' ', 8)
            . $type
            . str_repeat("\0", 100)
            . "ustar\0"
            . '00'
            . str_repeat("\0", 32)
            . str_repeat("\0", 32)
            . str_repeat("\0", 8)
            . str_repeat("\0", 8)
            . str_pad($prefix, 155, "\0")
            . str_repeat("\0", 12);

        if (strlen($header) !== self::BLOCK_SIZE) {
            throw new \LogicException('ustar 头长度错误：' . strlen($header));
        }

        $checksum = 0;
        for ($i = 0; $i < self::BLOCK_SIZE; $i++) {
            $checksum += ord($header[$i]);
        }

        return substr_replace($header, sprintf('%06o', $checksum) . "\0 ", 148, 8);
    }

    /**
     * 校验 tar 头的 chksum 字段（把该字段按 8 个空格处理）。
     */
    private function validChecksum(string $header): bool
    {
        $field = substr($header, 148, 8);
        $expected = intval(trim($field, "\0 "), 8);
        $withSpaces = substr_replace($header, str_repeat(' ', 8), 148, 8);

        $actual = 0;
        for ($i = 0; $i < self::BLOCK_SIZE; $i++) {
            $actual += ord($withSpaces[$i]);
        }

        return $expected === $actual;
    }

    /**
     * 路径安全校验：拒绝 ..、绝对路径、盘符、空段；再检查白名单前缀。
     */
    private function safeRelPath(string $path, array $allowedRoots): string
    {
        $rel = $this->normalizeRelative($path);

        foreach ($allowedRoots as $root) {
            $allowed = $this->normalizeRoot((string) $root);
            if ($rel === $allowed || ($allowed !== '' && str_starts_with($rel, $allowed . '/'))) {
                return $rel;
            }
        }

        throw new \RuntimeException('备份包包含不允许的路径，已拒绝：' . $path);
    }

    private function normalizeRoot(string $root): string
    {
        $root = str_replace('\\', '/', trim($root));
        $root = trim($root, '/');

        return $root;
    }

    private function normalizeRelative(string $path): string
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new \RuntimeException('备份包包含非法路径，已拒绝');
        }

        $path = str_replace('\\', '/', $path);
        if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:/', $path) === 1) {
            throw new \RuntimeException('备份包包含绝对路径，已拒绝：' . $path);
        }

        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new \RuntimeException('备份包包含非法路径段（../ 或空段），已拒绝：' . $path);
            }
            $segments[] = $segment;
        }

        return implode('/', $segments);
    }

    /**
     * @return list<string>
     */
    private function collectFiles(string $base): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $item) {
            /** @var \SplFileInfo $item */
            if (! $item->isFile() || $item->isLink()) {
                continue;
            }
            $path = $item->getPathname();
            $rel = substr($path, strlen($base) + 1);
            if ($rel === false || $rel === '') {
                continue;
            }
            // 只打包安全相对路径，杜绝意外写入归档外文件。
            $this->normalizeRelative($rel);
            $files[] = str_replace('\\', '/', $rel);
        }

        return $files;
    }
}
