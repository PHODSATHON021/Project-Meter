<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>เลิฟทรีแคมป์ - ระบบจ่ายไฟฟ้าแบบเติมเงิน</title>
  <?= view('partials/head_assets') ?>
</head>
<body class="d-flex flex-column min-vh-100">
  <nav class="camp-navbar py-3 sticky-top">
    <div class="container d-flex justify-content-between align-items-center" style="max-width:780px;">
      <a class="camp-brand fs-5" href="<?= esc(camp_url('')) ?>">
        <span class="camp-brand-dot"><i class="bi bi-tree-fill"></i></span>
        <span>เลิฟทรีแคมป์</span>
      </a>
      <a class="camp-nav-link" href="<?= esc(camp_url('admin')) ?>">
        <i class="bi bi-person-gear me-1"></i>ผู้ประกอบการ
      </a>
    </div>
  </nav>

  <main class="container my-auto py-4 py-md-5" style="max-width:780px;">
    <div class="camp-hero-band p-4 p-md-5 mb-4">
      <div class="d-inline-flex align-items-center gap-2 px-3 py-1 rounded-pill small fw-semibold mb-3"
           style="background:rgba(255,255,255,0.16); backdrop-filter:blur(6px);">
        <i class="bi bi-lightning-charge-fill text-warning"></i>
        <span>Love Tree Camp · จ.นครนายก</span>
      </div>
      <h1 class="fw-bold mb-2" style="font-size:clamp(1.5rem, 3.5vw, 2rem); letter-spacing:-0.01em;">
        เติมเงินใช้ไฟฟ้าประจำจุดกางเต็นท์
      </h1>
      <p class="mb-4 opacity-75" style="max-width:520px;">
        สแกน QR Code หน้าจุดจ่ายไฟเพื่อเติมเงินและเปิดใช้งานได้ทันที ไม่ต้องติดตั้งแอป ไม่ต้องสมัครสมาชิก
      </p>

      <div class="d-flex flex-wrap gap-2">
        <a class="btn bg-white fw-bold rounded-pill px-4 py-2 d-inline-flex align-items-center gap-2"
           style="color:var(--camp-primary); min-height:46px;" href="<?= esc(camp_url('pay')) ?>">
          <i class="bi bi-qr-code-scan"></i>
          <span>เลือกจุดจ่ายไฟ / เติมเงิน</span>
        </a>
        <a class="btn btn-outline-light rounded-pill px-4 py-2 d-inline-flex align-items-center gap-2"
           style="min-height:46px; border-color:rgba(255,255,255,0.4);" href="<?= esc(camp_url('admin')) ?>">
          <i class="bi bi-sliders"></i>
          <span>จัดการระบบ</span>
        </a>
      </div>
    </div>

    <div class="camp-card p-4">
      <div class="row text-center g-3 pb-3 mb-3 border-bottom" style="border-color:var(--camp-border) !important;">
        <div class="col-4">
          <div class="fs-3 fw-bold tabular-nums" style="color:var(--camp-primary);"><?= (int) $counts['total'] ?></div>
          <div class="small" style="color:var(--camp-muted);">จุดทั้งหมด</div>
        </div>
        <div class="col-4 border-start border-end" style="border-color:var(--camp-border) !important;">
          <div class="fs-3 fw-bold tabular-nums" style="color:var(--camp-success);"><?= (int) $counts['available'] ?></div>
          <div class="small" style="color:var(--camp-muted);">ว่างพร้อมใช้</div>
        </div>
        <div class="col-4">
          <div class="fs-3 fw-bold tabular-nums" style="color:var(--camp-info);"><?= (int) $counts['in_use'] ?></div>
          <div class="small" style="color:var(--camp-muted);">กำลังจ่ายไฟ</div>
        </div>
      </div>

      <div class="row g-3 text-start">
        <div class="col-12 col-md-4 d-flex gap-2 align-items-start">
          <span class="camp-brand-dot flex-shrink-0"><i class="bi bi-qr-code"></i></span>
          <div>
            <div class="small fw-bold">1. สแกน QR หน้าจุด</div>
            <div class="small" style="color:var(--camp-muted);">เปิดเว็บผ่านเบราว์เซอร์ได้ทันที</div>
          </div>
        </div>
        <div class="col-12 col-md-4 d-flex gap-2 align-items-start">
          <span class="camp-brand-dot flex-shrink-0"><i class="bi bi-wallet2"></i></span>
          <div>
            <div class="small fw-bold">2. จ่ายผ่าน PromptPay</div>
            <div class="small" style="color:var(--camp-muted);">เลือกยอดเงินและอัปโหลดสลิป</div>
          </div>
        </div>
        <div class="col-12 col-md-4 d-flex gap-2 align-items-start">
          <span class="camp-brand-dot flex-shrink-0"><i class="bi bi-lightning-charge"></i></span>
          <div>
            <div class="small fw-bold">3. จ่ายไฟอัตโนมัติ</div>
            <div class="small" style="color:var(--camp-muted);">เช็กหน่วยคงเหลือสดได้ตลอด</div>
          </div>
        </div>
      </div>
    </div>
  </main>
</body>
</html>
