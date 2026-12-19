/*!
 * Boxing Canada membership card scanner.
 *
 *   BCPCardScanner.open({ title: 'Scan a membership card', onCode: function (text) { … } });
 *   BCPCardScanner.attach(buttonElement, function (text) { … });
 *
 * Opens the camera (back camera on phones), reads QR codes with the browser's BarcodeDetector
 * when there is one and jsQR otherwise, and calls onCode once with what the code holds.
 * There is also a box to paste or type a card link, for a laptop without a camera or a
 * USB scanner that types what it reads. Send the text to your server and call
 * bcp_card_lookup( $text, … ) there, or POST it to /wp-json/bcp/v1/cards/verify.
 */
(function () {
	'use strict';
	if (window.BCPCardScanner) { return; }

	var fr = /^fr/i.test(document.documentElement.lang || navigator.language || '');
	var T = fr ? {
		title: 'Numériser une carte de participant', cancel: 'Annuler', paste: 'Ou collez le lien de la carte', use: 'Utiliser',
		noCam: 'La caméra n’est pas disponible. Collez ou tapez le lien de la carte ci-dessous.', hint: 'Placez le code QR dans le cadre.'
	} : {
		title: 'Scan a membership card', cancel: 'Cancel', paste: 'Or paste the card link', use: 'Use',
		noCam: 'The camera isn’t available. Paste or type the card link below.', hint: 'Hold the QR code inside the frame.'
	};

	function el(tag, css, text) {
		var e = document.createElement(tag);
		if (css) { e.style.cssText = css; }
		if (text) { e.textContent = text; }
		return e;
	}

	function open(opts) {
		opts = opts || {};
		var done = false, stream = null, timer = null, detector = null;
		var shade = el('div', 'position:fixed;inset:0;z-index:2147483000;background:rgba(10,12,16,.82);display:flex;align-items:center;justify-content:center;padding:16px;font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif');
		var box = el('div', 'background:#fff;border-radius:14px;max-width:420px;width:100%;padding:16px;box-shadow:0 10px 40px rgba(0,0,0,.4)');
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-modal', 'true');
		var h = el('div', 'font-weight:700;font-size:17px;margin-bottom:10px;color:#1B1F27', opts.title || T.title);
		var stage = el('div', 'position:relative;background:#000;border-radius:10px;overflow:hidden;aspect-ratio:1/1');
		var video = el('video', 'width:100%;height:100%;object-fit:cover;display:block');
		video.setAttribute('playsinline', '');
		video.muted = true;
		var frame = el('div', 'position:absolute;inset:14%;border:3px solid rgba(255,255,255,.9);border-radius:12px;box-shadow:0 0 0 999px rgba(0,0,0,.25)');
		stage.appendChild(video);
		stage.appendChild(frame);
		var msg = el('div', 'font-size:13px;color:#5A5F6B;margin:8px 0', T.hint);
		var row = el('form', 'display:flex;gap:8px;margin-top:6px');
		var input = el('input', 'flex:1;min-width:0;border:1px solid #C9CDD4;border-radius:8px;padding:8px;font-size:14px');
		input.placeholder = T.paste;
		input.setAttribute('aria-label', T.paste);
		var use = el('button', 'border:0;border-radius:8px;padding:8px 12px;background:#1D4E89;color:#fff;font-weight:600;cursor:pointer', T.use);
		use.type = 'submit';
		row.appendChild(input);
		row.appendChild(use);
		var cancel = el('button', 'margin-top:12px;width:100%;border:1px solid #C9CDD4;border-radius:8px;padding:9px;background:#fff;font-weight:600;cursor:pointer;color:#1B1F27', T.cancel);
		cancel.type = 'button';
		box.appendChild(h);
		box.appendChild(stage);
		box.appendChild(msg);
		box.appendChild(row);
		box.appendChild(cancel);
		shade.appendChild(box);
		document.body.appendChild(shade);

		function close() {
			done = true;
			if (timer) { clearTimeout(timer); }
			if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); }
			document.removeEventListener('keydown', onKey);
			if (shade.parentNode) { shade.parentNode.removeChild(shade); }
		}
		function finish(text) {
			if (done || !text) { return; }
			close();
			if (navigator.vibrate) { try { navigator.vibrate(60); } catch (e) { /* not supported */ } }
			if (opts.onCode) { opts.onCode(String(text).trim()); }
		}
		function onKey(e) { if (e.key === 'Escape') { close(); if (opts.onCancel) { opts.onCancel(); } } }
		document.addEventListener('keydown', onKey);
		cancel.onclick = function () { close(); if (opts.onCancel) { opts.onCancel(); } };
		row.onsubmit = function (e) { e.preventDefault(); finish(input.value); };

		var canvas = document.createElement('canvas');
		var ctx = canvas.getContext('2d', { willReadFrequently: true });
		function tick() {
			if (done) { return; }
			if (video.readyState >= 2 && video.videoWidth) {
				if (detector) {
					detector.detect(video).then(function (codes) {
						if (codes && codes.length) { finish(codes[0].rawValue); } else { timer = setTimeout(tick, 120); }
					}, function () { detector = null; timer = setTimeout(tick, 120); });
					return;
				}
				if (window.jsQR) {
					var w = Math.min(video.videoWidth, 800), sc = w / video.videoWidth, hh = Math.round(video.videoHeight * sc);
					canvas.width = w;
					canvas.height = hh;
					ctx.drawImage(video, 0, 0, w, hh);
					var img = ctx.getImageData(0, 0, w, hh);
					var code = window.jsQR(img.data, w, hh, { inversionAttempts: 'dontInvert' });
					if (code && code.data) { finish(code.data); return; }
				}
			}
			timer = setTimeout(tick, 150);
		}

		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
			stage.style.display = 'none';
			msg.textContent = T.noCam;
			input.focus();
			return { close: close };
		}
		if ('BarcodeDetector' in window) {
			try { detector = new window.BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
		}
		navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false }).then(function (s) {
			if (done) { s.getTracks().forEach(function (t) { t.stop(); }); return; }
			stream = s;
			video.srcObject = s;
			var p = video.play();
			if (p && p.catch) { p.catch(function () {}); }
			tick();
		}, function () {
			stage.style.display = 'none';
			msg.textContent = T.noCam;
			input.focus();
		});
		return { close: close };
	}

	function attach(button, onCode, opts) {
		button.addEventListener('click', function (e) {
			e.preventDefault();
			var o = opts || {};
			o.onCode = onCode;
			open(o);
		});
	}

	window.BCPCardScanner = { open: open, attach: attach };
}());
