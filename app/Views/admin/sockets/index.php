<?= $this->extend('admin/layout') ?>
<?= $this->section('content') ?>

<div class="camp-card p-3 p-md-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h2 class="fw-bold mb-0" style="font-size:1.15rem;">จัดการจุดจ่ายไฟ (Smart Meters)</h2>
    <a class="btn btn-camp btn-sm d-inline-flex align-items-center" style="min-height:auto;" href="<?= esc(camp_url('admin/sockets/create')) ?>">
      <i class="bi bi-plus-lg me-1"></i>เพิ่มจุดจ่ายไฟใหม่
    </a>
  </div>

  <div class="table-responsive">
    <table class="table camp-table mb-0">
      <thead>
        <tr>
          <th>รหัส / ชื่อจุด</th>
          <th>Gateway</th>
          <th>HA Entities</th>
          <th>ค่าไฟ (บาท/kWh)</th>
          <th>สถานะ</th>
          <th>จัดการ</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($sockets as $s): ?>
          <?php
          $r                 = $rentals[(int) $s['id']] ?? null;
          [$label, $bClass]  = socket_status_th((string) $s['status']);
          ?>
          <tr>
            <td>
              <strong><?= esc($s['socket_code']) ?></strong>
              <div class="small" style="color:var(--camp-muted);"><?= esc($s['name']) ?></div>
              <div class="small" style="color:var(--camp-muted);">QR: <code>/p/<?= esc($s['qr_token'] ?? '') ?></code></div>
            </td>
            <td><?= esc($s['gateway_code']) ?></td>
            <td class="small" style="color:var(--camp-muted);">
              E: <code><?= esc($s['ha_entity_energy']) ?></code><br>
              P: <code><?= esc($s['ha_entity_power'] ?? '-') ?></code><br>
              S: <code><?= esc($s['ha_entity_switch']) ?></code>
            </td>
            <td class="tabular-nums fw-semibold"><?= number_format(((int) $s['price_per_kwh_satang']) / 100, 2) ?> ฿</td>
            <td>
              <span class="camp-badge <?= esc($bClass) ?>"><?= esc($label) ?></span>
              <div class="small mt-1" style="color:var(--camp-muted);">relay: <?= esc($s['relay_actual']) ?></div>
            </td>
            <td>
              <div class="d-flex flex-wrap gap-1">
                <a class="btn btn-outline-secondary btn-sm" href="<?= esc(camp_url('admin/sockets/' . $s['id'] . '/edit')) ?>">แก้ไข</a>
                <a class="btn btn-outline-primary btn-sm" href="<?= esc(camp_url('admin/sockets/' . rawurlencode($s['socket_code']) . '/qr-print')) ?>" target="_blank">
                  <i class="bi bi-qr-code me-1"></i>พิมพ์ QR
                </a>
                <form method="post" action="<?= esc(camp_url('admin/sockets/' . $s['id'] . '/regenerate-qr')) ?>"
                      data-confirm="สร้างรหัส QR ใหม่สำหรับ <?= esc($s['socket_code']) ?>? ป้าย QR เดิมจะใช้งานไม่ได้ทันที">
                  <?= csrf_field() ?>
                  <button class="btn btn-outline-secondary btn-sm" type="submit">รีเซ็ต QR</button>
                </form>

                <?php if ($r !== null): ?>
                  <form method="post" action="<?= esc(camp_url('admin/sockets/' . $s['id'] . '/cutoff')) ?>"
                        data-confirm="ยืนยันสั่งตัดไฟฉุกเฉินจุด <?= esc($s['socket_code']) ?>?">
                    <?= csrf_field() ?>
                    <button class="btn btn-danger btn-sm" type="submit">ตัดไฟ</button>
                  </form>
                <?php endif; ?>

                <?php if ($s['status'] === 'maintenance'): ?>
                  <form method="post" action="<?= esc(camp_url('admin/sockets/' . $s['id'] . '/maintenance')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="enable" value="0">
                    <button class="btn btn-success btn-sm" type="submit">เปิดใช้งาน</button>
                  </form>
                  <form method="post" action="<?= esc(camp_url('admin/sockets/' . $s['id'] . '/manual-relay')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="on">
                    <button class="btn btn-warning btn-sm" type="submit">ทดสอบเปิดไฟ</button>
                  </form>
                  <form method="post" action="<?= esc(camp_url('admin/sockets/' . $s['id'] . '/manual-relay')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="off">
                    <button class="btn btn-outline-secondary btn-sm" type="submit">ปิดไฟทดสอบ</button>
                  </form>
                <?php elseif ($r === null): ?>
                  <form method="post" action="<?= esc(camp_url('admin/sockets/' . $s['id'] . '/maintenance')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="enable" value="1">
                    <button class="btn btn-outline-warning btn-sm" type="submit">ปิดปรับปรุง</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?= $this->endSection() ?>
