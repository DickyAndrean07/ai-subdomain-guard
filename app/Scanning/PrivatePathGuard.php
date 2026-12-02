<?php

declare(strict_types=1);

namespace App\Scanning;

use Closure;
use DomainException;
use Symfony\Component\Process\Process;
use Throwable;

final class PrivatePathGuard
{
    private const SID_SYSTEM = 'S-1-5-18';

    private const SID_ADMINISTRATORS = 'S-1-5-32-544';

    /**
     * @param  (Closure(string): array<string, mixed>)|null  $windowsAclInspector
     */
    public function __construct(
        private readonly ?Closure $windowsAclInspector = null,
    ) {}

    public function assertPrivateParentDirectory(string $parentDir): void
    {
        $this->rejectUnsafeLocation($parentDir);

        $realParent = realpath($parentDir);
        if ($realParent === false || ! is_dir($realParent)) {
            throw new DomainException('Direktori induk database publik tidak ditemukan.');
        }

        if (is_link($parentDir) || is_link($realParent)) {
            throw new DomainException('Direktori induk database publik tidak boleh berupa symlink.');
        }

        $this->rejectWebRoot($realParent);
        $this->assertOsPrivateAcl($realParent);
    }

    public function assertPrivateFile(string $filePath): void
    {
        $this->rejectUnsafeLocation($filePath);

        if (is_link($filePath)) {
            throw new DomainException('File database publik tidak boleh berupa symlink.');
        }

        $realFile = realpath($filePath);
        if ($realFile === false || ! is_file($realFile)) {
            throw new DomainException('File database publik tidak ditemukan.');
        }

        if (DatasetGuard::normalizePathString($realFile) === DatasetGuard::defaultFixtureDatabasePath()) {
            throw new DomainException('Database default fixture (database/database.sqlite) dilarang dipakai sebagai dataset publik.');
        }

        $this->rejectWebRoot($realFile);
        $this->assertPrivateParentDirectory(dirname($realFile));
        $this->assertOsPrivateAcl($realFile);
    }

    private function rejectUnsafeLocation(string $path): void
    {
        $trimmed = trim($path);
        if ($trimmed === '' || str_contains($trimmed, "\0")) {
            throw new DomainException('Path lokasi database publik tidak valid.');
        }

        if (str_starts_with($trimmed, '\\\\') || str_starts_with($trimmed, '//')) {
            throw new DomainException('Path jaringan/UNC dilarang untuk database publik.');
        }
    }

    private function rejectWebRoot(string $resolvedPath): void
    {
        $normalizedTarget = DatasetGuard::normalizePathString($resolvedPath);
        $publicRoot = realpath(public_path());
        $normalizedPublic = DatasetGuard::normalizePathString($publicRoot !== false ? $publicRoot : public_path());
        $normalizedPublic = rtrim($normalizedPublic, '/');

        if ($normalizedTarget === $normalizedPublic || str_starts_with($normalizedTarget, $normalizedPublic.'/')) {
            throw new DomainException('Path di dalam web root (public/) dilarang untuk database publik.');
        }
    }

    private function assertOsPrivateAcl(string $resolvedPath): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->assertWindowsPrivateAcl($resolvedPath);

            return;
        }

        $perms = @fileperms($resolvedPath);
        $owner = @fileowner($resolvedPath);
        if ($perms === false || $owner === false || ! function_exists('posix_geteuid')) {
            throw new DomainException('Izin akses POSIX tidak dapat diverifikasi dengan yakin; lokasi ditolak (fail-closed).');
        }

        if ($owner !== posix_geteuid()) {
            throw new DomainException('Pemilik file/direktori tidak cocok dengan pengguna proses saat ini.');
        }

        if (($perms & 0077) !== 0) {
            throw new DomainException('Izin file/direktori terlalu permisif (dapat diakses group/other).');
        }
    }

    private function assertWindowsPrivateAcl(string $resolvedPath): void
    {
        try {
            $snapshot = $this->windowsAclInspector !== null
                ? ($this->windowsAclInspector)($resolvedPath)
                : $this->inspectWindowsAclViaPowerShell($resolvedPath);
        } catch (Throwable $exception) {
            if ($exception instanceof DomainException) {
                throw $exception;
            }
            throw new DomainException('Gagal memverifikasi ACL Windows secara meyakinkan (fail-closed): '.$exception->getMessage(), previous: $exception);
        }

        $currentSid = $snapshot['current_sid'] ?? null;
        $ownerSid = $snapshot['owner_sid'] ?? null;
        $rules = $snapshot['rules'] ?? null;

        if (! is_string($currentSid) || ! $this->isValidSid($currentSid)
            || ! is_string($ownerSid) || ! $this->isValidSid($ownerSid)
            || ! is_array($rules) || ! array_is_list($rules) || $rules === []) {
            throw new DomainException('Hasil pemeriksaan ACL Windows tidak lengkap atau tidak valid (fail-closed).');
        }

        $allowedSids = [$currentSid, self::SID_SYSTEM, self::SID_ADMINISTRATORS];

        if (! in_array($ownerSid, $allowedSids, true)) {
            throw new DomainException('Pemilik ACL Windows bukan pengguna saat ini atau sistem ('.$ownerSid.').');
        }

        $currentUserAllowed = false;

        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                throw new DomainException('Entri aturan ACL Windows tidak valid (fail-closed).');
            }
            $sid = $rule['sid'] ?? null;
            $type = $rule['type'] ?? null;

            if (! is_string($sid) || ! $this->isValidSid($sid) || ! is_string($type)) {
                throw new DomainException('SID atau tipe aturan ACL Windows tidak valid (fail-closed).');
            }

            if ($type !== 'Allow') {
                continue;
            }

            if (! in_array($sid, $allowedSids, true)) {
                throw new DomainException('Lokasi dapat diakses pengguna/grup lain di Windows (SID '.$sid.'); gunakan direktori privat khusus operator.');
            }

            if ($sid === $currentSid) {
                $currentUserAllowed = true;
            }
        }

        if (! $currentUserAllowed && ! in_array($currentSid, [self::SID_SYSTEM, self::SID_ADMINISTRATORS], true)) {
            throw new DomainException('Pengguna operator saat ini tidak memiliki izin eksplisit yang terverifikasi pada lokasi privat.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectWindowsAclViaPowerShell(string $resolvedPath): array
    {
        $script = <<<'PS1'
$ErrorActionPreference = 'Stop'
$p = $env:GUARD_ACL_TARGET_PATH
$me = [System.Security.Principal.WindowsIdentity]::GetCurrent().User.Value
$acl = Get-Acl -LiteralPath $p
$owner = $acl.GetOwner([System.Security.Principal.SecurityIdentifier]).Value
$rules = @($acl.GetAccessRules($true, $true, [System.Security.Principal.SecurityIdentifier]) | ForEach-Object {
    @{
        sid = $_.IdentityReference.Value
        type = $_.AccessControlType.ToString()
        rights = [int]$_.FileSystemRights
        inherited = [bool]$_.IsInherited
    }
})
@{
    current_sid = $me
    owner_sid = $owner
    rules = $rules
} | ConvertTo-Json -Depth 4 -Compress
PS1;

        $process = new Process(
            ['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script],
            null,
            ['GUARD_ACL_TARGET_PATH' => $resolvedPath],
            null,
            5.0,
        );
        $process->run();

        if (! $process->isSuccessful()) {
            throw new DomainException('Pemeriksaan ACL Windows melalui PowerShell gagal (exit '.$process->getExitCode().').');
        }

        $decoded = json_decode(trim($process->getOutput()), true);
        if (! is_array($decoded)) {
            throw new DomainException('Output pemeriksaan ACL Windows bukan JSON valid.');
        }

        return $decoded;
    }

    private function isValidSid(string $sid): bool
    {
        return preg_match('/\AS-1-\d+(?:-\d+)+\z/', $sid) === 1;
    }
}
