<?php

namespace App\Http\Helpers;

use Illuminate\Support\Str;

class TtsHelper
{
    /**
     * Cấu hình đưa xuống trình duyệt cho tính năng Nghe chương.
     * assets = null khi chưa cấu hình nơi chứa model: trang chỉ dùng giọng đọc có sẵn của máy.
     */
    public static function clientConfig(): ?array
    {
        if (!config('tts.enabled')) {
            return null;
        }

        $base = rtrim((string) config('tts.assets_url'), '/');
        if (Str::startsWith($base, '/')) {
            // Đường dẫn trên chính site (chạy thử local, vd. /tts-assets). Worker cần URL đầy đủ để làm khóa cache.
            $base = url($base);
        }

        $assets = null;
        if (Str::startsWith($base, ['http://', 'https://'])) {
            $map = ['model' => 'model', 'ortLoader' => 'ort_loader', 'ortGlue' => 'ort_glue', 'ortWasm' => 'ort_wasm'];
            foreach ($map as $key => $name) {
                $asset = config("tts.assets.$name");
                $assets[$key] = [
                    'url' => $base . '/' . $asset['path'],
                    'sha256' => $asset['sha256'],
                    'size' => $asset['size'],
                ];
            }
        }

        return [
            'workerUrl' => asset('assets_global/js/tts/tts-worker.js?v=' . FVN_VERSION_LARAVEL),
            'assets' => $assets,
            'downloadMb' => $assets ? (int) round(($assets['model']['size'] + $assets['ortWasm']['size']) / 1e6) : 0,
        ];
    }
}
