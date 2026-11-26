/**
 * MOBILE STORE POS — Universal Barcode & QR Code Scanner Utility
 * Supports USB/Bluetooth HID keyboard-wedge scanners + Browser Camera BarcodeDetector API.
 */
window.AMHScanner = (function() {
    function normalizeCode(raw) {
        if (!raw) return '';
        let code = String(raw).trim();
        // Support JSON QR payloads
        if (code.startsWith('{') && code.endsWith('}')) {
            try {
                const parsed = JSON.parse(code);
                code = parsed.imei || parsed.imei_1 || parsed.barcode || parsed.sku || parsed.code || code;
            } catch (e) {}
        }
        // Support prefix payloads like IMEI:123456789012345 or SKU:ABC
        if (/^(IMEI|SKU|BARCODE|SN):/i.test(code)) {
            code = code.split(':').slice(1).join(':').trim();
        }
        return String(code).trim();
    }

    function beepSuccess() {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = 880;
            gain.gain.value = 0.06;
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            setTimeout(() => { osc.stop(); ctx.close(); }, 90);
        } catch (e) {}
    }

    function bindInput(inputEl, onScanCallback) {
        if (!inputEl) return;
        inputEl.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                const code = normalizeCode(inputEl.value);
                if (code) {
                    onScanCallback(code, inputEl);
                }
            }
        });
    }

    async function lookupCode(code) {
        const clean = normalizeCode(code);
        if (!clean) return { found: false };
        const res = await fetch('/api/scanner/lookup?code=' + encodeURIComponent(clean), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        });
        if (!res.ok) return { found: false };
        return await res.json();
    }

    function openCameraModal(onDetected) {
        if (!('BarcodeDetector' in window)) {
            alert('Live camera scanning requires Chrome/Edge/Android with BarcodeDetector API. You can still use any USB/Bluetooth Barcode or QR scanner directly in the scan input box!');
            return;
        }
        let modal = document.getElementById('amh-camera-scan-modal');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'amh-camera-scan-modal';
            modal.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,0.75);z-index:9999;display:flex;justify-content:center;align-items:center;padding:16px;';
            modal.innerHTML = `
                <div style="background:#fff;border-radius:10px;max-width:460px;width:100%;padding:18px;box-shadow:0 20px 25px rgba(0,0,0,0.25);">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                        <h4 style="margin:0;font-weight:700;">&#128247; Scan Barcode / QR Code</h4>
                        <button type="button" id="amh-cam-close" class="btn btn-outline btn-sm">&times; Close</button>
                    </div>
                    <video id="amh-cam-video" autoplay playsinline style="width:100%;border-radius:8px;background:#000;max-height:300px;"></video>
                    <div id="amh-cam-status" style="font-size:0.82rem;color:#64748b;margin-top:8px;text-align:center;">Point camera at barcode or QR code...</div>
                </div>
            `;
            document.body.appendChild(modal);
        }
        modal.style.display = 'flex';
        const video = document.getElementById('amh-cam-video');
        let stream = null;
        let active = true;

        function stopCamera() {
            active = false;
            if (stream) {
                stream.getTracks().forEach(t => t.stop());
                stream = null;
            }
            modal.style.display = 'none';
        }

        document.getElementById('amh-cam-close').onclick = stopCamera;

        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(s => {
            stream = s;
            video.srcObject = stream;
            const detector = new window.BarcodeDetector();
            const tick = async () => {
                if (!active) return;
                try {
                    const barcodes = await detector.detect(video);
                    if (barcodes && barcodes.length > 0) {
                        const code = normalizeCode(barcodes[0].rawValue);
                        if (code) {
                            beepSuccess();
                            stopCamera();
                            onDetected(code);
                            return;
                        }
                    }
                } catch (e) {}
                requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        }).catch(err => {
            document.getElementById('amh-cam-status').textContent = 'Camera unavailable: ' + err.message;
        });
    }

    return { normalizeCode, beepSuccess, bindInput, lookupCode, openCameraModal };
})();
