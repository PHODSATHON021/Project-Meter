<?= $this->extend('admin/layout') ?>
<?= $this->section('content') ?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="camp-card p-3 h-100">
      <div class="small" style="color:var(--camp-muted);">รายได้วันนี้ (เวลาไทย)</div>
      <div id="kpiTodayBaht" class="fs-3 fw-bold tabular-nums mt-1" style="color:var(--camp-success);">
        <?= number_format(((int) $todayStats['satang']) / 100, 2) ?> ฿
      </div>
      <div id="kpiTodaySub" class="small tabular-nums" style="color:var(--camp-muted);">
        <?= number_format(((int) $todayStats['wh']) / 1000, 2) ?> kWh (<?= (int) $todayStats['cnt'] ?> รายการ)
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="camp-card p-3 h-100">
      <div class="small" style="color:var(--camp-muted);">รายได้เดือนนี้</div>
      <div id="kpiMonthBaht" class="fs-3 fw-bold tabular-nums mt-1" style="color:var(--camp-info);">
        <?= number_format(((int) $monthStats['satang']) / 100, 2) ?> ฿
      </div>
      <div id="kpiMonthSub" class="small tabular-nums" style="color:var(--camp-muted);">
        <?= number_format(((int) $monthStats['wh']) / 1000, 2) ?> kWh
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="camp-card p-3 h-100">
      <div class="small" style="color:var(--camp-muted);">กำลังไฟรวมขณะนี้</div>
      <div id="kpiPowerW" class="fs-3 fw-bold tabular-nums mt-1"><?= number_format($totalPowerW) ?> W</div>
      <div id="kpiSocketsSub" class="small tabular-nums" style="color:var(--camp-muted);">
        ใช้งานอยู่ <?= (int) $statusCount['in_use'] ?> / ว่าง <?= (int) $statusCount['available'] ?> จุด
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="camp-card p-3 h-100">
      <div class="small" style="color:var(--camp-muted);">รายการต้องตรวจสอบ</div>
      <div id="kpiAlerts" class="fs-3 fw-bold tabular-nums mt-1"
           style="color:<?= ($refundPendingCount + $suspendedCount) > 0 ? 'var(--camp-accent)' : 'var(--camp-text)' ?>">
        <?= $refundPendingCount + $suspendedCount ?>
      </div>
      <div id="kpiAlertsSub" class="small tabular-nums" style="color:var(--camp-muted);">
        รอคืนเงิน <?= $refundPendingCount ?> · พักชั่วคราว <?= $suspendedCount ?>
      </div>
    </div>
  </div>
</div>

<div class="camp-card p-3 p-md-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
      <h2 class="fw-bold mb-0" style="font-size:1.1rem;">สถานะจุดจ่ายไฟล่าสุด</h2>
      <div class="small" style="color:var(--camp-muted);">
        <i class="bi bi-broadcast me-1 text-success"></i>อัปเดตสดทุก 10 วินาทีโดยไม่รีโหลดหน้า
      </div>
    </div>
    <div class="d-flex gap-2">
      <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3 fw-semibold" onclick="openCashModal(0, '')">
        <i class="bi bi-cash-coin me-1"></i>เติมเงินสดหน้างาน
      </button>
      <a class="btn btn-camp btn-sm d-inline-flex align-items-center" style="min-height:auto; padding:0.42rem 0.95rem;" href="<?= esc(camp_url('admin/sockets/create')) ?>">
        <i class="bi bi-plus-lg me-1"></i>เพิ่มจุดจ่ายไฟ
      </a>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table camp-table mb-0">
      <thead>
        <tr>
          <th>รหัสจุด</th>
          <th>สถานะ</th>
          <th>รีเลย์จริง</th>
          <th>กำลังไฟ</th>
          <th>ผู้เข้าพัก / คงเหลือ</th>
          <th>จัดการด่วน</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($sockets as $s): ?>
          <?php
          $r                 = $openRentals[(int) $s['id']] ?? null;
          [$label, $bClass]  = socket_status_th((string) $s['status']);
          ?>
          <tr data-socket-id="<?= (int) $s['id'] ?>">
            <td>
              <strong><?= esc($s['socket_code']) ?></strong>
              <div class="small" style="color:var(--camp-muted);"><?= esc($s['name']) ?></div>
            </td>
            <td class="js-status"><span class="camp-badge <?= esc($bClass) ?>"><?= esc($label) ?></span></td>
            <td class="js-relay tabular-nums"><?= esc($s['relay_actual']) ?></td>
            <td class="js-power tabular-nums fw-semibold"><?= $s['last_power_w'] !== null ? (int) $s['last_power_w'] . ' W' : '-' ?></td>
            <td class="js-rental">
              <?php if ($r !== null): ?>
                <?php $rem = max(0, (int) $r['credited_wh'] - (int) $r['used_wh']); ?>
                <a class="fw-semibold text-decoration-none" href="<?= esc(camp_url('admin/rentals/' . $r['id'])) ?>">#<?= (int) $r['id'] ?></a>
                <?= $r['renter_name'] ? '· ' . esc($r['renter_name']) : '' ?>
                <div class="small tabular-nums" style="color:var(--camp-muted);">
                  เหลือ <?= $rem ?> / <?= (int) $r['credited_wh'] ?> Wh (<?= esc($r['status']) ?>)
                </div>
              <?php else: ?>
                <span style="color:var(--camp-muted);">-</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="d-flex flex-wrap gap-1">
                <a class="btn btn-outline-secondary btn-sm rounded-pill px-3" href="<?= esc(camp_url('admin/sockets/' . rawurlencode($s['socket_code']) . '/qr-print')) ?>" target="_blank">
                  <i class="bi bi-qr-code me-1"></i>QR ป้าย
                </a>
                <?php if (! in_array($s['status'], ['offline', 'maintenance'], true)): ?>
                  <button type="button" class="btn btn-outline-success btn-sm rounded-pill px-3"
                          onclick="openCashModal(<?= (int) $s['id'] ?>, <?= esc(json_encode($s['socket_code'])) ?>)">
                    <i class="bi bi-cash me-1"></i>เติมเงินสด
                  </button>
                <?php endif; ?>
                <?php if ($r !== null): ?>
                  <form method="post" action="<?= esc(camp_url('admin/sockets/' . $s['id'] . '/cutoff')) ?>"
                        data-confirm="ยืนยันสั่งตัดไฟฉุกเฉินและปิดรอบใช้งานจุด <?= esc($s['socket_code']) ?>?">
                    <?= csrf_field() ?>
                    <button class="btn btn-danger btn-sm rounded-pill px-3" type="submit">ตัดไฟฉุกเฉิน</button>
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

<div class="row g-3">
  <div class="col-12 col-lg-5">
    <div class="camp-card p-3 p-md-4 h-100">
      <h2 class="fw-bold mb-3" style="font-size:1.05rem;">สถานะ Gateway (Home Assistant / Node-RED)</h2>
      <div class="table-responsive">
        <table class="table camp-table mb-0">
          <thead><tr><th>รหัส</th><th>นโยบาย</th><th>ติดต่อล่าสุด (เวลาไทย)</th></tr></thead>
          <tbody>
            <?php foreach ($gateways as $g): ?>
              <tr>
                <td><strong><?= esc($g['code']) ?></strong><div class="small" style="color:var(--camp-muted);"><?= esc($g['name']) ?></div></td>
                <td><span class="camp-badge camp-badge-muted"><?= esc($g['fail_policy']) ?></span></td>
                <td class="small tabular-nums"><?= esc($g['last_seen_at'] ? th_time($g['last_seen_at']) : 'ยังไม่เคยเชื่อมต่อ') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-7">
    <div class="camp-card p-3 p-md-4 h-100">
      <h2 class="fw-bold mb-3" style="font-size:1.05rem;">เหตุการณ์ระบบล่าสุด (15 รายการ · เวลาไทย)</h2>
      <div class="table-responsive">
        <table class="table camp-table mb-0">
          <thead><tr><th>เวลา</th><th>จุด</th><th>เหตุการณ์</th><th>แหล่ง</th><th>รายละเอียด</th></tr></thead>
          <tbody>
            <?php foreach ($recentEvents as $ev): ?>
              <tr>
                <td class="small tabular-nums" style="color:var(--camp-muted); white-space:nowrap;"><?= esc(th_time($ev['created_at'], 'd/m H:i:s')) ?></td>
                <td><strong><?= esc($ev['socket_code']) ?></strong></td>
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

<!-- Modal เติมเงินสดหน้างาน -->
<dialog id="cashTopupDialog" class="camp-dialog">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="fw-bold fs-5 mb-0"><i class="bi bi-cash-coin text-success me-1"></i>เติมเงินสดหน้างาน</h3>
    <button type="button" class="btn-close" onclick="document.getElementById('cashTopupDialog').close()" aria-label="ปิด"></button>
  </div>
  <form method="post" action="<?= esc(camp_url('admin/payments/cash-topup')) ?>">
    <?= csrf_field() ?>
    <div class="mb-2">
      <label class="form-label small fw-semibold" for="cashSocketId">จุดจ่ายไฟ</label>
      <select id="cashSocketId" name="socket_id" class="form-select" required>
        <?php foreach ($sockets as $s): ?>
          <option value="<?= (int) $s['id'] ?>"><?= esc($s['socket_code']) ?> — <?= esc($s['name']) ?> (<?= number_format(((int) $s['price_per_kwh_satang']) / 100, 2) ?> ฿/kWh)</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="mb-2">
      <label class="form-label small fw-semibold" for="cashAmountBaht">จำนวนเงินที่รับสด (บาท)</label>
      <input id="cashAmountBaht" name="amount_baht" type="number" class="form-control tabular-nums fw-bold" min="1" max="10000" value="20" required>
    </div>
    <div class="row g-2 mb-2">
      <div class="col-6">
        <label class="form-label small fw-semibold" for="cashRenterName">ชื่อผู้เข้าพัก</label>
        <input id="cashRenterName" name="renter_name" type="text" class="form-control" maxlength="100" placeholder="เช่น เต็นท์ B2">
      </div>
      <div class="col-6">
        <label class="form-label small fw-semibold" for="cashRenterContact">เบอร์ติดต่อ</label>
        <input id="cashRenterContact" name="renter_contact" type="text" class="form-control" maxlength="100">
      </div>
    </div>
    <div class="mb-3">
      <label class="form-label small fw-semibold" for="cashNote">หมายเหตุ</label>
      <input id="cashNote" name="note" type="text" class="form-control" maxlength="200" placeholder="รับเงินสดหน้าเคาน์เตอร์">
    </div>
    <div class="d-flex justify-content-end gap-2">
      <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('cashTopupDialog').close()">ยกเลิก</button>
      <button type="submit" class="btn btn-camp px-3">ยืนยันเติมเงินและเปิดไฟ</button>
    </div>
  </form>
</dialog>

<script>
  function openCashModal(socketId) {
    const dlg = document.getElementById('cashTopupDialog');
    if (socketId > 0) {
      document.getElementById('cashSocketId').value = String(socketId);
    }
    dlg.showModal();
  }

  const statusLabels = {
    available: ['ว่าง พร้อมใช้งาน', 'camp-badge-success'],
    in_use: ['กำลังจ่ายไฟ', 'camp-badge-info'],
    reserved: ['รอเปิดรีเลย์', 'camp-badge-warn'],
    offline: ['ออฟไลน์', 'camp-badge-danger'],
    maintenance: ['ปิดปรับปรุง', 'camp-badge-muted']
  };
  const rentalBase = <?= json_encode(rtrim(camp_url('admin/rentals'), '/')) ?>;

  async function refreshDashboard() {
    if (document.querySelector('dialog[open]')) return;
    try {
      const res = await fetch(<?= json_encode(camp_url('admin/status.json')) ?>, { headers: { 'Accept': 'application/json' } });
      if (!res.ok) return;
      const d = await res.json();

      document.getElementById('kpiTodayBaht').textContent = (Number(d.todayStats.satang || 0) / 100).toFixed(2) + ' ฿';
      document.getElementById('kpiTodaySub').textContent = (Number(d.todayStats.wh || 0) / 1000).toFixed(2) + ' kWh (' + (d.todayStats.cnt || 0) + ' รายการ)';
      document.getElementById('kpiMonthBaht').textContent = (Number(d.monthStats.satang || 0) / 100).toFixed(2) + ' ฿';
      document.getElementById('kpiMonthSub').textContent = (Number(d.monthStats.wh || 0) / 1000).toFixed(2) + ' kWh';
      document.getElementById('kpiPowerW').textContent = Number(d.totalPowerW || 0).toLocaleString() + ' W';
      document.getElementById('kpiSocketsSub').textContent = 'ใช้งานอยู่ ' + (d.statusCount.in_use || 0) + ' / ว่าง ' + (d.statusCount.available || 0) + ' จุด';

      const alerts = Number(d.refundPendingCount || 0) + Number(d.suspendedCount || 0);
      const alertEl = document.getElementById('kpiAlerts');
      alertEl.textContent = String(alerts);
      alertEl.style.color = alerts > 0 ? 'var(--camp-accent)' : 'var(--camp-text)';
      document.getElementById('kpiAlertsSub').textContent = 'รอคืนเงิน ' + (d.refundPendingCount || 0) + ' · พักชั่วคราว ' + (d.suspendedCount || 0);

      for (const s of d.sockets) {
        const tr = document.querySelector(`tr[data-socket-id="${s.id}"]`);
        if (!tr) continue;
        const [lbl, cls] = statusLabels[s.status] || [s.status, 'camp-badge-muted'];
        tr.querySelector('.js-status').innerHTML = `<span class="camp-badge ${cls}">${lbl}</span>`;
        tr.querySelector('.js-relay').textContent = s.relay_actual;
        tr.querySelector('.js-power').textContent = s.last_power_w !== null ? (s.last_power_w + ' W') : '-';

        const rCell = tr.querySelector('.js-rental');
        if (s.rental) {
          const name = s.rental.renter_name ? ' · ' + s.rental.renter_name.replace(/[<>&]/g, '') : '';
          rCell.innerHTML = `<a class="fw-semibold text-decoration-none" href="${rentalBase}/${s.rental.id}">#${s.rental.id}</a>${name}
            <div class="small tabular-nums" style="color:var(--camp-muted);">เหลือ ${s.rental.remaining_wh} / ${s.rental.credited_wh} Wh (${s.rental.status})</div>`;
        } else {
          rCell.innerHTML = '<span style="color:var(--camp-muted);">-</span>';
        }
      }
    } catch (_) {}
  }

  setInterval(refreshDashboard, 10000);
</script>

<?= $this->endSection() ?>
