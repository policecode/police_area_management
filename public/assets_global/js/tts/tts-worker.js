// Web Worker cho tính năng "Nghe chương": chạy model TinyVoca-Vi ngay trên máy người đọc.
// ONNX Runtime Web chạy WASM 1 luồng nên không cần bật cross-origin isolation (COOP/COEP),
// vì bật lên sẽ làm hỏng AdSense / Facebook SDK / Google Analytics.
// Model và ONNX Runtime được tự host (xem config/tts.php, lệnh php artisan tts:publish-assets).
//
// Nhận:  {type:'init', assets:{ortLoader:{url}, ortGlue:{url}, ortWasm:{url,sha256,size}, model:{url,sha256,size}}}
//        {type:'synth', id, gen, text, voiceId, speed}   -> tạo giọng cho một đoạn văn
//        {type:'cancel', gen}                            -> bỏ mọi việc có gen nhỏ hơn
// Gửi:   {type:'status', text, progress} | {type:'ready', fromCache, loadMs}
//        {type:'chunk', id, gen, audio(Float32Array 24 kHz), inferMs} | {type:'done', id, gen}
//        {type:'error', id, gen, message}

// en_lexicon.js phải nạp trước g2p.js (g2p.js đọc self.TINYVOCA_EN khi khởi tạo)
importScripts('vendor/en_lexicon.js?v=0.2.2', 'vendor/g2p.js?v=0.2.2');

const CACHE_NAME = 'tts-assets-v1';
const SAMPLE_RATE = 24000;

// ONNX Runtime 1.20 khai báo bộ nhớ WASM dùng chung, tối đa 4 GB. Bộ nhớ dùng chung không dời chỗ được nên trình
// duyệt phải giữ trước đủ vùng tối đa; trên iPhone nghe vài chương liên tiếp là hết chỗ ("RangeError: Out of memory").
// TinyVoca chỉ dùng khoảng 100 MB, nên hạ mức tối đa xuống 512 MB (vẫn thiếu thì 256 MB). 1 trang = 64 KB.
const WASM_MAX_PAGES = [8192, 4096];
(function limitWasmMemory() {
  const NativeMemory = WebAssembly.Memory;
  function Memory(desc) {
    if (!(desc && desc.shared && desc.maximum > WASM_MAX_PAGES[0])) return new NativeMemory(desc);
    let lastError;
    for (const maximum of WASM_MAX_PAGES) {
      if (maximum < desc.initial) continue;
      try {
        return new NativeMemory(Object.assign({}, desc, { maximum }));
      } catch (e) {
        lastError = e;
      }
    }
    throw lastError;
  }
  Memory.prototype = NativeMemory.prototype;
  WebAssembly.Memory = Memory;
})();

let session = null;
let hasVoiceId = false;
let hasStress = false;
let minGen = 0; // việc nào có gen < minGen thì đã bị hủy
let queue = Promise.resolve(); // một session ONNX không chạy được 2 lượt song song

function status(text, progress = null) {
  postMessage({ type: 'status', text, progress });
}

async function openCache(keepUrls) {
  try {
    if (typeof caches === 'undefined') return null; // Cache API chỉ có trên HTTPS hoặc localhost
    // Dọn cache của phiên bản cũ / bản thử nghiệm
    for (const name of await caches.keys()) {
      if (name.startsWith('tts-') && name !== CACHE_NAME) await caches.delete(name);
    }
    const cache = await caches.open(CACHE_NAME);
    for (const req of await cache.keys()) {
      if (!keepUrls.includes(req.url)) await cache.delete(req);
    }
    return cache;
  } catch (_) {
    return null;
  }
}

async function sha256Hex(bytes) {
  if (!(self.crypto && crypto.subtle)) return null; // không có trên trang http (chỉ gặp khi chạy local)
  const digest = await crypto.subtle.digest('SHA-256', bytes);
  return Array.from(new Uint8Array(digest), (b) => b.toString(16).padStart(2, '0')).join('');
}

// Tải các file lớn (lấy từ cache nếu đã có), báo tiến độ chung, kiểm tra SHA-256 trước khi lưu cache
async function fetchFiles(files, cache) {
  const total = files.reduce((s, f) => s + f.size, 0);
  let done = 0;
  let fromCache = true;
  const result = [];
  for (const f of files) {
    const hit = cache && (await cache.match(f.url));
    if (hit) {
      result.push(new Uint8Array(await hit.arrayBuffer()));
      done += f.size;
      continue;
    }
    fromCache = false;
    const resp = await fetch(f.url, { credentials: 'omit' });
    if (!resp.ok) throw new Error('Không tải được ' + f.url.split('/').pop() + ' (HTTP ' + resp.status + ')');
    const parts = [];
    let got = 0;
    const reader = resp.body.getReader();
    for (;;) {
      const { done: end, value } = await reader.read();
      if (end) break;
      parts.push(value);
      got += value.length;
      const now = Math.min(done + got, total);
      status('Đang tải giọng đọc (' + (now / 1e6).toFixed(1) + ' / ' + (total / 1e6).toFixed(1) + ' MB)...', now / total);
    }
    const bytes = new Uint8Array(got);
    let off = 0;
    for (const p of parts) { bytes.set(p, off); off += p.length; }
    const hash = await sha256Hex(bytes);
    if (hash !== null && hash !== f.sha256) throw new Error('Tệp giọng đọc tải về bị lỗi, vui lòng thử lại');
    if (cache) cache.put(f.url, new Response(bytes, { headers: { 'content-type': 'application/octet-stream' } })).catch(() => {});
    result.push(bytes);
    done += f.size;
  }
  return { result, fromCache };
}

const int64 = (arr) => new ort.Tensor('int64', BigInt64Array.from(arr, (v) => BigInt(v)), [1, arr.length]);
const float1 = (v) => new ort.Tensor('float32', Float32Array.from([v]), [1]);

async function runChunk(utt, voiceId, speed) {
  const feeds = {
    phoneme_ids: int64(utt.phonemeIds),
    tone_ids: int64(utt.toneIds),
    syl_pos: int64(utt.sylPos),
    speed: float1(speed),
    pitch_shift: float1(0),
    pause: float1(1),
  };
  if (hasVoiceId) feeds.voice_id = new ort.Tensor('int64', BigInt64Array.from([BigInt(voiceId)]), [1]);
  if (hasStress) {
    feeds.stress = new ort.Tensor('float32', Float32Array.from(TinyVocaG2P.stressFeatures(utt, 1)), [1, utt.phonemeIds.length, 3]);
  }
  const out = await session.run(feeds);
  const audio = new Float32Array(out.audio.data);
  // Giới hạn biên độ để không bị rè khi phát
  let peak = 0;
  for (let i = 0; i < audio.length; i++) { const a = Math.abs(audio[i]); if (a > peak) peak = a; }
  if (peak > 0.98) { const g = 0.98 / peak; for (let i = 0; i < audio.length; i++) audio[i] *= g; }
  return audio;
}

async function init(assets) {
  if (session) { postMessage({ type: 'ready', fromCache: true, loadMs: 0 }); return; }
  const t0 = performance.now();
  if (typeof ort === 'undefined') importScripts(assets.ortLoader.url);

  const cache = await openCache([assets.ortWasm.url, assets.model.url]);
  status('Đang chuẩn bị giọng đọc...', 0);
  const { result: [wasmBytes, modelBytes], fromCache } = await fetchFiles([assets.ortWasm, assets.model], cache);

  status('Đang khởi động giọng đọc...', 1);
  ort.env.wasm.numThreads = 1;
  ort.env.wasm.wasmPaths = { mjs: assets.ortGlue.url };
  ort.env.wasm.wasmBinary = wasmBytes;
  session = await ort.InferenceSession.create(modelBytes, { executionProviders: ['wasm'], graphOptimizationLevel: 'basic' });
  hasVoiceId = session.inputNames.includes('voice_id');
  hasStress = session.inputNames.includes('stress');
  await runChunk(TinyVocaG2P.phonemize('Xin chào.'), 1, 1); // làm nóng WASM để câu đầu tiên ra nhanh
  postMessage({ type: 'ready', fromCache, loadMs: Math.round(performance.now() - t0) });
}

async function synth({ id, gen, text, voiceId = 1, speed = 1 }) {
  if (!session) throw new Error('Model chưa được tải');
  const chunks = TinyVocaG2P.chunkText(text);
  for (let i = 0; i < chunks.length; i++) {
    if (gen < minGen) return; // đã bị hủy (người dùng dừng / đổi đoạn / đổi giọng)
    const t0 = performance.now();
    const speech = await runChunk(TinyVocaG2P.phonemize(chunks[i]), voiceId, speed);
    if (gen < minGen) return;
    // Nghỉ ngắn sau mỗi câu, nghỉ dài hơn ở cuối đoạn
    const last = i === chunks.length - 1;
    const gapSec = last ? 0.45 / speed : (/[.!?…]$/.test(chunks[i]) ? 0.25 / speed : 0);
    const audio = new Float32Array(speech.length + Math.round(gapSec * SAMPLE_RATE));
    audio.set(speech);
    postMessage({ type: 'chunk', id, gen, audio, inferMs: Math.round(performance.now() - t0) }, [audio.buffer]);
  }
  postMessage({ type: 'done', id, gen });
}

onmessage = ({ data }) => {
  if (data.type === 'cancel') { minGen = Math.max(minGen, data.gen); return; }
  queue = queue.then(async () => {
    try {
      if (data.type === 'init') await init(data.assets);
      else if (data.type === 'synth') await synth(data);
    } catch (err) {
      postMessage({ type: 'error', id: data.id, gen: data.gen, message: String((err && err.message) || err) });
    }
  });
};
