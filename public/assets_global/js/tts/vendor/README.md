# TinyVoca-Vi front-end (vendored)

- `g2p.js`, `en_lexicon.js`: copied unchanged from https://github.com/datmt/tiny-voca-vi (folder `web/`),
  commit 870251601de9276b480d0a0d9064f70b25e3bcb1 (2026-11-30), model version v0.2.2.
- Model weights (not stored here): https://huggingface.co/datmt24/tiny-voca-vi,
  file `onnx/tiny-voca-vi-v0.2.2-hnvocos-fp16.onnx`, revision 74caa6228cad0175eeb29c163af794a9f95176de.
- License: Apache-2.0 (`LICENSE`). English readings derived from CMUdict (`THIRD_PARTY_LICENSES.md`).

When upgrading the model, copy `g2p.js` and `en_lexicon.js` from the same release: the
phoneme symbol table must match the model.
