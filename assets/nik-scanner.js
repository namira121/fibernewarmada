/* Pemindai barcode NIK karyawan (kamera HP/laptop) untuk form "Tambah Pekerjaan".
   Pakai: NikScanner.open(kode => { ...; return 'ok' | 'pesan penolakan' })
   Kamera tetap terbuka supaya beberapa karyawan bisa di-scan berturut-turut; tekan "Selesai" untuk menutup.
   Memakai BarcodeDetector bawaan Chrome bila ada, jika tidak memakai ZXing (dimuat saat pertama dipakai). */
(function () {
    var css = '.nks{position:fixed;inset:0;z-index:9999;background:rgba(10,20,30,.78);display:none;align-items:center;justify-content:center;padding:14px}' +
        '.nks.show{display:flex}.nks-box{background:#fff;border-radius:16px;width:100%;max-width:440px;padding:14px;box-shadow:0 20px 50px rgba(0,0,0,.35)}' +
        '.nks-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px}.nks-head b{font-size:16px}' +
        '.nks-view{position:relative;background:#000;border-radius:12px;overflow:hidden;aspect-ratio:4/3}.nks-view video{width:100%;height:100%;object-fit:cover}' +
        '.nks-line{position:absolute;left:8%;right:8%;top:50%;height:2px;background:#ff4d4f;box-shadow:0 0 8px #ff4d4f}' +
        '.nks-msg{min-height:40px;margin:10px 0 4px;font-size:14px;color:#334}.nks-msg.ok{color:#0a7d33;font-weight:600}.nks-msg.err{color:#c62828}' +
        '.nks-foot{display:flex;gap:8px;justify-content:flex-end}.nks-foot button{border:0;border-radius:10px;padding:10px 16px;font-weight:700;cursor:pointer;background:#1769b2;color:#fff}';
    var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

    var box = document.createElement('div');
    box.className = 'nks'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', 'Scan barcode NIK karyawan');
    box.innerHTML = '<div class="nks-box"><div class="nks-head"><b>Scan barcode NIK</b></div>' +
        '<div class="nks-view"><video playsinline muted></video><div class="nks-line"></div></div>' +
        '<div class="nks-msg" id="nksMsg" aria-live="polite">Mengaktifkan kamera…</div>' +
        '<div class="nks-foot"><button type="button" id="nksDone">Selesai</button></div></div>';
    function mount() { if (!box.parentNode) document.body.appendChild(box); }
    if (document.body) mount(); else document.addEventListener('DOMContentLoaded', mount);

    var video = box.querySelector('video'), msg = box.querySelector('#nksMsg');
    var stream = null, timer = null, onCode = null, detector = null, zx = null, last = '', lastAt = 0, busy = false;
    function say(t, c) { msg.textContent = t; msg.className = 'nks-msg ' + (c || ''); }

    function loadZx() {
        if (window.ZXing) return Promise.resolve();
        return new Promise(function (res, rej) {
            var s = document.createElement('script');
            s.src = (window.appUrl || function (x) { return x; })('/assets/vendor/zxing.min.js');
            s.onload = res; s.onerror = function () { rej(new Error('no-zxing')); };
            document.head.appendChild(s);
        });
    }

    async function prepare() {
        if (detector || zx) return;
        if ('BarcodeDetector' in window) {
            try {
                var f = await BarcodeDetector.getSupportedFormats();
                if (f.indexOf('code_128') > -1) { detector = new BarcodeDetector({ formats: ['code_128', 'code_39'].filter(function (x) { return f.indexOf(x) > -1; }) }); return; }
            } catch (e) {}
        }
        await loadZx();
        var hints = new Map();
        hints.set(ZXing.DecodeHintType.POSSIBLE_FORMATS, [ZXing.BarcodeFormat.CODE_128, ZXing.BarcodeFormat.CODE_39]);
        hints.set(ZXing.DecodeHintType.TRY_HARDER, true);
        zx = new ZXing.MultiFormatReader(); zx.setHints(hints);
    }

    var cv = document.createElement('canvas'), ctx = cv.getContext('2d', { willReadFrequently: true });
    async function readFrame() {
        if (detector) {
            var r = await detector.detect(video);
            return r && r[0] ? String(r[0].rawValue).trim() : '';
        }
        var vw = video.videoWidth, vh = video.videoHeight;
        if (!vw) return '';
        var w = Math.min(1024, vw), h = Math.round(vh * w / vw);
        cv.width = w; cv.height = h; ctx.drawImage(video, 0, 0, w, h);
        var px = ctx.getImageData(0, 0, w, h).data, lum = new Uint8ClampedArray(w * h);
        for (var i = 0, j = 0; i < lum.length; i++, j += 4) lum[i] = (px[j] * 299 + px[j + 1] * 587 + px[j + 2] * 114) / 1000;
        var src = new ZXing.RGBLuminanceSource(lum, w, h);
        var bins = [ZXing.HybridBinarizer, ZXing.GlobalHistogramBinarizer];
        for (var b = 0; b < bins.length; b++) {
            try { return String(zx.decode(new ZXing.BinaryBitmap(new bins[b](src))).getText()).trim(); } catch (e) {}
        }
        return '';
    }

    function tick() {
        if (!stream) return;
        if (busy) { timer = setTimeout(tick, 150); return; }
        busy = true;
        readFrame().then(function (code) {
            if (code && (code !== last || Date.now() - lastAt > 2500)) {
                last = code; lastAt = Date.now();
                var res = onCode ? onCode(code) : 'ok';
                if (res === 'ok' || res === true || res == null) { say('✓ ' + code + ' ditambahkan. Arahkan ke barcode berikutnya atau tekan Selesai.', 'ok'); if (navigator.vibrate) navigator.vibrate(60); }
                else say(String(res), 'err');
            }
        }).catch(function () {}).then(function () { busy = false; if (stream) timer = setTimeout(tick, 150); });
    }

    function close() {
        clearTimeout(timer); timer = null; busy = false;
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
        video.srcObject = null; box.classList.remove('show'); onCode = null;
    }
    box.querySelector('#nksDone').addEventListener('click', close);
    box.addEventListener('click', function (e) { if (e.target === box) close(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && box.classList.contains('show')) { e.stopImmediatePropagation(); close(); } });

    function why(e) {
        var n = (e && (e.name || e.message)) || '';
        if (/NotAllowed|Permission/i.test(n)) return 'Izin kamera ditolak. Aktifkan izin kamera untuk situs ini di pengaturan browser, atau ketik NIK secara manual.';
        if (/NotFound|Devices/i.test(n)) return 'Kamera tidak ditemukan. Ketik NIK secara manual.';
        if (/no-camera/.test(n)) return 'Browser ini tidak mendukung kamera (butuh HTTPS). Ketik NIK secara manual.';
        if (/no-zxing/.test(n)) return 'Pembaca barcode gagal dimuat. Muat ulang halaman atau ketik NIK secara manual.';
        return 'Kamera tidak bisa dibuka. Ketik NIK secara manual.';
    }

    window.NikScanner = {
        open: async function (cb) {
            mount();
            onCode = cb; last = ''; lastAt = 0;
            box.classList.add('show'); say('Mengaktifkan kamera…');
            try {
                if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) throw new Error('no-camera');
                await prepare();
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
                try { await stream.getVideoTracks()[0].applyConstraints({ advanced: [{ focusMode: 'continuous' }] }); } catch (e) {}
                video.srcObject = stream;
                try { await video.play(); } catch (e) {}
                say('Arahkan kamera ke barcode di kartu karyawan.');
                tick();
            } catch (e) { say(why(e), 'err'); }
        },
        close: close
    };
})();
