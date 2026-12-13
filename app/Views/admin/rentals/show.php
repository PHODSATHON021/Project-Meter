<?= $this->extend('admin/layout') ?>
<?= $this->section('content') ?>

<?php [$rLabel, $rClass] = rental_status_th((string) $rental['status']); ?>

<div class="camp-card p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h2 class="fw-bold mb-0" style="font-size:1.25rem;">รอบใช้งาน #<?= (int) $rental['id'] ?> · <?= esc($rental['socket_code']) ?></h2>
    <span class="camp-badge <?= esc($rClass) ?>"><?= esc($rLabel) ?></span>
  </div>
  <p class="small mb-3 tabular-nums" style="color:var(--camp-muted);">
    ใช้ไปแล้ว: <strong style="color:var(--camp-text);"><?= (int) $rental['used_wh'] ?> Wh</strong> / เครดิตรวม: <strong style="color:var(--camp-text);"><?= (int) $rental['credited_wh'] ?> Wh</strong>
    · start_wh: <?= esc((string) ($rental['start_wh'] ?? '-')) ?> · เหตุตัดไฟ: <?= esc($rental['cutoff_reason'] ?? '-') ?>
  </p>

  <form method="post" action="<?= esc(camp_url('admin/rentals/' . $rental['id'] . '/info')) ?>" class="row g-2 align-items-center">
    <?= csrf_field() ?>
    <div class="col-12 col-sm-4">
      <input name="renter_name" class="form-control form-control-sm" type="text" placeholder="ชื่อผู้เข้าพัก / เต็นท์" value="<?= esc($rental['renter_name'] ?? '') ?>">
    </div>
    <div class="col-12 col-sm-4">
      <input name="renter_contact" class="form-control form-control-sm" type="text" placeholder="เบอร์โทรติดต่อ" value="<?= esc($rental['renter_contact'] ?? '') ?>">
    </div>
    <div class="col-12 col-sm-4">
      <button class="btn btn-camp btn-sm" style="min-height:auto;" type="submit">บันทึกข้อมูลผู้เข้าพัก</button>
    </div>
  </form>

  <?php if ($rental['status'] === 'suspended'): ?>
    <form method="post" action="<?= esc(camp_url('admin/rentals/' . $rental['id'] . '/resume')) ?>"
          class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top" style="border-color:var(--camp-border) !important;"
          data-confirm="ปลดล็อกรอบ #<?= (int) $rental['id'] ?> และสั่งเปิดจ่ายไฟต่อหรือไม่?">
      <?= csrf_field() ?>
      <input name="new_start_wh" class="form-control form-control-sm" type="number" placeholder="start_wh ใหม่ (เว้นว่างใช้ค่าเดิม)" style="max-width:240px;">
      <button class="btn btn-success btn-sm" type="submit">ปลดล็อกและเปิดจ่ายไฟต่อ</button>
    </form>
  <?php endif; ?>
</div>

<div class="camp-card p-3 p-md-4 mb-4">
  <h3 class="fw-bold mb-3" style="font-size:1.05rem;">เครดิตที่ได้รับ (เวลาไทย)</h3>
  <div class="table-responsive">
    <table class="table camp-table mb-0">
      <thead><tr><th>เวลา</th><th>แหล่งที่มา</th><th>Wh</th><th>Payment ID</th><th>ยอดเงิน</th></tr></thead>
      <tbody>
        <?php foreach ($credits as $c): ?>
          <tr>
            <td class="small tabular-nums" style="color:var(--camp-muted);"><?= esc(th_time($c['created_at'])) ?></td>
            <td><span class="camp-badge camp-badge-muted"><?= esc($c['source']) ?></span></td>
            <td class="tabular-nums fw-bold text-success">+<?= (int) $c['wh'] ?> Wh</td>
            <td><code><?= esc($c['public_id'] ?? '-') ?></code></td>
            <td class="tabular-nums"><?= $c['amount_satang'] !== null ? number_format(((int) $c['amount_satang']) / 100, 2) . ' ฿' : '-' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="row g-3">
  <div class="col-12 col-lg-6">
    <div class="camp-card p-3 p-md-4 h-100">
      <h3 class="fw-bold mb-3" style="font-size:1.05rem;">ค่ามิเตอร์ล่าสุด (40 รายการ · เวลาไทย)</h3>
      <div class="table-responsive">
        <table class="table camp-table mb-0">
          <thead><tr><th>เวลาที่วัด</th><th>ค่าสะสม (Wh)</th><th>กำลังไฟ (W)</th></tr></thead>
          <tbody>
            <?php foreach ($readings as $rd): ?>
              <tr>
                <td class="small tabular-nums" style="color:var(--camp-muted);"><?= esc(th_time($rd['measured_at'])) ?></td>
                <td class="tabular-nums"><?= (int) $rd['reading_wh'] ?></td>
                <td class="tabular-nums"><?= $rd['power_w'] !== null ? (int) $rd['power_w'] . ' W' : '-' ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <div class="camp-card p-3 p-md-4 h-100">
      <h3 class="fw-bold mb-3" style="font-size:1.05rem;">เหตุการณ์ของรอบนี้ (เวลาไทย)</h3>
      <div class="table-responsive">
        <table class="table camp-table mb-0">
          <thead><tr><th>เวลา</th><th>ชนิด</th><th>แหล่ง</th><th>รายละเอียด</th></tr></thead>
          <tbody>
            <?php foreach ($events as $ev): ?>
              <tr>
                <td class="small tabular-nums" style="color:var(--camp-muted);"><?= esc(th_time($ev['created_at'])) ?></td>
                <td><?= esc($ev['type']) ?></td>
                <td class="small"><?= esc($ev['source']) ?></td>
                <td class="small"><code><?= esc((string) $ev['detail']) ?></code></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?= $this->endSection() ?>
