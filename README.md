# E-Budget Web Application (PHP 8.3 & Laravel 13)

ระบบจัดทำและบริหารจัดการงบประมาณองค์กร (E-Budget) สำหรับกลุ่มโรงพยาบาลสัตว์ทองหล่อ (Thonglor Pet Hospital Group)  
ขับเคลื่อนด้วยสถาปัตยกรรมประสิทธิภาพสูง **PHP 8.3** และ **Laravel 13** บนเว็บเซิร์ฟเวอร์สมัยใหม่ **FrankenPHP (Caddy Go Web Server)**

---

## 1. สถาปัตยกรรมระบบ (Architecture Overview)

ระบบถูกออกแบบตามหลัก **Clean Architecture, High Performance และ Rock-solid Stability** รองรับการทำงานของผู้ใช้งานพร้อมกันจำนวนมาก พร้อมการประมวลผลงบประมาณและ P&L Dashboard แบบ Real-time

```mermaid
flowchart TD
    subgraph Clients ["Client Layer"]
        User["ผู้ใช้งานทั่วไป / ผู้บริหาร / ฝ่ายบัญชีและการเงิน"]
    end

    subgraph Infrastructure ["Production Server (Ubuntu / Portainer)"]
        direction TB
        Proxy["Reverse Proxy & SSL Termination<br/>Domain: https://e-budget.thonglorpet.com/"]
        
        subgraph Container ["Docker Container: e-budget-web-prd (Port: 5895 -> 8000)"]
            FPHP["FrankenPHP (Go Caddy Server + PHP 8.3 Worker Engine)"]
            
            subgraph LaravelApp ["Laravel 13 Application Core"]
                Auth["Auth Engine<br/>(iMedX SSO & Native Bcrypt)"]
                DocEngine["14 Budget Document Engines<br/>(Manpower, Equipment, Expense, Revenue)"]
                DashboardEngine["Real-time P&L & Analytics Service"]
                CacheSession["High-speed File Session & Cache"]
            end
            
            FPHP --> LaravelApp
        end
        
        Proxy -->|"HTTP (Port 5895)"| FPHP
    end

    subgraph DataLayer ["Database Tier (PostgreSQL)"]
        DB_Main[("1. Primary Project DB<br/>Schema: intra_tl<br/>(Budget Items & Documents)")]
        DB_Imedx[("2. iMedX Slave DB<br/>Schema: public<br/>(Users, Branches, Cost Centers)")]
    end

    User -->|"HTTPS (Port 443)"| Proxy
    LaravelApp -->|"Connection: pgsql"| DB_Main
    LaravelApp -->|"Connection: pgsql_imedx"| DB_Imedx
```

---

## 2. ฟังก์ชันและโมดูลสำคัญของระบบ (Key Features & Modules)

### 2.1 ระบบจัดทำงบประมาณ 14 ประเภทเอกสาร (Budget Document Engines)
รองรับการกรอกข้อมูลและคำนวณยอดเงินรายเดือน (12 เดือน) พร้อมฟังก์ชัน Carry-forward, อัตราเงินได้, ค่าเสื่อมราคา และค่าใช้จ่ายคงที่:
1. **บุคลากรทางการแพทย์ (VET Manpower):** คำนวณเงินเดือน อัตรากำลังคน และวิชาชีพแพทย์
2. **บุคลากรทั่วไป (Non-VET Manpower):** คำนวณเงินเดือนและค่าวัดระดับ/ตำแหน่งแยกอัตโนมัติ
3. **ปรับระดับตำแหน่งบุคลากร (Position Adjustment):** คำนวณส่วนต่างอัตราเงินเดือนและค่าวัดระดับ
4. **เครื่องมือแพทย์ (Medical Equipment):** คำนวณค่าเสื่อมราคาและเกณฑ์สินทรัพย์ถาวร (>= 5,000 บาท)
5. **อุปกรณ์คอมพิวเตอร์ (Computer Equipment)**
6. **เฟอร์นิเจอร์และอุปกรณ์สำนักงาน (Furniture)**
7. **เครื่องมือและเครื่องใช้ (Tools & Equipment)**
8. **ยานพาหนะ (Vehicle / Car)**
9. **งานต่อเติมและปรับปรุงสถานที่ (Renovation)**
10. **ระบบซอฟต์แวร์ (Software)**
11. **ค่าใช้จ่ายดำเนินงาน (Operating Expense / GL Entry):**
    - **ตัดบัญชีหมวดค่าเสื่อมราคา (`gl_name LIKE 'ค่าเสื่อม%'`) ออกทั้งหมด** ทั้งในหน้าสร้างงบประมาณ (`/add_gl_entry`), หน้าแก้ไขเอกสาร และ API `/api/general_ledgers` เพราะค่าเสื่อมราคาถูกคำนวณจากฝั่ง Asset
12. **ประมาณการรายได้ (Revenue Budget):** กรองเฉพาะหมวดบัญชีรายได้
13. **แผนงบประมาณโครงการ (Budget Plan / C03)**
14. **เทมเพลต GL Actual ประจำปี (GL Actual Template)**

### 2.2 แดชบอร์ดวิเคราะห์งบการเงิน Real-time (P&L & Analytics Dashboard)
- แสดงผลสรุปรายได้, ต้นทุน, ค่าใช้จ่ายดำเนินงาน, และกำไรจากการดำเนินงาน (Operating Profit)
- รองรับการกรองดูข้อมูลเป็นรายสาขา หรือแสดงผลรวมทุกสาขาในกลุ่ม TLPH ทั้งหมด
- **ระบบตัวเลือก Cost Center ตามสิทธิ์ `emp.bank_sub_name`:**
  - วางเคียงข้างตัวเลือกสาขา เพื่อวิเคราะห์ P&L รายศูนย์ต้นทุน
  - **COO, CFO, CHRO, ADMIN:** มองเห็นทุก Cost Center ทั้งหมด
  - **ผู้ใช้งานประจำสาขา (เช่น `R8,R5`):** แสดงเฉพาะศูนย์ต้นทุน BU ของสาขา (`PC`, `PH`, `Center`)
  - **Back Office ดูแลสาขา (`BACK-PC,R9,R2,R8`):** แสดงกลุ่มศูนย์ต้นทุนสาขา (`PC`, `PH`, `Center`)
  - **Back Office ประจำแผนก (เช่น `BACK-IT`):** กรองแสดงเฉพาะ Cost Center ของแผนกตนเอง (เช่น `แผนก IT`)
- ระบบส่งออกรายงานเป็นไฟล์ **Excel (.xlsx)** แบบ Multi-sheet อัตโนมัติด้วยโครงสร้าง Zip Archive ความเร็วสูง

### 2.3 ระบบยืนยันตัวตนและการจัดการสิทธิ์ (Authentication Engine)
- เชื่อมโยงบัญชีผู้ใช้งานจากฐานข้อมูลกลาง iMedX โดยตรง
- ตรวจสอบความถูกต้องของสิทธิ์และสถานะการทำงานของพนักงานแบบ Real-time
- ปลดระวาง (Decommissioned) สถาปัตยกรรม Python Django ออกทั้งหมด ขับเคลื่อนด้วย PHP 8.3 & Laravel 13 อย่างสมบูรณ์ 100%

### 2.4 การควบคุมสิทธิ์ตามบทบาท (Role-Based Access Control - RBAC)
- **IT-Admin / Superuser** (`bank_account_note` มี `ADMIN`): บริหารจัดการระบบ, กำหนดปีงบประมาณ Active, ควบคุมการ Freeze ระบบ, อนุมัติเอกสาร, เห็นทุกสาขา
- **Executive View-Only** (`CHRO`, `CFO`, `COO`): ตรวจสอบข้อมูลและแดชบอร์ดภาพรวมทุกสาขา
- **District Manager** (`DISTRICT MANAGER`, `DIRECTOR`): ดูข้อมูลงบประมาณในกลุ่มสาขาที่รับผิดชอบ
- **Branch Manager / Officer:** จัดทำและแก้ไขงบประมาณเฉพาะสาขาและเอกสารของตนเอง
- **TEMP** (`bank_account_note` มีคำว่า `TEMP`): สิทธิ์เท่า Officer แต่ยังเพิ่มงบและแก้ไข/ยกเลิกเอกสารของตนเองได้ **แม้ระบบ Freeze**

### 2.5 ระบบควบคุมช่วงเวลางบประมาณ (Budget Freeze Control)
- ฟังก์ชันล็อกไม่ให้ผู้ใช้งานทั่วไปแก้ไขหรือเพิ่มงบประมาณเมื่อพ้นกำหนดส่ง บังคับที่ฝั่ง Server (Middleware `EnsureBudgetNotFrozen`) และซ่อนปุ่ม/เมนูที่ฝั่ง UI
- ผู้ดูแลระบบ (Privileged User) ยังคงสามารถเข้าปรับปรุงข้อมูลฉุกเฉินและอนุมัติเอกสารได้
- ผู้ใช้ **TEMP** เพิ่มงบและแก้ไข/ยกเลิกเอกสารของตนเองได้ขณะ Freeze แต่ **อนุมัติไม่ได้**

### 2.6 ระบบตรวจสอบและวินิจฉัยสภาพแวดล้อม (System Diagnostics & Health Check)
- **URL Endpoint:** `/dianosis` หรือ `/diagnosis` (ต้อง login ก่อน หากยังไม่ login จะถูกพาไปหน้า Login แล้วกลับมาหน้าเดิม)
- รายงานเวอร์ชัน **PHP** และ **Laravel Framework**, สถานะส่วนขยายหลัก (`bcmath`, `pdo_pgsql`, `zip`, `intl`), การเชื่อมต่อฐานข้อมูลคู่ขนาน (`pgsql`, `pgsql_imedx`), การใช้งาน RAM และสถานะ OPcache แบบ Real-time
- รองรับทั้งมุมมอง Dashboard HTML และ JSON API ผ่าน `/dianosis?format=json` โดยไม่เปิดเผยข้อมูล Credentials หรือ Secret ที่เป็นความลับ

---

## 3. การทำงานของระบบ (How the System Works)

### 3.1 วงจรชีวิตของเอกสารงบประมาณ (Document Lifecycle)

```mermaid
stateDiagram-v2
    [*] --> PENDING: ผู้ใช้สร้างเอกสาร (Add Budget)
    PENDING --> PENDING: เจ้าของเอกสารแก้ไข
    PENDING --> APPROVED: Admin อนุมัติ
    PENDING --> CANCELLED: เจ้าของ/Admin ยกเลิก (ต้องระบุเหตุผล)
    APPROVED --> [*]: ล็อก แก้ไข/ยกเลิกไม่ได้
    CANCELLED --> [*]: ล็อก แก้ไข/อนุมัติไม่ได้
```

| ขั้นตอน | สิ่งที่ระบบทำ | ผู้ที่ทำได้ |
| :--- | :--- | :--- |
| **1. เข้าสู่ระบบ** | ตรวจ username/รหัสผ่านกับ iMedX (หรือบัญชีระบบแบบ Bcrypt) ตรวจว่าพนักงานยัง `active` และมี `bank_sub_name`/`bank_account_note` แล้วคำนวณบทบาท/สาขาเก็บใน session (`branch_info`) | ทุกคน |
| **2. สร้างเอกสาร** | เลือกประเภทเอกสาร (14 แบบ), สาขา, Cost Center แล้วกรอกตารางแบบ Excel (JSpreadsheet) ระบบคำนวณยอดรายเดือน 12 เดือน บันทึกเลขเอกสาร `PREFIX-YYYYMM-NNN` (เช่น `VET-202612-001`), ปีงบประมาณ = ปี Active ของระบบ, สถานะ `PENDING`, ผู้สร้าง `create_eid` | ผู้ใช้ที่ไม่ใช่ View-Only (ขณะ Freeze: Admin และ TEMP) |
| **3. ตรวจเอกสารซ้ำ** | ก่อนบันทึกตรวจว่าผู้สร้างมีเอกสารประเภท/ปี/สาขา/Cost Center เดียวกันอยู่แล้วหรือไม่ (`/api/check_duplicate_document`) | อัตโนมัติ |
| **4. ดูรายการ** | หน้า Budget List แยกตามหมวด; Admin/Executive เห็นทั้งหมด, District เห็นตามสาขา, ผู้ใช้อื่นเห็นเฉพาะของตนเอง | ทุกคนตามสิทธิ์ |
| **5. แก้ไข** | เปิดเอกสารใน modal แล้วแก้ไข ระบบบันทึกผู้แก้ไข (`modify_eid`) และเวลา (Asia/Bangkok) แก้ได้เฉพาะสถานะที่ยังไม่ `APPROVED`/`CANCELLED` | เจ้าของเอกสาร หรือ Admin |
| **6. ยกเลิก** | ต้องระบุเหตุผล ทำได้เฉพาะเอกสาร `PENDING` | เจ้าของเอกสาร หรือ Admin |
| **7. อนุมัติ** | เปลี่ยน `PENDING` → `APPROVED` | **Admin เท่านั้น** (แม้ระบบ Freeze ผู้ใช้ TEMP ก็อนุมัติไม่ได้) |

### 3.2 การคำนวณและกติกาทางธุรกิจที่สำคัญ
- **ยอดรายเดือน:** ทุกเอกสารเก็บตัวเลข 12 เดือนในตาราง Monthly Detail แยกตามประเภท ใช้เป็นแหล่งข้อมูลเดียวของ Dashboard
- **เกณฑ์สินทรัพย์ 5,000 บาท:** เครื่องมือแพทย์/คอมพิวเตอร์/เฟอร์นิเจอร์/เครื่องมือ ราคา >= 5,000 บันทึกเป็นสินทรัพย์ถาวร ต่ำกว่านั้นเป็นค่าใช้จ่าย โดยระบบเลือกรหัส GL ให้ตามประเภท
- **Expense (GL Entry):** ไม่แสดงรหัส GL ที่ขึ้นต้นด้วย `ค่าเสื่อม%` เพราะค่าเสื่อมราคาคำนวณจากฝั่ง Asset
- **Revenue:** แสดงเฉพาะรหัส GL หมวดรายได้
- **สาขาและแผนก:** กำหนดจาก `emp.bank_sub_name` (สาขาเดียว = ใช้อัตโนมัติ, หลายสาขา = ต้องเลือกและตรวจซ้ำฝั่ง Server, `BACK-<แผนก>` = สาขา `HO` + แผนกนั้น) เอกสารของสาขาไม่ระบุแผนก (`department_id = null`)

### 3.3 การควบคุมช่วงเวลา (Freeze) และปีงบประมาณ
- Admin กำหนด **ปีงบประมาณ Active** และสั่ง **Freeze/Unfreeze** ได้จากแถบด้านบน ค่าเก็บในตาราง `ebudget_system_settings`
- ขณะ Freeze ระบบบล็อกการสร้าง/แก้ไข/ยกเลิก/อนุมัติของผู้ใช้ทั่วไปที่ฝั่ง Server (HTTP 403) และซ่อนเมนู/ปุ่มที่ฝั่ง UI ยกเว้น Admin และ TEMP ตามหัวข้อ 2.5

### 3.4 Dashboard และการส่งออกรายงาน
- Dashboard รวมยอดจากตารางรายเดือนเป็น P&L (รายได้ - ต้นทุน - ค่าใช้จ่าย = กำไรจากการดำเนินงาน) กรองตามปี สาขา และ Cost Center ตามสิทธิ์ผู้ใช้
- ผู้ที่เข้า Dashboard ได้: Admin, Manager, District, Executive
- ปุ่ม Export สร้างไฟล์ `.xlsx` หลายชีต โดยสตรีมโครงสร้าง OpenXML ตรง ๆ เพื่อประหยัดหน่วยความจำ
- **หมายเหตุ:** Production ซ่อนเมนู Dashboard ไว้ชั่วคราว (ดู `PROJECT_DETAILS.md` หัวข้อ 8)

### 3.5 เซสชันและความปลอดภัยระหว่างใช้งาน
- เซสชันหมดอายุ 60 นาที พร้อมแจ้งเตือนล่วงหน้า 2 นาที และ Auto-Logout เมื่อไม่มีการใช้งานหรือเครื่องหลับ
- ทุก 30 วินาที ระบบตรวจสิทธิ์พนักงานใน iMedX ซ้ำ หากถูกปิดการใช้งานหรือสิทธิ์ถูกเพิกถอน จะออกจากระบบทันที
- ทุกการสร้าง/แก้ไขบันทึกผู้ทำรายการ (`create_eid`, `modify_eid`) เพื่อการตรวจสอบย้อนหลัง

---

## 4. จุดเด่นด้านประสิทธิภาพและความเสถียรภาพ (Performance & Stability)

| คุณสมบัติ | สถาปัตยกรรม PHP 8.3 & Laravel 13 | ประโยชน์ที่ได้รับ |
| :--- | :--- | :--- |
| **FrankenPHP Caddy Engine** | High-performance Go-based web server | จัดการ Concurrency และ I/O สูง ประหยัด RAM กว่าเดิม รองรับ HTTP/2 & HTTP/3 |
| **OPcache Precompilation** | `opcache.validate_timestamps=0` บน Production | โค้ดถูกคอมไพล์ลงหน่วยความจำ ทำงานได้ทันทีโดยไม่มี Overhead ในการอ่าน Disk |
| **File-based Session & Cache** | จัดการ Session แยกอิสระระดับ Container | ทำงานรวดเร็วระดับ Microsecond และไม่สร้าง Connection Pool หรือ Table ให้ Database ภายนอก |
| **Safe Production DB Integrity** | Zero Schema Drop / Alter Rule | ไม่มีการแตะต้องหรือแก้ไข Schema ตารางเดิมขององค์กรอย่างเด็ดขาด |
| **Automated Verification** | 105 Automated Tests (968 Assertions) | ตรวจสอบ Business Logic, Database Persistence, API Contracts ครบ 100% |

---

## 5. โครงสร้างโฟลเดอร์ของโปรเจกต์ (Project Directory Structure)

```
.
├── app/
│   ├── Auth/                  # Imedx Custom Authentication Provider
│   ├── Http/
│   │   ├── Controllers/       # Auth, Budget Create, Document API, Dashboard, System
│   │   └── Middleware/        # Freeze Protection, Profile Validation, CSRF Token
│   ├── Models/                # Eloquent Models สำหรับ 14 Document Types & Master Data
│   └── Services/              # BudgetService, BudgetRoleService, DashboardService, XlsxExportService
├── bootstrap/                 # Application Bootstrapper & Providers
├── config/                    # Database (Dual PGSQL), App, Session, Logging Configs
├── database/                  # Factories & Seeders
├── public/
│   ├── index.php              # Front Controller
│   └── static/                # CSS, JS, Fonts (Metropolis), Vendor Libs (JSpreadsheet, TomSelect)
├── resources/
│   ├── css/ & js/             # Asset Source Files
│   └── views/                 # Blade Templates (Auth, Budget Forms, Modals, Dashboard)
├── routes/                    # Web & API Route Definitions
├── storage/                   # Framework Cache, Sessions, Application Logs
├── tests/
│   ├── Feature/               # Integration & API Tests (Auth, CRUD, Dashboard, System)
│   └── Unit/                  # Unit Tests (Role, Model Status, Hash Verification, Math)
├── Caddyfile                  # FrankenPHP Server Configuration
├── Dockerfile                 # Multi-stage Container Build (PHP 8.3 + pgsql + zip + OPcache)
├── docker-compose.yml         # Container Orchestration Specification
└── docker-entrypoint.sh       # Container Startup & Optimization Script
```

---

## 6. คู่มือการติดตั้งและทดสอบในเครื่อง Local (Local Development Guide)

### 6.1 ความต้องการของระบบ (Prerequisites)
- PHP >= 8.3 (พร้อม Extensions: `pdo_pgsql`, `zip`, `fileinfo`)
- Composer >= 2.x
- Git

### 6.2 ขั้นตอนการติดตั้ง
1. Clone Repository:
   ```bash
   git clone https://github.com/oat2535/E-Budget-PHP.git
   cd E-Budget-PHP
   ```
2. คัดลอกไฟล์ Environment และตั้งค่าฐานข้อมูล:
   ```bash
   cp .env.example .env
   ```
3. ติดตั้ง Dependencies:
   ```bash
   composer install
   ```
4. สร้าง Application Key:
   ```bash
   php artisan key:generate
   ```
5. รันการทดสอบระบบอัตโนมัติ (Automated Tests):
   ```bash
   php artisan test
   ```
6. เริ่มต้นเซิร์ฟเวอร์สำหรับทดสอบ Local:
   ```bash
   php artisan serve
   ```
   เข้าใช้งานผ่านเบราว์เซอร์ที่: **`http://127.0.0.1:8000/`**

---

## 7. การนำขึ้น Production ผ่าน Portainer (Production Deployment Guide)

ระบบรองรับการ Deploy ผ่าน **Portainer Web UI** บน Ubuntu Server ด้วย Docker Container:

### ข้อมูลสเปกของ Container (Production Specs)
- **Container Name:** `e-budget-web-prd`
- **Host Port Mapping:** `5895:8000` (พอร์ตภายนอก 5895 ชี้เข้าพอร์ต 8000 ภายใน Container)
- **Domain Name:** `https://e-budget.thonglorpet.com/`
- **Persistent Volume:** `e-budget-prd-storage` แมปเข้าที่ `/app/storage` (รักษา Session และ Logs ไว้)
- **Healthcheck:** ตรวจสอบความพร้อมผ่าน `http://localhost:8000/up`

### ขั้นตอนการ Deploy บน Portainer
1. เข้าสู่ **Portainer UI** -> เมนู **Stacks**
2. เลือก Stack ของโปรเจกต์ `e-budget-prd`
3. กำหนด Git Repository ไปที่:
   ```
   https://github.com/oat2535/E-Budget-PHP-Production.git
   ```
   และระบุ Reference เป็น **`refs/heads/main`**
4. ตรวจสอบ Environment Variables ใน Stack ให้ตรงกับ Production Database
5. กดปุ่ม **Update the stack** พร้อมเลือก **"Re-pull image and redeploy"**
6. ตรวจสอบ Container Status ให้ขึ้นสถานะ **healthy** และเข้าใช้งานผ่าน `https://e-budget.thonglorpet.com/`

---

## 8. มาตรการความปลอดภัย (Security & Compliance)

- **Sanitized Secrets:** ไฟล์คอนฟิกที่มี Credentials จริง (`.env`, `.env.production`) ถูกป้องกันไม่ให้เข้าสู่ Git ผ่าน `.gitignore` อย่างรัดกุม
- **Reverse Proxy SSL Trust:** คอนฟิก `TRUSTED_PROXIES="*"` รองรับการรับ Header `X-Forwarded-Proto: https` จาก Reverse Proxy ป้องกันปัญหา Mixed Content และ Cookie Leakage
- **SQL Injection & XSS Prevention:** ใช้ Eloquent ORM และ Parameterized Query ทั้งหมด พร้อม Blade CSRF Protection (`@csrf`, `X-CSRF-TOKEN`)
- **Audit Logging:** บันทึกผู้สร้างเอกสาร (`create_eid`) และผู้แก้ไขล่าสุด (`modify_eid`) ในทุก Transaction
- **Inactivity Timeout & Auto-Logout:** เซสชัน 1 ชั่วโมง พร้อมระบบแจ้งเตือน SweetAlert ล่วงหน้า 2 นาที (นาทีที่ 58) และ Auto-Logout อัตโนมัติเมื่อครบ 60 นาที หรือเมื่อเปิดจอทิ้งไว้นานกว่า 1 ชั่วโมง โดยนำทางไปยังหน้า Login พร้อมแสดงหน้าต่างแจ้งเตือนเซสชันหมดอายุทันที ป้องกันข้อมูลค้างเติ่ง รองรับการทดสอบด่วนด้วย `?test_idle=10` หรือ `window.__testIdlePopup()` ในเบราว์เซอร์

---

## 9. การกู้คืนฉุกเฉินและการควบคุมเวอร์ชัน (Disaster Recovery & Version Control)

ระบบใช้ Git Version Control ควบคุม Source Code อย่างรัดกุม โดยทุกการ Release จะมีการติด Tag เวอร์ชัน เช่น:
```bash
git checkout tags/v1.0.0-laravel13-php83
```
โครงสร้างฐานข้อมูล PostgreSQL เดิมไม่มีการแก้ไข Schema ใดๆ จึงมีความเสถียรสูงสุดและพร้อมย้อนกลับได้ทันทีหากมีข้อผิดพลาด
