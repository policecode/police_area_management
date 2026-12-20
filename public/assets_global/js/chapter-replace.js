// "Thay thế cụm từ" trên trang đọc chương: người đọc tự đặt các cặp cụm từ cũ -> mới, lưu ở localStorage của trình duyệt,
// riêng cho từng truyện (khóa theo mã truyện).
// - Chỉ sửa các nút chữ (text node) của nội dung đã hiển thị: không đụng tới quảng cáo, mã chống copy hay HTML khác.
//   Chỗ đã thay được bọc trong <mark class="rp-mark" title="Gốc: ..."> để tô nền (CSS ở trang chương).
// - Ghép các nút chữ liền nhau rồi mới so khớp, nên cụm từ bị mã chống copy (.text-0) chen giữa vẫn được nhận ra.
// - So khớp trọn cụm từ ("an" không ăn vào "bàn"), không phân biệt hoa thường, giữ chữ hoa đầu câu.
// - Mỗi lần áp dụng đều khôi phục bản gốc trước, nên đổi danh sách bao nhiêu lần cũng không bị thay chồng.
// Giọng đọc (chapter-tts.js) lấy chữ từ chính phần đã hiển thị nên tự đọc theo nội dung mới.
// Không phụ thuộc Vue/jQuery; trang dùng qua window.ChapterReplace.
(function (root) {
  'use strict';

  // Khóa lưu: chapter_replace_rules:<mã truyện>, chapter_replace_active:<mã truyện>
  const rulesKey = (story) => 'chapter_replace_rules:' + story;
  const activeKey = (story) => 'chapter_replace_active:' + story;
  const MAX_RULES = 300;

  // Thẻ làm ngắt dòng / ngắt đoạn: cụm từ không được nối qua các thẻ này
  const BREAK_TAGS = /^(BR|HR|P|DIV|H[1-6]|LI|UL|OL|BLOCKQUOTE|SECTION|ARTICLE|TABLE|TBODY|THEAD|TR|TD|TH)$/;
  // Thẻ không phải nội dung chương
  const SKIP_TAGS = /^(SCRIPT|STYLE|INS|IFRAME|NOSCRIPT|BUTTON|TEXTAREA|SELECT|CANVAS|SVG|VIDEO|AUDIO|OBJECT)$/;

  // Ký tự thuộc một từ (chữ, dấu thanh tách rời, số). Trình duyệt cũ không có \p{...}: dùng bảng chữ Latin + tiếng Việt.
  let WORD_CLASS = '[\\p{L}\\p{M}\\p{N}]';
  let FLAGS = 'giu';
  try {
    new RegExp(WORD_CLASS, 'u');
  } catch (_) {
    WORD_CLASS = '[0-9A-Za-z\\u00C0-\\u024F\\u0300-\\u036F\\u1E00-\\u1EFF]';
    FLAGS = 'gi';
  }
  const WORD = new RegExp(WORD_CLASS, FLAGS.replace(/[gi]/g, ''));
  const isWord = (ch) => !!ch && WORD.test(ch);

  const escapeRegExp = (s) => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  const nfc = (s) => String(s == null ? '' : s).normalize('NFC');

  // Quy tắc dùng được: có cụm từ cũ, đã tích chọn, khác cụm từ mới. Cụm dài xét trước ("Lã Dương" trước "Dương").
  function usableRules(rules) {
    const seen = {};
    return (rules || [])
      .filter((r) => r && r.on !== false)
      .map((r) => ({ from: nfc(r.from).trim().replace(/\s+/g, ' '), to: nfc(r.to) }))
      .filter((r) => r.from && r.from !== r.to && !seen[r.from.toLowerCase()] && (seen[r.from.toLowerCase()] = true))
      .sort((a, b) => b.from.length - a.from.length);
  }

  // Một biểu thức cho mọi quy tắc (thay một lượt, kết quả của quy tắc này không bị quy tắc khác thay tiếp).
  // Nhóm thứ k ứng với quy tắc thứ k. Khoảng trắng trong cụm từ khớp với mọi khoảng trắng (kể cả nhiều dấu cách).
  function buildRegExp(rules) {
    const parts = rules.map((r) => {
      const body = r.from.split(' ').map(escapeRegExp).join('\\s+');
      return '(' + body + (isWord(r.from.slice(-1)) ? '(?!' + WORD_CLASS + ')' : '') + ')';
    });
    return new RegExp(parts.join('|'), FLAGS);
  }

  // Giữ kiểu chữ của chỗ bị thay: "Hắn" -> "Y", "HẮN" -> "Y" viết hoa hết. Cụm từ mới có chữ hoa (tên riêng) thì giữ nguyên.
  function matchCase(found, to) {
    if (!to) return to;
    const isUpper = (s) => s === s.toUpperCase() && s !== s.toLowerCase();
    const letters = Array.from(found).filter((c) => c.toLowerCase() !== c.toUpperCase()).join('');
    if (letters.length > 1 && isUpper(letters)) return to.toUpperCase();
    if (to !== to.toLowerCase()) return to;
    if (isUpper(Array.from(found)[0] || '')) return to.charAt(0).toUpperCase() + to.slice(1);
    return to;
  }

  // Các dãy nút chữ liền nhau (cùng một dòng); thẻ trong dòng như <b>, <i>, <span> không làm ngắt
  function collectRuns(el) {
    const runs = [];
    let run = [];
    const end = () => {
      if (run.length) runs.push(run);
      run = [];
    };
    const walk = (parent) => {
      for (let node = parent.firstChild; node; node = node.nextSibling) {
        if (node.nodeType === 3) {
          run.push(node);
        } else if (node.nodeType === 1) {
          const tag = node.nodeName.toUpperCase();
          if (node.classList.contains('text-0')) continue; // mã chống copy: bỏ qua nhưng không ngắt cụm từ
          if (SKIP_TAGS.test(tag)) {
            end();
          } else if (BREAK_TAGS.test(tag)) {
            end();
            walk(node);
            end();
          } else {
            walk(node);
          }
        }
      }
    };
    walk(el);
    end();
    return runs;
  }

  // Để khôi phục: nội dung gốc của các nút chữ đã sửa, và các nút đã chèn thêm (thẻ đánh dấu, phần chữ sau nó)
  const originals = new Map();
  let added = [];

  function setText(node, text) {
    if (!originals.has(node)) originals.set(node, node.data);
    node.data = text;
  }

  function restore() {
    added.forEach((node) => {
      if (node.parentNode) node.parentNode.removeChild(node);
    });
    added = [];
    originals.forEach((text, node) => {
      node.data = text;
    });
    originals.clear();
  }

  function markNode(text, from) {
    const mark = document.createElement('mark');
    mark.className = 'rp-mark';
    mark.title = 'Gốc: ' + from;
    mark.textContent = text;
    return mark;
  }

  function replaceRun(nodes, re, rules) {
    // Nội dung dạng tổ hợp (dấu tách rời) đổi về dạng dựng sẵn để khớp với chữ người đọc gõ
    nodes.forEach((node) => {
      if (/[̀-ͯ]/.test(node.data)) {
        const text = node.data.normalize('NFC');
        if (text !== node.data) setText(node, text);
      }
    });
    const texts = nodes.map((n) => n.data);
    const text = texts.join('');
    if (!text.trim()) return 0;

    const hits = [];
    re.lastIndex = 0;
    let m;
    while ((m = re.exec(text))) {
      if (!m[0]) {
        re.lastIndex++;
        continue;
      }
      // Đầu cụm từ phải là đầu một từ (JavaScript trên Safari cũ chưa có lookbehind nên kiểm tra tay)
      if (m.index > 0 && isWord(m[0].charAt(0)) && isWord(text.charAt(m.index - 1))) {
        re.lastIndex = m.index + 1;
        continue;
      }
      let k = 1;
      while (m[k] === undefined) k++;
      hits.push({ start: m.index, end: m.index + m[0].length, to: matchCase(m[0], rules[k - 1].to), from: m[0].replace(/\s+/g, ' ') });
    }
    if (!hits.length) return 0;

    // Trả kết quả về từng nút: chữ mới nằm ở nút chứa đầu cụm từ, phần cụm từ nằm ở các nút sau bị bỏ.
    // out[i] = các mảnh của nút i: chữ giữ nguyên {text} hoặc chữ đã thay {text, from} (sẽ bọc thẻ đánh dấu).
    const starts = [];
    let offset = 0;
    texts.forEach((t) => {
      starts.push(offset);
      offset += t.length;
    });
    const out = texts.map(() => []);
    const pushText = (i, t) => {
      const last = out[i][out[i].length - 1];
      if (last && last.from === undefined) last.text += t;
      else out[i].push({ text: t });
    };
    const copy = (from, to) => {
      texts.forEach((t, i) => {
        const a = Math.max(from, starts[i]);
        const b = Math.min(to, starts[i] + t.length);
        if (a < b) pushText(i, t.slice(a - starts[i], b - starts[i]));
      });
    };
    const owner = (pos) => {
      for (let i = 0; i < texts.length; i++) if (pos < starts[i] + texts[i].length) return i;
      return texts.length - 1;
    };
    let pos = 0;
    hits.forEach((h) => {
      copy(pos, h.start);
      if (h.to) out[owner(h.start)].push({ text: h.to, from: h.from }); // thay bằng chuỗi rỗng = xóa cụm từ
      pos = h.end;
    });
    copy(pos, text.length);

    nodes.forEach((node, i) => {
      const parts = out[i];
      if (!parts.some((p) => p.from !== undefined)) {
        const plain = parts.map((p) => p.text).join('');
        if (plain !== texts[i]) setText(node, plain);
        return;
      }
      // Phần chữ đầu tiên ở lại nút cũ, các mảnh sau chèn liền sau nó
      setText(node, parts[0].from === undefined ? parts.shift().text : '');
      let prev = node;
      parts.forEach((p) => {
        const n = p.from === undefined ? document.createTextNode(p.text) : markNode(p.text, p.from);
        node.parentNode.insertBefore(n, prev.nextSibling);
        added.push(n);
        prev = n;
      });
    });
    return hits.length;
  }

  /**
   * Khôi phục bản gốc rồi thay theo các quy tắc đã tích chọn. Trả về số chỗ đã thay.
   * @param {Element} el  khối nội dung chương
   * @param {{from: string, to: string, on?: boolean}[]} rules
   */
  function apply(el, rules) {
    restore();
    const list = usableRules(rules);
    if (!el || !list.length) return 0;
    const re = buildRegExp(list);
    return collectRuns(el).reduce((sum, nodes) => sum + replaceRun(nodes, re, list), 0);
  }

  // ---------- Lưu trên trình duyệt ----------
  function storageGet(key) {
    try {
      return root.localStorage.getItem(key);
    } catch (_) {
      return null; // chế độ ẩn danh / bị chặn lưu trữ
    }
  }

  function storageSet(key, value) {
    try {
      root.localStorage.setItem(key, value);
    } catch (_) {}
  }

  function storageRemove(key) {
    try {
      root.localStorage.removeItem(key);
    } catch (_) {}
  }

  function loadRules(story) {
    try {
      const list = JSON.parse(storageGet(rulesKey(story)) || '[]');
      return Array.isArray(list) ?
        list.slice(0, MAX_RULES).map((r) => ({ from: String(r.from || ''), to: String(r.to || ''), on: r.on !== false })) : [];
    } catch (_) {
      return [];
    }
  }

  function saveRules(story, rules) {
    const list = (rules || [])
      .filter((r) => r && (String(r.from || '').trim() || String(r.to || '').trim()))
      .slice(0, MAX_RULES)
      .map((r) => ({ from: String(r.from || ''), to: String(r.to || ''), on: r.on !== false }));
    if (list.length) storageSet(rulesKey(story), JSON.stringify(list));
    else storageRemove(rulesKey(story)); // không để lại khóa rỗng cho mỗi truyện đã mở bảng
  }

  root.ChapterReplace = {
    apply,
    restore,
    usableRules,
    loadRules,
    saveRules,
    isActive: (story) => storageGet(activeKey(story)) === '1',
    setActive: (story, on) => (on ? storageSet(activeKey(story), '1') : storageRemove(activeKey(story))),
    MAX_RULES,
  };
})(window);
