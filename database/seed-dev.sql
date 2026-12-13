-- ข้อมูลทดสอบ: รันหลังสร้าง gateway ด้วย `php spark gateway:create CAMP-GW1 "Gateway ทดสอบ"`
-- ชื่อ entity ให้แก้เป็นของจริงใน Home Assistant ของคุณ (ดูที่ Developer Tools > States)
INSERT INTO sockets (gateway_id, socket_code, qr_token, name, ha_entity_energy, ha_entity_power, ha_entity_switch, price_per_kwh_satang, max_power_w)
SELECT id, 'CAMP-01', 'k7Qx2mP9', 'จุดจ่ายไฟ 01', 'sensor.kws_302wf_t1_energy', 'sensor.kws_302wf_t1_power', 'switch.kws_302wf_t1_switch_1', 800, 3000
FROM gateways WHERE code = 'CAMP-GW1';

INSERT INTO sockets (gateway_id, socket_code, qr_token, name, ha_entity_energy, ha_entity_power, ha_entity_switch, price_per_kwh_satang, max_power_w)
SELECT id, 'CAMP-02', 'm4Np8vR3', 'จุดจ่ายไฟ 02', 'sensor.kws_302wf_t2_energy', 'sensor.kws_302wf_t2_power', 'switch.kws_302wf_t2_switch_1', 800, 3000
FROM gateways WHERE code = 'CAMP-GW1';
