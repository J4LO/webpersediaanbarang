<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

trait ServesTransactionEvidence
{
    protected function serveEvidenceResponse(
        Request $request,
        ?string $storedPath,
        string $expectedPrefix,
        string $featurePermission,
    ): BinaryFileResponse {
        $user = $request->user();
        if ($user === null) {
            abort(401);
        }

        if (! $user->hasPermission($featurePermission, 'read') && ! $user->hasPermission($featurePermission, 'update')) {
            abort(403, __('Anda tidak memiliki hak akses untuk melihat bukti transaksi ini.'));
        }

        $normalized = ltrim(str_replace('\\', '/', trim((string) $storedPath)), '/');
        if ($normalized === '') {
            abort(404, __('Belum ada bukti transaksi.'));
        }

        if (str_contains($normalized, "\0") || str_contains($normalized, '..')) {
            abort(403, __('Path bukti transaksi tidak valid.'));
        }

        $pattern = '#^'.preg_quote($expectedPrefix, '#').'/[A-Za-z0-9._-]+$#';
        if (preg_match($pattern, $normalized) !== 1) {
            abort(403, __('Lokasi file bukti tidak diizinkan.'));
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($normalized)) {
            abort(404, __('File bukti transaksi tidak ditemukan.'));
        }

        $diskRoot = realpath($disk->path(''));
        $fileRealPath = realpath($disk->path($normalized));

        if ($diskRoot === false || $fileRealPath === false || ! is_file($fileRealPath)) {
            abort(404, __('File bukti transaksi tidak ditemukan.'));
        }

        $normalizedRoot = rtrim(str_replace('\\', '/', $diskRoot), '/').'/';
        $normalizedFile = str_replace('\\', '/', $fileRealPath);
        if (! str_starts_with($normalizedFile, $normalizedRoot)) {
            abort(403, __('Akses file di luar direktori yang diizinkan ditolak.'));
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($fileRealPath) ?: $disk->mimeType($normalized);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (! is_string($mimeType) || ! in_array($mimeType, $allowedMimes, true)) {
            abort(403, __('Tipe file bukti tidak didukung untuk pratinjau aman.'));
        }

        return response()->file($fileRealPath, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline; filename="'.basename($normalized).'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }
}
