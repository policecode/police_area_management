<?php

/*
|--------------------------------------------------------------------------
| Nghe chương (text-to-speech chạy trên máy người đọc)
|--------------------------------------------------------------------------
|
| Model TinyVoca-Vi chạy bằng ONNX Runtime Web trong trình duyệt. Server không
| xử lý âm thanh, chỉ phục vụ file tĩnh. Các file lớn (model, ONNX Runtime) được
| tự host trên R2 bằng lệnh: php artisan tts:publish-assets
|
| Khi đổi phiên bản model / ONNX Runtime: đổi 'path' sang thư mục phiên bản mới
| (file được cache vĩnh viễn theo đường dẫn), cập nhật 'source', 'sha256', 'size',
| chép g2p.js + en_lexicon.js cùng phiên bản vào public/assets_global/js/tts/vendor
| rồi chạy lại lệnh publish.
|
*/

return [

    // Tắt nhanh tính năng: TTS_CLIENT_ENABLED=false
    'enabled' => env('TTS_CLIENT_ENABLED', true),

    // Thư mục gốc chứa tài nguyên. Mặc định: thư mục "tts" trên R2 (CLOUDFLARE_R2_URL).
    // Chạy thử ở máy local (R2 không cho phép origin .test): chạy lệnh publish với --target=public
    // rồi đặt TTS_ASSETS_URL=/tts-assets
    // Để trống cả hai thì trang chỉ dùng giọng đọc có sẵn của máy (Web Speech API).
    'assets_url' => env('TTS_ASSETS_URL') ?: (env('CLOUDFLARE_R2_URL') ? rtrim(env('CLOUDFLARE_R2_URL'), '/') . '/tts' : ''),

    // Thư mục con trên disk R2 khi publish (khớp với assets_url mặc định)
    'r2_prefix' => 'tts',

    'assets' => [
        'model' => [
            'path' => 'tiny-voca-vi/v0.2.2/tiny-voca-vi-v0.2.2-hnvocos-fp16.onnx',
            'source' => 'https://huggingface.co/datmt24/tiny-voca-vi/resolve/74caa6228cad0175eeb29c163af794a9f95176de/onnx/tiny-voca-vi-v0.2.2-hnvocos-fp16.onnx',
            'sha256' => '5364cbf35cd55d7546dce91d6d48b93a67c2bd2426bd952ab267362c07b8915c',
            'size' => 14328012,
            'type' => 'application/octet-stream',
        ],
        'ort_loader' => [
            'path' => 'ort/1.20.1/ort.wasm.min.js',
            'source' => 'https://cdn.jsdelivr.net/npm/onnxruntime-web@1.20.1/dist/ort.wasm.min.js',
            'sha256' => 'e66568724f8848e57cc2a56e4bea3a5b86ce3ff81b2da11eac8ed7ab02b27bd4',
            'size' => 49026,
            'type' => 'text/javascript',
        ],
        // Bản gốc tên .mjs; lưu thành .js để mọi server trả đúng kiểu JavaScript (import module bắt buộc)
        'ort_glue' => [
            'path' => 'ort/1.20.1/ort-wasm-simd-threaded.js',
            'source' => 'https://cdn.jsdelivr.net/npm/onnxruntime-web@1.20.1/dist/ort-wasm-simd-threaded.mjs',
            'sha256' => '745eb7c0ce6f18a6aa521971b2877babc7ffb27eecb58ab3bc6e5ef4692672e8',
            'size' => 24618,
            'type' => 'text/javascript',
        ],
        'ort_wasm' => [
            'path' => 'ort/1.20.1/ort-wasm-simd-threaded.wasm',
            'source' => 'https://cdn.jsdelivr.net/npm/onnxruntime-web@1.20.1/dist/ort-wasm-simd-threaded.wasm',
            'sha256' => '207d02be4591c156b0a98f024f3d58005b5b04c92274d759fb390338c63559ea',
            'size' => 11246032,
            'type' => 'application/wasm',
        ],
    ],

];
