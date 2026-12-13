-- รันหลังสร้าง gateway ด้วย: php spark gateway:create CAMP-GW1 "Gateway ทดสอบ"
-- แก้ชื่อ entity ให้ตรงกับของจริงใน HA (Developer Tools > States) ก่อน import
-- ราคาทดสอบ 250 บาท/kWh (25000 สตางค์) เพื่อให้เติมเงินน้อย ๆ ได้หน่วยน้อย ทดสอบตัดไฟได้เร็ว
INSERT INTO sockets (gateway_id, socket_code, qr_token, name, ha_entity_energy, ha_entity_power, ha_entity_switch, price_per_kwh_satang, max_power_w)
SELECT id, 'CAMP-01', 'k7Qx2mP9', 'จุดทดสอบ 1',
       'sensor.kws_302wf_t1_energy',
       'sensor.kws_302wf_t1_power',
       'switch.kws_302wf_t1',
       25000, 3000
FROM gateways WHERE code = 'CAMP-GW1';
