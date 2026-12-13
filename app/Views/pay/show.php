<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= esc(csrf_hash()) ?>">
  <meta name="csrf-header" content="<?= esc(csrf_header()) ?>">
  <title><?= esc($socket['socket_code']) ?> - เลิฟทรีแคมป์</title>
  <?= view('partials/head_assets') ?>
</head>
<body>
  <nav class="camp-navbar py-2 sticky-top">
    <div class="container d-flex justify-content-between align-items-center" style="max-width:540px;">
      <a class="camp-brand" href="<?= esc(camp_url('pay')) ?>">
        <span class="camp-brand-dot"><i class="bi bi-arrow-left"></i></span>
        <span class="small fw-bold">จุดจ่ายไฟทั้งหมด</span>
      </a>
      <span class="small fw-semibold" style="color:var(--camp-muted);"><i class="bi bi-tree me-1"></i>เลิฟทรีแคมป์</span>
    </div>
  </nav>

  <main class="container py-3 py-md-4 d-flex flex-column gap-3" style="max-width:540px;">
    <!-- การ์ดสถานะเรียลไทม์ -->
    <section class="camp-card p-4" aria-live="polite">
      <div class="d-flex justify-content-between align-items-start gap-2">
        <div>
          <div class="small fw-semibold" style="color:var(--camp-muted);"><?= esc($socket['name']) ?></div>
          <h1 class="fw-bold mb-0" style="font-size:1.55rem; letter-spacing:-0.02em;"><?= esc($socket['socket_code']) ?></h1>
          <div class="small mt-1" style="color:var(--camp-muted);">
            อัตรา <span class="tabular-nums fw-semibold" style="color:var(--camp-text);"><?= number_format(((int) $socket['price_per_kwh_satang']) / 100, 2) ?> บาท</span> / หน่วย (kWh)
          </div>
        </div>
        <span id="sockBadge" class="camp-badge camp-badge-info">กำลังโหลด...</span>
      </div>

      <div id="rentalBox" class="mt-4 pt-3 border-top" style="display:none; border-color:var(--camp-border) !important;">
        <div class="d-flex justify-content-between align-items-end mb-2">
          <div>
            <div class="small" style="color:var(--camp-muted);">พลังงานคงเหลือ</div>
            <div id="remWh" class="fw-bold tabular-nums" style="font-size:2.1rem; line-height:1.05; color:var(--camp-primary);">0 Wh</div>
          </div>
          <div class="text-end">
            <div class="small" style="color:var(--camp-muted);">กำลังไฟ</div>
            <div id="powerW" class="fw-bold tabular-nums fs-4" style="color:var(--camp-accent);">0 W</div>
          </div>
        </div>

        <div class="camp-progress my-3"><div id="barFill" class="camp-progress-bar"></div></div>

        <div class="d-flex flex-wrap justify-content-between gap-2 small" style="color:var(--camp-muted);">
          <span>สถานะ: <strong id="rentalStatus" style="color:var(--camp-text);">-</strong></span>
          <span class="tabular-nums">ใช้ไป <strong id="usedWh" style="color:var(--camp-text);">0 Wh</strong> / <span id="credWh">0 Wh</span></span>
        </div>
        <div class="d-flex justify-content-between small mt-1" style="color:var(--camp-muted);">
          <span>หมดอายุ: <span id="expiresAt" class="tabular-nums">-</span></span>
          <span id="timeLeftText" class="tabular-nums fw-semibold" style="color:var(--camp-primary);">-</span>
        </div>
      </div>

      <div id="idleBox" class="mt-3 pt-3 border-top small" style="display:none; color:var(--camp-muted); border-color:var(--camp-border) !important;">
        <i class="bi bi-brightness-high me-1"></i>พร้อมเปิดใช้งาน — เลือกยอดเงินด้านล่างเพื่อเริ่มจ่ายไฟอัตโนมัติ
      </div>
    </section>

    <!-- การ์ดเติมเงิน -->
    <section class="camp-card p-4">
      <div class="d-flex justify-content-between align-items-baseline mb-2">
        <h2 class="fw-bold mb-0" style="font-size:1.1rem;">เติมเงินค่าไฟ</h2>
        <span id="minHint" class="small" style="color:var(--camp-muted);">ขั้นต่ำ <?= (int) $cfg->minAmountBaht ?> บาท</span>
      </div>

      <div id="sockUnavailableBanner" class="alert alert-warning rounded-4 py-2 px-3 small mb-3" style="display:none;"></div>

      <div class="row g-2 mb-3">
        <?php foreach ($cfg->presetAmountsBaht as $amt): ?>
          <div class="col-3">
            <button type="button" class="preset preset-btn w-100 tabular-nums" data-amt="<?= (int) $amt ?>"><?= (int) $amt ?> ฿</button>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="mb-3">
        <div class="input-group">
          <input id="amountInput" class="form-control form-control-lg tabular-nums fw-bold" type="number"
                 min="<?= (int) $cfg->minAmountBaht ?>" max="<?= (int) $cfg->maxAmountBaht ?>" value="20" step="1" aria-label="จำนวนเงิน (บาท)">
          <span class="input-group-text bg-white border-start-0 fw-semibold" style="border-color:var(--camp-border); border-radius:0 14px 14px 0; color:var(--camp-muted);">บาท</span>
        </div>
        <div class="small mt-2 d-flex justify-content-between" style="color:var(--camp-muted);">
          <span>พลังงานที่จะได้รับ</span>
          <strong id="previewWh" class="tabular-nums" style="color:var(--camp-primary);">0 Wh</strong>
        </div>
      </div>

      <?php
      $providers = [];
      if ($thunderReady) {
          $providers['thunder'] = 'PromptPay QR + อัปโหลดสลิป (Thunder)';
      }
      if ($omiseReady) {
          $providers['omise'] = 'Omise PromptPay QR' . (ENVIRONMENT !== 'production' ? ' (Test Mode)' : '');
      }
      if ($mockEnabled) {
          $providers['mock'] = 'Mock Payment (จำลองสำเร็จทันที)';
      }
      $selectedProvider = array_key_exists($cfg->defaultProvider, $providers)
          ? $cfg->defaultProvider
          : (string) array_key_first($providers);
      ?>
      <?php if (count($providers) > 1): ?>
        <div class="mb-3">
          <label class="form-label small fw-semibold mb-1" for="providerSelect">ช่องทางชำระเงิน</label>
          <select id="providerSelect" class="form-select">
            <?php foreach ($providers as $pKey => $pLabel): ?>
              <option value="<?= esc($pKey) ?>" <?= $selectedProvider === $pKey ? 'selected' : '' ?>><?= esc($pLabel) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <details class="camp-details mb-3">
        <summary><i class="bi bi-plus-circle"></i>เพิ่มชื่อผู้เข้าพัก / เบอร์ติดต่อ (ไม่บังคับ)</summary>
        <div class="row g-2 mt-2">
          <div class="col-12 col-sm-6">
            <input id="renterName" class="form-control form-control-sm" type="text" maxlength="100" placeholder="ชื่อผู้เข้าพัก หรือเลขเต็นท์">
          </div>
          <div class="col-12 col-sm-6">
            <input id="renterContact" class="form-control form-control-sm" type="text" maxlength="100" placeholder="เบอร์โทรติดต่อ">
          </div>
        </div>
      </details>

      <button id="payBtn" class="btn btn-camp w-100 d-flex align-items-center justify-content-center gap-2" type="button">
        <i class="bi bi-qr-code"></i>
        <span>สร้างรายการชำระเงิน</span>
      </button>

      <div id="formMsg" class="alert rounded-4 py-2 px-3 small mt-3 mb-0" style="display:none;" role="status" aria-live="polite"></div>

      <!-- กล่องแสดง QR และอัปโหลดสลิป -->
      <div id="checkoutBox" class="mt-3" style="display:none;">
        <div class="qr-card">
          <div id="qrTitle" class="fw-bold mb-1">สแกน PromptPay QR เพื่อชำระเงิน</div>
          <div class="fs-4 fw-bold tabular-nums mb-2" style="color:var(--camp-primary);">
            <span id="qrBaht">0</span> บาท <span class="fs-6 fw-normal" style="color:var(--camp-muted);">(<span id="qrWh">0</span> Wh)</span>
          </div>

          <img id="qrImg" class="img-fluid mx-auto mb-2 qr-frame" style="display:none; max-width:215px;" alt="PromptPay QR Code">
          <div id="qrCanvasBox" class="qr-frame mx-auto mb-2" style="display:none;"></div>
          <svg id="qrSvgMock" width="140" height="140" viewBox="0 0 140 140" class="qr-frame mx-auto mb-2" style="display:none;">
            <rect x="8" y="8" width="36" height="36" fill="none" stroke="#214e34" stroke-width="6"/>
            <rect x="20" y="20" width="12" height="12" fill="#214e34"/>
            <rect x="96" y="8" width="36" height="36" fill="none" stroke="#214e34" stroke-width="6"/>
            <rect x="108" y="20" width="12" height="12" fill="#214e34"/>
            <rect x="8" y="96" width="36" height="36" fill="none" stroke="#214e34" stroke-width="6"/>
            <rect x="20" y="108" width="12" height="12" fill="#214e34"/>
            <rect x="58" y="24" width="10" height="10" fill="#214e34"/><rect x="74" y="40" width="10" height="10" fill="#214e34"/>
            <rect x="56" y="56" width="28" height="28" fill="#214e34"/><rect x="96" y="60" width="12" height="12" fill="#214e34"/>
            <rect x="60" y="98" width="14" height="14" fill="#214e34"/><rect x="96" y="96" width="24" height="24" fill="#214e34"/>
          </svg>

          <div id="qrTip" class="small fw-semibold mb-2" style="display:none; color:var(--camp-primary);">
            <i class="bi bi-camera me-1"></i>แคปหน้าจอ QR แล้วเปิดแอปธนาคารเพื่อสแกนชำระ
          </div>
          <div class="small font-monospace" style="font-size:.74rem; color:var(--camp-muted);">Ref: <span id="qrPublicId">-</span></div>
          <div class="small tabular-nums" style="font-size:.8rem; color:var(--camp-muted);">
            หมดอายุ <span id="qrExpires">-</span> · <strong id="qrCountdown">-</strong>
          </div>
        </div>

        <div id="slipUploadBox" class="slip-dropzone mt-3" style="display:none;">
          <label for="slipFileInput" class="form-label fw-bold small mb-2">
            <i class="bi bi-cloud-arrow-up me-1"></i>แนบรูปสลิปโอนเงินเพื่อเปิดไฟ
          </label>
          <input id="slipFileInput" class="form-control form-control-sm" type="file" accept="image/jpeg,image/png,image/webp">
          <img id="slipPreview" class="slip-preview" alt="ตัวอย่างรูปสลิป">
          <button id="verifySlipBtn" class="btn btn-camp w-100 mt-3" type="button">
            <i class="bi bi-check-circle me-1"></i>ตรวจสอบสลิปและเปิดไฟ
          </button>
        </div>

        <button id="syncPayBtn" class="btn btn-outline-secondary btn-touch w-100 mt-2" type="button" style="display:none;">
          <i class="bi bi-arrow-clockwise me-1"></i>ตรวจสอบสถานะการชำระเงิน
        </button>
        <?php if ($mockEnabled): ?>
          <button id="mockConfirmBtn" class="btn btn-camp w-100 mt-2" type="button" style="display:none;">
            <i class="bi bi-play-circle me-1"></i>จำลองชำระเงินสำเร็จ (Mock)
          </button>
        <?php endif; ?>
      </div>
    </section>

    <!-- ประวัติรอบปัจจุบัน -->
    <section id="historyCard" class="camp-card p-4" style="display:none;">
      <h2 class="fw-bold mb-2" style="font-size:.98rem; color:var(--camp-muted);">ประวัติการเติมเงินรอบนี้</h2>
      <div id="historyList"></div>
    </section>
  </main>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" crossorigin="anonymous"></script>
  <script>
    const code = <?= json_encode($socket['socket_code']) ?>;
    const priceSatang = <?= (int) $socket['price_per_kwh_satang'] ?>;
    const defaultProvider = <?= json_encode($selectedProvider) ?>;
    const baseMinBaht = <?= (int) $cfg->minAmountBaht ?>;
    const payBaseUrl = <?= json_encode(rtrim(camp_url('pay'), '/')) ?>;
    const storageKey = 'ltc_active_pay_' + code;

    let activePaymentId = null;
    let activeProvider = defaultProvider;
    let activeQrExpiresAt = null;
    let socketBlocked = false;
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const csrfHeader = document.querySelector('meta[name="csrf-header"]')?.content || 'X-CSRF-TOKEN';

    const amountInput = document.getElementById('amountInput');
    const previewWh = document.getElementById('previewWh');
    const formMsg = document.getElementById('formMsg');
    const renterNameInput = document.getElementById('renterName');
    const renterContactInput = document.getElementById('renterContact');
    const providerSelect = document.getElementById('providerSelect');
    const slipFileInput = document.getElementById('slipFileInput');
    const slipPreview = document.getElementById('slipPreview');

    renterNameInput.value = localStorage.getItem('ltc_renter_name') || '';
    renterContactInput.value = localStorage.getItem('ltc_renter_contact') || '';

    try {
      const saved = JSON.parse(sessionStorage.getItem(storageKey) || 'null');
      if (saved && saved.public_id) {
        activePaymentId = saved.public_id;
        activeProvider = saved.provider || defaultProvider;
        activeQrExpiresAt = saved.expires_at || null;
      }
    } catch (_) {}

    slipFileInput.addEventListener('change', () => {
      const file = slipFileInput.files && slipFileInput.files[0];
      if (!file) {
        slipPreview.style.display = 'none';
        slipPreview.removeAttribute('src');
        return;
      }
      const reader = new FileReader();
      reader.onload = (ev) => {
        slipPreview.src = String(ev.target?.result || '');
        slipPreview.style.display = 'block';
      };
      reader.readAsDataURL(file);
    });

    function currentProvider() {
      return providerSelect ? providerSelect.value : defaultProvider;
    }

    function saveActivePayment(data) {
      activePaymentId = data.public_id;
      activeProvider = data.provider;
      activeQrExpiresAt = data.expires_at;
      try {
        sessionStorage.setItem(storageKey, JSON.stringify({
          public_id: activePaymentId,
          provider: activeProvider,
          expires_at: activeQrExpiresAt
        }));
      } catch (_) {}
    }

    function clearActivePayment() {
      activePaymentId = null;
      activeQrExpiresAt = null;
      try { sessionStorage.removeItem(storageKey); } catch (_) {}
    }

    function apiHeaders(isMultipart = false) {
      const h = { 'Accept': 'application/json' };
      if (!isMultipart) h['Content-Type'] = 'application/json';
      if (csrfToken) h[csrfHeader] = csrfToken;
      return h;
    }

    async function safeJson(res) {
      const text = await res.text();
      try {
        return JSON.parse(text);
      } catch (_) {
        return { error: 'http_' + res.status, message: 'เซิร์ฟเวอร์ตอบกลับผิดปกติ (HTTP ' + res.status + ') กรุณารีเฟรชหน้าเว็บ' };
      }
    }

    function updateProviderMin() {
      const p = currentProvider();
      const minB = p === 'omise' ? Math.max(20, baseMinBaht) : baseMinBaht;
      amountInput.min = String(minB);
      document.getElementById('minHint').textContent = p === 'omise'
        ? 'Omise ขั้นต่ำ 20 บาท'
        : `ขั้นต่ำ ${minB} บาท`;
    }

    function updatePreview() {
      const baht = Math.max(0, parseInt(amountInput.value || '0', 10));
      const wh = Math.floor((baht * 100 * 1000) / priceSatang);
      previewWh.textContent = wh + ' Wh';
      document.querySelectorAll('.preset').forEach(b => {
        b.classList.toggle('active', parseInt(b.dataset.amt, 10) === baht);
      });
    }

    document.querySelectorAll('.preset').forEach(b => {
      b.addEventListener('click', () => {
        amountInput.value = b.dataset.amt;
        updatePreview();
      });
    });
    amountInput.addEventListener('input', updatePreview);
    if (providerSelect) providerSelect.addEventListener('change', updateProviderMin);
    updateProviderMin();
    updatePreview();

    function showMsg(text, isErr) {
      formMsg.textContent = text;
      formMsg.className = 'alert rounded-4 py-2 px-3 small mt-3 mb-0 ' + (isErr ? 'alert-danger' : 'alert-success');
      formMsg.style.display = 'block';
    }

    function hideMsg() {
      formMsg.style.display = 'none';
    }

    function formatCountdown(iso) {
      if (!iso) return '-';
      const diff = Math.max(0, Math.floor((Date.parse(iso) - Date.now()) / 1000));
      const h = Math.floor(diff / 3600);
      const m = Math.floor((diff % 3600) / 60);
      const s = diff % 60;
      if (h > 0) return `เหลือ ${h} ชม. ${m} นาที`;
      return `เหลือ ${m}:${String(s).padStart(2, '0')} นาที`;
    }

    function renderQrBox(data) {
      document.getElementById('qrBaht').textContent = data.amount_baht ?? ((data.amount_satang || 0) / 100);
      document.getElementById('qrWh').textContent = data.wh_purchased;
      document.getElementById('qrPublicId').textContent = data.public_id;
      document.getElementById('qrExpires').textContent = data.expires_at ? new Date(data.expires_at).toLocaleTimeString('th-TH') : '-';
      document.getElementById('qrCountdown').textContent = formatCountdown(data.expires_at);

      const qrImg = document.getElementById('qrImg');
      const qrCanvasBox = document.getElementById('qrCanvasBox');
      const qrSvg = document.getElementById('qrSvgMock');
      const qrTip = document.getElementById('qrTip');
      const slipBox = document.getElementById('slipUploadBox');
      const syncBtn = document.getElementById('syncPayBtn');
      const mockBtn = document.getElementById('mockConfirmBtn');

      qrImg.style.display = 'none';
      qrCanvasBox.style.display = 'none';
      qrCanvasBox.innerHTML = '';
      qrSvg.style.display = 'none';
      qrTip.style.display = 'none';
      slipBox.style.display = 'none';
      syncBtn.style.display = 'none';
      if (mockBtn) mockBtn.style.display = 'none';

      if (data.qr_payload) {
        document.getElementById('qrTitle').textContent = 'สแกน PromptPay QR แล้วอัปโหลดสลิป';
        qrCanvasBox.style.display = 'inline-block';
        if (window.QRCode) {
          new QRCode(qrCanvasBox, { text: data.qr_payload, width: 200, height: 200, correctLevel: QRCode.CorrectLevel.M });
        } else {
          const img = document.createElement('img');
          img.src = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' + encodeURIComponent(data.qr_payload);
          img.alt = 'PromptPay QR Code';
          qrCanvasBox.appendChild(img);
        }
        qrTip.style.display = 'block';
        slipBox.style.display = 'block';
      } else if (data.qr_image_url) {
        document.getElementById('qrTitle').textContent = 'สแกน PromptPay QR เพื่อชำระเงิน';
        qrImg.src = data.qr_image_url;
        qrImg.style.display = 'block';
        qrTip.style.display = 'block';
        syncBtn.style.display = 'block';
      } else {
        document.getElementById('qrTitle').textContent = 'PromptPay QR (โหมดจำลอง)';
        qrSvg.style.display = 'block';
        if (mockBtn && data.mock_enabled) mockBtn.style.display = 'block';
      }
      document.getElementById('checkoutBox').style.display = 'block';
    }

    document.getElementById('payBtn').addEventListener('click', async () => {
      if (socketBlocked) return;
      hideMsg();
      const baht = parseInt(amountInput.value || '0', 10);
      const provider = currentProvider();

      if (!provider) {
        showMsg('ยังไม่ได้ตั้งค่าช่องทางชำระเงิน', true);
        return;
      }
      if (provider === 'omise' && baht < 20) {
        showMsg('ช่องทาง Omise PromptPay กำหนดยอดชำระขั้นต่ำ 20 บาท', true);
        return;
      }

      localStorage.setItem('ltc_renter_name', renterNameInput.value.trim());
      localStorage.setItem('ltc_renter_contact', renterContactInput.value.trim());

      const payBtn = document.getElementById('payBtn');
      payBtn.disabled = true;
      try {
        const res = await fetch(`${payBaseUrl}/${encodeURIComponent(code)}/checkout`, {
          method: 'POST',
          headers: apiHeaders(),
          body: JSON.stringify({
            amount_baht: baht,
            provider,
            renter_name: renterNameInput.value.trim(),
            renter_contact: renterContactInput.value.trim()
          })
        });
        const data = await safeJson(res);
        if (!res.ok) {
          showMsg(data.message || data.error || 'สร้างรายการไม่สำเร็จ', true);
          return;
        }
        saveActivePayment(data);
        renderQrBox(data);
      } catch (err) {
        showMsg('เชื่อมต่อเซิร์ฟเวอร์ไม่ได้: ' + (err?.message || 'network error'), true);
      } finally {
        payBtn.disabled = socketBlocked;
      }
    });

    const verifySlipBtn = document.getElementById('verifySlipBtn');
    verifySlipBtn.addEventListener('click', async () => {
      if (!activePaymentId) return;
      const file = slipFileInput.files && slipFileInput.files[0];
      if (!file) {
        showMsg('กรุณาเลือกรูปสลิปโอนเงินก่อนกดยืนยัน', true);
        return;
      }
      verifySlipBtn.disabled = true;
      verifySlipBtn.textContent = 'กำลังตรวจสอบสลิป...';
      try {
        const fd = new FormData();
        fd.append('payment_public_id', activePaymentId);
        fd.append('slip', file);
        const res = await fetch(`${payBaseUrl}/${encodeURIComponent(code)}/verify-slip`, {
          method: 'POST',
          headers: apiHeaders(true),
          body: fd
        });
        const data = await safeJson(res);
        if (!res.ok) {
          showMsg(data.message || data.error || 'ตรวจสอบสลิปไม่ผ่าน', true);
          return;
        }
        showMsg('ตรวจสลิปสำเร็จ! ระบบกำลังสั่งเปิดจ่ายไฟ...', false);
        document.getElementById('checkoutBox').style.display = 'none';
        slipFileInput.value = '';
        slipPreview.style.display = 'none';
        clearActivePayment();
        refreshStatus();
      } catch (err) {
        showMsg('ส่งตรวจสลิปไม่สำเร็จ: ' + (err?.message || 'network error'), true);
      } finally {
        verifySlipBtn.disabled = false;
        verifySlipBtn.innerHTML = '<i class="bi bi-check-circle me-1"></i>ตรวจสอบสลิปและเปิดไฟ';
      }
    });

    async function syncActivePayment() {
      if (!activePaymentId || activeProvider === 'mock' || activeProvider === 'thunder') return;
      try {
        const res = await fetch(`${payBaseUrl}/${encodeURIComponent(code)}/sync/${encodeURIComponent(activePaymentId)}`, {
          method: 'POST',
          headers: apiHeaders()
        });
        if (!res.ok) return;
        const d = await safeJson(res);
        if (d.status === 'paid') {
          showMsg('ชำระเงินสำเร็จ! ระบบกำลังเปิดจ่ายไฟ...', false);
          document.getElementById('checkoutBox').style.display = 'none';
          clearActivePayment();
          refreshStatus();
        } else if (d.status === 'expired' || d.status === 'failed') {
          showMsg('รายการชำระเงินหมดอายุหรือไม่สำเร็จ กรุณาสร้างรายการใหม่', true);
          document.getElementById('checkoutBox').style.display = 'none';
          clearActivePayment();
        }
      } catch (_) {}
    }

    document.getElementById('syncPayBtn').addEventListener('click', syncActivePayment);

    const mockBtn = document.getElementById('mockConfirmBtn');
    if (mockBtn) {
      mockBtn.addEventListener('click', async () => {
        if (!activePaymentId) return;
        mockBtn.disabled = true;
        try {
          const res = await fetch(`${payBaseUrl}/mock-confirm`, {
            method: 'POST',
            headers: apiHeaders(),
            body: JSON.stringify({ payment_public_id: activePaymentId })
          });
          const data = await safeJson(res);
          if (!res.ok || data.result === 'refund_pending') {
            showMsg('ไม่สามารถเปิดไฟได้: ' + (data.message || data.reason || data.error || data.result), true);
          } else {
            showMsg('ชำระเงินสำเร็จ! กำลังสั่งเปิดจ่ายไฟ...', false);
            document.getElementById('checkoutBox').style.display = 'none';
            clearActivePayment();
          }
          refreshStatus();
        } catch (err) {
          showMsg('เชื่อมต่อไม่สำเร็จ: ' + (err?.message || 'network error'), true);
        } finally {
          mockBtn.disabled = false;
        }
      });
    }

    async function refreshStatus() {
      try {
        const q = activePaymentId ? `?payment=${encodeURIComponent(activePaymentId)}` : '';
        const res = await fetch(`${payBaseUrl}/${encodeURIComponent(code)}/status${q}`);
        if (!res.ok) return;
        const d = await safeJson(res);

        const badge = document.getElementById('sockBadge');
        const stMap = {
          available: ['ว่าง พร้อมใช้งาน', 'camp-badge-success'],
          in_use: ['กำลังจ่ายไฟ', 'camp-badge-info'],
          reserved: ['รอเปิดรีเลย์', 'camp-badge-warn'],
          offline: ['ออฟไลน์', 'camp-badge-danger'],
          maintenance: ['ปิดปรับปรุง', 'camp-badge-muted']
        };
        const [label, cls] = stMap[d.socket.status] || [d.socket.status, 'camp-badge-muted'];
        badge.textContent = label;
        badge.className = 'camp-badge ' + cls;

        const banner = document.getElementById('sockUnavailableBanner');
        const payBtn = document.getElementById('payBtn');
        if (d.socket.status === 'offline' || d.socket.status === 'maintenance') {
          socketBlocked = true;
          banner.textContent = d.socket.status === 'maintenance'
            ? 'จุดจ่ายไฟนี้อยู่ระหว่างปิดปรับปรุง งดรับชำระเงินชั่วคราว'
            : 'จุดจ่ายไฟนี้ออฟไลน์ ไม่สามารถสั่งเปิดไฟได้ในขณะนี้';
          banner.style.display = 'block';
          payBtn.disabled = true;
        } else if (d.rental && d.rental.status === 'suspended') {
          socketBlocked = true;
          banner.textContent = 'จุดจ่ายไฟนี้ถูกพักการใช้งานชั่วคราว กรุณาติดต่อผู้ประกอบการ';
          banner.style.display = 'block';
          payBtn.disabled = true;
        } else {
          socketBlocked = false;
          banner.style.display = 'none';
          payBtn.disabled = false;
        }

        if (d.rental) {
          document.getElementById('rentalBox').style.display = 'block';
          document.getElementById('idleBox').style.display = 'none';
          const rMap = { pending_activation: 'รอเปิดรีเลย์', active: 'กำลังจ่ายไฟ', suspended: 'พักชั่วคราว' };
          document.getElementById('rentalStatus').textContent = rMap[d.rental.status] || d.rental.status;
          document.getElementById('powerW').textContent = (d.socket.last_power_w ?? 0) + ' W';
          document.getElementById('remWh').textContent = d.rental.remaining_wh + ' Wh';
          document.getElementById('usedWh').textContent = d.rental.used_wh + ' Wh';
          document.getElementById('credWh').textContent = d.rental.credited_wh + ' Wh';
          document.getElementById('expiresAt').textContent = d.rental.expires_at ? new Date(d.rental.expires_at).toLocaleString('th-TH') : '-';
          document.getElementById('timeLeftText').textContent = formatCountdown(d.rental.expires_at);
          const pct = d.rental.credited_wh > 0 ? Math.min(100, Math.round((d.rental.remaining_wh / d.rental.credited_wh) * 100)) : 0;
          document.getElementById('barFill').style.width = pct + '%';
        } else {
          document.getElementById('rentalBox').style.display = 'none';
          document.getElementById('idleBox').style.display = 'block';
        }

        const histCard = document.getElementById('historyCard');
        const histList = document.getElementById('historyList');
        if (d.recent_payments && d.recent_payments.length > 0) {
          histCard.style.display = 'block';
          histList.innerHTML = d.recent_payments.map(p =>
            `<div class="d-flex justify-content-between align-items-center py-2 border-bottom small" style="border-color:var(--camp-border) !important;">
              <span><strong>+${p.wh_purchased} Wh</strong> (${p.amount_baht.toFixed(0)} ฿) · <span style="color:var(--camp-muted);">${p.provider}</span></span>
              <span class="tabular-nums" style="color:var(--camp-muted);">${p.paid_at ? new Date(p.paid_at).toLocaleTimeString('th-TH') : ''}</span>
            </div>`
          ).join('');
        } else {
          histCard.style.display = 'none';
        }

        if (d.payment) {
          if (d.payment.status === 'paid') {
            document.getElementById('checkoutBox').style.display = 'none';
            showMsg('ชำระเงินสำเร็จ! กำลังเปิดจ่ายไฟ...', false);
            clearActivePayment();
          } else if (d.payment.status === 'expired' || d.payment.status === 'failed') {
            document.getElementById('checkoutBox').style.display = 'none';
            clearActivePayment();
          } else if (d.payment.status === 'pending' && document.getElementById('checkoutBox').style.display === 'none') {
            renderQrBox(d.payment);
          }
        }
        if (activeQrExpiresAt) {
          document.getElementById('qrCountdown').textContent = formatCountdown(activeQrExpiresAt);
        }
      } catch (_) {}
    }

    refreshStatus();
    setInterval(refreshStatus, 3000);
    setInterval(syncActivePayment, 5000);
  </script>
</body>
</html>
