# คู่มือการตั้งค่า Home Assistant + Tuya Local (KWS-302WF) และ Node-RED สำหรับเลิฟทรีแคมป์

คู่มือนี้อธิบายขั้นตอนเชื่อมต่อสมาร์ตมิเตอร์ **Tuya KWS-302WF** เข้ากับ **Home Assistant** แบบ Local LAN และเชื่อมต่อไปยังเว็บแอปพลิเคชัน CodeIgniter 4 ผ่าน **Node-RED**

---

## ส่วนที่ 1: เตรียม Tuya KWS-302WF และดึง Device ID / Local Key

1. เพิ่มอุปกรณ์ KWS-302WF เข้าแอป **Smart Life / Tuya Smart** บนมือถือด้วย Wi-Fi 2.4GHz
2. เข้าเว็บไซต์ **Tuya IoT / Tuya Developer Platform** (`iot.tuya.com`) -> สร้าง Cloud Project และเชื่อมบัญชี Smart Life (Link Tuya App Account)
3. ไปที่ **Devices > All Devices** -> หาอุปกรณ์ KWS-302WF:
   - จดค่า **Device ID** และ **Local Key** (หรือใช้เครื่องมือ `tinytuya wizard` สแกนหาจาก LAN)
   - หากเชื่อมต่อแล้วใน Home Assistant เห็นเฉพาะ `switch` ไม่มีค่าไฟ (kWh / W): ให้เปลี่ยน Instruction Mode ของอุปกรณ์ใน Tuya Cloud เป็น **DP Instruction** แล้วบันทึก
4. ตั้งค่า IP คงที่ (DHCP Static Lease) ให้ KWS-302WF บน Router ของลานกางเต็นท์ เพื่อไม่ให้ IP เปลี่ยนหลังไฟดับ

---

## ส่วนที่ 2: ติดตั้ง Tuya Local ใน Home Assistant

1. ติดตั้ง **HACS** บน Home Assistant (หากยังไม่มี)
2. ใน HACS -> **Integrations** -> ค้นหาและติดตั้ง **Tuya Local** (โดย `make-all`) แล้ว Restart Home Assistant
3. ไปที่ **Settings > Devices & Services > Add Integration > Tuya Local**:
   - ใส่ **IP Address** ของ KWS-302WF, **Device ID**, **Local Key**
   - **Protocol Version**: เลือก **3.5** (หากเชื่อมต่อไม่ได้ให้ลอง `3.4` หรือ `3.3`)
   - ตั้งชื่ออุปกรณ์ให้สอดคล้องกับรหัสจุด เช่น `kws_302wf_c01`
4. ตรวจสอบ Entity ที่ได้ใน **Developer Tools > States**:
   - Entity พลังงานรวม (หน่วย `kWh`): เช่น `sensor.kws_302wf_c01_energy`
   - Entity กำลังไฟ (หน่วย `W`): เช่น `sensor.kws_302wf_c01_power`
   - Entity สวิตช์ตัดต่อไฟ: เช่น `switch.kws_302wf_c01`
5. นำชื่อ Entity ทั้ง 3 ค่านี้ไปกรอกในหน้า Admin ของเว็บแอป (`/admin/sockets/create`) สำหรับแต่ละจุด (`CAMP-01`, `CAMP-02`, ...)

---

## ส่วนที่ 3: ตั้งค่า Node-RED Add-on และนำเข้า Flow

### 3.1 เปิด Local Filesystem Storage (สำคัญสำหรับกันข้อมูลหายเมื่อไฟดับ)
ในไฟล์ `addon_configs/.../nodered/settings.js` (หรือ `/config/node-red/settings.js`) ให้ตั้งค่า `contextStorage`:
```js
contextStorage: {
    default: {
        module: "localfilesystem"
    }
}
```
จากนั้น Restart Node-RED Add-on

### 3.2 สร้าง Gateway Key จากฝั่ง Web App
รันคำสั่งในโฟลเดอร์โปรเจกต์ `c:\xampp\htdocs\project-app`:
```powershell
php spark gateway:create CAMP-GW1 "LoveTreeCamp Gateway"
```
เก็บค่า `GATEWAY_KEY` ที่แสดงขึ้นมา (แสดงครั้งเดียว)

### 3.3 ตั้งค่า Environment Variables ใน Node-RED
ในหน้าตั้งค่า Node-RED Add-on (หรือ System Environment / Subflow/Tab Env) กำหนดตัวแปร:
- `CAMP_API_BASE`: URL ของ Gateway API เช่น `http://192.168.1.129:8080/api/gateway/v1` (หรือ `https://yourdomain.com/api/gateway/v1` เมื่อขึ้น Production)
- `CAMP_GATEWAY_KEY`: คีย์ที่ได้จาก `php spark gateway:create`
- `HA_BASE_URL`:
  - ถ้ารัน Node-RED เป็น Add-on ใน HA ใช้ค่าเริ่มต้น `http://supervisor/core/api` (ไม่ต้องตั้งเพิ่ม)
  - ถ้ารัน Node-RED แยกเครื่อง/Docker ให้ตั้งเป็น `http://<HA_IP>:8123/api` และเพิ่ม `HA_TOKEN` (Long-Lived Access Token จาก Profile ใน HA)

### 3.4 Import Flow
1. เปิด Node-RED -> มุมขวาบน **Menu > Import**
2. เลือกไฟล์ `gateway/nodered/flows_lovetreecamp.json` แล้วกด **Import** -> **Deploy**
3. ตรวจสอบ Status ใต้ Node:
   - `Update Local State` จะขึ้นสีเขียว `Synced N sockets`
   - `Ack Outbox on 2xx` จะขึ้นสีเขียว `OK (q=0/0)`

---

## ส่วนที่ 4: การขยายเพิ่มมิเตอร์จุดที่ 2, 3, ... ในอนาคต

1. เพิ่มอุปกรณ์ KWS-302WF ตัวใหม่เข้า Tuya Local ใน Home Assistant
2. เข้าเว็บ Admin (`/admin/sockets/create`) กรอก `CAMP-02` และชื่อ Entity ใหม่
3. **ไม่ต้องแก้ Flow ใน Node-RED**: ภายใน 60 วินาที Node-RED จะดึงรายการจาก `/sync-state` และเริ่มควบคุมจุดใหม่โดยอัตโนมัติ (หรือกดปุ่ม inject `Sync Startup & 60s` เพื่อซิงก์ทันที)
