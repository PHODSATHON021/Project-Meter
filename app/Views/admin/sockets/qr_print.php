<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>ป้าย QR Code ประจำจุด <?= esc($socket['socket_code']) ?> - เลิฟทรีแคมป์</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Thai:wght@400;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <style>
    * { box-sizing:border-box; }
    body { margin:0; font-family:'Noto Sans Thai','Plus Jakarta Sans',system-ui,-apple-system,sans-serif; background:#f7f6f2; color:#1c2822; padding:24px; }
    .no-print { text-align:center; margin-bottom:20px; }
    .btn { padding:11px 22px; border-radius:999px; border:0; background:#214e34; color:#fff; font-weight:700; font-size:.98rem; cursor:pointer; font-family:inherit; }
    .btn:hover { background:#183b27; }
    .poster { max-width:440px; margin:0 auto; background:#fff; border:1px solid #e6e4dd; border-radius:26px; overflow:hidden; box-shadow:0 16px 40px rgba(28,40,34,.08); }
    .poster-head { background:linear-gradient(135deg,#214e34 0%,#2f6948 100%); color:#fff; padding:24px 24px 20px; text-align:center; }
    .poster-head .camp { font-size:.86rem; font-weight:600; letter-spacing:.04em; opacity:.9; }
    .poster-head h1 { margin:6px 0 0; font-size:2.4rem; line-height:1.05; letter-spacing:-0.02em; }
    .poster-head .name { font-size:.98rem; opacity:.85; margin-top:4px; }
    .poster-body { padding:24px; text-align:center; }
    #qrcode { display:inline-block; padding:14px; border:1px solid #e6e4dd; border-radius:18px; background:#fff; box-shadow:0 4px 14px rgba(28,40,34,.04); }
    .rate { margin:16px 0 14px; font-size:1.02rem; font-weight:700; color:#214e34; background:#ebf2ed; display:inline-block; padding:7px 18px; border-radius:999px; }
    .steps { text-align:left; background:#f7f6f2; border-radius:16px; padding:14px 18px; font-size:.9rem; line-height:1.75; }
    .note { margin-top:8px; font-size:.8rem; color:#637067; }
    .url { margin-top:14px; font-family:monospace; font-size:.73rem; color:#7c8880; word-break:break-all; }
    @media print {
      .no-print { display:none; }
      body { background:#fff; padding:0; }
      .poster { box-shadow:none; border:2px solid #214e34; }
    }
  </style>
</head>
<body>
  <div class="no-print">
    <button class="btn" onclick="window.print()">พิมพ์ป้าย QR Code</button>
  </div>

  <div class="poster">
    <div class="poster-head">
      <div class="camp">🌿 LOVE TREE CAMP · จุดจ่ายไฟฟ้าอัจฉริยะ</div>
      <h1><?= esc($socket['socket_code']) ?></h1>
      <div class="name"><?= esc($socket['name']) ?></div>
    </div>

    <div class="poster-body">
      <div id="qrcode"></div>

      <div>
        <span class="rate">ค่าไฟ <?= number_format(((int) $socket['price_per_kwh_satang']) / 100, 2) ?> บาท / หน่วย (kWh)</span>
      </div>

      <div class="steps">
        <strong>ขั้นตอนใช้งานสำหรับผู้เข้าพัก</strong><br>
        1. สแกน QR Code เพื่อเปิดหน้าจุดจ่ายไฟ<br>
        2. เลือกยอดเงินและชำระผ่าน PromptPay<br>
        3. แนบสลิป (หรือรอระบบยืนยัน) เพื่อเปิดไฟอัตโนมัติ<br>
        4. ดูหน่วยคงเหลือสดและเติมเพิ่มได้ตลอดเวลา
        <div class="note">* ใช้ได้ทั้ง Wi-Fi ลาน และเน็ตมือถือ</div>
      </div>

      <div class="url"><?= esc($payUrl) ?></div>
    </div>
  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" crossorigin="anonymous"></script>
  <script>
    const url = <?= json_encode($payUrl) ?>;
    if (window.QRCode) {
      new QRCode(document.getElementById('qrcode'), { text: url, width: 210, height: 210, correctLevel: QRCode.CorrectLevel.M });
    } else {
      const img = document.createElement('img');
      img.src = 'https://api.qrserver.com/v1/create-qr-code/?size=210x210&data=' + encodeURIComponent(url);
      img.alt = 'QR Code';
      document.getElementById('qrcode').appendChild(img);
    }
  </script>
</body>
</html>
