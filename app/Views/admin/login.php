<!doctype html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>เข้าสู่ระบบผู้ประกอบการ - เลิฟทรีแคมป์</title>
  <?= view('partials/head_assets') ?>
</head>
<body class="d-flex flex-column min-vh-100 justify-content-center align-items-center p-3">
  <div class="camp-card p-4 p-md-5 w-100" style="max-width:420px;">
    <div class="text-center mb-4">
      <div class="d-inline-flex align-items-center justify-content-center rounded-4 mb-3"
           style="width:56px; height:56px; background:var(--camp-primary-soft); color:var(--camp-primary);">
        <i class="bi bi-tree-fill fs-3"></i>
      </div>
      <h1 class="fw-bold mb-1" style="font-size:1.35rem;">เลิฟทรีแคมป์ Admin</h1>
      <p class="small mb-0" style="color:var(--camp-muted);">เข้าสู่ระบบจัดการจุดจ่ายไฟและสมาร์ตมิเตอร์</p>
    </div>

    <?php if (! empty($error)): ?>
      <div class="alert alert-danger py-2 px-3 small" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= esc($error) ?>
      </div>
    <?php endif; ?>

    <form method="post" action="<?= esc(camp_url('admin/login')) ?>">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label small fw-semibold" for="username">ชื่อผู้ใช้</label>
        <input id="username" class="form-control" name="username" type="text" autocomplete="username" required autofocus>
      </div>
      <div class="mb-4">
        <label class="form-label small fw-semibold" for="password">รหัสผ่าน</label>
        <input id="password" class="form-control" name="password" type="password" autocomplete="current-password" required>
      </div>
      <button class="btn btn-camp w-100" type="submit">
        <i class="bi bi-box-arrow-in-right me-1"></i>เข้าสู่ระบบ
      </button>
    </form>

    <div class="text-center mt-3">
      <a class="small text-decoration-none" style="color:var(--camp-muted);" href="<?= esc(camp_url('')) ?>">
        ← กลับหน้าหลักลานกางเต็นท์
      </a>
    </div>
  </div>
</body>
</html>
