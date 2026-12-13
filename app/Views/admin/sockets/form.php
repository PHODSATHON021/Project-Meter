<?= $this->extend('admin/layout') ?>
<?= $this->section('content') ?>

<?php
$isEdit    = $socket !== null;
$action    = $isEdit ? camp_url('admin/sockets/' . $socket['id']) : camp_url('admin/sockets');
$priceBaht = $isEdit ? number_format(((int) $socket['price_per_kwh_satang']) / 100, 2, '.', '') : '5.00';
?>

<div class="camp-card p-3 p-md-4 mx-auto" style="max-width:680px;">
  <h2 class="fw-bold mb-3" style="font-size:1.2rem;">
    <?= $isEdit ? 'แก้ไขจุดจ่ายไฟ ' . esc($socket['socket_code']) : 'เพิ่มจุดจ่ายไฟใหม่' ?>
  </h2>

  <form method="post" action="<?= esc($action) ?>" class="d-flex flex-column gap-3">
    <?= csrf_field() ?>

    <div>
      <label class="form-label small fw-semibold" for="gatewayId">Gateway (Home Assistant / Node-RED)</label>
      <select id="gatewayId" name="gateway_id" class="form-select" required>
        <?php foreach ($gateways as $g): ?>
          <option value="<?= (int) $g['id'] ?>" <?= (int) old('gateway_id', $socket['gateway_id'] ?? 0) === (int) $g['id'] ? 'selected' : '' ?>>
            <?= esc($g['code']) ?> — <?= esc($g['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="row g-3">
      <div class="col-12 col-sm-5">
        <label class="form-label small fw-semibold" for="socketCode">รหัสจุดจ่ายไฟ (เช่น CAMP-1)</label>
        <input id="socketCode" name="socket_code" class="form-control" type="text" required value="<?= esc(old('socket_code', $socket['socket_code'] ?? '')) ?>">
      </div>
      <div class="col-12 col-sm-7">
        <label class="form-label small fw-semibold" for="socketName">ชื่อจุดจ่ายไฟ</label>
        <input id="socketName" name="name" class="form-control" type="text" required value="<?= esc(old('name', $socket['name'] ?? '')) ?>">
      </div>
    </div>

    <div>
      <label class="form-label small fw-semibold" for="entityEnergy">HA Entity Energy (kWh) — ดูจาก HA &gt; Developer Tools &gt; States</label>
      <input id="entityEnergy" name="ha_entity_energy" class="form-control font-monospace" type="text" required placeholder="sensor.kws_302wf_t1_energy" value="<?= esc(old('ha_entity_energy', $socket['ha_entity_energy'] ?? '')) ?>">
    </div>

    <div>
      <label class="form-label small fw-semibold" for="entityPower">HA Entity Power (W)</label>
      <input id="entityPower" name="ha_entity_power" class="form-control font-monospace" type="text" placeholder="sensor.kws_302wf_t1_power" value="<?= esc(old('ha_entity_power', $socket['ha_entity_power'] ?? '')) ?>">
    </div>

    <div>
      <label class="form-label small fw-semibold" for="entitySwitch">HA Entity Switch (Relay)</label>
      <input id="entitySwitch" name="ha_entity_switch" class="form-control font-monospace" type="text" required placeholder="switch.kws_302wf_t1" value="<?= esc(old('ha_entity_switch', $socket['ha_entity_switch'] ?? '')) ?>">
    </div>

    <div class="row g-3">
      <div class="col-6">
        <label class="form-label small fw-semibold" for="priceBaht">อัตราค่าไฟ (บาท / หน่วย kWh)</label>
        <input id="priceBaht" name="price_baht" class="form-control tabular-nums" type="number" step="0.01" min="0.50" required value="<?= esc(old('price_baht', $priceBaht)) ?>">
      </div>
      <div class="col-6">
        <label class="form-label small fw-semibold" for="maxPowerW">กำลังไฟอ้างอิงสูงสุดของตู้ (W)</label>
        <input id="maxPowerW" name="max_power_w" class="form-control tabular-nums" type="number" min="500" value="<?= esc(old('max_power_w', $socket['max_power_w'] ?? 3000)) ?>">
      </div>
    </div>

    <div class="d-flex gap-2 mt-2">
      <button class="btn btn-camp px-4" type="submit"><?= $isEdit ? 'บันทึกการแก้ไข' : 'เพิ่มจุดจ่ายไฟ' ?></button>
      <a class="btn btn-outline-secondary btn-touch d-inline-flex align-items-center px-3" href="<?= esc(camp_url('admin/sockets')) ?>">ยกเลิก</a>
    </div>
  </form>
</div>

<?= $this->endSection() ?>
