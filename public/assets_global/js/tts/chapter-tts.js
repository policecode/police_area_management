// Bộ phát "Nghe chương" (chạy trên máy người đọc).
// - Lấy các đoạn văn từ nội dung chương đã hiển thị (bỏ mã chống copy .text-0).
// - Gửi từng đoạn cho tts-worker.js tạo giọng, phát liền mạch bằng Web Audio.
// - Chỉ tạo trước khoảng BUFFER_AHEAD_SEC giây âm thanh để không tốn RAM trên điện thoại.
// - Dự phòng WebSpeechTTS: giọng đọc có sẵn của hệ điều hành, khi máy không chạy được model hoặc không tải được.
// Không phụ thuộc Vue/jQuery; trang dùng qua window.ChapterTTS / window.WebSpeechTTS (cùng giao diện).
(function (root) {
  'use strict';

  const SAMPLE_RATE = 24000;
  const BUFFER_AHEAD_SEC = 45;

  function hasWasmSimd() {
    try {
      return WebAssembly.validate(new Uint8Array([0, 97, 115, 109, 1, 0, 0, 0, 1, 5, 1, 96, 0, 1, 123, 3, 2, 1, 0, 10, 10, 1, 8, 0, 65, 0, 253, 15, 253, 98, 11]));
    } catch (_) {
      return false;
    }
  }

  // Tách nội dung đã hiển thị thành các đoạn {text, range}. Nội dung chương dùng <br> để xuống dòng,
  // có thể có <p>/<div>. Thẻ .text-0 (cỡ chữ 0) là mã chống copy nên phải bỏ, nếu không sẽ bị đọc to.
  const BLOCK_TAGS = /^(P|DIV|H[1-6]|LI|UL|OL|BLOCKQUOTE|SECTION|ARTICLE|TABLE|TBODY|TR|TD)$/;
  const SKIP_TAGS = /^(SCRIPT|STYLE|INS|IFRAME|NOSCRIPT|BUTTON)$/;

  function collectParagraphs(el) {
    const out = [];
    let group = [];
    const textOf = (node) => {
      if (node.nodeType === 3) return node.data;
      if (node.nodeType !== 1 || node.classList.contains('text-0')) return '';
      const clone = node.cloneNode(true);
      clone.querySelectorAll('.text-0').forEach((n) => n.remove());
      return clone.textContent;
    };
    const flush = () => {
      if (!group.length) return;
      const text = group.map(textOf).join('').replace(/\s+/g, ' ').trim();
      if (/[A-Za-zÀ-ỹ0-9]/.test(text)) {
        const range = document.createRange();
        range.setStartBefore(group[0]);
        range.setEndAfter(group[group.length - 1]);
        out.push({ text, range });
      }
      group = [];
    };
    const walk = (container) => {
      Array.prototype.forEach.call(container.childNodes, (node) => {
        if (node.nodeName === 'BR') return flush();
        if (node.nodeType === 1 && SKIP_TAGS.test(node.nodeName)) return;
        if (node.nodeType === 1 && BLOCK_TAGS.test(node.nodeName)) {
          flush();
          walk(node);
          return flush();
        }
        group.push(node);
      });
    };
    walk(el);
    flush();
    return out;
  }

  // Tô sáng đoạn đang đọc bằng CSS Custom Highlight API (không sửa DOM nội dung).
  function highlightRange(range) {
    if (!(root.CSS && root.CSS.highlights && root.Highlight)) return;
    if (range) root.CSS.highlights.set('tts-reading', new root.Highlight(range));
    else root.CSS.highlights.delete('tts-reading');
  }

  function scrollToRange(range, bottomOffset) {
    const rect = range.getBoundingClientRect();
    if (!rect || (rect.top === 0 && rect.bottom === 0)) return;
    const vh = root.innerHeight;
    if (rect.top < 70 || rect.bottom > vh - (bottomOffset || 160)) {
      root.scrollTo({ top: root.scrollY + rect.top - vh * 0.3, behavior: 'smooth' });
    }
  }

  const noopHandlers = () => ({ status() {}, state() {}, paragraph() {}, end() {}, error() {}, blocked() {} });
  const isOutOfMemory = (err) => /out of memory|\bOOM\b/i.test(String((err && err.message) || err));
  const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

  // Giọng AI chạy trên máy (TinyVoca-Vi qua Web Worker + Web Audio)
  class ChapterTTS {
    /**
     * @param {{workerUrl: string, assets: object, on?: {status?, state?, paragraph?, end?, error?}}} opts
     *   assets: {ortLoader, ortGlue, ortWasm, model} mỗi mục {url, sha256, size} (từ config/tts.php)
     *   on.state(s): 'idle' | 'loading' | 'buffering' | 'playing' | 'paused'
     *   on.paragraph(i): bắt đầu đọc đoạn i;  on.end(): đọc hết;  on.status(text, progress 0..1)
     */
    constructor(opts) {
      this.mode = 'model';
      this.workerUrl = opts.workerUrl;
      this.assets = opts.assets;
      this.on = Object.assign(noopHandlers(), opts.on || {});
      this.worker = null;
      this.readyPromise = null;
      this.ctx = null;
      this.paragraphs = [];
      this.voiceId = 1;
      this.speed = 1;
      this.state = 'idle';
      this.gen = 0;
      this._timer = null;
      this._reset();
    }

    static isSupported() {
      return typeof Worker !== 'undefined' && typeof WebAssembly === 'object' &&
        !!(root.AudioContext || root.webkitAudioContext) && hasWasmSimd();
    }

    _reset() {
      this.nextReq = 0; // đoạn kế tiếp cần gửi cho worker
      this.inFlight = false; // worker đang tạo một đoạn
      this.sources = []; // các nguồn âm đã lên lịch phát
      this.timeline = []; // [{start, end, index}] để biết đang đọc đoạn nào
      this.nextTime = 0; // thời điểm (đồng hồ AudioContext) phát xong phần đã lên lịch
      this.current = -1;
    }

    _setState(s) {
      if (this.state !== s) {
        this.state = s;
        this.on.state(s);
      }
    }

    // Gọi ngay trong sự kiện click (trước mọi await): iOS/Chrome chỉ cho phát âm thanh sau thao tác của người dùng.
    unlockAudio() {
      // iOS 16.4+: phát cả khi gạt nút im lặng (Web Audio mặc định bị tắt tiếng theo nút này)
      try {
        if (root.navigator.audioSession) root.navigator.audioSession.type = 'playback';
      } catch (_) {}
      if (!this.ctx) {
        const AC = root.AudioContext || root.webkitAudioContext;
        this.ctx = new AC();
        this._ctxBusy = 0;
        // Hệ điều hành tự ngắt âm thanh (cuộc gọi, khóa máy trên iOS...): chuyển sang tạm dừng để người đọc bấm ▶ nghe tiếp.
        // Bỏ qua sự kiện do chính trang gọi suspend()/resume().
        this.ctx.onstatechange = () => {
          if (this._ctxBusy || this.ctx.state === 'running') return;
          if (this.state === 'playing' || this.state === 'buffering') this._setState('paused');
        };
      }
      if (this.ctx.state !== 'running') this._ctxCall('resume');
    }

    _ctxCall(method) {
      this._ctxBusy++;
      const done = () => { this._ctxBusy--; };
      this.ctx[method]().then(done, done);
    }

    voices() {
      return ChapterTTS.VOICES;
    }

    load() {
      if (this.readyPromise) return this.readyPromise;
      this._setState('loading');
      const token = (this._loadToken = {});
      const released = () => token !== this._loadToken;
      const never = () => new Promise(() => {}); // đã release(): bỏ lượt tải này, không báo lỗi
      const ready = this._startWorker().catch((err) => {
        if (released()) return never();
        // Trình duyệt (nhất là trên iPhone) có thể chưa kịp trả lại bộ nhớ của chương vừa nghe: chờ một chút rồi thử lại
        if (!isOutOfMemory(err)) throw err;
        this._killWorker();
        this.on.status('Đang chờ trình duyệt giải phóng bộ nhớ...', null);
        return sleep(2500).then(() => (released() ? never() : this._startWorker()));
      });
      this.readyPromise = ready;
      ready.then(
        () => this._setState('idle'),
        () => {
          if (this.readyPromise !== ready) return; // đã giải phóng / tải lại trong lúc chờ
          this.readyPromise = null;
          this._killWorker();
          this._setState('idle');
        }
      );
      return ready;
    }

    _startWorker() {
      return new Promise((resolve, reject) => {
        this._initDone = { resolve, reject };
        this.worker = new Worker(this.workerUrl);
        this.worker.onmessage = ({ data }) => this._onMessage(data);
        this.worker.onerror = (e) => reject(new Error(e.message || 'Không khởi động được bộ đọc'));
        this.worker.postMessage({ type: 'init', assets: this.assets });
      });
    }

    _killWorker() {
      if (this.worker) this.worker.terminate();
      this.worker = null;
    }

    /**
     * Giải phóng toàn bộ (worker + bộ nhớ WASM của model, AudioContext). Gọi khi rời trang: nếu không, trang cũ
     * (trình duyệt còn giữ để bấm "quay lại") vẫn giữ vài trăm MB và sau vài chương trang mới không còn bộ nhớ.
     * Lần phát sau sẽ tự tải lại (từ cache nên nhanh).
     */
    release() {
      this.stop();
      this._loadToken = null; // lượt tải đang dở (nếu có) bị bỏ, không báo lỗi
      this._initDone = null;
      this.readyPromise = null;
      this._killWorker();
      if (this.ctx) {
        this.ctx.onstatechange = null;
        this.ctx.close().catch(() => {});
        this.ctx = null;
      }
      this._setState('idle');
    }

    _onMessage(data) {
      switch (data.type) {
        case 'status':
          this.on.status(data.text, data.progress);
          break;
        case 'ready':
          if (this._initDone) this._initDone.resolve(data);
          break;
        case 'chunk':
          if (data.gen === this.gen) this._schedule(data.id, data.audio);
          break;
        case 'done':
          if (data.gen === this.gen) {
            this.inFlight = false;
            this._pump();
          }
          break;
        case 'error':
          if (data.id === undefined) {
            if (this._initDone) this._initDone.reject(new Error(data.message));
          } else if (data.gen === this.gen) {
            this.stop();
            this.on.error(data.message);
          }
          break;
      }
    }

    /** Đọc từ đoạn start. paragraphs: mảng chuỗi hoặc {text}. */
    async play(paragraphs, start) {
      this.unlockAudio();
      const token = (this._playToken = {});
      await this.load();
      if (token !== this._playToken) return; // đã bấm dừng / đổi đoạn / đổi giọng trong lúc tải
      this.stop();
      this.paragraphs = paragraphs;
      this.nextReq = Math.max(0, Math.min(start || 0, paragraphs.length - 1));
      this._setState('buffering');
      this._timer = setInterval(() => this._tick(), 200);
      this._pump();
    }

    pause() {
      if (this.ctx && (this.state === 'playing' || this.state === 'buffering')) {
        this._ctxCall('suspend');
        this._setState('paused');
      }
    }

    resume() {
      if (this.ctx && this.state === 'paused') {
        this._ctxCall('resume');
        this._setState('buffering');
        this._tick();
      }
    }

    stop() {
      this._playToken = null;
      this.gen++;
      if (this.worker) this.worker.postMessage({ type: 'cancel', gen: this.gen });
      this.sources.forEach((s) => {
        try {
          s.onended = null;
          s.stop();
        } catch (_) {}
      });
      clearInterval(this._timer);
      this._timer = null;
      this._reset();
      if (this.ctx && this.ctx.state === 'suspended') this.ctx.resume();
      highlightRange(null);
      this._setState('idle');
    }

    isActive() {
      return this.state === 'playing' || this.state === 'buffering' || this.state === 'paused';
    }

    seek(index) {
      if (!this.paragraphs.length) return;
      return this.play(this.paragraphs, Math.max(0, Math.min(index, this.paragraphs.length - 1)));
    }

    // Đổi giọng / tốc độ khi đang đọc thì đọc lại từ đoạn hiện tại
    setVoice(voiceId) {
      this.voiceId = Number(voiceId);
      if (this.isActive()) this.seek(Math.max(this.current, 0));
    }

    setSpeed(speed) {
      this.speed = Number(speed);
      if (this.isActive()) this.seek(Math.max(this.current, 0));
    }

    _buffered() {
      return this.ctx ? Math.max(0, this.nextTime - this.ctx.currentTime) : 0;
    }

    _pump() {
      if (this.inFlight || this.nextReq >= this.paragraphs.length) return;
      if (this._buffered() > BUFFER_AHEAD_SEC) return;
      const i = this.nextReq++;
      const p = this.paragraphs[i];
      this.inFlight = true;
      this.worker.postMessage({
        type: 'synth', id: i, gen: this.gen,
        text: typeof p === 'string' ? p : p.text,
        voiceId: this.voiceId, speed: this.speed,
      });
    }

    _schedule(index, audio) {
      const ctx = this.ctx;
      const buf = ctx.createBuffer(1, audio.length, SAMPLE_RATE);
      buf.getChannelData(0).set(audio);
      const src = ctx.createBufferSource();
      src.buffer = buf;
      src.connect(ctx.destination);
      const start = Math.max(this.nextTime, ctx.currentTime + 0.05);
      src.start(start);
      this.nextTime = start + buf.duration;
      this.timeline.push({ start, end: this.nextTime, index });
      this.sources.push(src);
      src.onended = () => {
        const k = this.sources.indexOf(src);
        if (k >= 0) this.sources.splice(k, 1);
      };
    }

    _tick() {
      if (!this.ctx || this.state === 'paused') return;
      const now = this.ctx.currentTime;
      while (this.timeline.length && this.timeline[0].end <= now) this.timeline.shift();
      const cur = this.timeline.length && this.timeline[0].start <= now ? this.timeline[0].index : null;
      if (cur !== null && cur !== this.current) {
        this.current = cur;
        const p = this.paragraphs[cur];
        if (p && p.range) highlightRange(p.range);
        this.on.paragraph(cur);
      }
      if (cur !== null) {
        this._setState('playing');
      } else if (this.nextReq < this.paragraphs.length || this.inFlight || this.timeline.length) {
        this._setState('buffering');
      } else {
        this.stop();
        this.on.end();
        return;
      }
      this._pump();
    }
  }

  // Cắt đoạn thành các câu ngắn cho Web Speech: Chrome hay tự ngắt câu đọc dài hơn ~15 giây
  function splitForSpeech(text, max) {
    max = max || 200;
    const out = [];
    const push = (s) => { s = s.trim(); if (s) out.push(s); };
    text.split(/(?<=[.!?…])\s+/).forEach((sentence) => {
      if (sentence.length <= max) return push(sentence);
      let buf = '';
      sentence.split(/(?<=[,;:—])\s+/).forEach((clause) => {
        if (buf && (buf + ' ' + clause).length > max) { push(buf); buf = ''; }
        if (clause.length > max) {
          // Mệnh đề quá dài, không có dấu câu: cắt theo từ
          clause.split(' ').forEach((w) => {
            if (buf && (buf + ' ' + w).length > max) { push(buf); buf = ''; }
            buf = buf ? buf + ' ' + w : w;
          });
        } else {
          buf = buf ? buf + ' ' + clause : clause;
        }
      });
      push(buf);
    });
    return out;
  }

  // Dự phòng: giọng đọc có sẵn của hệ điều hành (Web Speech API), dùng khi máy không chạy được model
  // hoặc không tải được model. Cùng giao diện với ChapterTTS.
  class WebSpeechTTS {
    constructor(opts) {
      this.mode = 'speech';
      this.on = Object.assign(noopHandlers(), (opts && opts.on) || {});
      this.paragraphs = [];
      this.voiceList = [];
      this.voiceId = null; // voiceURI
      this.speed = 1;
      this.state = 'idle';
      this.current = -1;
      this.pos = { pi: 0, si: 0 };
      this.gen = 0;
      this._pieces = {};
      this._utter = null;
      this._startTimer = null;
    }

    static isSupported() {
      return 'speechSynthesis' in root && 'SpeechSynthesisUtterance' in root;
    }

    // Danh sách giọng tiếng Việt có trên máy (Chrome/Edge nạp danh sách không đồng bộ)
    static vietnameseVoices() {
      if (!WebSpeechTTS.isSupported()) return Promise.resolve([]);
      return new Promise((resolve) => {
        const pick = () => root.speechSynthesis.getVoices().filter((v) => /^vi([-_]|$)/i.test(v.lang));
        if (pick().length) return resolve(pick());
        const timer = setTimeout(() => resolve(pick()), 2000);
        root.speechSynthesis.addEventListener('voiceschanged', () => {
          clearTimeout(timer);
          resolve(pick());
        }, { once: true });
      });
    }

    static voiceLabel(v) {
      return v.name.replace(/^(Microsoft|Google|Apple)\s+/, '').replace(/\s+Online \(Natural\)/, ' (online)');
    }

    async load() {
      if (this.voiceList.length) return;
      this.voiceList = await WebSpeechTTS.vietnameseVoices();
      if (!this.voiceList.length) throw new Error('Máy này chưa có giọng đọc tiếng Việt');
      if (!this.voiceList.some((v) => v.voiceURI === this.voiceId)) this.voiceId = this.voiceList[0].voiceURI;
    }

    voices() {
      return this.voiceList.map((v) => ({ id: v.voiceURI, name: WebSpeechTTS.voiceLabel(v) }));
    }

    unlockAudio() {}

    _setState(s) {
      if (this.state !== s) {
        this.state = s;
        this.on.state(s);
      }
    }

    _piecesOf(i) {
      if (!this._pieces[i]) {
        const p = this.paragraphs[i];
        this._pieces[i] = splitForSpeech(typeof p === 'string' ? p : p.text);
      }
      return this._pieces[i];
    }

    _speak(pi, si) {
      while (pi < this.paragraphs.length && si >= this._piecesOf(pi).length) { pi++; si = 0; }
      if (pi >= this.paragraphs.length) {
        this.stop();
        this.on.end();
        return;
      }
      this.pos = { pi, si };
      if (pi !== this.current) {
        this.current = pi;
        const p = this.paragraphs[pi];
        if (p && p.range) highlightRange(p.range);
        this.on.paragraph(pi);
      }
      const gen = this.gen;
      const u = new SpeechSynthesisUtterance(this._piecesOf(pi)[si]);
      u.lang = 'vi-VN';
      u.rate = this.speed;
      const voice = this.voiceList.find((v) => v.voiceURI === this.voiceId);
      if (voice) u.voice = voice;
      u.onend = () => {
        if (gen === this.gen && this.state === 'playing') this._speak(pi, si + 1);
      };
      u.onerror = (e) => {
        if (gen !== this.gen || e.error === 'interrupted' || e.error === 'canceled') return;
        if (e.error === 'not-allowed') {
          // Trình duyệt chặn đọc khi chưa có thao tác trên trang (vd. vừa tự sang chương): chờ người đọc bấm ▶
          this.gen++;
          this._setState('paused');
          this.on.blocked();
          return;
        }
        this.stop();
        this.on.error(e.error || 'Lỗi giọng đọc của máy');
      };
      this._utter = u; // giữ tham chiếu: Chrome có thể thu hồi utterance trước khi onend chạy
      root.speechSynthesis.speak(u);
      this._setState('playing');
    }

    async play(paragraphs, start) {
      const token = (this._playToken = {});
      await this.load();
      if (token !== this._playToken) return;
      this.stop();
      this.paragraphs = paragraphs;
      this._pieces = {};
      const gen = this.gen;
      this._setState('buffering');
      // Chrome đôi khi bỏ qua speak() gọi ngay sau cancel()
      this._startTimer = setTimeout(() => {
        if (gen === this.gen) this._speak(Math.max(0, Math.min(start || 0, paragraphs.length - 1)), 0);
      }, 80);
    }

    // speechSynthesis.pause() chạy không ổn định trên Android: tạm dừng = hủy và nhớ vị trí câu
    pause() {
      if (this.state !== 'playing' && this.state !== 'buffering') return;
      this.gen++;
      clearTimeout(this._startTimer);
      root.speechSynthesis.cancel();
      this._setState('paused');
    }

    resume() {
      if (this.state !== 'paused') return;
      this._setState('playing');
      this._speak(this.pos.pi, this.pos.si);
    }

    stop() {
      this._playToken = null;
      this.gen++;
      clearTimeout(this._startTimer);
      root.speechSynthesis.cancel();
      this.current = -1;
      highlightRange(null);
      this._setState('idle');
    }

    isActive() {
      return this.state === 'playing' || this.state === 'buffering' || this.state === 'paused';
    }

    seek(index) {
      if (!this.paragraphs.length) return;
      return this.play(this.paragraphs, Math.max(0, Math.min(index, this.paragraphs.length - 1)));
    }

    setVoice(voiceId) {
      this.voiceId = voiceId;
      if (this.isActive()) this.seek(Math.max(this.current, this.pos.pi, 0));
    }

    setSpeed(speed) {
      this.speed = Number(speed);
      if (this.isActive()) this.seek(Math.max(this.current, this.pos.pi, 0));
    }
  }

  ChapterTTS.collectParagraphs = collectParagraphs;
  ChapterTTS.highlightRange = highlightRange;
  ChapterTTS.scrollToRange = scrollToRange;
  ChapterTTS.VOICES = [
    { id: 1, name: 'Quỳnh Anh' },
    { id: 0, name: 'Mai Anh' },
    { id: 2, name: 'Trúc Ly' },
  ];
  ChapterTTS.splitForSpeech = splitForSpeech;
  root.ChapterTTS = ChapterTTS;
  root.WebSpeechTTS = WebSpeechTTS;
})(window);
