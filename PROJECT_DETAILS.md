# รายละเอียดสถาปัตยกรรมและการทำงานของระบบ E-Budget (PHP 8.3 & Laravel 13)

ระบบจัดทำและบริหารจัดการงบประมาณองค์กร (**E-Budget Application**) สำหรับกลุ่มโรงพยาบาลสัตว์ทองหล่อ (Thonglor Pet Hospital Group)  
พัฒนาและยกระดับสถาปัตยกรรมสู่ **PHP 8.3** และ **Laravel 13** บนเว็บเซิร์ฟเวอร์ประสิทธิภาพสูง **FrankenPHP (Go Caddy Server)**

---

## 1. วัตถุประสงค์และภาพรวมของระบบ (System Purpose & Overview)

ระบบ E-Budget ได้รับการออกแบบขึ้นเพื่อเป็นศูนย์กลางการจัดทำงบประมาณประจำปีขององค์กร โดยครอบคลุมกระบวนการตั้งแต่ระดับสาขาจนถึงระดับกลุ่มบริษัท (TLPH Group):
- บันทึกและวางแผนค่าใช้จ่ายด้านบุคลากร (Manpower), สินทรัพย์และอุปกรณ์ (Fix Asset / Equipment), ค่าใช้จ่ายดำเนินงาน (Expense / GL Entry), และประมาณการรายได้ (Revenue)
- คำนวณและประมวลผลงบประมาณรายเดือน (12 เดือน) แบบ Carry-forward และคำนวณสัดส่วนค่าเสื่อมราคา
- ควบคุมการจัดทำงบประมาณตามช่วงเวลาผ่านระบบ **Budget Freeze**
- แสดงผลการวิเคราะห์ทางการเงินและงบกำไรขาดทุน (P&L Analytics) แบบ Real-time พร้อมส่งออกรายงาน Excel (.xlsx)

---

## 2. สถาปัตยกรรมทางเทคนิค (Technical Architecture)

```mermaid
flowchart TD
    subgraph ClientTier ["1. Client & Presentation Layer"]
        User["ผู้ใช้งานทั่วไป / ผู้บริหาร / สาขา / ฝ่ายบัญชี"]
        UI["Modern Responsive UI (SB Admin Pro / Bootstrap 5 / DataTables)"]
        Grid["JSpreadsheet & JSuites (Interactive Excel-like Grid)"]
        User --> UI
        UI --> Grid
    end

    subgraph AppTier ["2. Application & Runtime Layer (Docker Container)"]
        FPHP["FrankenPHP (Caddy Go Web Server + Worker Engine)"]
        L13["Laravel 13 Application Framework (PHP 8.3)"]
        
        subgraph CoreServices ["Core Domain Services"]
            AuthSvc["Imedx Auth Service<br/>(Bcrypt & Legacy Hash Validator)"]
            DocSvc["14 Budget Document Engines"]
            DashSvc["Real-time P&L Consolidation Engine"]
            RoleSvc["Role-Based Access Control (RBAC)"]
            ExportSvc["Fast XLSX Zip Archive Streamer"]
        end
        
        FPHP --> L13
        L13 --> CoreServices
    end

    subgraph DataTier ["3. Database Tier (PostgreSQL)"]
        MainDB[("Primary Database (pgsql)<br/>Schema: intra_tl<br/>- Budget Documents (14 Types)<br/>- Monthly Details<br/>- System Freeze / Active Year")]
        ImedxDB[("Central iMedX Database (pgsql_imedx)<br/>Schema: public<br/>- Users & Auth Credentials<br/>- Branches & Cost Centers<br/>- General Ledger Masters")]
    end

    UI -->|"HTTPS (Port 443 / 8000)"| FPHP
    CoreServices -->|"Connection: pgsql"| MainDB
    CoreServices -->|"Connection: pgsql_imedx"| ImedxDB
```

### 2.1 เทคโนโลยีหลักที่ใช้ (Core Technologies)
- **ภาษาและเฟรมเวิร์ก:** PHP 8.3, Laravel 13
- **เว็บเซิร์ฟเวอร์:** FrankenPHP (Go-based Caddy Web Server with PHP Worker Mode)
- **ฐานข้อมูล:** PostgreSQL (Dual-database Architecture)
- **Frontend & UI:** Blade Templates, SB Admin Pro, Bootstrap 5, JSpreadsheet (JExcel CE), JSuites, TomSelect, DataTables, FontAwesome 6, Feather Icons, ฟอนต์ Metropolis

### 2.2 ระบบตรวจสอบและวินิจฉัยสภาพแวดล้อม (System Diagnostics & Health Check)
- **URL Endpoint:** `/dianosis` หรือ `/diagnosis` (**ต้องเข้าสู่ระบบก่อน**: ผู้ที่ยังไม่ login จะถูกพาไปหน้า Login พร้อมข้อความเตือน แล้วกลับมายังหน้าเดิมหลัง login ส่วน `?format=json` จะตอบ HTTP 401)
- **คุณสมบัติ:**
  - แสดงผลเวอร์ชัน **PHP** (เช่น `8.3.36` / `8.3.37`) และ **Laravel Framework** (เช่น `13.43.0`)
  - ตรวจสอบสถานะส่วนขยายสำคัญ (`bcmath`, `pdo_pgsql`, `zip`, `mbstring`, `intl`)
  - ตรวจสอบความพร้อมของฐานข้อมูลหลัก (`pgsql`) และ iMedX (`pgsql_imedx`) แบบ Real-time
  - ตรวจสอบสถานะ OPcache, การใช้หน่วยความจำ (RAM Usage), และเวลาในการประมวลผล (Execution Time ms)
  - รองรับทั้งการดูผ่าน Web UI สวยงาม และเรียกเป็น JSON API ผ่าน `/dianosis?format=json`
  - ปลอดภัยตามมาตรฐานความมั่นคงปลอดภัย (Security Guardrails) ไม่เปิดเผยรหัสผ่านหรือความลับใดๆ

---

## 3. ระบบยืนยันตัวตนและการจัดการสิทธิ์ (Dual Auth & RBAC)

### 3.1 ระบบยืนยันตัวตนและการจัดการรหัสผ่าน (Authentication Engine)
รองรับการยืนยันตัวตนร่วมกับระบบบัญชีกลางของ iMedX ผ่าน Custom `ImedxUserProvider`:
1. **iMedX SSO Authentication:** ตรวจสอบรหัสผ่าน MD5 และสถานะพนักงาน (`active = '1'`, `bank_sub_name`, `bank_account_note`) โดยตรงจากฐานข้อมูล iMedX
2. **Native Bcrypt & Hash Validation:** รองรับการยืนยันรหัสผ่านบัญชีระบบมาตรฐาน PHP 8.3 & Laravel 13 โดยปลดระวางสถาปัตยกรรม Python Django ออกจากระบบโดยสมบูรณ์

### 3.2 การควบคุมสิทธิ์ตามบทบาท (Role-Based Access Control)
บทบาทกำหนดจากค่า `emp.bank_account_note` และ `emp.bank_sub_name` ในฐานข้อมูล iMedX (ประมวลผลที่ `BudgetRoleService` แล้วเก็บใน session key `branch_info` ตอน login เพื่อไม่ต้อง query ซ้ำทุก request)

| บทบาท | เงื่อนไขจาก `bank_account_note` | สิทธิ์ |
| :--- | :--- | :--- |
| **Admin (Privileged)** | มีคำว่า `ADMIN` (เช่น `IT-ADMIN`, `ACC-ADMIN`) | ทุกสาขา, อนุมัติเอกสาร, Freeze/Unfreeze, ตั้งปีงบประมาณ, GL Actual Template, เห็นเอกสารทุกคน, ใช้งานได้แม้ระบบ Freeze |
| **Executive View-Only** | `CHRO`, `CFO`, `COO` | ดูเอกสารและ Dashboard ทุกสาขา (สร้าง/แก้ไขไม่ได้) |
| **District View-Only** | `DISTRICT MANAGER`, `DIRECTOR` | ดูเอกสารและ Dashboard เฉพาะสาขาใน `bank_sub_name` (สร้าง/แก้ไขไม่ได้) |
| **Manager** | มีคำว่า `MANAGER` | จัดทำงบของตนเอง และเข้า Dashboard ได้ |
| **Branch Officer / Back Office** | อื่น ๆ | จัดทำและแก้ไขเฉพาะเอกสารที่ตัวเองสร้าง ในสาขา/แผนกที่กำหนดใน `bank_sub_name` |
| **TEMP (Frozen-Exempt)** | มีคำว่า `TEMP` (ไม่สนตัวพิมพ์ เช่น `IT-TEMP`) | สิทธิ์เหมือน Branch Officer แต่ **ยังเพิ่มงบและแก้ไข/ยกเลิกเอกสารของตนเองได้แม้ระบบ Freeze** (อนุมัติ, Freeze, เห็นเอกสารผู้อื่น ไม่ได้) บทบาท View-Only ไม่ได้รับข้อยกเว้นนี้ |

**การเลือกสาขาตอนสร้างเอกสาร (จาก `bank_sub_name`):**
- รหัสสาขาเดียว (เช่น `RY`): ใช้สาขานั้นอัตโนมัติ
- หลายสาขา (เช่น `R8,R5`): ผู้ใช้ต้องเลือกสาขา และระบบตรวจสอบฝั่ง Server ว่าอยู่ในรายการที่ได้รับสิทธิ์
- `BACK-<แผนก>`: ประทับสาขา `HO` และกำหนดแผนกตามรหัสที่ระบุ
- Admin เลือกได้ทุกสาขา (รายการสาขา TLPH อ่านแบบ dynamic จาก `base_sub_branch`)

**การมองเห็นเอกสารในหน้า Budget List:** Admin และ Executive เห็นทั้งหมด, District เห็นตามสาขาของตน, ผู้ใช้อื่นเห็นเฉพาะเอกสารที่ตนเองสร้าง (`create_eid`)

---

## 4. โมดูลเอกสารงบประมาณ 14 ประเภท (14 Budget Document Engines)

| ลำดับ | ประเภทเอกสาร | Model | Document Prefix | เงื่อนไขและลักษณะเฉพาะทางธุรกิจ |
| :---: | :--- | :--- | :---: | :--- |
| 1 | **VET Manpower** | `VetManpower` | `VET-` | บุคลากรทางการแพทย์ (สัตวแพทย์): คำนวณเงินเดือน, วิชาชีพ, Carry-forward รายเดือน |
| 2 | **Non-VET Manpower** | `NonVetManpower` | `NONVET-` | บุคลากรทั่วไป: คำนวณเงินเดือนแยกกับค่าวัดระดับอัตโนมัติ |
| 3 | **Position Adjustment** | `PositionAdjustment` | `ADJ-` | ปรับระดับตำแหน่ง: คำนวณส่วนต่างอัตราเงินเดือนและค่าวัดระดับ |
| 4 | **Medical Equipment** | `MedicalEquipment` | `MED-` | เครื่องมือแพทย์: ราคา >= 5,000 เข้าสินทรัพย์ถาวร (GL 61300010), ต่ำกว่า 5,000 เข้าค่าใช้จ่าย (GL 60300002) |
| 5 | **Computer Equipment** | `ComputerEquipment` | `COM-` | คอมพิวเตอร์และอุปกรณ์ไอที: ราคา >= 5,000 (GL 61300004), ต่ำกว่า 5,000 (GL 60300002) |
| 6 | **Furniture** | `Furniture` | `FUR-` | เฟอร์นิเจอร์และเครื่องใช้สำนักงาน: ราคา >= 5,000 (GL 61300012), ต่ำกว่า 5,000 (GL 60600003) |
| 7 | **Tools & Equipment** | `ToolsEquipment` | `TEQ-` | เครื่องมือและเครื่องใช้: ราคา >= 5,000 (GL 61300011), ต่ำกว่า 5,000 (GL 60300002) |
| 8 | **Car / Vehicle** | `Car` | `CAR-` | ยานพาหนะ (GL 61300013) |
| 9 | **Renovate** | `Renovate` | `REN-` | งานต่อเติมและปรับปรุงสถานที่ (GL 61300008) |
| 10 | **Software** | `Software` | `SW-` | ซอฟต์แวร์และระบบสารสนเทศ (GL 61300005) |
| 11 | **Operating Expense** | `GlEntry` | `GLE-` | **ค่าใช้จ่ายดำเนินงาน:** **ตัดรหัส GL ที่ขึ้นต้นด้วย `ค่าเสื่อม%` ออกทั้งหมด** ทั้งหน้าสร้างงบ (`/add_gl_entry`) หน้าแก้ไขเอกสาร และ API `/api/general_ledgers` เพราะค่าเสื่อมราคาคำนวณจากฝั่ง Asset (ใช้ `BudgetService::getGeneralLedgersJson(null, null, 'ค่าเสื่อม')` โดยส่งเป็นพารามิเตอร์ตัวที่ 3 `$excludeNameStartswith` เสมอ) |
| 12 | **Revenue Budget** | `Revenue` | `REV-` | **ประมาณการรายได้:** กรองเฉพาะรหัส GL หมวดรายได้ (ขึ้นต้นด้วย `รายได้%`) |
| 13 | **Budget Plan (C03)** | `BudgetPlanItem` | `PLAN-` | แผนงบประมาณโครงการพิเศษรายปี |
| 14 | **GL Actual Template** | `GlActualTemplate` | `GLACT-` | บันทึกตัวเลข P&L Actual ตามเค้าโครงมาตรฐาน 181 บรรทัด |

---

## 5. แดชบอร์ดสรุปงบการเงิน Real-time และระบบส่งออก Excel

### 5.1 Real-time P&L Analytics Engine
- สรุปตัวเลขรายรับ, ต้นทุน, ค่าใช้จ่ายดำเนินงาน, และกำไรจากการดำเนินงาน (Operating Profit)
- รองรับการกรองตามสาขาเดี่ยว หรือสรุปผลรวมทุกสาขาในกลุ่ม TLPH ทั้งหมด
- ประมวลผลจากตารางรายเดือนโดยตรง เพื่อความถูกต้องและแม่นยำ 100%

### 5.2 ระบบตัวเลือก Cost Center ตามสิทธิ์ `emp.bank_sub_name` และบทบาทผู้ใช้งาน
- เพิ่มฟิลเตอร์ **Cost Center (ศูนย์ต้นทุน)** วางเคียงข้างตัวเลือกสาขา (Branch) เพื่อให้ผู้บริหารและหัวหน้าแผนกสามารถวิเคราะห์งบประมาณ P&L เจาะลึกตามหน่วยงานได้
- **เงื่อนไขการควบคุมสิทธิ์การมองเห็น Cost Center:**
  1. **กลุ่มผู้บริหารและผู้ดูแลระบบ (`COO`, `CFO`, `CHRO`, `ADMIN`, `IT-ADMIN`):** เห็นและเลือกดูได้ทุก Cost Center (ทั้งหมด 27 รายการ) หรือดูภาพรวม "ทั้งหมด"
  2. **กลุ่มผู้ใช้งานสาขาทั่วไป (`bank_sub_name` มีเฉพาะรหัสสาขา เช่น `R8,R5`, `RY`):** แสดงเฉพาะ 3 BU Cost Centers ของสาขา ได้แก่ `Center`, `PH (Pet Hospital+Pet Taxi)`, และ `PC (Pet Wellness+Pet Shop+GM+Pet Pool)`
  3. **กลุ่ม Back Office ที่ดูแลสาขา (เช่น `BACK-PC,R9,R2,R8`):** แสดงศูนย์ต้นทุนกลุ่มสาขา (`PC`, `PH`, `Center`)
  4. **กลุ่ม Back Office ประจำแผนก (เช่น `BACK-IT`, `BACK-HR`, `BACK-ACC`):** ถอดรหัสตัวย่อแผนกไปจับคู่กับ Master Data และแสดงเฉพาะ Cost Center ที่ตรงกับแผนกที่ระบุใน `bank_sub_name` เท่านั้น (เช่น `BACK-IT` &rarr; `แผนก IT`, `BACK-HR` &rarr; `แผนกบุคคล`)

### 5.3 High-Performance XLSX Export
- ส่งออกไฟล์ **Excel (.xlsx)** แบบ Multi-sheet พร้อมระบุข้อมูลสาขาและ Cost Center ที่เลือกในรายงาน
- ทำงานด้วย Zip Archive Streamer ที่สร้างโครงสร้าง OpenXML โดยตรงในระดับหน่วยความจำ ประหยัด RAM และทำงานได้รวดเร็วระดับมิลลิวินาที

---

## 6. กลไกควบคุมช่วงเวลางบประมาณ (Budget Freeze Control)

- **ระบบ Freeze:** ผู้ดูแลระบบสามารถสั่งปิดการแก้ไขงบประมาณประจำปีได้ทันทีผ่าน Web UI (สถานะเก็บในตาราง `ebudget_system_settings`: `is_frozen`, `frozen_message`, `active_budget_year` และผู้สั่ง/วันเวลา)
- **การบังคับใช้ (Server-side):** Middleware `EnsureBudgetNotFrozen` (alias `not_frozen`) บล็อกทุก request แบบ POST/PUT/PATCH/DELETE ของหน้าสร้างเอกสารทั้ง 14 ประเภท และ API แก้ไข/อนุมัติ/ยกเลิกเอกสาร ผู้ที่ถูกบล็อกจะได้ HTTP 403 (JSON) หรือ redirect พร้อมข้อความ Freeze
- **การบังคับใช้ (UI):** เมนู Add Budget และปุ่ม Edit/Cancel ถูกซ่อนผ่านตัวแปร `can_add_budget` / `can_edit_own_documents` (`AppServiceProvider`) และ `data-frozen-exempt` ใน `budget_list.js` ทุกคนเห็นป้าย "ปิดงบประมาณชั่วคราว"
- **ข้อยกเว้น:**
  1. **Admin (Privileged):** ทำได้ทุกอย่าง รวมถึงอนุมัติ
  2. **TEMP (`bank_account_note` มีคำว่า `TEMP`):** เพิ่มงบ และแก้ไข/ยกเลิกเอกสารที่ตนเองสร้างได้ ตัวเลือกสาขาเป็นไปตาม `bank_sub_name` ตามปกติ ส่วนการอนุมัติ (`api/document/approve/*`) ยังถูกบล็อก
  3. การตรวจ "เฉพาะเอกสารของตนเอง" ทำใน `BudgetDocumentApiController` ทุกครั้ง ไม่พึ่ง UI

---

## 7. จุดเด่นด้านเสถียรภาพและคุณภาพโค้ด (Stability & Best Practice)

1. **Production DB Integrity Guarantee:**
   - ยึดหลัก **Zero Schema Drop / Alter Rule** ไม่มีการเปลี่ยนแปลง Schema ของตารางเดิมในฐานข้อมูลหลักอย่างเด็ดขาด
2. **Typography Stability & Zero Layout Shift:**
   - กำหนด `@font-face` ด้วย `font-display: block` ควบคู่กับ `<link rel="preload">` ช่วยป้องกันอาการฟอนต์หลุดบนการ Hard Reload (`Ctrl + F5`) และตัดปัญหา FOUT (Flash of Unstyled Text) ได้อย่างสมบูรณ์
3. **Automated Testing Coverage:**
   - ชุดทดสอบอัตโนมัติ **105 เทสต์ (968 Assertions)** ทั้ง Unit Tests และ Feature Integration Tests (การสร้างเอกสาร, การบันทึกลง Database, API Contracts, Authentication, Freeze/TEMP, Dashboard, Diagnosis)
   - เทสต์ที่แตะ `ebudget_system_settings` หรือสร้างเอกสารทดสอบต้องคืนค่าเดิมและลบข้อมูลทดสอบใน `try/finally` เสมอ และ **ไม่ควรรัน `php artisan test` บน Production** เพราะใช้ฐานข้อมูลจริง
4. **Session Security & Inactivity Auto-Logout:**
   - เซสชันมีอายุการใช้งาน 1 ชั่วโมง (60 นาที) ตามมาตรฐานความปลอดภัย
   - ระบบตรวจจับความเคลื่อนไหว (User Activity Detection) กรองการสั่นของเซนเซอร์เมาส์ (Mouse Micro-Jitter Filter >= 10px) และรองรับการซิงค์ข้ามแท็บผ่าน `localStorage`
   - แจ้งเตือนล่วงหน้า 2 นาที (ที่นาทีที่ 58) ด้วยหน้าต่างนับถอยหลัง SweetAlert เพื่อให้ผู้ใช้งานกด "อยู่ในระบบต่อ" ได้ทันท่วงที
   - หากไม่มีการทำรายการจนครบ 1 ชั่วโมง หรือกรณีล็อกหน้าจอ/หลับไป ระบบจะทำ Auto-Logout ไปยังหน้า Login พร้อมแสดงหน้าต่าง SweetAlert แจ้งสาเหตุการออกจากระบบอย่างชัดเจน และรองรับการทดสอบทันใจด้วยพารามิเตอร์ `?test_idle=10` หรือฟังก์ชัน `window.__testIdlePopup()` ใน Console

---

## 8. สภาพแวดล้อมและนโยบาย Branch/Deploy (Environments)

| สภาพแวดล้อม | โฟลเดอร์ / Repository | Branch | หมายเหตุ |
| :--- | :--- | :--- | :--- |
| **Development / UAT** | `c:\E-Budget - PHP` · `oat2535/E-Budget-PHP` | `main` (sync ไป `uat` สำหรับเซิร์ฟเวอร์ UAT) | UAT: `https://uat-e-budget.thonglorpet.com` พอร์ต `5890` |
| **Production** | `c:\E-Budget_PRD_PHP` · `oat2535/E-Budget-PHP-Production` | `main` | Production: `https://e-budget.thonglorpet.com` พอร์ต `5895`; เมนู **Dashboard ถูกซ่อน** ชั่วคราว (`can_access_dashboard => false` ใน `AppServiceProvider` และคอมเมนต์เมนูใน `layouts/app.blade.php`) |

**ข้อควรระวังเมื่อซิงก์ไฟล์ไป Production:** สองไฟล์ข้างต้นต่างจาก Dev โดยตั้งใจ ห้ามคัดลอกทับทั้งไฟล์ ให้ merge เฉพาะส่วนที่แก้

**บนเซิร์ฟเวอร์ Production (`APP_ENV=production`)** หลังอัปเดตโค้ดให้รัน `php artisan config:cache`, `route:cache`, `view:cache` ส่วนบน Development ให้รัน `php artisan optimize:clear` และเปลี่ยน query string เวอร์ชันของ CSS/JS (เช่น `?v=YYYYMMDD_XX`) ทุกครั้งที่แก้ไฟล์ static

**ข้อห้ามเรื่องฐานข้อมูล:** ห้ามแก้ไขหรือลบตารางเดิมใน `imedx_tlp_for_it` (schema `intra_tl`) และ `imedx_uat` (schema `public`)

---

## 9. สรุปการเปลี่ยนแปลงล่าสุด (Change Log: 20 พ.ย. – 2 ธ.ค. 2569)

| วันที่ | การเปลี่ยนแปลง |
| :---: | :--- |
| **02 ธ.ค.** | **TEMP Frozen-Exempt:** ผู้ใช้ที่ `bank_account_note` มีคำว่า `TEMP` เพิ่มงบและแก้ไข/ยกเลิกเอกสารของตนเองได้ขณะระบบ Freeze (อนุมัติยังไม่ได้) เพิ่ม 6 เทสต์; ติดตั้ง skill `ask-matt` และกฎ Skill Routing ใน `AGENTS.md` |
| **01 ธ.ค.** | ตัวเลือกสาขา TLPH ทั้งหมดอ่านแบบ dynamic จาก `base_sub_branch` |
| **26–27 พ.ย.** | แก้ Badge/หัวข้อประเภทเอกสารใน modal รายละเอียด; แก้ Power Query ไม่ให้เกิดแถวซ้ำ (Cartesian) และคำนวณ Pivot ของ Position Adjustment ด้วยส่วนต่างเงินเดือนตาม `row_type`; เทสต์ VET ใช้ `try/finally` ป้องกันข้อมูลค้าง |
| **24 พ.ย.** | **Expense ตัด GL `ค่าเสื่อม%` ออก** ทั้งหน้าสร้าง/แก้ไข/API; บังคับ `department_id = null` สำหรับเอกสารสาขา และล้างค่า `ACC` เดิม; บันทึกผู้แก้ไขในรายการที่เพิ่มใหม่ และใช้เวลา Bangkok; อัปเดต `auth_user.last_login` เป็น timestamp(0); เติมคอลัมน์ `auth_user` ที่จำเป็นเมื่อ login ครั้งแรก |
| **22 พ.ย.** | ปลดระวาง Python Django ทั้งหมด; เพิ่ม `/dianosis` และ `/diagnosis` (ต้อง login); ปรับ Auto-Logout 60 นาที, ป้องกันเครื่องหลับ/ล็อกจอ และ `?test_idle=N` |
| **21 พ.ย.** | Dashboard: ตัวกรอง Cost Center ตามสิทธิ์ `bank_sub_name`, TomSelect, ปรับความกว้างตัวเลือก, ปิด cache ของ response; Idle warning 2 นาทีก่อนหมดเวลา; ข้อความเมื่อสิทธิ์ iMedX ถูกเพิกถอน |
| **20 พ.ย.** | ย้ายระบบเป็น PHP 8.3 & Laravel 13 บน FrankenPHP; แก้ Docker/Portainer/Caddy (`trusted_proxies`); ปรับ UI DataTables; ใช้ `font-display: block` กันฟอนต์หลุด; แก้ `status` not-null ตอนบันทึก/แก้ไขเอกสาร |
