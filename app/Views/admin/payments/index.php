<?= $this->extend('admin/layout') ?>
<?= $this->section('content') ?>

<div class="camp-card p-3 p-md-4 mb-4">
  <h2 class="fw-bold mb-1" style="font-size:1.1rem;"><i class="bi bi-cash-coin text-success me-1"></i>เติมเงินสดหน้างาน (สำหรับผู้ประกอบการ)</h2>
  <p class="small mb-3" style="color:var(--camp-muted);">ใช้กรณีผู้เข้าพักชำระเงินสดที่หน้าเคาน์เตอร์ หรือช่วงอินเทอร์เน็ตลานขัดข้อง</p>

  <form method="post" action="<?= esc(camp_url('admin/payments/cash-topup')) ?>" class="row g-2 align-items-end">
    <?= csrf_field() ?>
    <div class="col-12 col-md-3">
      <label class="form-label small fw-semibold mb-1" for="paySocketId">จุดจ่ายไฟ</label>
      <select id="paySocketId" name="socket_id" class="form-select" required>
        <?php foreach ($sockets as $s): ?>
          <option value="<?= (int) $s['id'] ?>" <?= in_array($s['status'], ['offline', 'maintenance'], true) ? 'disabled' : '' ?>>
            <?= esc($s['socket_code']) ?> (<?= number_format(((int) $s['price_per_kwh_satang']) / 100, 2) ?> ฿)
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1" for="payAmountBaht">จำนวนเงิน (บาท)</label>
      <input id="payAmountBaht" name="amount_baht" type="number" class="form-control tabular-nums fw-bold" min="1" max="10000" value="20" required>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small fw-semibold mb-1" for="payRenterName">ชื่อผู้เข้าพัก</label>
      <input id="payRenterName" name="renter_name" type="text" class="form-control" maxlength="100" placeholder="เช่น เต็นท์ A1">
    </div>
    <div class="col-12 col-md-3">
      <label class="form-label small fw-semibold mb-1" for="payNote">หมายเหตุ</label>
      <input id="payNote" name="note" type="text" class="form-control" maxlength="200" placeholder="รับเงินสดหน้างาน">
    </div>
    <div class="col-12 col-md-2">
      <button type="submit" class="btn btn-camp w-100" style="min-height:38px;">
        <i class="bi bi-check-lg me-1"></i>เติมเงินสด
      </button>
    </div>
  </form>
</div>

<div class="camp-card p-3 p-md-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h2 class="fw-bold mb-0" style="font-size:1.15rem;">รายการชำระเงินและการคืนเงิน</h2>
    <form method="get" action="<?= esc(camp_url('admin/payments')) ?>" class="d-flex gap-2">
      <select name="status" class="form-select form-select-sm" style="width:auto;">
        <option value="">ทุกสถานะ</option>
        <?php foreach (['refund_pending', 'paid', 'pending', 'expired', 'failed', 'refunded'] as $st): ?>
          <option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= $st ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-camp btn-sm" style="min-height:auto;" type="submit">กรอง</button>
    </form>
  </div>

  <div class="table-responsive">
    <table class="table camp-table mb-0">
      <thead>
        <tr>
          <th>Public ID</th>
          <th>จุด</th>
          <th>ช่องทาง</th>
          <th>ยอดเงิน</th>
          <th>หน่วย (Wh)</th>
          <th>สถานะ</th>
          <th>เวลาชำระ (เวลาไทย)</th>
          <th>จัดการคืนเงิน</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($payments as $p): ?>
          <?php
          $pBadge = match ($p['status']) {
              'paid'           => 'camp-badge-success',
              'refund_pending' => 'camp-badge-warn',
              'failed'         => 'camp-badge-danger',
              'refunded'       => 'camp-badge-info',
              default          => 'camp-badge-muted',
          };
          ?>
          <tr>
            <td><code class="small"><?= esc($p['public_id']) ?></code></td>
            <td><strong><?= esc($p['socket_code']) ?></strong></td>
            <td><span class="camp-badge camp-badge-muted"><?= esc($p['provider']) ?></span></td>
            <td class="tabular-nums fw-semibold"><?= number_format(((int) $p['amount_satang']) / 100, 2) ?> ฿</td>
            <td class="tabular-nums"><?= (int) $p['wh_purchased'] ?></td>
            <td><span class="camp-badge <?= $pBadge ?>"><?= esc($p['status']) ?></span></td>
            <td class="small tabular-nums" style="color:var(--camp-muted);">
              <?= esc($p['paid_at'] ? th_time($p['paid_at']) : th_time($p['created_at'])) ?>
            </td>
            <td>
              <?php if ($p['status'] === 'refund_pending'): ?>
                <form method="post" action="<?= esc(camp_url('admin/payments/' . $p['id'] . '/refund')) ?>"
                      class="d-flex gap-1 flex-wrap" data-confirm="ยืนยันว่าโอนเงินคืนผู้เข้าพักเรียบร้อยแล้ว?">
                  <?= csrf_field() ?>
                  <input name="refund_note" type="text" class="form-control form-control-sm" placeholder="หมายเหตุ/สลิปโอนคืน" style="max-width:170px;">
                  <button class="btn btn-success btn-sm" type="submit">คืนเงินแล้ว</button>
                </form>
              <?php elseif ($p['status'] === 'refunded'): ?>
                <div class="small" style="color:var(--camp-muted);">
                  คืนโดย <?= esc($p['refunded_by_name'] ?? '-') ?><br><?= esc($p['refund_note'] ?? '') ?>
                </div>
              <?php else: ?>
                <span style="color:var(--camp-muted);">-</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?= $this->endSection() ?>
