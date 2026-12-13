<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>เลือกจุดจ่ายไฟ - เลิฟทรีแคมป์</title>
  <?= view('partials/head_assets') ?>
</head>
<body>
  <nav class="camp-navbar py-3 sticky-top">
    <div class="container d-flex justify-content-between align-items-center" style="max-width:920px;">
      <a class="camp-brand fs-5" href="<?= esc(camp_url('')) ?>">
        <span class="camp-brand-dot"><i class="bi bi-tree-fill"></i></span>
        <span>เลิฟทรีแคมป์</span>
      </a>
      <a class="camp-nav-link" href="<?= esc(camp_url('')) ?>">
        <i class="bi bi-house me-1"></i>หน้าแรก
      </a>
    </div>
  </nav>

  <main class="container py-4 py-md-5" style="max-width:920px;">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
      <div>
        <h1 class="fw-bold mb-1" style="font-size:1.5rem;">จุดจ่ายไฟลานกางเต็นท์</h1>
        <p class="mb-0 small" style="color:var(--camp-muted);">เลือกจุดที่ต้องการเปิดใช้ไฟ เช็กสถานะ หรือเติมเงินเพิ่ม</p>
      </div>
      <span class="small" style="color:var(--camp-muted);"><i class="bi bi-arrow-repeat me-1"></i>รีเฟรชอัตโนมัติ</span>
    </div>

    <div class="row g-3">
      <?php foreach ($sockets as $s): ?>
        <?php
        $r                = $rentals[(int) $s['id']] ?? null;
        $status           = (string) $s['status'];
        [$label, $bClass] = socket_status_th($status);
        $baht             = number_format(((int) $s['price_per_kwh_satang']) / 100, 2);
        $targetPath       = ! empty($s['qr_token']) ? 'p/' . rawurlencode((string) $s['qr_token']) : 'pay/' . rawurlencode((string) $s['socket_code']);
        $isUnavailable    = in_array($status, ['offline', 'maintenance'], true);
        ?>
        <div class="col-12 col-md-6 col-lg-4">
          <div class="camp-card p-4 h-100 d-flex flex-column">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
              <div>
                <div class="fw-bold fs-4" style="letter-spacing:-0.01em;"><?= esc($s['socket_code']) ?></div>
                <div class="small" style="color:var(--camp-muted);"><?= esc($s['name']) ?></div>
              </div>
              <span class="camp-badge <?= esc($bClass) ?>"><?= esc($label) ?></span>
            </div>

            <div class="camp-stat-box small mb-3">
              <div class="d-flex justify-content-between align-items-center">
                <span style="color:var(--camp-muted);">อัตราค่าไฟ</span>
                <strong class="tabular-nums"><?= $baht ?> ฿ / kWh</strong>
              </div>
              <?php if ($r !== null): ?>
                <?php $rem = max(0, (int) $r['credited_wh'] - (int) $r['used_wh']); ?>
                <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top" style="border-color:var(--camp-border) !important;">
                  <span style="color:var(--camp-muted);">พลังงานคงเหลือ</span>
                  <strong class="tabular-nums" style="color:var(--camp-primary);"><?= $rem ?> / <?= (int) $r['credited_wh'] ?> Wh</strong>
                </div>
              <?php endif; ?>
            </div>

            <a class="btn <?= $isUnavailable ? 'btn-outline-secondary' : 'btn-camp' ?> btn-touch w-100 mt-auto d-flex align-items-center justify-content-center gap-2"
               href="<?= esc(camp_url($targetPath)) ?>">
              <i class="bi <?= $r !== null ? 'bi-lightning-charge' : 'bi-arrow-right-circle' ?>"></i>
              <span><?= $r !== null ? 'ดูสถานะ / เติมเงินเพิ่ม' : 'เลือกจุดนี้' ?></span>
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </main>

  <script>
    setTimeout(() => location.reload(), 15000);
  </script>
</body>
</html>
