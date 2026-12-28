/**
 * Gift card · «Compartir imagen».
 *
 * Dibuja la tarjeta en un canvas (mismos colores que en pantalla: logo,
 * monto, Para/De, mensaje, código, vencimiento y QR) y la comparte como PNG
 * con el menú de compartir del celular o del navegador. Si el navegador no
 * puede compartir archivos, la descarga para adjuntarla a mano.
 *
 * Datos: window.GIFT_CARD_SHARE (los arma GiftCardController::show).
 */
(function () {
    'use strict';

    const D = window.GIFT_CARD_SHARE;
    const btn = document.getElementById('gc-share');
    const msg = document.getElementById('gc-share-msg');
    if (!D || !btn) return;

    const W = 1200, H = 760;     // proporción de tarjeta, con buena resolución para el celular
    const PAD = 72;

    const loadImage = (src) => new Promise((resolve) => {
        if (!src) { resolve(null); return; }
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = src;
    });

    function roundRect(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    /** Corta el texto en líneas que entren en maxWidth (máximo maxLines; la última con «…»). */
    function wrap(ctx, text, maxWidth, maxLines) {
        const words = String(text).split(/\s+/);
        const lines = [];
        let line = '';
        words.forEach((word) => {
            const test = line ? line + ' ' + word : word;
            if (ctx.measureText(test).width > maxWidth && line) {
                lines.push(line);
                line = word;
            } else {
                line = test;
            }
        });
        if (line) lines.push(line);
        if (lines.length > maxLines) {
            lines.length = maxLines;
            let last = lines[maxLines - 1];
            while (last && ctx.measureText(last + '…').width > maxWidth) last = last.slice(0, -1);
            lines[maxLines - 1] = last + '…';
        }
        return lines;
    }

    /** Achica la letra hasta que el texto entre en maxWidth. */
    function fit(ctx, text, weight, size, family, maxWidth) {
        let s = size;
        do {
            ctx.font = `${weight} ${s}px ${family}`;
            s -= 2;
        } while (ctx.measureText(text).width > maxWidth && s > 16);
    }

    async function draw() {
        if (document.fonts && document.fonts.ready) await document.fonts.ready;
        const [qr, logo] = await Promise.all([loadImage(D.qr), loadImage(D.logo)]);
        const family = getComputedStyle(document.body).fontFamily || 'system-ui, sans-serif';

        const canvas = document.createElement('canvas');
        canvas.width = W;
        canvas.height = H;
        const ctx = canvas.getContext('2d');

        // Fondo: degradado de la marca, brillo arriba a la derecha y círculo abajo.
        // Sin esquinas transparentes: WhatsApp pasa la imagen a JPG y saldrían negras.
        ctx.save();
        const g = ctx.createLinearGradient(0, 0, W, H);
        g.addColorStop(0, '#A85585');
        g.addColorStop(1, '#6d2f55');
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, W, H);
        const shine = ctx.createRadialGradient(W * 0.85, H * 0.15, 0, W * 0.85, H * 0.15, W * 0.45);
        shine.addColorStop(0, 'rgba(255,255,255,.25)');
        shine.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.fillStyle = shine;
        ctx.fillRect(0, 0, W, H);
        ctx.fillStyle = 'rgba(255,255,255,.08)';
        ctx.beginPath();
        ctx.arc(W - 40, H - 40, 260, 0, Math.PI * 2);
        ctx.fill();
        ctx.restore();

        ctx.fillStyle = '#fff';
        ctx.textBaseline = 'alphabetic';

        // Arriba: logo (en una placa blanca) y nombre del salón; a la derecha, la etiqueta.
        let x = PAD;
        const topY = PAD;
        if (logo) {
            const h = 84, w = Math.min(220, logo.width * (h / logo.height));
            ctx.fillStyle = '#fff';
            roundRect(ctx, x, topY, w + 20, h + 12, 18);
            ctx.fill();
            ctx.drawImage(logo, x + 10, topY + 6, w, h);
            x += w + 44;
        }
        const tag = 'GIFT CARD';
        ctx.font = `700 26px ${family}`;
        const tagW = ctx.measureText(tag).width + 48;
        ctx.fillStyle = 'rgba(255,255,255,.18)';
        roundRect(ctx, W - PAD - tagW, topY + 22, tagW, 52, 26);
        ctx.fill();
        ctx.fillStyle = '#fff';
        ctx.fillText(tag, W - PAD - tagW + 24, topY + 58);
        fit(ctx, D.salon, 800, 44, family, W - PAD - tagW - 30 - x);
        ctx.fillText(D.salon, x, topY + 64);

        // Monto
        let y = topY + 130 + 120;
        fit(ctx, D.amount, 800, 132, family, W - PAD * 2);
        ctx.fillText(D.amount, PAD, y);

        // Para / De
        ctx.font = `500 38px ${family}`;
        const textW = W - PAD * 2 - 300; // deja lugar al QR
        y += 16;
        [D.recipient ? 'Para: ' + D.recipient : null, D.sender ? 'De: ' + D.sender : null].filter(Boolean).forEach((t) => {
            y += 56;
            ctx.fillText(wrap(ctx, t, textW, 1)[0], PAD, y);
        });

        // Mensaje (hasta 2 líneas)
        if (D.message) {
            ctx.font = `italic 400 32px ${family}`;
            ctx.globalAlpha = 0.92;
            wrap(ctx, '“' + D.message + '”', textW, 2).forEach((line) => {
                y += 46;
                ctx.fillText(line, PAD, y);
            });
            ctx.globalAlpha = 1;
        }

        // Abajo: código y vencimiento; a la derecha, el QR en una placa blanca.
        const qrSize = 230;
        if (qr) {
            const qx = W - PAD - qrSize, qy = H - PAD - qrSize;
            ctx.fillStyle = '#fff';
            roundRect(ctx, qx - 14, qy - 14, qrSize + 28, qrSize + 28, 22);
            ctx.fill();
            ctx.imageSmoothingEnabled = false;
            ctx.drawImage(qr, qx, qy, qrSize, qrSize);
            ctx.imageSmoothingEnabled = true;
        }
        ctx.fillStyle = '#fff';
        ctx.font = `700 52px ui-monospace, SFMono-Regular, Menlo, Consolas, monospace`;
        ctx.fillText(D.code, PAD, H - PAD - 50);
        ctx.font = `400 30px ${family}`;
        ctx.globalAlpha = 0.95;
        ctx.fillText(D.expires, PAD, H - PAD);
        ctx.globalAlpha = 1;

        return canvas;
    }

    function say(text, kind) {
        if (!msg) return;
        msg.className = `small mt-1 ${kind === 'error' ? 'text-danger' : 'text-success'}`;
        msg.textContent = text;
    }

    function download(blob, name) {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = name;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 2000);
    }

    btn.addEventListener('click', async () => {
        btn.disabled = true;
        try {
            const canvas = await draw();
            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
            if (!blob) throw new Error('blob');
            const name = `gift-card-${D.code}.png`;
            const file = new File([blob], name, { type: 'image/png' });

            if (navigator.canShare && navigator.canShare({ files: [file] })) {
                try {
                    await navigator.share({ files: [file], text: D.text });
                    say('Listo: elige la app y a quién mandarla.');
                } catch (err) {
                    // Cerrar el menú de compartir no es un error.
                    if (err && err.name !== 'AbortError') throw err;
                }
                return;
            }

            // Sin menú de compartir (la mayoría de computadoras): se descarga y se copia el texto.
            download(blob, name);
            let copied = false;
            try {
                await navigator.clipboard.writeText(D.text);
                copied = true;
            } catch (_) { /* sin permiso de portapapeles: no pasa nada */ }
            say(`Imagen descargada (${name}). Adjúntala en WhatsApp${copied ? '; el texto con el código ya está copiado para pegarlo' : ''}.`);
        } catch (_) {
            say('No se pudo armar la imagen. Usa «Imprimir» y guárdala como PDF, o «Enviar por WhatsApp».', 'error');
        } finally {
            btn.disabled = false;
        }
    });
})();
