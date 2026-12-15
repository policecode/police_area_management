<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Tải model TTS + ONNX Runtime từ nguồn gốc (đã ghim phiên bản), kiểm tra SHA-256
 * rồi đăng lên R2 (hoặc chép vào public/ để chạy thử ở máy local).
 * Danh sách file nằm trong config/tts.php.
 */
class PublishTtsAssets extends Command
{
    protected $signature = 'tts:publish-assets
        {--target=r2 : r2 (mặc định) hoặc public (chép vào public/tts-assets để chạy thử local)}
        {--force : Đăng lại kể cả khi file đã có}';

    protected $description = 'Đăng model TTS và ONNX Runtime cho tính năng Nghe chương lên R2';

    private const CACHE_CONTROL = 'public, max-age=31536000, immutable';

    public function handle()
    {
        $target = $this->option('target');
        if (!in_array($target, ['r2', 'public'], true)) {
            $this->error('--target chỉ nhận r2 hoặc public');
            return 1;
        }

        $assets = config('tts.assets');
        $tmpDir = storage_path('app/tts-download');
        File::ensureDirectoryExists($tmpDir);

        try {
            foreach ($assets as $name => $asset) {
                if (!$this->option('force') && $this->alreadyPublished($target, $asset)) {
                    $this->line("<info>✓</info> {$asset['path']} đã có, bỏ qua");
                    continue;
                }

                $tmp = $tmpDir . '/' . $name;
                $this->line("↓ Tải {$name} từ {$asset['source']}");
                $response = Http::withOptions(['sink' => $tmp])->timeout(600)->get($asset['source']);
                if (!$response->successful()) {
                    $this->error("Tải {$name} thất bại: HTTP {$response->status()}");
                    return 1;
                }

                $hash = hash_file('sha256', $tmp);
                if (!hash_equals($asset['sha256'], $hash)) {
                    $this->error("Sai SHA-256 của {$name}: cần {$asset['sha256']}, nhận được {$hash}. Dừng lại, không đăng file này.");
                    return 1;
                }
                if (filesize($tmp) !== $asset['size']) {
                    $this->error("Sai dung lượng của {$name}: cần {$asset['size']} byte, nhận được " . filesize($tmp));
                    return 1;
                }

                $this->publish($target, $asset, $tmp);
                $this->line("<info>↑</info> {$asset['path']} (" . number_format($asset['size'] / 1e6, 1) . ' MB)');
            }
        } finally {
            File::deleteDirectory($tmpDir);
        }

        $this->newLine();
        if ($target === 'r2') {
            $base = rtrim((string) config('filesystems.disks.r2.url'), '/') . '/' . config('tts.r2_prefix');
            $this->info("Xong. Tài nguyên ở: {$base}");
            $this->line('Nhớ cấu hình CORS cho bucket R2 (xem docs/tts.md) để trình duyệt được phép tải các file này.');
        } else {
            $this->info('Xong. Tài nguyên ở: ' . public_path('tts-assets'));
            $this->line('Đặt TTS_ASSETS_URL=/tts-assets trong .env để trang dùng bản local này.');
        }

        return 0;
    }

    private function alreadyPublished(string $target, array $asset): bool
    {
        if ($target === 'public') {
            $file = public_path('tts-assets/' . $asset['path']);
            return is_file($file) && hash_file('sha256', $file) === $asset['sha256'];
        }

        $disk = Storage::disk('r2');
        $key = config('tts.r2_prefix') . '/' . $asset['path'];
        return $disk->exists($key) && (int) $disk->size($key) === $asset['size'];
    }

    private function publish(string $target, array $asset, string $tmp): void
    {
        if ($target === 'public') {
            $file = public_path('tts-assets/' . $asset['path']);
            File::ensureDirectoryExists(dirname($file));
            File::copy($tmp, $file);
            return;
        }

        $stream = fopen($tmp, 'r');
        try {
            Storage::disk('r2')->put(config('tts.r2_prefix') . '/' . $asset['path'], $stream, [
                'visibility' => 'public',
                'ContentType' => $asset['type'],
                'CacheControl' => self::CACHE_CONTROL,
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }
}
