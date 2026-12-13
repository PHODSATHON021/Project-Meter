<?= $this->extend('admin/layout') ?>
<?= $this->section('content') ?>

<div class="camp-card p-3 p-md-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h2 class="fw-bold mb-0" style="font-size:1.15rem;">รายการรอบใช้งานไฟฟ้า</h2>
    <form method="get" action="<?= esc(camp_url('admin/rentals')) ?>" class="d-flex gap-2">
      <select name="status" class="form-select form-select-sm" style="width:auto;">
        <option value="">ทุกสถานะ</option>
        <?php foreach (['pending_activation', 'active', 'suspended', 'cutoff', 'expired', 'closed', 'failed'] as $st): ?>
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
          <th>#</th>
          <th>จุด</th>
          <th>ผู้เข้าพัก / ติดต่อ</th>
          <th>สถานะ</th>
          <th>ใช้ไป / เครดิต (Wh)</th>
          <th>เหตุตัดไฟ</th>
          <th>หมดอายุ (เวลาไทย)</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rentals as $r): ?>
          <?php [$rLabel, $rClass] = rental_status_th((string) $r['status']); ?>
          <tr>
            <td class="tabular-nums">#<?= (int) $r['id'] ?></td>
            <td><strong><?= esc($r['socket_code']) ?></strong></td>
            <td>
              <?= esc($r['renter_name'] ?? '-') ?>
              <?php if (! empty($r['renter_contact'])): ?>
                <div class="small" style="color:var(--camp-muted);"><?= esc($r['renter_contact']) ?></div>
              <?php endif; ?>
            </td>
            <td><span class="camp-badge <?= esc($rClass) ?>"><?= esc($rLabel) ?></span></td>
            <td class="tabular-nums"><?= (int) $r['used_wh'] ?> / <?= (int) $r['credited_wh'] ?></td>
            <td class="small"><?= esc($r['cutoff_reason'] ?? '-') ?></td>
            <td class="small tabular-nums" style="color:var(--camp-muted);"><?= esc(th_time($r['expires_at'])) ?></td>
            <td><a class="btn btn-outline-secondary btn-sm" href="<?= esc(camp_url('admin/rentals/' . $r['id'])) ?>">รายละเอียด</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?= $this->endSection() ?>
