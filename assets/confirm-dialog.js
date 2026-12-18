/* Popup konfirmasi (pengganti confirm() bawaan browser).
   Pakai:  Konfirmasi.tanya({ judul, pesan, ok, batal, bahaya, ikon }).then(ya => { if (ya) ... });
   Contoh: Konfirmasi.keluar(() => Auth.logout()); */
(function () {
    var css = '.kf{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(18,32,48,.5);backdrop-filter:blur(2px);animation:kfIn .14s ease-out}' +
        '.kf-box{width:100%;max-width:400px;background:#fff;border-radius:18px;padding:26px 24px 20px;box-shadow:0 24px 60px rgba(18,32,48,.35);text-align:center;animation:kfPop .16s ease-out}' +
        '.kf-ico{width:56px;height:56px;margin:0 auto 14px;border-radius:50%;display:grid;place-items:center;font-size:26px;background:#e6f1fb;color:#10638b}' +
        '.kf.bahaya .kf-ico{background:#fdebea;color:#d64545}' +
        '.kf-t{margin:0 0 6px;font-size:18px;font-weight:800;color:#182433}' +
        '.kf-p{margin:0 0 20px;font-size:14px;line-height:1.5;color:#5a6b7d}' +
        '.kf-act{display:flex;gap:10px}' +
        '.kf-act button{flex:1;height:44px;border-radius:11px;font:inherit;font-size:14px;font-weight:700;cursor:pointer;border:1px solid #d5dfea;background:#fff;color:#3b4b5e}' +
        '.kf-act button:hover{background:#f4f7fb}' +
        '.kf-act .kf-ok{background:#10638b;border-color:#10638b;color:#fff}.kf-act .kf-ok:hover{background:#0d5273}' +
        '.kf.bahaya .kf-ok{background:#d64545;border-color:#d64545}.kf.bahaya .kf-ok:hover{background:#bb3636}' +
        '.kf-act button:focus-visible{outline:3px solid #9cc7f0;outline-offset:2px}' +
        '@keyframes kfIn{from{opacity:0}to{opacity:1}}@keyframes kfPop{from{opacity:0;transform:translateY(8px) scale(.97)}to{opacity:1;transform:none}}' +
        '@media (max-width:650px){.kf{align-items:flex-end;padding:0}.kf-box{max-width:none;border-radius:20px 20px 0 0;padding-bottom:calc(20px + env(safe-area-inset-bottom))}.kf-act button{height:50px;font-size:16px}.kf-p{font-size:15px}}';
    var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

    function tanya(o) {
        o = o || {};
        return new Promise(function (resolve) {
            var prev = document.activeElement;
            var el = document.createElement('div');
            el.className = 'kf' + (o.bahaya ? ' bahaya' : '');
            el.setAttribute('role', 'alertdialog'); el.setAttribute('aria-modal', 'true');
            el.innerHTML = '<div class="kf-box"><div class="kf-ico" aria-hidden="true">' + esc(o.ikon || (o.bahaya ? '⚠' : '?')) + '</div>' +
                '<h3 class="kf-t">' + esc(o.judul || 'Konfirmasi') + '</h3>' +
                (o.pesan ? '<p class="kf-p">' + esc(o.pesan) + '</p>' : '') +
                '<div class="kf-act"><button type="button" class="kf-no">' + esc(o.batal || 'Batal') + '</button><button type="button" class="kf-ok">' + esc(o.ok || 'Ya') + '</button></div></div>';
            function done(v) {
                document.removeEventListener('keydown', key, true);
                el.remove();
                if (prev && prev.focus) { try { prev.focus(); } catch (e) { } }
                resolve(v);
            }
            function key(e) {
                if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); done(false); }
                else if (e.key === 'Tab') { // fokus tetap di dalam popup
                    var b = el.querySelectorAll('button'), f = b[0], l = b[b.length - 1];
                    if (e.shiftKey && document.activeElement === f) { e.preventDefault(); l.focus(); }
                    else if (!e.shiftKey && document.activeElement === l) { e.preventDefault(); f.focus(); }
                }
            }
            el.querySelector('.kf-ok').addEventListener('click', function () { done(true); });
            el.querySelector('.kf-no').addEventListener('click', function () { done(false); });
            el.addEventListener('mousedown', function (e) { if (e.target === el) done(false); });
            document.addEventListener('keydown', key, true);
            document.body.appendChild(el);
            (o.bahaya ? el.querySelector('.kf-no') : el.querySelector('.kf-ok')).focus();
        });
    }

    window.Konfirmasi = {
        tanya: tanya,
        keluar: function (fn) {
            tanya({ judul: 'Keluar dari akun?', pesan: 'Kamu harus masuk lagi untuk membuka aplikasi.', ok: 'Ya, keluar', ikon: '⎋' }).then(function (y) { if (y) fn(); });
        }
    };
})();
