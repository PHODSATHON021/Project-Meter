<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= esc($title ?? 'Admin - เลิฟทรีแคมป์') ?></title>
  <?= view('partials/head_assets') ?>
</head>
<body class="d-flex flex-column min-vh-100">
  <?php
  $uri    = trim(uri_string(), '/');
  $isPath = static fn (string $prefix): bool => $uri === $prefix || ($prefix !== 'admin' && str_starts_with($uri, $prefix . '/'));
  ?>
  <nav class="navbar navbar-expand-lg camp-navbar sticky-top">
    <div class="container" style="max-width:1200px;">
      <a class="camp-brand fs-5 me-3" href="<?= esc(camp_url('admin')) ?>">
        <span class="camp-brand-dot"><i class="bi bi-tree-fill"></i></span>
        <span>เลิฟทรีแคมป์</span>
      </a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#adminNav" aria-controls="adminNav" aria-expanded="false" aria-label="สลับเมนู">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="adminNav">
        <div class="navbar-nav me-auto gap-1 py-2 py-lg-0">
          <a class="camp-nav-link <?= $uri === 'admin' ? 'active' : '' ?>" href="<?= esc(camp_url('admin')) ?>"><i class="bi bi-speedometer2 me-1"></i>ภาพรวม</a>
          <a class="camp-nav-link <?= $isPath('admin/sockets') ? 'active' : '' ?>" href="<?= esc(camp_url('admin/sockets')) ?>"><i class="bi bi-plug me-1"></i>จุดจ่ายไฟ</a>
          <a class="camp-nav-link <?= $isPath('admin/rentals') ? 'active' : '' ?>" href="<?= esc(camp_url('admin/rentals')) ?>"><i class="bi bi-clock-history me-1"></i>รอบใช้งาน</a>
          <a class="camp-nav-link <?= $isPath('admin/payments') ? 'active' : '' ?>" href="<?= esc(camp_url('admin/payments')) ?>"><i class="bi bi-cash-coin me-1"></i>การเงิน / เติมเงินสด</a>
          <a class="camp-nav-link <?= $isPath('admin/reports') ? 'active' : '' ?>" href="<?= esc(camp_url('admin/reports')) ?>"><i class="bi bi-bar-chart-line me-1"></i>รายงาน</a>
          <a class="camp-nav-link" href="<?= esc(camp_url('pay')) ?>" target="_blank"><i class="bi bi-box-arrow-up-right me-1"></i>หน้าผู้เข้าพัก</a>
        </div>
        <form method="post" action="<?= esc(camp_url('admin/logout')) ?>" class="d-flex">
          <?= csrf_field() ?>
          <button class="btn btn-outline-secondary btn-sm rounded-3 px-3" type="submit">
            <i class="bi bi-box-arrow-right me-1"></i>ออกจากระบบ (<?= esc(session('admin_name') ?? 'Admin') ?>)
          </button>
        </form>
      </div>
    </div>
  </nav>

  <main class="container py-4 flex-grow-1" style="max-width:1200px;">
    <?php if (session()->getFlashdata('success')): ?>
      <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill me-1"></i><?= esc(session()->getFlashdata('success')) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="ปิด"></button>
      </div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('error')): ?>
      <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= esc(session()->getFlashdata('error')) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="ปิด"></button>
      </div>
    <?php endif; ?>

    <?= $this->renderSection('content') ?>
  </main>

  <dialog id="campConfirmDialog" class="camp-dialog">
    <h3 class="fw-bold fs-5 mb-2"><i class="bi bi-exclamation-circle text-warning me-1"></i>ยืนยันการดำเนินการ</h3>
    <p id="campConfirmText" class="mb-4 small" style="color:var(--camp-muted);">ต้องการดำเนินการต่อหรือไม่?</p>
    <div class="d-flex justify-content-end gap-2">
      <button id="campConfirmCancel" type="button" class="btn btn-outline-secondary px-3">ยกเลิก</button>
      <button id="campConfirmOk" type="button" class="btn btn-danger px-3 fw-bold">ยืนยัน</button>
    </div>
  </dialog>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
  <script>
    (function () {
      const dlg = document.getElementById('campConfirmDialog');
      const txt = document.getElementById('campConfirmText');
      const btnCancel = document.getElementById('campConfirmCancel');
      const btnOk = document.getElementById('campConfirmOk');
      let pendingForm = null;

      document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        const msg = form.dataset.confirm;
        if (!msg) return;
        if (form.dataset.confirmed === '1') {
          form.dataset.confirmed = '';
          return;
        }
        e.preventDefault();
        pendingForm = form;
        txt.textContent = msg;
        if (typeof dlg.showModal === 'function') {
          dlg.showModal();
        } else if (window.confirm(msg)) {
          form.dataset.confirmed = '1';
          form.submit();
        }
      });

      btnCancel.addEventListener('click', () => { pendingForm = null; dlg.close(); });
      dlg.addEventListener('click', (e) => { if (e.target === dlg) { pendingForm = null; dlg.close(); } });
      btnOk.addEventListener('click', () => {
        if (pendingForm) {
          pendingForm.dataset.confirmed = '1';
          pendingForm.submit();
        }
        dlg.close();
      });
    })();
  </script>
</body>
</html>
