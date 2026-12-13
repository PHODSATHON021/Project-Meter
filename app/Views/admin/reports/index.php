<?= $this->extend('admin/layout') ?>
<?= $this->section('content') ?>

<div class="camp-card p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <h2 class="fw-bold mb-0" style="font-size:1.15rem;">รายงานรายได้และปริมาณการใช้ไฟ</h2>
    <form method="get" action="<?= esc(camp_url('admin/reports')) ?>" class="d-flex gap-2 flex-wrap align-items-center">
      <input type="date" name="from" class="form-control form-control-sm" style="width:auto;" value="<?= esc($fromDate) ?>">
      <span class="small" style="color:var(--camp-muted);">ถึง</span>
      <input type="date" name="to" class="form-control form-control-sm" style="width:auto;" value="<?= esc($toDate) ?>">
      <button class="btn btn-camp btn-sm" style="min-height:auto;" type="submit">ดูรายงาน</button>
      <a class="btn btn-success btn-sm" href="<?= esc(camp_url('admin/reports/export.csv') . '?from=' . urlencode($fromDate) . '&to=' . urlencode($toDate)) ?>">
        <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
      </a>
    </form>
  </div>
</div>

<div class="camp-card p-3 p-md-4 mb-4">
  <h3 class="fw-bold mb-3" style="font-size:1.05rem;">สรุปแยกตามจุดจ่ายไฟ</h3>
  <div class="table-responsive">
    <table class="table camp-table mb-0">
      <thead><tr><th>จุดจ่ายไฟ</th><th>จำนวนบิล</th><th>พลังงานที่ขาย (kWh)</th><th>รายได้รวม (บาท)</th></tr></thead>
      <tbody>
        <?php foreach ($bySocket as $row): ?>
          <tr>
            <td><strong><?= esc($row['socket_code']) ?></strong> · <?= esc($row['name']) ?></td>
            <td class="tabular-nums"><?= (int) $row['tx_count'] ?></td>
            <td class="tabular-nums"><?= number_format(((int) $row['total_wh']) / 1000, 3) ?> kWh</td>
            <td class="tabular-nums fw-bold" style="color:var(--camp-primary);"><?= number_format(((int) $row['total_satang']) / 100, 2) ?> ฿</td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="camp-card p-3 p-md-4">
  <h3 class="fw-bold mb-3" style="font-size:1.05rem;">สรุปรายวัน (เวลาประเทศไทย)</h3>
  <div class="table-responsive">
    <table class="table camp-table mb-0">
      <thead><tr><th>วันที่</th><th>จำนวนบิล</th><th>พลังงานที่ขาย (kWh)</th><th>รายได้รวม (บาท)</th></tr></thead>
      <tbody>
        <?php foreach ($byDay as $row): ?>
          <tr>
            <td class="tabular-nums"><?= esc($row['day_th']) ?></td>
            <td class="tabular-nums"><?= (int) $row['tx_count'] ?></td>
            <td class="tabular-nums"><?= number_format(((int) $row['total_wh']) / 1000, 3) ?> kWh</td>
            <td class="tabular-nums fw-bold" style="color:var(--camp-primary);"><?= number_format(((int) $row['total_satang']) / 100, 2) ?> ฿</td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?= $this->endSection() ?>
