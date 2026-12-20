# Nghe chương (text-to-speech chạy trên máy người đọc)

Trang đọc chương (`/{story_slug}/chuong-{chaper_position}`) có nút **Nghe chương**. Server không xử lý âm thanh:

- **Giọng AI**: model [TinyVoca-Vi](https://huggingface.co/datmt24/tiny-voca-vi) v0.2.2 (Apache-2.0, 3 giọng nữ miền Bắc)
  chạy bằng ONNX Runtime Web trong Web Worker. Lần đầu người đọc tải khoảng 26 MB (model 14,3 MB + ONNX Runtime WASM 11,2 MB),
  các lần sau lấy từ Cache API của trình duyệt (chỉ có trên HTTPS).
- **Giọng của máy** (dự phòng): Web Speech API, dùng khi máy không chạy được model (thiếu WASM SIMD...), khi không tải được model,
  hoặc khi người đọc tự chọn trong danh sách giọng. Chỉ hiện nếu máy có giọng tiếng Việt.

Mã nguồn:

| File | Vai trò |
| --- | --- |
| `config/tts.php` | Bật/tắt, nơi chứa tài nguyên, danh sách file + SHA-256 (ghim phiên bản) |
| `app/Console/Commands/PublishTtsAssets.php` | Lệnh `tts:publish-assets`: tải, kiểm tra SHA-256, đăng lên R2 |
| `app/Http/Helpers/TtsHelper.php` | Cấu hình đưa xuống trình duyệt |
| `public/assets_global/js/tts/tts-worker.js` | Web Worker chạy model |
| `public/assets_global/js/tts/chapter-tts.js` | Tách đoạn, phát âm thanh, tô sáng đoạn đang đọc, bộ dự phòng Web Speech |
| `public/assets_global/js/tts/vendor/` | G2P của TinyVoca (phải cùng phiên bản với model) |
| `resources/views/client_page/chapers.blade.php` | Nút, thanh điều khiển, logic Vue |

## Triển khai

1. Đăng tài nguyên lên R2 (dùng cấu hình disk `r2` sẵn có, thư mục `tts/`):

   ```bash
   php artisan tts:publish-assets
   ```

   Lệnh tải từ nguồn gốc đã ghim phiên bản, dừng lại nếu sai SHA-256, đặt `Cache-Control: immutable` và đúng `Content-Type`.
   Chạy lại không sao: file đã có sẽ được bỏ qua.

2. Cấu hình CORS cho bucket R2 (Cloudflare dashboard → R2 → bucket → Settings → CORS Policy). Trình duyệt bắt buộc có CORS
   để tải model và nạp module ONNX Runtime từ tên miền R2:

   ```json
   [
     {
       "AllowedOrigins": ["https://hachoangdaide.online", "https://www.hachoangdaide.online"],
       "AllowedMethods": ["GET", "HEAD"],
       "AllowedHeaders": ["*"],
       "MaxAgeSeconds": 86400
     }
   ]
   ```

   Kiểm tra: `curl -sI -H "Origin: https://hachoangdaide.online" https://audio.hachoangdaide.online/tts/ort/1.20.1/ort-wasm-simd-threaded.js`
   phải có dòng `access-control-allow-origin`.

3. `.env` không cần thêm gì: mặc định lấy `CLOUDFLARE_R2_URL` + `/tts`. Tắt nhanh tính năng: `TTS_CLIENT_ENABLED=false`.
   Sau khi sửa `.env` nhớ chạy `php artisan config:clear` (hoặc `config:cache` nếu server đang cache cấu hình).

Nếu chưa đăng tài nguyên / chưa cấu hình được nơi chứa (`TTS_ASSETS_URL` và `CLOUDFLARE_R2_URL` đều trống), trang chỉ dùng giọng của máy.

## Chạy thử ở máy local

R2 không cho origin `http://*.test`, nên dùng bản chép vào `public/` (đã nằm trong `.gitignore`):

```bash
php artisan tts:publish-assets --target=public
```

rồi đặt `TTS_ASSETS_URL=/tts-assets` trong `.env`. Trên `http://` trình duyệt không có Cache API và `crypto.subtle`,
nên model được tải lại mỗi lần mở trang và bỏ qua bước kiểm tra SHA-256 phía trình duyệt; trên HTTPS thì có đủ.

## Nâng cấp model / ONNX Runtime

1. Chép `g2p.js` và `en_lexicon.js` cùng phiên bản model vào `public/assets_global/js/tts/vendor/` (bảng âm vị phải khớp model),
   đổi `?v=` khi `importScripts` trong `tts-worker.js`.
2. Trong `config/tts.php`: đổi `path` sang thư mục phiên bản mới (file được cache vĩnh viễn theo đường dẫn), cập nhật `source`,
   `sha256`, `size`. SHA-256 của file trên Hugging Face xem ở API `https://huggingface.co/api/models/<repo>/tree/<revision>/onnx`
   (trường `lfs.oid`).
3. `php artisan tts:publish-assets`. Cache cũ trong trình duyệt tự được dọn khi URL đổi.
4. Bộ nhớ: `tts-worker.js` hạ mức tối đa của bộ nhớ WASM dùng chung (ONNX Runtime khai báo 4 GB) xuống 512 MB, vì iPhone
   phải giữ trước đủ mức tối đa và sẽ báo `RangeError: Out of memory` sau vài chương. TinyVoca v0.2.2 dùng khoảng 100 MB.
   Model mới lớn hơn nhiều thì đo lại và tăng `WASM_MAX_PAGES` (1 trang = 64 KB).
5. Tăng `FVN_VERSION_LARAVEL` (`app/Helpers/Functions.php`) để trình duyệt tải lại `chapter-tts.js` / `tts-worker.js`.

## Giới hạn đã biết

- iOS Safari: âm thanh dừng khi khóa màn hình hoặc chuyển ứng dụng (người đọc bấm ▶ để nghe tiếp).
- Trình duyệt có thể chặn tự phát âm thanh khi tự sang chương sau; khi đó thanh điều khiển nhắc bấm ▶.
- Máy yếu / RAM thấp có thể tạo giọng chậm hơn tốc độ đọc; khi đó sẽ có quãng nghỉ giữa các đoạn.
- Mỗi chương là một trang mới nên giọng AI khởi động lại mỗi chương (lấy từ cache, khoảng 1-3 giây). Khi rời trang, bộ đọc
  tự giải phóng worker và AudioContext; nếu vẫn báo hết bộ nhớ thì chờ 2,5 giây thử lại một lần rồi mới chuyển sang giọng của máy.
- Nội dung đọc là nội dung đang hiển thị trên trang: chương trả phí chưa mua chỉ đọc phần xem trước và không tự sang chương.
