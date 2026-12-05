/**
 * «Tomar foto» para cualquier campo de imagen: <input type="file" data-camera>.
 *
 *  - En el celular abre la cámara del teléfono (la experiencia nativa).
 *  - En la computadora abre una ventana con la cámara en vivo: capturar, ver,
 *    repetir o usar, y cambiar de cámara si hay varias.
 *  - La foto entra al mismo <input> como si se hubiera elegido un archivo
 *    (dispara «change»): la vista previa y el guardado funcionan igual.
 *
 * Opcional: data-camera-button="#id" usa ese botón en lugar de crear uno.
 */
(function () {
    'use strict';

    var isPhone = window.matchMedia && window.matchMedia('(pointer: coarse)').matches;
    var canStream = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia && window.isSecureContext);
    var modal, modalEl, video, preview, stream, target, facing = 'environment', shot = null;

    function stamp() {
        var d = new Date(), p = function (n) { return String(n).padStart(2, '0'); };
        return d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds());
    }

    /** Pone la foto en el campo (en uno múltiple, se suma a las que ya tenía). */
    function useFile(input, file) {
        var dt = new DataTransfer();
        if (input.multiple && input.files) {
            Array.prototype.forEach.call(input.files, function (f) { dt.items.add(f); });
        }
        dt.items.add(file);
        input.files = dt.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /** Cámara nativa del teléfono (o elegir archivo si el navegador no la ofrece). */
    function nativeCapture(input) {
        var tmp = document.createElement('input');
        tmp.type = 'file';
        tmp.accept = 'image/*';
        tmp.setAttribute('capture', 'environment');
        tmp.addEventListener('change', function () {
            if (tmp.files && tmp.files[0]) useFile(input, tmp.files[0]);
        });
        tmp.click();
    }

    function buildModal() {
        modalEl = document.createElement('div');
        modalEl.className = 'modal fade';
        modalEl.tabIndex = -1;
        modalEl.innerHTML =
            '<div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content border-0 shadow overflow-hidden">' +
            '<div class="modal-header border-0 pb-2"><h5 class="modal-title fw-bold"><i class="bi bi-camera" style="color:#A85585"></i> Tomar foto</h5>' +
            '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>' +
            '<div class="modal-body p-0 position-relative bg-dark" style="aspect-ratio:4/3; max-height:70vh;">' +
            '<video playsinline autoplay muted class="w-100 h-100" style="object-fit:cover; display:block;"></video>' +
            '<img alt="" class="w-100 h-100 d-none" style="object-fit:cover; display:block;">' +
            '<div class="cam-msg position-absolute top-50 start-50 translate-middle text-white text-center px-4 small"></div>' +
            '</div>' +
            '<div class="modal-footer border-0 justify-content-between flex-nowrap gap-2">' +
            '<button type="button" class="btn btn-light border cam-switch d-none" title="Cambiar de cámara"><i class="bi bi-arrow-repeat"></i></button>' +
            '<button type="button" class="btn btn-light border cam-file"><i class="bi bi-folder2-open"></i> Elegir archivo</button>' +
            '<div class="d-flex gap-2 ms-auto">' +
            '<button type="button" class="btn rounded-circle cam-shoot" title="Capturar" style="width:58px;height:58px;background:#A85585;color:#fff;box-shadow:0 0 0 4px #f6cfe0"><i class="bi bi-camera-fill fs-4"></i></button>' +
            '<button type="button" class="btn btn-light border cam-retake d-none"><i class="bi bi-arrow-counterclockwise"></i> Repetir</button>' +
            '<button type="button" class="btn btn-primary cam-use d-none"><i class="bi bi-check-lg"></i> Usar foto</button>' +
            '</div></div></div></div>';
        document.body.appendChild(modalEl);
        modal = new bootstrap.Modal(modalEl);
        video = modalEl.querySelector('video');
        preview = modalEl.querySelector('img');

        modalEl.querySelector('.cam-shoot').addEventListener('click', capture);
        modalEl.querySelector('.cam-retake').addEventListener('click', function () { setShot(null); });
        modalEl.querySelector('.cam-use').addEventListener('click', function () {
            if (shot && target) useFile(target, shot);
            modal.hide();
        });
        modalEl.querySelector('.cam-switch').addEventListener('click', function () {
            facing = facing === 'environment' ? 'user' : 'environment';
            start();
        });
        modalEl.querySelector('.cam-file').addEventListener('click', function () {
            modal.hide();
            if (target) target.click();
        });
        modalEl.addEventListener('hidden.bs.modal', stop);
    }

    function message(text) {
        var m = modalEl.querySelector('.cam-msg');
        m.textContent = text || '';
        m.classList.toggle('d-none', !text);
    }

    function stop() {
        if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
        stream = null;
    }

    function setShot(file) {
        shot = file;
        if (preview.src) URL.revokeObjectURL(preview.src);
        preview.classList.toggle('d-none', !file);
        video.classList.toggle('d-none', !!file);
        if (file) preview.src = URL.createObjectURL(file);
        modalEl.querySelector('.cam-shoot').classList.toggle('d-none', !!file);
        modalEl.querySelector('.cam-retake').classList.toggle('d-none', !file);
        modalEl.querySelector('.cam-use').classList.toggle('d-none', !file);
    }

    function start() {
        stop();
        setShot(null);
        message('Abriendo la cámara…');
        navigator.mediaDevices.getUserMedia({ video: { facingMode: facing, width: { ideal: 1600 }, height: { ideal: 1200 } }, audio: false })
            .then(function (s) {
                stream = s;
                video.srcObject = s;
                message('');
                return navigator.mediaDevices.enumerateDevices();
            })
            .then(function (devices) {
                var cams = (devices || []).filter(function (d) { return d.kind === 'videoinput'; });
                modalEl.querySelector('.cam-switch').classList.toggle('d-none', cams.length < 2);
            })
            .catch(function (err) {
                var denied = err && (err.name === 'NotAllowedError' || err.name === 'SecurityError');
                message(denied
                    ? 'El navegador no dio permiso para usar la cámara. Permítelo en el candado de la barra de direcciones, o elige un archivo.'
                    : 'No se encontró una cámara en este equipo. Puedes elegir un archivo.');
                modalEl.querySelector('.cam-shoot').classList.add('d-none');
            });
    }

    function capture() {
        if (!video.videoWidth) return;
        var max = 1600, w = video.videoWidth, h = video.videoHeight, scale = Math.min(1, max / Math.max(w, h));
        var canvas = document.createElement('canvas');
        canvas.width = Math.round(w * scale);
        canvas.height = Math.round(h * scale);
        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
        canvas.toBlob(function (blob) {
            if (blob) setShot(new File([blob], 'foto-' + stamp() + '.jpg', { type: 'image/jpeg' }));
        }, 'image/jpeg', 0.9);
    }

    function open(input) {
        if (isPhone || !canStream || typeof bootstrap === 'undefined') {
            nativeCapture(input);
            return;
        }
        if (!modal) buildModal();
        target = input;
        facing = 'environment';
        modalEl.querySelector('.cam-shoot').classList.remove('d-none');
        modal.show();
        start();
    }

    function enhance(input) {
        if (input.dataset.cameraReady) return;
        input.dataset.cameraReady = '1';
        var btn = input.dataset.cameraButton ? document.querySelector(input.dataset.cameraButton) : null;
        if (!btn) {
            btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn btn-sm btn-outline-primary mt-2';
            btn.innerHTML = '<i class="bi bi-camera"></i> Tomar foto';
            input.insertAdjacentElement('afterend', btn);
        }
        btn.addEventListener('click', function () { open(input); });
    }

    function scan(root) {
        (root || document).querySelectorAll('input[type=file][data-camera]').forEach(enhance);
    }

    window.GlamoraCamera = { open: open, scan: scan };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { scan(); });
    else scan();
})();
